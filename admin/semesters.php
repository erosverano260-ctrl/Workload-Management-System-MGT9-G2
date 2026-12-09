<?php
$page='semesters'; $title='Semester Management';
require '../includes/db.php'; require '../includes/auth.php'; require '../includes/ui.php'; requireRole('admin');
$conn=(new database())->connect();

function semester_log(mysqli $conn, int $sid, string $action, string $details=''): void {
    $aid=(int)currentUserId();
    $st=$conn->prepare('INSERT INTO semester_activity (semester_id, admin_id, action, details) VALUES (?, ?, ?, ?)');
    $st->bind_param('iiss',$sid,$aid,$action,$details); $st->execute();
}
function semester_redirect(int $id=0): void { redirect('semesters.php'.($id?'?semester_id='.$id:'')); }

$selectedId=(int)($_GET['semester_id']??0);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_verify(); $action=$_POST['action']??''; $sid=(int)($_POST['semester_id']??0);
    try {
        if ($action==='create_semester') {
            $ay=trim((string)($_POST['academic_year']??'')); $term=$_POST['term']??'';
            if (!preg_match('/^20\d{2}-20\d{2}$/',$ay) || !in_array($term,['1st Semester','2nd Semester','Summer'],true)) throw new RuntimeException('Enter an academic year like 2026-2027 and select a term.');
            $conn->begin_transaction();
            $previous=(int)($conn->query('SELECT semester_id FROM semesters ORDER BY semester_id DESC LIMIT 1')->fetch_assoc()['semester_id'] ?? 0);
            $st=$conn->prepare("INSERT INTO semesters (academic_year,term,status,created_by) VALUES (?,?,'Draft',?)");
            $aid=(int)currentUserId(); $st->bind_param('ssi',$ay,$term,$aid); $st->execute(); $sid=(int)$conn->insert_id;
            if ($previous) { $copy=$conn->prepare('INSERT IGNORE INTO semester_courses (semester_id,course_id) SELECT ?,course_id FROM semester_courses WHERE semester_id=?'); $copy->bind_param('ii',$sid,$previous); $copy->execute(); } else { $copy=$conn->prepare("INSERT IGNORE INTO semester_courses (semester_id,course_id) SELECT ?,course_id FROM courses WHERE status='Open'"); $copy->bind_param('i',$sid); $copy->execute(); }
            semester_log($conn,$sid,'Created','Semester record created.');
            // First semester created: adopt existing unassigned schedule rows as legacy records.
            $count=(int)$conn->query('SELECT COUNT(*) n FROM semesters')->fetch_assoc()['n'];
            if ($count===1) { $st=$conn->prepare('UPDATE schedules SET semester_id=? WHERE semester_id IS NULL'); $st->bind_param('i',$sid); $st->execute(); }
            $conn->commit(); flash_set('success','Semester created as a draft. Review its copied subjects, then activate it when ready.'); semester_redirect($sid);
        } elseif ($action==='activate') {
            $conn->begin_transaction();
            $oldActive=(int)($conn->query("SELECT semester_id FROM semesters WHERE status='Active' LIMIT 1")->fetch_assoc()['semester_id'] ?? 0);
            $conn->query("UPDATE semesters SET status='Completed', completed_at=NOW() WHERE status='Active'");
            if ($oldActive) semester_log($conn,$oldActive,'Completed','Automatically completed when a new semester was activated.');
            $st=$conn->prepare("UPDATE semesters SET status='Active' WHERE semester_id=? AND status='Draft'"); $st->bind_param('i',$sid); $st->execute();
            if (!$st->affected_rows) throw new RuntimeException('Only a draft semester can be activated. Completed or archived semesters are read-only.');
            semester_log($conn,$sid,'Activated','Semester set as the active semester.'); $conn->commit(); flash_set('success','Semester activated. New schedules will be saved under this semester.'); semester_redirect($sid);
        } elseif ($action==='complete') {
            $st=$conn->prepare("UPDATE semesters SET status='Completed', completed_at=NOW() WHERE semester_id=? AND status='Active'"); $st->bind_param('i',$sid); $st->execute();
            if (!$st->affected_rows) throw new RuntimeException('Only the active semester can be marked completed.');
            semester_log($conn,$sid,'Completed','Semester marked completed.'); flash_set('success','Semester marked completed. Its records are retained.'); semester_redirect($sid);
        } elseif ($action==='archive') {
            $st=$conn->prepare("UPDATE semesters SET status='Archived' WHERE semester_id=? AND status='Completed'"); $st->bind_param('i',$sid); $st->execute();
            if (!$st->affected_rows) throw new RuntimeException('Only completed semesters can be archived.');
            semester_log($conn,$sid,'Archived','Completed semester archived.'); flash_set('success','Semester archived.'); semester_redirect($sid);
        } elseif ($action==='add_subjects') {
            $ids=array_values(array_unique(array_filter(array_map('intval',$_POST['course_ids']??[]))));
            $check=$conn->prepare('SELECT status FROM semesters WHERE semester_id=?'); $check->bind_param('i',$sid); $check->execute(); $state=$check->get_result()->fetch_assoc()['status'] ?? '';
            if (!$sid || !$ids) throw new RuntimeException('Select at least one subject.');
            if (!in_array($state,['Draft','Active'],true)) throw new RuntimeException('Completed and archived semesters are read-only.');
            $conn->begin_transaction(); $st=$conn->prepare('INSERT IGNORE INTO semester_courses (semester_id,course_id) VALUES (?,?)');
            foreach($ids as $cid){$st->bind_param('ii',$sid,$cid);$st->execute();}
            semester_log($conn,$sid,'Subjects updated',count($ids).' subject(s) added or already assigned.'); $conn->commit(); flash_set('success','Selected subjects saved to this semester.'); semester_redirect($sid);
        } elseif ($action==='remove_subject') {
            $check=$conn->prepare('SELECT status FROM semesters WHERE semester_id=?'); $check->bind_param('i',$sid); $check->execute(); $state=$check->get_result()->fetch_assoc()['status'] ?? ''; if (!in_array($state,['Draft','Active'],true)) throw new RuntimeException('Completed and archived semesters are read-only.');
            $cid=(int)($_POST['course_id']??0); $st=$conn->prepare('DELETE FROM semester_courses WHERE semester_id=? AND course_id=?'); $st->bind_param('ii',$sid,$cid); $st->execute();
            semester_log($conn,$sid,'Subject removed','Course ID '.$cid.' removed from semester subject list.'); flash_set('success','Subject removed from this semester.'); semester_redirect($sid);
        } elseif ($action==='remove_subjects') {
            $rawIds=$_POST['course_ids']??[];
            if (!is_array($rawIds)) throw new RuntimeException('Select one or more subjects to remove.');
            $ids=array_values(array_unique(array_filter(array_map('intval',$rawIds),static fn($id)=>$id>0)));
            $check=$conn->prepare('SELECT status FROM semesters WHERE semester_id=?'); $check->bind_param('i',$sid); $check->execute(); $state=$check->get_result()->fetch_assoc()['status'] ?? '';
            if (!$sid || !$ids) throw new RuntimeException('Select one or more subjects to remove.');
            if (!in_array($state,['Draft','Active'],true)) throw new RuntimeException('Completed and archived semesters are read-only.');
            $conn->begin_transaction(); $st=$conn->prepare('DELETE FROM semester_courses WHERE semester_id=? AND course_id=?'); $removed=0;
            foreach($ids as $cid){$st->bind_param('ii',$sid,$cid);$st->execute();$removed+=$st->affected_rows;}
            if (!$removed) throw new RuntimeException('None of the selected subjects are assigned to this semester.');
            semester_log($conn,$sid,'Subjects removed',$removed.' subject(s) removed from the semester.');
            $conn->commit(); flash_set('success',$removed.' subject(s) removed from this semester.'); semester_redirect($sid);
        }
    } catch (Throwable $e) {
        try{$conn->rollback();}catch(Throwable $ignored){}
        flash_set('error',$e instanceof mysqli_sql_exception ? db_error_message($e,'semester') : $e->getMessage()); semester_redirect($sid);
    }
}

