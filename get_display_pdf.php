<?php
/**
 * Returns the appropriate PDF for display
 * Priority: highlighted_pdf > project_file
 */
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
    echo json_encode(['success' => false, 'error' => 'Not found']);
    exit;
}

// Check if highlighted PDF exists
$has_highlighted = !empty($row['highlighted_pdf']) && file_exists("uploads/" . $row['highlighted_pdf']);

if ($has_highlighted) {
    $pdf_file = $row['highlighted_pdf'];
    $pdf_type = 'highlighted';
    $has_highlights = true;
} else {
    $pdf_file = $row['project_file'];
    $pdf_type = 'original';
    $has_highlights = false;
}

echo json_encode([
    'success' => true,
    'pdf_file' => $pdf_file,
    'pdf_url' => 'uploads/' . $pdf_file,
    'pdf_type' => $pdf_type,
    'has_highlights' => $has_highlights
]);

$conn->close();
?>
