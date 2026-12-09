<?php
include 'db_connect.php';
$stmt = $conn->prepare('SELECT similarity_score, readiness_score FROM intellectual_properties WHERE tracking_id = ?');
$tid = 'ITSO-2026-1105';
$stmt->bind_param('s', $tid);
$stmt->execute();
$r = $stmt->get_result()->fetch_assoc();
echo "ITSO-2026-1105 Database Values:<br>";
echo "similarity_score: " . $r['similarity_score'] . " (" . round($r['similarity_score'] * 100, 2) . "%)<br>";
echo "readiness_score: " . $r['readiness_score'] . " (" . round($r['readiness_score'] * 100, 2) . "%)<br>";
?>
