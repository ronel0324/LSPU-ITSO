<?php
// Generate and Download PDF with Highlights on Original Document
session_start();
error_reporting(E_ALL);
ini_set('log_errors', 1);

// Silent mode: used by view_ml_highlights.php (returns JSON, no download)
$silent = isset($_GET['silent']) && $_GET['silent'] === '1';
ini_set('display_errors', $silent ? 0 : 1);

function silent_json($data, $code = 200) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

include 'db_connect.php';

// Check if user is authorized
if (!isset($_SESSION['username'])) {
    if ($silent) silent_json(['success' => false, 'error' => 'Unauthorized access'], 403);
    http_response_code(403);
    die("Unauthorized access");
}

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    if ($silent) silent_json(['success' => false, 'error' => 'Invalid IP ID'], 400);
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
    if ($silent) silent_json(['success' => false, 'error' => 'Record not found'], 404);
    die("Record not found");
}

// Check if project file exists
if (empty($row['project_file'])) {
    if ($silent) silent_json(['success' => false, 'error' => 'No PDF file uploaded for this application']);
    die("No PDF file uploaded for this application");
}

$original_pdf_path = "uploads/" . $row['project_file'];

if (!file_exists($original_pdf_path)) {
    if ($silent) silent_json(['success' => false, 'error' => 'PDF file not found: ' . $row['project_file']]);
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

// Check if there are any highlights
$has_highlights = !empty($ml_sentences) || !empty($chair_sentences);

if (!$has_highlights) {
    if ($silent) silent_json(['success' => true, 'file' => null]);

    // No highlights - just download the original PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $row['tracking_id'] . '_Original.pdf"');
    header('Content-Length: ' . filesize($original_pdf_path));
    readfile($original_pdf_path);
    exit;
}

// Generate output path
$output_filename = 'ITSO_Highlighted_' . $row['tracking_id'] . '_' . time() . '.pdf';
$output_path = 'uploads/' . $output_filename;

// Prepare data for Python script - save to temporary files instead of command line
$temp_ml_file = 'uploads/temp_ml_' . $ip_id . '.json';
$temp_chair_file = 'uploads/temp_chair_' . $ip_id . '.json';

file_put_contents($temp_ml_file, json_encode($ml_sentences));
file_put_contents($temp_chair_file, json_encode($chair_sentences));

// DEBUG: Log what we're about to process
error_log("=== HIGHLIGHT PDF GENERATION DEBUG ===");
error_log("IP ID: $ip_id");
error_log("ML Sentences count: " . count($ml_sentences));
error_log("Chair Sentences count: " . count($chair_sentences));
error_log("Original PDF: $original_pdf_path");

// Call Python script to add highlights
$python_script = realpath('generate_pdf_highlights_v2.py');

if (!$python_script || !file_exists($python_script)) {
    // Fallback to old version
    $python_script = realpath('generate_pdf_highlights.py');
    if (!$python_script || !file_exists($python_script)) {
        @unlink($temp_ml_file);
        @unlink($temp_chair_file);
        if ($silent) silent_json(['success' => false, 'error' => 'Highlight generator script not found']);
        die("Highlight generator script not found. Please ensure generate_pdf_highlights.py exists.");
    }
}

// Use temporary files instead of passing JSON via command line
$pdf_path = realpath($original_pdf_path);
$output_path_full = realpath('uploads') . DIRECTORY_SEPARATOR . $output_filename;

// Build command - pass file paths instead of JSON strings
$command = sprintf(
    'python "%s" "%s" "%s" "%s" "%s" 2>&1',
    $python_script,
    $pdf_path,
    realpath($temp_ml_file),
    realpath($temp_chair_file),
    $output_path_full
);

error_log("Command: $command");

// Set timeout to 120 seconds for large PDFs
set_time_limit(120);
ini_set('max_execution_time', 120);

// Execute with timeout monitoring
$start_time = time();
$output = shell_exec($command);
$execution_time = time() - $start_time;

error_log("Python execution time: {$execution_time} seconds");
error_log("Python RAW output: " . $output);

// Clean up temp files
@unlink($temp_ml_file);
@unlink($temp_chair_file);

if ($execution_time > 50) {
    error_log("WARNING: Python script took longer than expected ({$execution_time}s)");
}

$result = json_decode((string)$output, true);

// If JSON decode failed, try to extract JSON from output
if (!$result) {
    if (preg_match('/\{[^{}]*"status"[^{}]*\}\s*$/s', (string)$output, $matches)) {
        $result = json_decode($matches[0], true);
        error_log("Extracted JSON from output: " . $matches[0]);
    }
}

if ($result && isset($result['status']) && $result['status'] === 'success') {
    if (file_exists($output_path)) {
        error_log("SUCCESS: Highlighted PDF created at $output_path");

        // Find the previous highlighted PDF so we can delete it after saving the new one
        $old_file = null;
        $old_stmt = $conn->prepare("SELECT highlighted_pdf FROM intellectual_properties WHERE ip_id = ?");
        $old_stmt->bind_param("i", $ip_id);
        $old_stmt->execute();
        $old_row = $old_stmt->get_result()->fetch_assoc();
        $old_stmt->close();
        if (!empty($old_row['highlighted_pdf'])) {
            $old_file = $old_row['highlighted_pdf'];
        }

        // SAVE THE HIGHLIGHTED PDF FILENAME TO DATABASE
        $update_stmt = $conn->prepare("UPDATE intellectual_properties SET highlighted_pdf = ?, highlights_updated_at = NOW() WHERE ip_id = ?");
        $update_stmt->bind_param("si", $output_filename, $ip_id);
        $update_stmt->execute();
        $update_stmt->close();
        error_log("Highlighted PDF filename saved to database: $output_filename");

        // Delete the old highlighted PDF (basename() prevents path tricks)
        if ($old_file && $old_file !== $output_filename) {
            $old_path = 'uploads/' . basename($old_file);
            if (strpos(basename($old_file), 'ITSO_Highlighted_') === 0 && file_exists($old_path)) {
                @unlink($old_path);
            }
        }

        if ($silent) {
            silent_json(['success' => true, 'file' => $output_filename]);
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $output_filename . '"');
        header('Content-Length: ' . filesize($output_path));
        readfile($output_path);
        exit;
    } else {
        error_log("ERROR: Output file not found: $output_path");
        if ($silent) silent_json(['success' => false, 'error' => 'Highlighted PDF was created but file not found']);
        die("Highlighted PDF was created but file not found: $output_path");
    }
} else {
    $error_msg = isset($result['error']) ? $result['error'] : 'Unknown error';
    error_log("ERROR: " . $error_msg);
    error_log("Full output: " . $output);

    if ($silent) silent_json(['success' => false, 'error' => $error_msg]);

    if (strpos($error_msg, 'fitz') !== false || strpos($error_msg, 'No module') !== false) {
        die("PyMuPDF (fitz) library not installed. Please run: pip install PyMuPDF<br><br>Error: " . htmlspecialchars($error_msg));
    }

    echo "<h2>Debug Information</h2>";
    echo "<p><strong>Error:</strong> " . htmlspecialchars($error_msg) . "</p>";
    echo "<h3>Python Output:</h3>";
    echo "<pre>" . htmlspecialchars((string)$output) . "</pre>";
    echo "<h3>What to check:</h3>";
    echo "<ol>";
    echo "<li>Is Python installed? Run: <code>python --version</code></li>";
    echo "<li>Is PyMuPDF installed? Run: <code>pip install PyMuPDF</code></li>";
    echo "<li>Check PHP error log for details</li>";
    echo "</ol>";
    exit;
}
?>