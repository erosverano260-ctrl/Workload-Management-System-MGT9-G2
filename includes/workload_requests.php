<?php
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/schedule_helpers.php';
require_once __DIR__ . '/print_helpers.php';

function ensure_workload_request_schema(mysqli $c): void {
    if (function_exists('ensure_other_workload_schema')) ensure_other_workload_schema($c);
    $c->query("CREATE TABLE IF NOT EXISTS faculty_workload_items (
      item_id INT AUTO_INCREMENT PRIMARY KEY, faculty_id INT NOT NULL,
      item_type ENUM('function','designation') NOT NULL, item_key VARCHAR(40) NOT NULL,
      item_name VARCHAR(120) NOT NULL, hours DECIMAL(5,2) NOT NULL DEFAULT 0,
      service_credit DECIMAL(5,2) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      INDEX idx_faculty_active (faculty_id,active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS faculty_workload_requests (
      request_id INT AUTO_INCREMENT PRIMARY KEY, faculty_id INT NOT NULL,
      item_type ENUM('function','designation') NOT NULL, action_type ENUM('add','drop') NOT NULL,
      item_key VARCHAR(40) NOT NULL, item_name VARCHAR(120) NOT NULL, hours DECIMAL(5,2) NOT NULL DEFAULT 0,
      service_credit DECIMAL(5,2) NOT NULL DEFAULT 0, status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
      decision_note VARCHAR(200) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL,
      INDEX idx_status_created(status,created_at), INDEX idx_faculty(faculty_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migrate previously saved Section B hours once, without changing the legacy source rows.
    $legacy = $c->query("SELECT faculty_id,research_hrs,extension_hrs,imp_hrs,consultation_hrs FROM faculty_other_workload");
    if ($legacy) while ($row=$legacy->fetch_assoc()) {
      foreach (['research'=>'Research','extension'=>'Extension','imp'=>'IMP','consultation'=>'Consultation'] as $key=>$label) {
        $hours=(float)$row[$key.'_hrs']; if($hours<=0) continue;
        $q=$c->prepare("INSERT INTO faculty_workload_items(faculty_id,item_type,item_key,item_name,hours,active) SELECT ?, 'function', ?, ?, ?, 1 WHERE NOT EXISTS (SELECT 1 FROM faculty_workload_items WHERE faculty_id=? AND item_type='function' AND item_key=?)");
        $q->bind_param('issdis',$row['faculty_id'],$key,$label,$hours,$row['faculty_id'],$key);$q->execute();
      }
    }

}

function submit_workload_request(mysqli $c, int $fid, string $type, string $action, string $key, string $name, float $hours, float $credit=0): ?string {
    ensure_workload_request_schema($c);
    if (!in_array($type,['function','designation'],true) || !in_array($action,['add','drop'],true)) return 'Invalid request.';
    $st=$c->prepare("SELECT request_id FROM faculty_workload_requests WHERE faculty_id=? AND item_type=? AND item_key=? AND status='Pending' LIMIT 1");
    $st->bind_param('iss',$fid,$type,$key); $st->execute(); if($st->get_result()->fetch_assoc()) return 'A request for this item is already pending.';
    $st=$c->prepare("SELECT item_id FROM faculty_workload_items WHERE faculty_id=? AND item_type=? AND item_key=? AND active=1 LIMIT 1");
    $st->bind_param('iss',$fid,$type,$key); $st->execute(); $active=(bool)$st->get_result()->fetch_assoc();
    if ($type==='designation') {
      $did=(int)$key;
      $q=$c->prepare("SELECT status FROM faculty_designations WHERE faculty_id=? AND designation_id=? AND status IN ('Pending','Approved') LIMIT 1");
      $q->bind_param('ii',$fid,$did);$q->execute();$legacy=$q->get_result()->fetch_assoc();
      if($action==='add' && $legacy) return $legacy['status']==='Approved'?'That designation is already approved.':'A request for that designation is already pending.';
      if($action==='drop' && (!$legacy || $legacy['status']!=='Approved')) return 'That designation is not currently approved.';
    }
    if (($action==='add' && $active) || ($action==='drop' && !$active && $type==='function')) return $action==='add'?'This item is already active.':'This item is not currently active.';
    $st=$c->prepare("INSERT INTO faculty_workload_requests(faculty_id,item_type,action_type,item_key,item_name,hours,service_credit) VALUES(?,?,?,?,?,?,?)");
    $st->bind_param('issssdd',$fid,$type,$action,$key,$name,$hours,$credit); $st->execute();
    notify_admins($c,'request',currentUserNameSafe($c,$fid).' requested to '.$action.' '.$name.'.','requests.php');
    return null;
}
function currentUserNameSafe(mysqli $c,int $fid): string { $s=$c->prepare('SELECT faculty_name FROM faculty WHERE faculty_id=?');$s->bind_param('i',$fid);$s->execute();return (string)($s->get_result()->fetch_assoc()['faculty_name']??'A faculty member'); }
function decide_workload_request(mysqli $c,int $rid,bool $approve,string $note): ?string {
    ensure_workload_request_schema($c);
    require_once __DIR__.'/time_blocks.php'; ensure_time_block_schema($c);   // create tables before the transaction starts
    $c->begin_transaction();
    try {
      $s=$c->prepare("SELECT * FROM faculty_workload_requests WHERE request_id=? AND status='Pending' FOR UPDATE");$s->bind_param('i',$rid);$s->execute();$r=$s->get_result()->fetch_assoc();
      if(!$r){$c->rollback();return 'That request was already decided or no longer exists.';}
      $fid=(int)$r['faculty_id'];
      if($approve){
        $s=$c->prepare("SELECT item_id FROM faculty_workload_items WHERE faculty_id=? AND item_type=? AND item_key=? LIMIT 1");$s->bind_param('iss',$fid,$r['item_type'],$r['item_key']);$s->execute();$existing=$s->get_result()->fetch_assoc();
        if($r['item_type']==='designation'){
          $did=(int)$r['item_key'];
          if($r['action_type']==='add'){
            $u=$c->prepare('SELECT fd_id FROM faculty_designations WHERE faculty_id=? AND designation_id=? LIMIT 1');$u->bind_param('ii',$fid,$did);$u->execute();$fd=$u->get_result()->fetch_assoc();
            if($fd){$u=$c->prepare("UPDATE faculty_designations SET status='Approved' WHERE fd_id=?");$u->bind_param('i',$fd['fd_id']);$u->execute();}
            else{$u=$c->prepare("INSERT INTO faculty_designations(faculty_id,designation_id,status) VALUES(?,?,'Approved')");$u->bind_param('ii',$fid,$did);$u->execute();}
          }else{$u=$c->prepare("UPDATE faculty_designations SET status='Rejected' WHERE faculty_id=? AND designation_id=? AND status='Approved'");$u->bind_param('ii',$fid,$did);$u->execute();}
        } elseif($r['action_type']==='add'){
          if($existing){$u=$c->prepare('UPDATE faculty_workload_items SET item_name=?,hours=?,service_credit=?,active=1 WHERE item_id=?');$u->bind_param('sddi',$r['item_name'],$r['hours'],$r['service_credit'],$existing['item_id']);$u->execute();}
          else{$u=$c->prepare('INSERT INTO faculty_workload_items(faculty_id,item_type,item_key,item_name,hours,service_credit,active) VALUES(?,?,?,?,?,?,1)');$u->bind_param('isssdd',$fid,$r['item_type'],$r['item_key'],$r['item_name'],$r['hours'],$r['service_credit']);$u->execute();}
        } elseif($existing){$u=$c->prepare('UPDATE faculty_workload_items SET active=0 WHERE item_id=?');$u->bind_param('i',$existing['item_id']);$u->execute();}
      }
      if($approve && $r['action_type']==='drop'){require_once __DIR__.'/time_blocks.php';$u=$c->prepare('DELETE FROM faculty_time_blocks WHERE faculty_id=? AND item_type=? AND item_key=?');$u->bind_param('iss',$fid,$r['item_type'],$r['item_key']);$u->execute();}
      $status=$approve?'Approved':'Rejected';$u=$c->prepare("UPDATE faculty_workload_requests SET status=?,decision_note=?,decided_at=NOW() WHERE request_id=? AND status='Pending'");$u->bind_param('ssi',$status,$note,$rid);$u->execute();
      notify($c,'faculty',$fid,$approve?'approved':'rejected','Your request to '.$r['action_type'].' '.$r['item_name'].' was '.strtolower($status).' by the chair.'.($note!==''?' Note: '.$note:''),'schedule.php');
      $c->commit();return null;
    }catch(Throwable $e){$c->rollback();error_log($e->getMessage());return 'Could not process this request.';}
}
function load_faculty_workload_items(mysqli $c,int $fid,string $type='function'): array {
    ensure_workload_request_schema($c);$s=$c->prepare("SELECT * FROM faculty_workload_items WHERE faculty_id=? AND item_type=? AND active=1 ORDER BY item_name");$s->bind_param('is',$fid,$type);$s->execute();return $s->get_result()->fetch_all(MYSQLI_ASSOC);
}
