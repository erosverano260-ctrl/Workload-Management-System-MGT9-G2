<?php
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/auth.php';
requireRoleApi('admin');
header('Content-Type: application/json');
$conn = (new database())->connect();
$year = (int)($_GET['year_level'] ?? 0);
$active = $conn->query("SELECT semester_id FROM semesters WHERE status='Active' ORDER BY semester_id DESC LIMIT 1")->fetch_assoc();
if ($active) {
    $sid=(int)$active['semester_id'];
    $stmt = $conn->prepare("SELECT c.course_id,c.course_code,c.course_name FROM semester_courses sc JOIN courses c ON c.course_id=sc.course_id WHERE sc.semester_id=? AND c.year_level=? AND c.status='Open' ORDER BY c.course_code");
    $stmt->bind_param('ii',$sid,$year);
} else {
    $stmt = $conn->prepare("SELECT course_id, course_code, course_name FROM courses WHERE year_level = ? AND status = 'Open' ORDER BY course_code");
    $stmt->bind_param('i', $year);
}
$stmt->execute();
echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
