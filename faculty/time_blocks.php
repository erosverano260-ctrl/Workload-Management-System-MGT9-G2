<?php
/** JSON endpoint: the signed-in instructor adds, moves or removes their own plotted blocks. */
require '../includes/db.php';
require '../includes/auth.php';
require '../includes/ui.php';
require '../includes/schedule_helpers.php';
require '../includes/time_blocks.php';
requireRoleApi('faculty');
header('Content-Type: application/json');

$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$out = function (?string $err, int $code = 422) { if ($err !== null) http_response_code($code); echo json_encode(['ok' => $err === null, 'message' => $err]); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($in['csrf_token'] ?? ''))) $out('Your session expired. Reload the page.', 403);
if (!empty($_SESSION['must_change'])) $out('Change your temporary password first.', 403);

try {
    $c = (new database())->connect();
    $fid = currentUserId(); $action = (string)($in['action'] ?? '');
    $id = (int)($in['block_id'] ?? 0); $s = (int)($in['start'] ?? 0); $e = (int)($in['end'] ?? 0);
    if ($action === 'create') {
        $type = (string)($in['type'] ?? '');
        $key = (string)($in['key'] ?? '');
        $customName = null;
        if ($type === 'designation' && $key === 'custom') {
            $customName = trim((string)($in['custom_name'] ?? ''));
            if ($customName === '' || mb_strlen($customName) > 100) $out('Enter a designation name up to 100 characters.');
            $key = 'custom_' . substr(hash('sha256', mb_strtolower($customName, 'UTF-8')), 0, 32);
        }
        $err = tb_create($c, $fid, $type, $key, (array)($in['days'] ?? []), $s, $e, $customName, (string)($in['color'] ?? ''));
    }
    elseif ($action === 'move')   $err = tb_move($c, $fid, $id, (string)($in['day'] ?? ''), $s, $e);
    elseif ($action === 'delete') $err = tb_delete($c, $fid, $id);
    else                          $err = 'Unknown action.';
    $out($err);
} catch (Throwable $ex) {
    error_log('time_blocks: ' . $ex->getMessage());
    $out('Could not save. Please try again.', 500);
}