$flash=flash_get();
$semesters=$conn->query("SELECT s.*, (SELECT COUNT(*) FROM semester_courses sc WHERE sc.semester_id=s.semester_id) subject_count, (SELECT COUNT(*) FROM schedules w WHERE w.semester_id=s.semester_id) class_count, (SELECT COUNT(DISTINCT w.faculty_id) FROM schedules w WHERE w.semester_id=s.semester_id AND w.faculty_id IS NOT NULL) instructor_count FROM semesters s ORDER BY s.academic_year DESC, FIELD(s.term,'1st Semester','2nd Semester','Summer')")->fetch_all(MYSQLI_ASSOC);
$selected=null; foreach($semesters as $s) if((int)$s['semester_id']===$selectedId){$selected=$s;break;}
if(!$selected && $semesters){$selected=$semesters[0];$selectedId=(int)$selected['semester_id'];}
$subjects=[]; $available=[]; $classes=[]; $activity=[]; $instructorRecords=[];
if($selected){
 $st=$conn->prepare('SELECT c.*, (SELECT COUNT(*) FROM schedules w WHERE w.semester_id=sc.semester_id AND w.course_id=c.course_id) class_count FROM semester_courses sc JOIN courses c ON c.course_id=sc.course_id WHERE sc.semester_id=? ORDER BY c.major,c.year_level,c.course_code');$st->bind_param('i',$selectedId);$st->execute();$subjects=$st->get_result()->fetch_all(MYSQLI_ASSOC);
 $st=$conn->prepare('SELECT course_id,course_code,course_name,major,year_level,units FROM courses WHERE status=\'Open\' AND course_id NOT IN (SELECT course_id FROM semester_courses WHERE semester_id=?) ORDER BY major,year_level,course_code');$st->bind_param('i',$selectedId);$st->execute();$available=$st->get_result()->fetch_all(MYSQLI_ASSOC);
 $subjectsByMajor=[];foreach($subjects as $course){$major=trim((string)($course['major']??''))?:'General';$subjectsByMajor[$major][]=$course;}
 $availableByMajor=[];foreach($available as $course){$major=trim((string)($course['major']??''))?:'General';$availableByMajor[$major][]=$course;}
 $st=$conn->prepare("SELECT w.schedule_id,c.course_code,c.course_name,w.section,w.class_type,w.day_of_week,w.start_time,w.end_time,r.room_name,f.faculty_name FROM schedules w JOIN courses c ON c.course_id=w.course_id JOIN rooms r ON r.room_id=w.room_id LEFT JOIN faculty f ON f.faculty_id=w.faculty_id WHERE w.semester_id=? ORDER BY FIELD(w.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'),w.start_time");$st->bind_param('i',$selectedId);$st->execute();$classes=$st->get_result()->fetch_all(MYSQLI_ASSOC);
 $st=$conn->prepare("SELECT f.faculty_id,f.faculty_name,COUNT(w.schedule_id) class_count,COUNT(DISTINCT w.course_id) subject_count,ROUND(SUM(TIME_TO_SEC(TIMEDIFF(w.end_time,w.start_time)))/3600,1) scheduled_hours FROM schedules w JOIN faculty f ON f.faculty_id=w.faculty_id WHERE w.semester_id=? GROUP BY f.faculty_id,f.faculty_name ORDER BY f.faculty_name");$st->bind_param('i',$selectedId);$st->execute();$instructorRecords=$st->get_result()->fetch_all(MYSQLI_ASSOC);
 $st=$conn->prepare('SELECT a.*,ad.full_name FROM semester_activity a LEFT JOIN admins ad ON ad.admin_id=a.admin_id WHERE a.semester_id=? ORDER BY a.created_at DESC LIMIT 30');$st->bind_param('i',$selectedId);$st->execute();$activity=$st->get_result()->fetch_all(MYSQLI_ASSOC);
}
require '../includes/header.php';
?>
<link rel="stylesheet" href="../assets/ui.css"><script src="../assets/ui.js"></script>
<style>
.semester-layout{display:grid;grid-template-columns:minmax(260px,320px) minmax(0,1fr);gap:20px;align-items:start}.semester-panel{background:var(--card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:16px;padding:18px}.semester-list{display:grid;gap:9px;margin-top:14px}.semester-link{display:block;padding:12px;border:1px solid var(--border,#e5e7eb);border-radius:12px;text-decoration:none;color:inherit}.semester-link.selected{border-color:var(--primary,#2457f5);background:rgba(36,87,245,.06)}.semester-link strong{display:block}.semester-link small{color:var(--muted,#667085)}.semester-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:16px 0}.semester-stat{padding:13px;border-radius:12px;background:var(--surface,#f7f8fa)}.semester-stat b{display:block;font-size:22px}.semester-stat span{font-size:12px;color:var(--muted,#667085)}.semester-table{width:100%;border-collapse:collapse}.semester-table th,.semester-table td{padding:10px 8px;text-align:left;border-bottom:1px solid var(--border,#e5e7eb);font-size:13px}.semester-table th{color:var(--muted,#667085)}.semester-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.semester-actions form{margin:0}.semester-section{margin-top:18px}.semester-section h3{margin:0 0 10px}.semester-form{display:grid;gap:10px}.semester-form input,.semester-form select{width:100%;padding:10px;border:1px solid var(--border,#d0d5dd);border-radius:9px;background:var(--card,#fff);color:inherit}.subject-picker{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;max-height:220px;overflow:auto;padding:4px}.subject-option{display:flex;gap:8px;align-items:flex-start;padding:9px;border:1px solid var(--border,#e5e7eb);border-radius:9px;font-size:13px}.muted-note{color:var(--muted,#667085);font-size:13px}.status-pill{font-size:11px;border-radius:20px;padding:4px 8px;background:#eef2f7}.status-active{background:#dcfce7;color:#166534}.status-completed{background:#dbeafe;color:#1d4ed8}@media(max-width:900px){.semester-layout{grid-template-columns:1fr}}@media(max-width:560px){.semester-stats{grid-template-columns:1fr 1fr}.subject-picker{grid-template-columns:1fr}.semester-table{display:block;overflow-x:auto}}
</style>
<style>
.major-select-control{display:flex;align-items:center;gap:8px;margin:0 0 12px;color:var(--muted,#667085);font-size:13px;font-weight:600}
.major-select-control input{width:auto;margin:0}
</style>
<section class="page-section">
 <div class="section-heading"><div><span class="eyebrow">ACADEMIC RECORDS</span><h2>Semester Management</h2><p class="muted-note">Keep schedules, subjects, instructors and workload records organized by semester.</p></div><a class="outline-btn" href="courses.php">Manage master subjects ↗</a></div>
 <?php if($flash):?><div class="flash <?=h($flash['type'])?>"><?=h($flash['msg'])?></div><?php endif;?>
 <div class="semester-layout">
  <aside class="semester-panel">
   <h3 style="margin:0">Semesters</h3><p class="muted-note">New semesters automatically start with the previous semester's subject list (or all open subjects for the first semester). You can adjust it afterward.</p>
   <form method="post" class="semester-form" style="margin-top:14px"><?=csrf_field()?><input type="hidden" name="action" value="create_semester"><label>Academic year<input name="academic_year" required pattern="20[0-9]{2}-20[0-9]{2}" placeholder="2026-2027"></label><label>Term<select name="term"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></label><button class="primary-btn" type="submit">+ Create Semester</button></form>
   <div class="semester-list">
   <?php foreach($semesters as $s):?><a class="semester-link <?=$selectedId==(int)$s['semester_id']?'selected':''?>" href="?semester_id=<?=(int)$s['semester_id']?>"><strong><?=h($s['term'])?> · <?=h($s['academic_year'])?></strong><small><?= (int)$s['subject_count']?> subjects · <?= (int)$s['class_count']?> classes</small><div style="margin-top:7px"><span class="status-pill status-<?=strtolower($s['status'])?>"><?=h($s['status'])?></span></div></a><?php endforeach;?>
   <?php if(!$semesters):?><p class="muted-note">No semester records yet. Create your first semester above.</p><?php endif;?>
   </div>
  </aside>
  <div class="semester-panel">
   <?php if($selected):?>
    <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap"><div><span class="eyebrow">SEMESTER OVERVIEW</span><h2 style="margin:4px 0"><?=h($selected['term'])?></h2><p class="muted-note" style="margin:0">Academic Year <?=h($selected['academic_year'])?></p></div><span class="status-pill status-<?=strtolower($selected['status'])?>"><?=h($selected['status'])?></span></div>
    <div class="semester-stats"><div class="semester-stat"><b><?=count($subjects)?></b><span>Assigned subjects</span></div><div class="semester-stat"><b><?=count($classes)?></b><span>Scheduled classes</span></div><div class="semester-stat"><b><?=count(array_unique(array_filter(array_column($classes,'faculty_name'))))?></b><span>Instructors involved</span></div></div>
    <div class="semester-actions">
     <?php if($selected['status']==='Draft'):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="activate"><input type="hidden" name="semester_id" value="<?=$selectedId?>"><button class="primary-btn" type="submit" data-confirm="Activate this semester? The current active semester will be marked completed.">Set as Active</button></form><?php endif;?>
     <?php if($selected['status']==='Active'):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="complete"><input type="hidden" name="semester_id" value="<?=$selectedId?>"><button class="outline-btn" type="submit" data-confirm="Mark this semester completed? Its records will be retained.">Mark Completed</button></form><?php endif;?>
     <?php if($selected['status']==='Completed'):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="archive"><input type="hidden" name="semester_id" value="<?=$selectedId?>"><button class="outline-btn" type="submit">Archive Semester</button></form><?php endif;?>
    </div>
    <div class="semester-section"><h3>Subjects in this semester</h3>
     <p class="muted-note">Subjects are grouped by their major. Assign or edit a subject's major in the master Subject Catalog.</p>
     <?php if(in_array($selected['status'],['Draft','Active'],true)):?>
      <?php if($available):?>
       <form method="post"><?=csrf_field()?><input type="hidden" name="action" value="add_subjects"><input type="hidden" name="semester_id" value="<?=$selectedId?>">
        <?php foreach($availableByMajor as $majorName=>$majorCourses):?>
        <section class="major-group"><div class="major-group-heading"><h3><?=h($majorName)?></h3><span class="major-group-count"><?=count($majorCourses)?> available</span></div>
         <label class="major-select-control"><input type="checkbox" data-select-all> Select all in this major</label>
         <div class="subject-picker"><?php foreach($majorCourses as $c):?><label class="subject-option"><input type="checkbox" name="course_ids[]" data-major-course value="<?=(int)$c['course_id']?>"><span><b><?=h($c['course_code'])?></b><br><?=h($c['course_name'])?><br><small>Year <?=h($c['year_level'])?> · <?=h($c['units'])?> units</small></span></label><?php endforeach;?></div>
         </section>
        <?php endforeach;?>
        <button class="primary-btn" type="submit" style="margin-top:9px">Add Selected Subjects</button>
       </form>
      <?php else:?><p class="muted-note">No other open subjects are available to add.</p><?php endif;?>
     <?php else:?><p class="muted-note">Completed and archived semester subject assignments are read-only.</p><?php endif;?>

     <?php if($subjectsByMajor):?>
      <?php foreach($subjectsByMajor as $majorName=>$majorCourses):?>
       <?php if(in_array($selected['status'],['Draft','Active'],true)):?><form method="post" data-confirm="Remove selected subjects from <?=h($majorName)?>? Existing scheduled classes will not be deleted." data-confirm-ok="Remove selected"><?=csrf_field()?><input type="hidden" name="action" value="remove_subjects"><input type="hidden" name="semester_id" value="<?=$selectedId?>"><?php endif;?>
       <section class="major-group semester-major-group"><div class="major-group-heading"><h3><?=h($majorName)?></h3><span class="major-group-count"><?=count($majorCourses)?> subject<?=count($majorCourses)===1?'':'s'?></span></div>
        <?php if(in_array($selected['status'],['Draft','Active'],true)):?><label class="major-select-control"><input type="checkbox" data-select-all> Select all in this major</label><?php endif;?>
        <table class="semester-table"><thead><tr><?php if(in_array($selected['status'],['Draft','Active'],true)):?><th>Select</th><?php endif;?><th>Subject</th><th>Year</th><th>Units</th><th>Scheduled classes</th></tr></thead><tbody>
         <?php foreach($majorCourses as $c):?><tr><?php if(in_array($selected['status'],['Draft','Active'],true)):?><td><input type="checkbox" name="course_ids[]" data-major-course value="<?=(int)$c['course_id']?>" aria-label="Select <?=h($c['course_code'])?>"></td><?php endif;?><td><b><?=h($c['course_code'])?></b><br><?=h($c['course_name'])?></td><td><?=h($c['year_level'])?></td><td><?=h($c['units'])?></td><td><?=h($c['class_count'])?></td></tr><?php endforeach;?>
        </tbody></table>
        <?php if(in_array($selected['status'],['Draft','Active'],true)):?><button class="outline-btn danger" type="submit" data-remove-selected style="margin-top:12px">Remove Selected Subjects</button><?php endif;?>
       </section>
       <?php if(in_array($selected['status'],['Draft','Active'],true)):?></form><?php endif;?>
      <?php endforeach;?>
     <?php else:?><div class="empty">No subjects assigned yet.</div><?php endif;?>
    </div>
    <div class="semester-section"><h3>Class and instructor records</h3><p class="muted-note">These entries are read from the existing schedule records linked to this semester.</p><table class="semester-table"><thead><tr><th>Subject / Section</th><th>Instructor</th><th>Schedule</th><th>Room</th></tr></thead><tbody><?php foreach($classes as $w):?><tr><td><b><?=h($w['course_code'])?></b><br><?=h($w['section'])?> · <?=h($w['class_type'])?></td><td><?=h($w['faculty_name']??'Unassigned')?></td><td><?=h($w['day_of_week'])?> <?=h(date('g:i A',strtotime($w['start_time'])))?>–<?=h(date('g:i A',strtotime($w['end_time'])))?></td><td><?=h($w['room_name'])?></td></tr><?php endforeach;?><?php if(!$classes):?><tr><td colspan="4" class="muted-note">No schedules are linked to this semester yet.</td></tr><?php endif;?></tbody></table></div>
    <div class="semester-section"><h3>Instructor workload records</h3><p class="muted-note">Scheduled teaching assignments summarized from this semester's saved classes. Official overload and designation approvals remain in their existing modules.</p><table class="semester-table"><thead><tr><th>Instructor</th><th>Subjects</th><th>Class entries</th><th>Scheduled hours/week</th></tr></thead><tbody><?php foreach($instructorRecords as $ir):?><tr><td><?=h($ir['faculty_name'])?></td><td><?=h($ir['subject_count'])?></td><td><?=h($ir['class_count'])?></td><td><?=h($ir['scheduled_hours'])?></td></tr><?php endforeach;?><?php if(!$instructorRecords):?><tr><td colspan="4" class="muted-note">No instructor assignments recorded yet.</td></tr><?php endif;?></tbody></table></div>
    <div class="semester-section"><h3>Activity history</h3><table class="semester-table"><thead><tr><th>Action</th><th>Details</th><th>By</th><th>Date</th></tr></thead><tbody><?php foreach($activity as $a):?><tr><td><?=h($a['action'])?></td><td><?=h($a['details'])?></td><td><?=h($a['full_name']??'Admin')?></td><td><?=h(date('M j, Y g:i A',strtotime($a['created_at'])))?></td></tr><?php endforeach;?><?php if(!$activity):?><tr><td colspan="4" class="muted-note">No activity recorded yet.</td></tr><?php endif;?></tbody></table></div>
   <?php else:?><div class="empty">Create a semester to begin organizing academic records.</div><?php endif;?>
  </div>
 </div>
</section>
<script>
document.addEventListener('change', function (event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement)) return;

    const group = input.closest('.major-group');
    if (!group) return;

    if (input.matches('[data-select-all]')) {
        group.querySelectorAll('[data-major-course]').forEach(course => { course.checked = input.checked; });
        input.indeterminate = false;
        const removeButton = group.querySelector('[data-remove-selected]');
        if (removeButton) removeButton.disabled = !input.checked;
        return;
    }

    if (input.matches('[data-major-course]')) {
        const selectAll = group.querySelector('[data-select-all]');
        if (!selectAll) return;
        const courses = Array.from(group.querySelectorAll('[data-major-course]'));
        const selectedCount = courses.filter(course => course.checked).length;
        selectAll.checked = selectedCount === courses.length;
        selectAll.indeterminate = selectedCount > 0 && selectedCount < courses.length;
        const removeButton = group.querySelector('[data-remove-selected]');
        if (removeButton) removeButton.disabled = selectedCount === 0;
    }
});
document.querySelectorAll('[data-remove-selected]').forEach(button => { button.disabled = true; });
</script>
<?php require '../includes/footer.php'; ?>
