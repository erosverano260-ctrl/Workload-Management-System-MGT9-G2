<?php
/* ADMIN layout. Faculty pages use includes/faculty_header.php instead. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';
requireRole('admin');
$adminName = currentUserName() ?: 'Admin';
if (!isset($conn) || !($conn instanceof mysqli)) { try { require_once __DIR__ . '/db.php'; $conn = (new database())->connect(); } catch (Throwable $e) { $conn = null; } }
$navPending = $conn ? pending_approval_count($conn) : 0;                 // requests waiting for the chair
$navUnread  = $conn ? unread_count($conn, 'admin', currentUserId()) : 0;  // unread notifications
$navPhoto = '';
if ($conn) {
    try {
        require_once __DIR__ . '/admin_photo.php';
        ensure_admin_photo_column($conn);
        $stP = $conn->prepare("SELECT photo FROM admins WHERE admin_id = ?");
        $aid = currentUserId(); $stP->bind_param('i', $aid); $stP->execute();
        $navPhoto = admin_photo_url($stP->get_result()->fetch_assoc()['photo'] ?? '');
    } catch (Throwable $e) { $navPhoto = ''; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(($title ?? 'Admin') . ' · EE Admin') ?></title>
<link rel="stylesheet" href="<?= asset('style.css') ?>">
<link rel="icon" type="image/png" href="<?= asset('ee-logo.png') ?>">
<link rel="stylesheet" href="<?= asset('layout.css') ?>">
<script>try{if(localStorage.getItem('navCollapsed')==='1')document.documentElement.classList.add('nav-collapsed')}catch(e){}</script>
</head>
<body>
<div class="app-shell">

<aside class="sidebar">
    <div class="brand"><img src="../assets/ee-logo.png" alt=""><span>EE Workload Management <small style="display:block;font-weight:600;color:var(--amber);font-size:11px">CHAIRMAN</small></span><button type="button" class="nav-toggle" id="navToggle" aria-label="Collapse menu" aria-expanded="true" title="Collapse menu">‹</button></div>
    <nav>
        <a href="index.php" class="<?= $page==='dashboard'?'active':'' ?>"><b>▦</b> Dashboard</a>
        <a href="semesters.php" class="<?= $page==='semesters'?'active':'' ?>"><b>▤</b> Semester Management</a>
        <a href="classrooms.php" class="<?= $page==='rooms'?'active':'' ?>"><b>⌂</b> Classrooms</a>
        <a href="instructors.php" class="<?= $page==='instructors'?'active':'' ?>"><b>♙</b> Instructors</a>
        <a href="approvals.php" class="<?= $page==='approvals'?'active':'' ?>"><b>✔</b> Approvals <span class="nav-badge" <?= $navPending ? '' : 'hidden' ?>><?= $navPending ?></span></a>
        <a href="schedule.php" class="<?= $page==='schedule'?'active':'' ?>"><b>◷</b> Print/Create Schedules</a>
        <a href="print.php" class="<?= $page==='print'?'active':'' ?>"><b>⎙</b> Print Forms</a>
        <a href="notifications.php" class="<?= $page==='notifications'?'active':'' ?>"><b>🔔</b> Notifications <span class="nav-badge" data-notif-badge <?= $navUnread ? '' : 'hidden' ?>><?= $navUnread ?></span></a>
        <a href="account.php" class="<?= $page==='account'?'active':'' ?>"><b>⚙</b> My Account</a>
        
    </nav>
    <div class="sidebar-foot">
        <div class="avatar small<?= $navPhoto ? ' has-photo' : '' ?>"><?php if ($navPhoto): ?><img src="<?= h($navPhoto) ?>" alt=""><?php else: ?><?= h(strtoupper(mb_substr($adminName, 0, 1))) ?><?php endif; ?></div>
        <div><strong><?= h($adminName) ?></strong><small>Administrator</small></div>
        <a href="../logout.php" class="logout-link" title="Log out" aria-label="Log out">
            <svg class="logout-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line>
            </svg>
        </a>
    </div>
</aside>

<main class="main-area">
