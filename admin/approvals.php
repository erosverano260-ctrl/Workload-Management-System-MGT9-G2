<?php
$page = 'approvals'; $title = 'Approvals';
require '../includes/db.php';
require '../includes/auth.php';
require '../includes/ui.php';
require '../includes/approvals.php';
require_once '../includes/schedule_helpers.php';
require_once '../includes/time_blocks.php';
requireRole('admin');
date_default_timezone_set('Asia/Manila');

$conn = (new database())->connect();
ensure_approval_schema($conn);
ensure_schedule_change_schema($conn);
ensure_time_block_schema($conn);
ensure_workload_request_schema($conn);

$reqTab = $_GET['tab'] ?? 'designations';
$tab = in_array($reqTab, ['designations', 'sessions', 'schedules', 'blocks'], true) ? $reqTab : 'designations';
$t12 = fn(string $t) => date('g:i A', strtotime($t));

/* ---------- POST: the chair approves or rejects (post -> redirect -> get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action   = $_POST['action'] ?? '';
    $decision = (string)($_POST['decision'] ?? '');
    $approve  = $decision === 'approve';
    $note     = mb_substr(post_str('note'), 0, 200);
    $word     = $approve ? 'approved' : 'rejected';
    try {
        if (in_array($action, ['design_decide', 'session_decide', 'session_bulk', 'schedule_decide'], true) && !in_array($decision, ['approve', 'reject'], true)) {
            $errTab = match ($action) {
                'design_decide'   => 'designations',
                'schedule_decide' => 'schedules',
                default           => 'sessions',
            };
            flash_set('error', 'No decision was received, so nothing was changed. Please press Approve or Reject again.');
            redirect('approvals.php?tab=' . $errTab);
        }
        if ($action === 'block_decide' || $action === 'block_bulk' || $action === 'drop_decide') {
            $tab = 'blocks';
            if (!in_array($decision, ['approve', 'reject'], true)) { flash_set('error', 'No decision was received, so nothing was changed.'); redirect('approvals.php?tab=blocks'); }
            if ($action === 'drop_decide') $errs = array_filter([decide_workload_request($conn, (int)($_POST['request_id'] ?? 0), $approve, $note)]);
            else {
                $ids = [(int)($_POST['block_id'] ?? 0)];
                if ($action === 'block_bulk') {
                    $fid = (int)($_POST['faculty_id'] ?? 0);
                    $st = $conn->prepare("SELECT block_id FROM faculty_time_blocks WHERE faculty_id = ? AND (status = 'Pending' OR remove_requested = 1) ORDER BY remove_requested DESC, block_id");
                    $st->bind_param('i', $fid); $st->execute();
                    $ids = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'block_id');
                }
                $errs = [];
                foreach ($ids as $bid) if ($e = tb_decide($conn, (int)$bid, $approve, $note)) $errs[] = $e;
            }
            $errs ? flash_set('error', implode(' | ', array_unique($errs))) : flash_set('success', 'Request ' . $word . '. The instructor was notified.');
        } elseif ($action === 'reopen') {                                   // undo a decision: back to Pending, note cleared, instructor told
            $id = (int)($_POST['rid'] ?? 0);
            if (($_POST['kind'] ?? '') === 'design') {
                $tab = 'designations';
                $st = $conn->prepare("SELECT fd.faculty_id, d.name FROM faculty_designations fd JOIN designations d ON d.designation_id = fd.designation_id WHERE fd.fd_id = ? AND fd.status <> 'Pending'");
                $st->bind_param('i', $id); $st->execute();
                if ($r = $st->get_result()->fetch_assoc()) {
                    $st = $conn->prepare("UPDATE faculty_designations SET status = 'Pending', decided_at = NULL, decision_note = NULL WHERE fd_id = ?");
                    $st->bind_param('i', $id); $st->execute();
                    notify($conn, 'faculty', (int)$r['faculty_id'], 'request', 'The chair reopened your designation request "' . $r['name'] . '". It is waiting for a new decision.', 'designations.php');
                    flash_set('success', 'Request reopened. It is back in the waiting list.');
                }
            } else {
                $tab = 'sessions';
                $st = $conn->prepare("SELECT faculty_id, day_of_week, start_time FROM overload_sessions WHERE session_id = ? AND status <> 'Pending'");
                $st->bind_param('i', $id); $st->execute();
                if ($r = $st->get_result()->fetch_assoc()) {
                    $st = $conn->prepare("UPDATE overload_sessions SET status = 'Pending', decided_at = NULL, decision_note = NULL WHERE session_id = ?");
                    $st->bind_param('i', $id); $st->execute();
                    notify($conn, 'faculty', (int)$r['faculty_id'], 'request', 'The chair reopened your overload session (' . $r['day_of_week'] . ' ' . date('g:i A', strtotime($r['start_time'])) . '). It is waiting for a new decision.', 'overload.php');
                    flash_set('success', 'Session reopened. It is back in the waiting list.');
                }
            }
        } elseif ($action === 'design_decide') {
            $tab = 'designations';
            $err = decide_designation($conn, (int)($_POST['fd_id'] ?? 0), $approve, $note);
            $err ? flash_set('error', $err) : flash_set('success', 'Designation request ' . $word . '. The instructor was notified.');
        } elseif ($action === 'session_decide') {
            $tab = 'sessions';
            $err = decide_session($conn, (int)($_POST['session_id'] ?? 0), $approve, $note);
            $err ? flash_set('error', $err) : flash_set('success', 'Overload session ' . $word . '. The instructor was notified.');
        } elseif ($action === 'session_bulk') {                      // every pending session of one instructor, in order
            $tab = 'sessions';
            $fid = (int)($_POST['faculty_id'] ?? 0);
            $st = $conn->prepare("SELECT session_id FROM overload_sessions WHERE faculty_id = ? AND status = 'Pending' ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), start_time");
            $st->bind_param('i', $fid); $st->execute();
            $ok = 0; $errs = [];
            foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $e = decide_session($conn, (int)$row['session_id'], $approve, $note);
                $e ? $errs[] = $e : $ok++;
            }
            if ($errs) flash_set($ok ? 'success' : 'error', ucfirst($word) . " $ok session(s). Not done: " . implode(' | ', array_unique($errs)));
            else       flash_set('success', ucfirst($word) . " $ok session(s). The instructor was notified.");
        } elseif ($action === 'schedule_decide') {
            $tab = 'schedules';
            $err = decide_schedule_change($conn, (int)($_POST['request_id'] ?? 0), $approve, $note);
            $err ? flash_set('error', $err) : flash_set('success', 'Schedule change request ' . $word . '. The instructor was notified.');
        }
    } catch (mysqli_sql_exception $e) {
        flash_set('error', 'Could not save that decision. Please try again.');
    }
    redirect('approvals.php?tab=' . $tab);
}

/* ---------- data ---------- */
$designations = $conn->query("SELECT fd.fd_id, fd.created_at, f.faculty_name, d.name, d.hours, d.service_credit
                              FROM faculty_designations fd JOIN faculty f ON f.faculty_id = fd.faculty_id JOIN designations d ON d.designation_id = fd.designation_id
                              WHERE fd.status = 'Pending' ORDER BY fd.created_at")->fetch_all(MYSQLI_ASSOC);

$sessRows = $conn->query("SELECT os.session_id, os.faculty_id, os.day_of_week, os.start_time, os.end_time, f.faculty_name
                          FROM overload_sessions os JOIN faculty f ON f.faculty_id = os.faculty_id
                          WHERE os.status = 'Pending'
                          ORDER BY f.faculty_name, FIELD(os.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), os.start_time")->fetch_all(MYSQLI_ASSOC);
$byFaculty = [];
foreach ($sessRows as $r) $byFaculty[(int)$r['faculty_id']][] = $r;

$scheduleChanges = $conn->query("SELECT r.request_id, r.old_day, r.old_start, r.old_end, r.new_day, r.new_start, r.new_end, r.faculty_note, r.created_at, f.faculty_name
                                 FROM schedule_change_requests r
                                 JOIN faculty f ON f.faculty_id = r.faculty_id
                                 WHERE r.status = 'Pending'
                                 ORDER BY r.created_at, r.request_id")->fetch_all(MYSQLI_ASSOC);

$history = $conn->query("(SELECT 'Designation' AS kind, fd.fd_id AS rid, f.faculty_name, d.name AS what, fd.status, fd.decided_at, fd.decision_note
                          FROM faculty_designations fd JOIN faculty f ON f.faculty_id = fd.faculty_id JOIN designations d ON d.designation_id = fd.designation_id WHERE fd.status <> 'Pending')
                         UNION ALL
                         (SELECT 'Overload session', os.session_id, f.faculty_name, CONCAT(os.day_of_week, ' ', TIME_FORMAT(os.start_time, '%l:%i %p'), ' - ', TIME_FORMAT(os.end_time, '%l:%i %p')), os.status, os.decided_at, os.decision_note
                          FROM overload_sessions os JOIN faculty f ON f.faculty_id = os.faculty_id WHERE os.status <> 'Pending')
                         UNION ALL
                         (SELECT 'Schedule change', r.request_id, f.faculty_name, CONCAT(r.old_day, ' ', TIME_FORMAT(r.old_start, '%l:%i %p'), ' -> ', r.new_day, ' ', TIME_FORMAT(r.new_start, '%l:%i %p'), ' - ', TIME_FORMAT(r.new_end, '%l:%i %p')), r.status, r.decided_at, r.decision_note
                          FROM schedule_change_requests r JOIN faculty f ON f.faculty_id = r.faculty_id WHERE r.status <> 'Pending')
                         ORDER BY decided_at DESC LIMIT 15")->fetch_all(MYSQLI_ASSOC);

$blockRows = $conn->query("SELECT b.*, f.faculty_name FROM faculty_time_blocks b JOIN faculty f ON f.faculty_id = b.faculty_id
                           WHERE b.status = 'Pending' OR b.remove_requested = 1
                           ORDER BY f.faculty_name, FIELD(b.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), b.start_time")->fetch_all(MYSQLI_ASSOC);
$blocksBy = []; foreach ($blockRows as $r) $blocksBy[(int)$r['faculty_id']][] = $r;
$drops = $conn->query("SELECT r.*, f.faculty_name FROM faculty_workload_requests r JOIN faculty f ON f.faculty_id = r.faculty_id WHERE r.status = 'Pending' ORDER BY r.created_at")->fetch_all(MYSQLI_ASSOC);

require '../includes/header.php';
$flash = flash_get();
?>
<link rel="stylesheet" href="<?= asset('portal.css') ?>">
<script src="<?= asset('ui.js') ?>"></script>

<section class="page-section">
<div class="section-heading">
    <div><span class="eyebrow">CHAIR'S APPROVALS</span><h2>Requests waiting for you</h2></div>
</div>
<?php if ($flash): ?><div class="flash <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

<nav class="ap-tabs">
    <a href="?tab=schedules" class="<?= $tab === 'schedules' ? 'on' : '' ?>">Schedule changes <span class="ap-count"><?= count($scheduleChanges) ?></span></a>
    <a href="?tab=blocks" class="<?= $tab === 'blocks' ? 'on' : '' ?>">Functions &amp; designation time <span class="ap-count"><?= count($blockRows) + count($drops) ?></span></a>
</nav>

<?php if ($tab === 'designations'): ?>
  <?php if (!$designations): ?><div class="empty">No designation requests are waiting.</div>
  <?php else: foreach ($designations as $d):
      $credit = designation_credit($d); ?>
  <div class="ap-card">
    <div class="ap-main">
      <strong><?= h($d['faculty_name']) ?></strong> asked for <strong><?= h($d['name']) ?></strong>
      <small><?= nf($d['hours']) ?> hrs a week · <?= designation_is_chair_or_dean($d['name']) ? 'no service credit (Chair / Dean)' : nf($credit) . ' service credit (extra pay, outside the 40 hrs)' ?> · requested <?= h(time_ago($d['created_at'])) ?></small>
    </div>
    <form method="post" class="ap-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="design_decide"><input type="hidden" name="decision" value=""><input type="hidden" name="fd_id" value="<?= (int)$d['fd_id'] ?>">
      <input type="text" name="note" maxlength="200" placeholder="Note to the instructor (optional)" aria-label="Note">
      <button type="submit" name="decision" value="approve" onclick="this.form.elements['decision'][0].value='approve'" class="primary-btn">Approve</button>
      <button type="submit" name="decision" value="reject" onclick="this.form.elements['decision'][0].value='reject'" class="danger-btn">Reject</button>
    </form>
  </div>
  <?php endforeach; endif; ?>

<?php elseif ($tab === 'sessions'): ?>
  <?php if (!$byFaculty): ?><div class="empty">No overload sessions are waiting.</div>
  <?php else: foreach ($byFaculty as $fid => $list):
      $L = faculty_load_for($conn, $fid); ?>
  <div class="ap-card ap-block">
    <div class="ap-main">
      <strong><?= h($list[0]['faculty_name']) ?></strong>
      <small>Overload <?= nf($L['overload']) ?> hrs -> <?= nf($L['claim']) ?> hr(s) to claim · approved <?= nf($L['sessApproved']) ?> · waiting <?= nf($L['sessPending']) ?> · teaching service credit <?= nf($L['credit']) ?></small>
    </div>
    <table class="ap-table">
      <?php foreach ($list as $s): ?>
      <tr>
        <td><?= h($s['day_of_week']) ?></td><td><?= h($t12($s['start_time'])) ?> – <?= h($t12($s['end_time'])) ?></td><td><?= nf(session_hours($s)) ?> hr</td>
        <td>
          <form method="post" class="ap-form inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="session_decide"><input type="hidden" name="decision" value=""><input type="hidden" name="session_id" value="<?= (int)$s['session_id'] ?>">
            <input type="text" name="note" maxlength="200" placeholder="Note (optional)" aria-label="Note">
            <button type="submit" name="decision" value="approve" onclick="this.form.elements['decision'][0].value='approve'" class="primary-btn">Approve</button>
            <button type="submit" name="decision" value="reject" onclick="this.form.elements['decision'][0].value='reject'" class="danger-btn">Reject</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php if (count($list) > 1): ?>
    <form method="post" class="ap-form ap-bulk">
      <?= csrf_field() ?><input type="hidden" name="action" value="session_bulk"><input type="hidden" name="decision" value=""><input type="hidden" name="faculty_id" value="<?= (int)$fid ?>">
      <span>All <?= count($list) ?> sessions of <?= h($list[0]['faculty_name']) ?>:</span>
      <button type="submit" name="decision" value="approve" onclick="this.form.elements['decision'][0].value='approve'" class="outline-btn">Approve all</button>
      <button type="submit" name="decision" value="reject" onclick="this.form.elements['decision'][0].value='reject'" class="outline-btn">Reject all</button>
    </form>
    <?php endif; ?>
  </div>
  <?php endforeach; endif; ?>

<?php elseif ($tab === 'blocks'): ?>
  <?php
  $buttons = '<input type="text" name="note" maxlength="200" placeholder="Note (optional)" aria-label="Note">
              <button type="submit" name="decision" value="approve" class="primary-btn">Approve</button>
              <button type="submit" name="decision" value="reject" class="danger-btn">Reject</button>';
  if (!$blocksBy && !$drops): ?><div class="empty">No plotted time or removals are waiting.</div><?php endif;
  foreach ($blocksBy as $fid => $list): ?>
  <div class="ap-card ap-block">
    <div class="ap-main"><strong><?= h($list[0]['faculty_name']) ?></strong></div>
    <table class="ap-table">
      <?php foreach ($list as $b): ?>
      <tr><td><?= $b['remove_requested'] ? 'Remove' : ($b['replaces_id'] ? 'New time' : 'Add') ?></td><td><?= h($b['item_name']) ?></td>
          <td><?= h($b['day_of_week']) ?> <?= h(rangeLabel($b['start_time'], $b['end_time'])) ?></td><td><?= nf(session_hours($b)) ?> hr</td>
          <td><form method="post" class="ap-form inline"><?= csrf_field() ?><input type="hidden" name="action" value="block_decide"><input type="hidden" name="block_id" value="<?= (int)$b['block_id'] ?>"><?= $buttons ?></form></td></tr>
      <?php endforeach; ?>
    </table>
    <?php if (count($list) > 1): ?>
    <form method="post" class="ap-form ap-bulk"><?= csrf_field() ?><input type="hidden" name="action" value="block_bulk"><input type="hidden" name="faculty_id" value="<?= (int)$fid ?>">
      <span>All <?= count($list) ?> for <?= h($list[0]['faculty_name']) ?>:</span>
      <button type="submit" name="decision" value="approve" class="outline-btn">Approve all</button>
      <button type="submit" name="decision" value="reject" class="outline-btn">Reject all</button></form>
    <?php endif; ?>
  </div>
  <?php endforeach;
  foreach ($drops as $d): ?>
  <div class="ap-card">
    <div class="ap-main"><strong><?= h($d['faculty_name']) ?></strong> asked to <?= h($d['action_type']) ?> <strong><?= h($d['item_name']) ?></strong> (<?= nf($d['hours']) ?> hrs)</div>
    <form method="post" class="ap-form"><?= csrf_field() ?><input type="hidden" name="action" value="drop_decide"><input type="hidden" name="request_id" value="<?= (int)$d['request_id'] ?>"><?= $buttons ?></form>
  </div>
  <?php endforeach; ?>

<?php else: ?>
  <?php if (!$scheduleChanges): ?><div class="empty">No schedule change requests are waiting.</div>
  <?php else: ?>
  <div class="table-card"><table>
    <thead><tr><th>INSTRUCTOR</th><th>CURRENT SLOT</th><th>REQUESTED SLOT</th><th>NOTE</th><th>REQUESTED</th><th>DECISION</th></tr></thead>
    <tbody>
    <?php foreach ($scheduleChanges as $r): ?>
    <tr>
      <td><strong><?= h($r['faculty_name']) ?></strong></td>
      <td><strong><?= h($r['old_day']) ?></strong><br><?= h($t12($r['old_start'])) ?> – <?= h($t12($r['old_end'])) ?></td>
      <td><strong><?= h($r['new_day']) ?></strong><br><?= h($t12($r['new_start'])) ?> – <?= h($t12($r['new_end'])) ?></td>
      <td><?= h($r['faculty_note'] ?? '') ?></td>
      <td><?= h(time_ago($r['created_at'])) ?></td>
      <td>
        <form method="post" class="ap-form inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="schedule_decide"><input type="hidden" name="decision" value=""><input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
          <input type="text" name="note" maxlength="200" placeholder="Note (optional)" aria-label="Note">
          <button type="submit" name="decision" value="approve" onclick="this.form.elements['decision'][0].value='approve'" class="primary-btn">Approve</button>
          <button type="submit" name="decision" value="reject" onclick="this.form.elements['decision'][0].value='reject'" class="danger-btn">Reject</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
<?php endif; ?>

<h3 class="ap-h">Recent decisions</h3>
<?php if (!$history): ?><div class="empty">Nothing decided yet.</div>
<?php else: ?>
<div class="table-card"><table>
  <thead><tr><th>INSTRUCTOR</th><th>REQUEST</th><th>DECISION</th><th>WHEN</th><th>NOTE</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($history as $x): ?>
  <tr><td><?= h($x['faculty_name']) ?></td><td><?= h($x['kind']) ?>: <?= h($x['what']) ?></td>
      <td><span class="ds-badge <?= h(strtolower($x['status'])) ?>"><?= h($x['status']) ?></span></td>
      <td><?= $x['decided_at'] ? h(time_ago($x['decided_at'])) : '' ?></td><td><?= h($x['decision_note'] ?? '') ?></td>
      <td><?php if ($x['kind'] !== 'Schedule change'): ?>
          <form method="post" data-confirm="Put this request back in the waiting list? The instructor is told it was reopened." data-confirm-ok="Reopen">
            <?= csrf_field() ?><input type="hidden" name="action" value="reopen"><input type="hidden" name="kind" value="<?= $x['kind'] === 'Designation' ? 'design' : 'session' ?>"><input type="hidden" name="rid" value="<?= (int)$x['rid'] ?>">
            <button type="submit" class="outline-btn">Reopen</button></form>
          <?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
</section>

<?php require '../includes/footer.php'; ?>