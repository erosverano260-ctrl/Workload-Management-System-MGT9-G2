<?php
require_once __DIR__ . '/../includes/auth.php';
requireRole('faculty');
header('Location: schedule.php');
exit;
