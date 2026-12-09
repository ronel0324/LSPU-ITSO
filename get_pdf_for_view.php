<?php
/**
 * Returns the appropriate PDF file to view
 * - If highlighted PDF exists, return that
 * - Otherwise return original PDF
 */
session_start();
header('Content-Type: application/json');

include 'db_connect.php';

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    echo json_encode(['success' => false, 'error' => 'Invalid IP ID']);
    exit;
}

$stmt = $conn->prepare("SELECT project_file, highlighted_pdf FROM intellectual_properties WHERE ip_id = ?");
$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'error' => 'Record not found']);
    exit;
}

// Check if highlighted PDF exists
$has_highlighted = !empty($row['highlighted_pdf']) && file_exists("uploads/" . $row['highlighted_pdf']);

if ($has_highlighted) {
    $pdf_file = $row['highlighted_pdf'];
    $pdf_type = 'highlighted';
    $pdf_label = 'Highlighted PDF (with ML markers)';
} else {
    $pdf_file = $row['project_file'];
    $pdf_type = 'original';
    $pdf_label = 'Original PDF';
}

echo json_encode([
    'success' => true,
    'pdf_file' => 'uploads/' . $pdf_file,
    'pdf_type' => $pdf_type,
    'pdf_label' => $pdf_label,
    'has_highlighted' => $has_highlighted
]);

$conn->close();
?>
