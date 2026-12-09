<?php
// PRODUCTION: Disable error display for JSON API endpoint
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log.txt');

// fetch_ip_details.php
// Returns matched_sentences, most_similar_title, tracking_id, and readiness_factors for a given ip_id.
header('Content-Type: application/json');
include 'db_connect.php';

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    echo json_encode(['error' => 'Invalid ip_id']);
    exit;
}

$stmt = $conn->prepare("
    SELECT tracking_id, matched_sentences, most_similar_title, readiness_factors
    FROM intellectual_properties
    WHERE ip_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();
$row    = $result->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['error' => 'Record not found']);
    exit;
}

// matched_sentences is stored as JSON string in DB
$matched = [];
if (!empty($row['matched_sentences'])) {
    $decoded = json_decode($row['matched_sentences'], true);
    if (is_array($decoded)) {
        $matched = $decoded;
    }
}

// readiness_factors is stored as JSON string in DB (null for older records)
$factors = null;
if (!empty($row['readiness_factors'])) {
    $decoded = json_decode($row['readiness_factors'], true);
    if (is_array($decoded)) {
        $factors = $decoded;
    }
}

echo json_encode([
    'tracking_id'        => $row['tracking_id'],
    'most_similar_title' => $row['most_similar_title'],
    'matched_sentences'  => $matched,
    'readiness_factors'  => $factors,
]);