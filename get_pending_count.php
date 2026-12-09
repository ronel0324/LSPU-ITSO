<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['username']) || !in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    http_response_code(403);
    echo 0;
    exit();
}

$currentCampusId = $_SESSION['campus_id'] ?? null;

$sql = "SELECT COUNT(*) AS total FROM users WHERE status = 'Pending' AND role != 'Admin'";
if ($_SESSION['role'] === 'Chairperson' && !empty($currentCampusId)) {
    $sql .= " AND campus_id = " . (int)$currentCampusId;
}

$result = $conn->query($sql);
$row = $result->fetch_assoc();
echo $row['total'];
?>