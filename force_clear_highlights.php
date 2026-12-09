<?php
/**
 * FORCE CLEAR highlighted_pdf - Emergency Fix
 * Use this to manually clear stuck highlighted_pdf
 */
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db_connect.php';

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;
$confirm = isset($_GET['confirm']) && $_GET['confirm'] === 'yes';

if (!$ip_id) {
    die("Provide ip_id: force_clear_highlights.php?ip_id=1083");
}

echo "<!DOCTYPE html><html><head><title>Force Clear Highlights</title>";
echo "<style>body{font-family:Arial;padding:20px;max-width:800px;margin:0 auto;} .btn{padding:10px 20px;margin:10px;text-decoration:none;border-radius:5px;display:inline-block;} .danger{background:#dc2626;color:white;} .secondary{background:#6b7280;color:white;}</style>";
echo "</head><body>";

echo "<h1>Force Clear Highlights</h1>";
echo "<p><strong>IP ID:</strong> $ip_id</p>";

// Get current state
$stmt = $conn->prepare("SELECT tracking_id, project_file, highlighted_pdf, matched_sentences FROM intellectual_properties WHERE ip_id = ?");
$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$stmt->close();

if (!$row) {
    die("<p style='color:red;'>Record not found!</p></body></html>");
}

echo "<h2>Current State:</h2>";
echo "<table border='1' cellpadding='10' style='border-collapse:collapse;'>";
echo "<tr><th>Field</th><th>Value</th></tr>";
echo "<tr><td>Tracking ID</td><td>" . htmlspecialchars($row['tracking_id']) . "</td></tr>";
echo "<tr><td>project_file</td><td>" . htmlspecialchars($row['project_file'] ?? 'NULL') . "</td></tr>";
echo "<tr><td>highlighted_pdf</td><td style='background:#ffebee;'>" . htmlspecialchars($row['highlighted_pdf'] ?? 'NULL') . "</td></tr>";
echo "<tr><td>has matched_sentences</td><td>" . (!empty($row['matched_sentences']) ? 'YES' : 'NO') . "</td></tr>";
echo "</table>";

if (!$confirm) {
    echo "<hr>";
    echo "<h2>⚠️ WARNING</h2>";
    echo "<p>This will <strong>PERMANENTLY CLEAR</strong>:</p>";
    echo "<ul>";
    echo "<li>highlighted_pdf column</li>";
    echo "<li>highlights_updated_at column</li>";
    echo "<li>matched_sentences column</li>";
    echo "<li>chairperson_highlights column</li>";
    echo "</ul>";
    echo "<p><strong>Use this only if the highlighted PDF is stuck and won't clear normally!</strong></p>";
    
    echo "<a href='force_clear_highlights.php?ip_id=$ip_id&confirm=yes' class='btn danger'>YES, CLEAR EVERYTHING</a>";
    echo "<a href='check_pdf_file.php?ip_id=$ip_id' class='btn secondary'>Cancel</a>";
    
} else {
    // DO THE CLEARING
    $stmt = $conn->prepare("
        UPDATE intellectual_properties 
        SET highlighted_pdf = NULL,
            highlights_updated_at = NULL,
            matched_sentences = NULL,
            chairperson_highlights = NULL,
            similarity_score = 0,
            readiness_score = 0
        WHERE ip_id = ?
    ");
    $stmt->bind_param("i", $ip_id);
    
    if ($stmt->execute()) {
        echo "<hr>";
        echo "<div style='background:#d1fae5;padding:20px;border-radius:8px;border:2px solid #10b981;'>";
        echo "<h2 style='color:#065f46;'>✅ SUCCESS!</h2>";
        echo "<p>All highlight data has been cleared for IP ID $ip_id</p>";
        echo "</div>";
        
        echo "<h3>Next Steps:</h3>";
        echo "<ol>";
        echo "<li><a href='check_pdf_file.php?ip_id=$ip_id'>Verify the clearing worked</a></li>";
        echo "<li><a href='view_ml_highlights.php?ip_id=$ip_id'>Open highlights editor</a> - Should show clean PDF now</li>";
        echo "<li>ML analysis will re-run automatically when needed</li>";
        echo "<li>Chairperson can add new highlights for the current PDF</li>";
        echo "</ol>";
        
    } else {
        echo "<p style='color:red;'>ERROR: " . $stmt->error . "</p>";
    }
    
    $stmt->close();
}

echo "</body></html>";
$conn->close();
?>
