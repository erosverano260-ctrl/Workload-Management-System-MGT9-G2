<?php
/**
 * Plotted time for Other Functions and Designations.
 * Faculty place blocks on their weekly grid; a block only reaches the Instructor's Class Program once the chair approves it.
 * Function hours = total of the approved blocks. Designation hours stay as set in the designation list; blocks only place them.
 */
require_once __DIR__ . '/approvals.php';
require_once __DIR__ . '/workload_requests.php';
require_once __DIR__ . '/notify.php';

const TB_FUNCTIONS = ['research' => 'Research', 'extension' => 'Extension', 'imp' => 'IMP', 'consultation' => 'Consultation'];
const TB_COLORS = ['function' => '#8fd3c8', 'designation' => '#c9b6f2'];

function tb_block_color(string $type, ?string $color = null): ?string {
    if (!isset(TB_COLORS[$type])) return null;
    if ($color === null || trim($color) === '') return TB_COLORS[$type];
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : null;
}

function ensure_time_block_schema(mysqli $c): void {
    static $done = false; if ($done) return; $done = true;
    $c->query("CREATE TABLE IF NOT EXISTS faculty_time_blocks (
        block_id INT AUTO_INCREMENT PRIMARY KEY, faculty_id INT NOT NULL, semester_id INT NOT NULL DEFAULT 0,
        item_type ENUM('function','designation') NOT NULL, item_key VARCHAR(40) NOT NULL, item_name VARCHAR(120) NOT NULL,
        block_color CHAR(7) NOT NULL DEFAULT '#8fd3c8',
        day_of_week VARCHAR(10) NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL,
        status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
        replaces_id INT NULL, remove_requested TINYINT(1) NOT NULL DEFAULT 0,
        decision_note VARCHAR(200) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL,
        INDEX idx_tb_faculty (faculty_id, semester_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $colorColumn = $c->query("SHOW COLUMNS FROM faculty_time_blocks LIKE 'block_color'");
    if ($colorColumn && $colorColumn->num_rows === 0) {
        $c->query("ALTER TABLE faculty_time_blocks ADD COLUMN block_color CHAR(7) NULL AFTER item_name");
        $c->query("UPDATE faculty_time_blocks SET block_color = CASE WHEN item_type = 'designation' THEN '#c9b6f2' ELSE '#8fd3c8' END");
        $c->query("ALTER TABLE faculty_time_blocks MODIFY block_color CHAR(7) NOT NULL DEFAULT '#8fd3c8'");
    }
}

function tb_semester(mysqli $c): int {
    $r = $c->query("SELECT semester_id FROM semesters WHERE status='Active' ORDER BY semester_id DESC LIMIT 1")->fetch_assoc();
    return (int)($r['semester_id'] ?? 0);
}

/** All of one instructor's blocks this semester, skipping items that have since been dropped. */
function tb_load(mysqli $c, int $fid): array {
    ensure_time_block_schema($c); ensure_workload_request_schema($c);
    $sem = tb_semester($c);
    $st = $c->prepare("SELECT b.* FROM faculty_time_blocks b WHERE b.faculty_id = ? AND b.semester_id = ?
        AND (b.status <> 'Approved'
          OR (b.item_type = 'function' AND EXISTS (SELECT 1 FROM faculty_workload_items i WHERE i.faculty_id = b.faculty_id AND i.item_type = 'function' AND i.item_key = b.item_key AND i.active = 1))
          OR (b.item_type = 'designation' AND (
              (LEFT(b.item_key, 7) = 'custom_' AND b.status = 'Approved')
              OR EXISTS (SELECT 1 FROM faculty_designations d WHERE d.faculty_id = b.faculty_id AND d.designation_id = b.item_key AND d.status = 'Approved')
          )))
        ORDER BY FIELD(b.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), b.start_time");
    $st->bind_param('ii', $fid, $sem); $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Approved plotted blocks for an instructor in the active semester. */
function tb_approved_blocks(mysqli $c, int $fid): array {
    ensure_time_block_schema($c);
    $sem = tb_semester($c);
    $st = $c->prepare("SELECT * FROM faculty_time_blocks
                       WHERE faculty_id = ? AND semester_id = ? AND status = 'Approved'
                       ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), start_time");
    $st->bind_param('ii', $fid, $sem);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Approved blocks shaped like timetable entries (for the printed and Excel class program). */
function tb_program_entries(mysqli $c, int $fid): array {
    $out = [];
    foreach (tb_approved_blocks($c, $fid) as $b) {
        $out[] = $b + ['is_block' => true, 'cell_color' => tb_block_color($b['item_type'], $b['block_color'] ?? null) ?? TB_COLORS[$b['item_type']]];
    }
    return $out;
}

function tb_overlaps(array $a, string $day, int $s, int $e): bool {
    return $a['day_of_week'] === $day && $s < timeToMin($a['end_time']) && $e > timeToMin($a['start_time']);
}

/** Why this slot cannot be used, or null. $ignore = block ids that don't count (itself, the block it replaces). */
function tb_slot_error(mysqli $c, int $fid, string $day, int $s, int $e, array $ignore = [], bool $approvedOnly = false): ?string {
    if (!in_array($day, FAC_DAYS, true)) return 'Choose a day from Monday to Friday.';
    if ($s % 30 || $e % 30 || $e <= $s) return 'Choose an end time later than the start time, in 30-minute steps.';
    if (!(($s >= 420 && $e <= 720) || ($s >= 780 && $e <= 1140))) return 'Keep the block within 7:00-12:00 or 1:00-7:00.';
    foreach (load_program_entries($c, 'faculty', $fid) as $x) if (tb_overlaps($x, $day, $s, $e)) return "That time overlaps a class on $day.";
    foreach (tb_load($c, $fid) as $x) {
        if (in_array((int)$x['block_id'], $ignore, true) || $x['status'] === 'Rejected' || ($approvedOnly && $x['status'] !== 'Approved')) continue;
        if (tb_overlaps($x, $day, $s, $e)) return "That time overlaps your {$x['item_name']} block on $day.";
    }
    return null;
}

/** The designation row or function name behind a type + key, or null. */
function tb_item(mysqli $c, string $type, string $key, ?string $customName = null): ?array {
    if ($type === 'function') return isset(TB_FUNCTIONS[$key]) ? ['name' => TB_FUNCTIONS[$key], 'hours' => 0.0] : null;
    if ($type !== 'designation') return null;
    if (strpos($key, 'custom_') === 0) {
        return $customName !== null && trim($customName) !== ''
            ? ['name' => trim($customName), 'hours' => 0.0]
            : null;
    }
    $id = (int)$key;
    $st = $c->prepare('SELECT name, hours FROM designations WHERE designation_id = ?'); $st->bind_param('i', $id); $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

/** Hours of one item across the given statuses, leaving out some blocks. */
function tb_hours(array $blocks, string $type, string $key, array $statuses, array $ignore = []): float {
    $h = 0.0;
    foreach ($blocks as $b) if ($b['item_type'] === $type && $b['item_key'] === $key && in_array($b['status'], $statuses, true) && !in_array((int)$b['block_id'], $ignore, true)) $h += session_hours($b);
    return $h;
}

/** A designation can't be plotted for more hours than it carries. */
function tb_limit_error(mysqli $c, int $fid, string $type, string $key, float $add, array $ignore): ?string {
    if ($type !== 'designation') return null;
    if (strpos($key, 'custom_') === 0) return null;
    $item = tb_item($c, $type, $key);
    if (!$item) return 'That designation no longer exists.';
    // a moved copy replaces its original, so originals being replaced are not counted twice
    $blocks = tb_load($c, $fid);
    foreach ($blocks as $b) if ($b['replaces_id'] && $b['status'] === 'Pending') $ignore[] = (int)$b['replaces_id'];
    $used = tb_hours($blocks, $type, $key, ['Pending', 'Approved'], $ignore);
    if ((float)$item['hours'] > 0 && $used + $add > (float)$item['hours'] + 0.001) return $item['name'] . ' carries ' . nf($item['hours']) . ' hours a week; ' . nf($used) . ' are already plotted.';
    return null;
}

function tb_own(mysqli $c, int $fid, int $id): ?array {
    foreach (tb_load($c, $fid) as $b) if ((int)$b['block_id'] === $id) return $b;
    return null;
}

function tb_notify_chair(mysqli $c, int $fid): void {
    static $sent = false; if ($sent) return; $sent = true;
    $st = $c->prepare("SELECT COUNT(*) AS n FROM faculty_time_blocks WHERE faculty_id = ? AND (status = 'Pending' OR remove_requested = 1)");
    $st->bind_param('i', $fid); $st->execute();
    if ((int)$st->get_result()->fetch_assoc()['n'] > 1) return;       // the chair has already been told about this batch
    notify_admins($c, 'request', currentUserNameSafe($c, $fid) . ' plotted time for other functions / designations.', 'approvals.php?tab=blocks');
}

function tb_insert(mysqli $c, int $fid, string $type, string $key, string $name, string $day, int $s, int $e, ?int $replaces = null, ?string $color = null): void {
    $sem = tb_semester($c); $st = sprintf('%02d:%02d:00', intdiv($s, 60), $s % 60); $en = sprintf('%02d:%02d:00', intdiv($e, 60), $e % 60);
    $color = tb_block_color($type, $color) ?? TB_COLORS[$type];
    $q = $c->prepare('INSERT INTO faculty_time_blocks (faculty_id, semester_id, item_type, item_key, item_name, block_color, day_of_week, start_time, end_time, replaces_id) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $q->bind_param('iisssssssi', $fid, $sem, $type, $key, $name, $color, $day, $st, $en, $replaces); $q->execute();
}

function tb_create(mysqli $c, int $fid, string $type, string $key, array $days, int $s, int $e, ?string $customName = null, ?string $color = null): ?string {
    ensure_time_block_schema($c);
    $item = tb_item($c, $type, $key, $customName);
    if (!$item) return 'Choose what to plot.';
    $color = tb_block_color($type, $color);
    if ($color === null) return 'Choose a valid block color.';
    $days = array_values(array_unique(array_filter($days, 'is_string')));
    if (!$days) return 'Choose at least one day.';
    foreach ($days as $d) if ($err = tb_slot_error($c, $fid, $d, $s, $e)) return $err;
    if ($err = tb_limit_error($c, $fid, $type, $key, count($days) * ($e - $s) / 60, [])) return $err;
    foreach ($days as $d) tb_insert($c, $fid, $type, $key, $item['name'], $d, $s, $e, null, $color);
    tb_notify_chair($c, $fid);
    return null;
}

/** Move or resize. An approved block stays on the program; the new time waits as a separate pending copy. */
function tb_move(mysqli $c, int $fid, int $id, string $day, int $s, int $e): ?string {
    $b = tb_own($c, $fid, $id);
    if (!$b || $b['status'] === 'Rejected') return 'That block no longer exists. Reload the page.';
    if ($b['remove_requested']) return 'Removal of this block is waiting for the chair.';
    foreach (tb_load($c, $fid) as $x) if ((int)$x['replaces_id'] === $id && $x['status'] === 'Pending') return 'A new time for this block is already waiting. Move that one instead.';
    $ignore = [$id]; if ($b['replaces_id']) $ignore[] = (int)$b['replaces_id'];
    if ($err = tb_slot_error($c, $fid, $day, $s, $e, $ignore)) return $err;
    if ($err = tb_limit_error($c, $fid, $b['item_type'], $b['item_key'], ($e - $s) / 60, $ignore)) return $err;
    if ($b['status'] === 'Approved') {
        tb_insert($c, $fid, $b['item_type'], $b['item_key'], $b['item_name'], $day, $s, $e, $id, $b['block_color'] ?? null);
    } else {
        $st = sprintf('%02d:%02d:00', intdiv($s, 60), $s % 60); $en = sprintf('%02d:%02d:00', intdiv($e, 60), $e % 60);
        $q = $c->prepare('UPDATE faculty_time_blocks SET day_of_week = ?, start_time = ?, end_time = ? WHERE block_id = ? AND faculty_id = ?');
        $q->bind_param('sssii', $day, $st, $en, $id, $fid); $q->execute();
    }
    tb_notify_chair($c, $fid);
    return null;
}

/** Pending / rejected blocks are removed at once. Removing an approved block needs the chair. */
function tb_delete(mysqli $c, int $fid, int $id): ?string {
    $b = tb_own($c, $fid, $id);
    if (!$b) return 'That block no longer exists. Reload the page.';
    if ($b['status'] === 'Approved') {
        foreach (tb_load($c, $fid) as $x) if ((int)$x['replaces_id'] === $id && $x['status'] === 'Pending') return 'Remove the waiting new time first.';
        $q = $c->prepare('UPDATE faculty_time_blocks SET remove_requested = 1 WHERE block_id = ?');
        $q->bind_param('i', $id); $q->execute();
        tb_notify_chair($c, $fid);
    } else {
        $q = $c->prepare('DELETE FROM faculty_time_blocks WHERE block_id = ? AND faculty_id = ?');
        $q->bind_param('ii', $id, $fid); $q->execute();
    }
    return null;
}

/** Make a function's hours equal to its approved blocks. */
function tb_sync_function(mysqli $c, int $fid, string $key): void {
    $sem = tb_semester($c);
    $q = $c->prepare("SELECT start_time, end_time FROM faculty_time_blocks WHERE faculty_id=? AND semester_id=? AND item_type='function' AND item_key=? AND status='Approved'");
    $q->bind_param('iis', $fid, $sem, $key); $q->execute();
    $h = 0.0; foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $h += session_hours($r);
    $on = $h > 0 ? 1 : 0; $name = TB_FUNCTIONS[$key];
    $q = $c->prepare("SELECT item_id FROM faculty_workload_items WHERE faculty_id=? AND item_type='function' AND item_key=? LIMIT 1");
    $q->bind_param('is', $fid, $key); $q->execute();
    if ($row = $q->get_result()->fetch_assoc()) {
        $q = $c->prepare('UPDATE faculty_workload_items SET hours=?, active=? WHERE item_id=?');
        $q->bind_param('dii', $h, $on, $row['item_id']); $q->execute();
    } else {
        $q = $c->prepare("INSERT INTO faculty_workload_items (faculty_id,item_type,item_key,item_name,hours,active) VALUES (?,'function',?,?,?,?)");
        $q->bind_param('issdi', $fid, $key, $name, $h, $on); $q->execute();
    }
}

/** The chair's decision on one block: a new/moved block, or a removal request. */
function tb_decide(mysqli $c, int $id, bool $approve, string $note): ?string {
    ensure_time_block_schema($c); ensure_workload_request_schema($c); ensure_approval_schema($c);
    $q = $c->prepare('SELECT * FROM faculty_time_blocks WHERE block_id = ?'); $q->bind_param('i', $id); $q->execute();
    $b = $q->get_result()->fetch_assoc();
    if (!$b || ($b['status'] !== 'Pending' && !$b['remove_requested'])) return 'That block was already decided or no longer exists.';
    $fid = (int)$b['faculty_id']; $type = $b['item_type']; $key = $b['item_key'];
    $when = $b['day_of_week'] . ' ' . rangeLabel($b['start_time'], $b['end_time']);
    $note = mb_substr($note, 0, 200);

    if ($b['remove_requested']) {
        $q = $c->prepare($approve ? 'DELETE FROM faculty_time_blocks WHERE block_id = ?' : 'UPDATE faculty_time_blocks SET remove_requested = 0 WHERE block_id = ?');
        $q->bind_param('i', $id); $q->execute();
        if ($approve && $type === 'function') tb_sync_function($c, $fid, $key);
        $what = 'removal of ' . $b['item_name'] . ' (' . $when . ')';
    } else {
        if ($approve) {
            $old = (int)$b['replaces_id'];
            if ($err = tb_slot_error($c, $fid, $b['day_of_week'], timeToMin($b['start_time']), timeToMin($b['end_time']), [$id, $old], true)) return $err;
            $hrs = session_hours($b);
            $L = faculty_load_for($c, $fid);
            $mine = tb_load($c, $fid);
            $replacedHours = 0.0;
            if ($old) foreach ($mine as $existingBlock) {
                if ((int)$existingBlock['block_id'] === $old && $existingBlock['status'] === 'Approved') {
                    $replacedHours = session_hours($existingBlock);
                    break;
                }
            }
            if ($type === 'function') {
                $newFunctionHours = max(0.0, $L['other'] - $replacedHours) + $hrs;
                if ($L['regular'] + $L['desHrs'] + $newFunctionHours > FACULTY_WEEK_HOURS) return 'Approving this function would put the instructor over the ' . FACULTY_WEEK_HOURS . '-hour week.';
            } elseif (strpos($key, 'custom_') !== 0) {
                $cap = (float)(tb_item($c, $type, $key)['hours'] ?? 0);
                if ($cap > 0 && tb_hours($mine, $type, $key, ['Approved'], [$old]) + $hrs > $cap + 0.001) return 'This is more than the hours the designation carries.';
                $newDesignationHours = max(0.0, $L['desHrs'] - $replacedHours) + $hrs;
                if ($L['regular'] + $L['other'] + $newDesignationHours > FACULTY_WEEK_HOURS) return 'Approving this designation would put the instructor over the ' . FACULTY_WEEK_HOURS . '-hour week.';
                $did = (int)$key;
                $q = $c->prepare('SELECT fd_id, status FROM faculty_designations WHERE faculty_id=? AND designation_id=? LIMIT 1');
                $q->bind_param('ii', $fid, $did); $q->execute(); $fd = $q->get_result()->fetch_assoc();
                if (!$fd || $fd['status'] !== 'Approved') {                 // approving the first block also grants the designation
                    $q = $c->prepare("INSERT INTO faculty_designations (faculty_id, designation_id, status, decided_at) VALUES (?,?,'Approved',NOW())
                                      ON DUPLICATE KEY UPDATE status='Approved', decided_at=NOW()");
                    $q->bind_param('ii', $fid, $did); $q->execute();
                }
            } else {
                $newDesignationHours = max(0.0, $L['desHrs'] - $replacedHours) + $hrs;
                if ($L['regular'] + $L['other'] + $newDesignationHours > FACULTY_WEEK_HOURS) return 'Approving this designation would put the instructor over the ' . FACULTY_WEEK_HOURS . '-hour week.';
            }
            if ($old) { $q = $c->prepare('DELETE FROM faculty_time_blocks WHERE block_id = ? AND faculty_id = ?'); $q->bind_param('ii', $old, $fid); $q->execute(); }
        }
        $status = $approve ? 'Approved' : 'Rejected';
        $q = $c->prepare('UPDATE faculty_time_blocks SET status=?, decision_note=?, decided_at=NOW(), replaces_id=NULL WHERE block_id=?');
        $q->bind_param('ssi', $status, $note, $id); $q->execute();
        if ($approve && $type === 'function') tb_sync_function($c, $fid, $key);
        $what = $b['item_name'] . ' (' . $when . ')';
    }
    notify($c, 'faculty', $fid, $approve ? 'approved' : 'rejected', 'The chair ' . ($approve ? 'approved' : 'rejected') . " your $what." . ($note !== '' ? " Note: $note" : ''), 'schedule.php');
    return null;
}
