<?php
// Download Original PDF with Highlights Overlay
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

include 'db_connect.php';

// Check if user is authorized
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    die("Unauthorized access");
}

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    die("Invalid IP ID");
}

// Fetch the record
$stmt = $conn->prepare("
    SELECT ip_id, tracking_id, title, project_file, 
           matched_sentences, chairperson_highlights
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
    die("Record not found");
}

// Check if project file exists
if (empty($row['project_file'])) {
    die("No PDF file uploaded for this application");
}

$original_pdf_path = "uploads/" . $row['project_file'];

if (!file_exists($original_pdf_path)) {
    die("PDF file not found: " . htmlspecialchars($row['project_file']));
}

// Parse matched sentences (ML highlights)
$ml_sentences = [];
if (!empty($row['matched_sentences'])) {
    $decoded = json_decode($row['matched_sentences'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $match) {
            if (isset($match['submitted'])) {
                $ml_sentences[] = $match['submitted'];
            }
        }
    }
}

// Parse chairperson highlights
$chair_sentences = [];
if (!empty($row['chairperson_highlights'])) {
    $decoded = json_decode($row['chairperson_highlights'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $highlight) {
            if (isset($highlight['sentence'])) {
                $chair_sentences[] = $highlight['sentence'];
            }
        }
    }
}

// Check if there are any highlights to show
$has_highlights = !empty($ml_sentences) || !empty($chair_sentences);

if (!$has_highlights) {
    // No highlights - just download the original PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $row['tracking_id'] . '_Original.pdf"');
    header('Content-Length: ' . filesize($original_pdf_path));
    readfile($original_pdf_path);
    exit;
}

// OPTION 1: If TCPDF/FPDI is available, use it to overlay highlights
// For now, we'll use a simpler approach: Send the original PDF with a cover page

require 'dompdf/autoload.inc.php';
use Dompdf\Dompdf;
use Dompdf\Options;

// Generate a cover page with highlight information
$cover_html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            padding: 40px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #0d6efd;
        }
        h1 {
            color: #0d6efd;
            font-size: 24pt;
        }
        .legend {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin: 20px 0;
        }
        .highlight-list {
            margin: 20px 0;
        }
        .highlight-item {
            background: #fff;
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin: 10px 0;
            border-radius: 4px;
        }
        .chair-item {
            border-left-color: #0d6efd;
        }
        .highlight-text {
            font-style: italic;
            color: #495057;
            margin-bottom: 8px;
        }
        .highlight-label {
            font-weight: bold;
            color: #0d6efd;
            font-size: 11pt;
        }
        .instruction {
            background: #fff3cd;
            border: 2px solid #ffc107;
            padding: 15px;
            border-radius: 8px;
            margin-top: 30px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>📄 Document Highlights Reference</h1>
        <p style="font-size: 12pt; color: #666;">Tracking ID: ' . htmlspecialchars($row['tracking_id']) . '</p>
        <p style="font-size: 12pt; color: #666;">Title: ' . htmlspecialchars($row['title']) . '</p>
    </div>

    <div class="legend">
        <h3 style="margin-top: 0;">Legend:</h3>
        <p style="margin: 5px 0;"><span style="background: #fff8dc; padding: 3px 8px; border-bottom: 2px solid #ffc107;">Yellow Highlight</span> = ML Model Flagged Sentences</p>
        <p style="margin: 5px 0;"><span style="background: #d4edff; padding: 3px 8px; border-bottom: 2px solid #0d6efd;">Blue Highlight</span> = Chair/Director Revision Marks</p>
    </div>

    <div class="instruction">
        <strong>📌 How to Use:</strong>
        <p style="margin: 10px 0 0 0;">The following pages contain the original PDF document. Please refer to the sentences listed below while reviewing the document. These sentences have been flagged for your attention.</p>
    </div>';

if (!empty($ml_sentences)) {
    $cover_html .= '
    <h3 style="margin-top: 30px; color: #ffc107;">🟨 ML Model Flagged Sentences (' . count($ml_sentences) . ')</h3>
    <div class="highlight-list">';
    
    foreach ($ml_sentences as $index => $sentence) {
        $cover_html .= '
        <div class="highlight-item">
            <div class="highlight-label">Sentence ' . ($index + 1) . '</div>
            <div class="highlight-text">"' . htmlspecialchars($sentence) . '"</div>
            <small style="color: #666;">⚠️ Similar to existing records</small>
        </div>';
    }
    
    $cover_html .= '</div>';
}

if (!empty($chair_sentences)) {
    $cover_html .= '
    <h3 style="margin-top: 30px; color: #0d6efd;">🟦 Chair/Director Revision Marks (' . count($chair_sentences) . ')</h3>
    <div class="highlight-list">';
    
    $chair_highlights_full = json_decode($row['chairperson_highlights'], true);
    foreach ($chair_highlights_full as $index => $highlight) {
        $cover_html .= '
        <div class="highlight-item chair-item">
            <div class="highlight-label">Revision ' . ($index + 1) . '</div>
            <div class="highlight-text">"' . htmlspecialchars($highlight['sentence']) . '"</div>
            <small style="color: #666;"><strong>Reason:</strong> ' . htmlspecialchars($highlight['reason']) . '</small>
        </div>';
    }
    
    $cover_html .= '</div>';
}

$cover_html .= '
    <div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #dee2e6; text-align: center; color: #999; font-size: 9pt;">
        Generated by ITSO System on ' . date('F j, Y \a\t g:i A') . '
    </div>
</body>
</html>';

// Generate cover page PDF
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($cover_html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Save cover page temporarily
$temp_cover = 'uploads/temp_cover_' . $ip_id . '_' . time() . '.pdf';
file_put_contents($temp_cover, $dompdf->output());

// Try to merge PDFs if PDFtk or similar is available
// For now, we'll send both as a ZIP file
$zip_filename = $row['tracking_id'] . '_Highlighted_Package.zip';
$zip_path = 'uploads/temp_zip_' . $ip_id . '_' . time() . '.zip';

$zip = new ZipArchive();
if ($zip->open($zip_path, ZipArchive::CREATE) === TRUE) {
    $zip->addFile($temp_cover, '1_HIGHLIGHTS_REFERENCE.pdf');
    $zip->addFile($original_pdf_path, '2_ORIGINAL_DOCUMENT.pdf');
    $zip->close();
    
    // Download ZIP
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zip_filename . '"');
    header('Content-Length: ' . filesize($zip_path));
    readfile($zip_path);
    
    // Clean up
    @unlink($temp_cover);
    @unlink($zip_path);
} else {
    // ZIP failed, just send cover page
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $row['tracking_id'] . '_Highlights_Reference.pdf"');
    header('Content-Length: ' . filesize($temp_cover));
    readfile($temp_cover);
    
    @unlink($temp_cover);
}

exit;
