<?php
// Get Chairperson/Director Highlights for an IP
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

include 'db_connect.php';

// Check authorization
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid IP ID']);
    exit;
}

// Fetch highlights
$stmt = $conn->prepare("
    SELECT chairperson_highlights, highlights_updated_at, full_text
    FROM intellectual_properties
    WHERE ip_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$stmt->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Record not found']);
    exit;
}

// Parse highlights
$highlights = [];
if (!empty($row['chairperson_highlights'])) {
    $decoded = json_decode($row['chairperson_highlights'], true);
    if (is_array($decoded)) {
        $highlights = $decoded;
    }
}

echo json_encode([
    'success' => true,
    'highlights' => $highlights,
    'updated_at' => $row['highlights_updated_at'],
    'full_text' => $row['full_text']
]);

$conn->close();
