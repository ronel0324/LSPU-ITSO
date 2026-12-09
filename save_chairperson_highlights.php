<?php
// Save Chairperson/Director Highlights
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

include 'db_connect.php';

// Check authorization
if (!isset($_SESSION['username']) || !in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

// Get input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['ip_id']) || !isset($data['highlights'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid request data']);
    exit;
}

$ip_id = (int)$data['ip_id'];
$highlights = $data['highlights'];

// Validate highlights is an array
if (!is_array($highlights)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Highlights must be an array']);
    exit;
}

// Validate each highlight has required fields
foreach ($highlights as $highlight) {
    if (!isset($highlight['sentence']) || !isset($highlight['reason'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Each highlight must have sentence and reason']);
        exit;
    }
}

// Convert to JSON
$highlights_json = json_encode($highlights);
$updated_at = date('Y-m-d H:i:s');

// Update database
$stmt = $conn->prepare("
    UPDATE intellectual_properties 
    SET chairperson_highlights = ?, 
        highlights_updated_at = ?
    WHERE ip_id = ?
");

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database prepare failed: ' . $conn->error]);
    exit;
}

$stmt->bind_param("ssi", $highlights_json, $updated_at, $ip_id);

if ($stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Highlights saved successfully',
        'count' => count($highlights),
        'updated_at' => $updated_at
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to save highlights: ' . $stmt->error]);
}

$stmt->close();
$conn->close();
