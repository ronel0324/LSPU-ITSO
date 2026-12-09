<?php
/**
 * Recalculate similarity and readiness scores for all applications
 * using the CURRENT ML API (with fixed formula)
 */

include 'db_connect.php';

$tracking_id = isset($_GET['tid']) ? $_GET['tid'] : null;

if (!$tracking_id) {
    die("Usage: recalculate_scores.php?tid=ITSO-2026-XXXX");
}

// Fetch application
$stmt = $conn->prepare("SELECT * FROM intellectual_properties WHERE tracking_id = ?");
$stmt->bind_param('s', $tracking_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    die("Application not found: $tracking_id");
}

echo "<h2>Recalculating Scores for: $tracking_id</h2>";
echo "<p><strong>Title:</strong> " . htmlspecialchars($row['title']) . "</p>";

// Check if has PDF
if (!empty($row['project_file']) && file_exists('uploads/' . $row['project_file'])) {
    echo "<p>✅ Has project file: {$row['project_file']}</p>";
    
    // Get all existing applications for comparison
    $existing_stmt = $conn->query("SELECT title, abstract, embedding FROM intellectual_properties WHERE ip_id != {$row['ip_id']} AND deleted_at IS NULL");
    $existing_abstracts = [];
    $existing_embeddings = [];
    $existing_titles = [];
    
    while ($ex = $existing_stmt->fetch_assoc()) {
        $existing_titles[] = $ex['title'];
        $existing_abstracts[] = $ex['abstract'] ?? '';
        $existing_embeddings[] = !empty($ex['embedding']) ? json_decode($ex['embedding'], true) : null;
    }
    
    // Call ML API
    $ml_api_url = "http://127.0.0.1:5000/predict-pdf";
    
    $ch = curl_init($ml_api_url);
    $pdf_path = 'uploads/' . $row['project_file'];
    $cfile = new CURLFile($pdf_path, 'application/pdf', $row['project_file']);
    
    $post_data = ['file' => $cfile];
    
    // Add existing data
    foreach ($existing_abstracts as $i => $abs) {
        $post_data["existing_abstracts[$i]"] = $abs;
    }
    foreach ($existing_titles as $i => $title) {
        $post_data["existing_titles[$i]"] = $title;
    }
    foreach ($existing_embeddings as $i => $emb) {
        $post_data["existing_embeddings[$i]"] = $emb ? json_encode($emb) : '';
    }
    
    $post_data['application_form_present'] = !empty($row['application_form']) ? '1' : '0';
    
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    
    echo "<p>📤 Calling ML API...</p>";
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code == 200 && $response) {
        $json = json_decode($response, true);
        
        if ($json && isset($json['status']) && $json['status'] === 'Success') {
            $new_similarity = $json['similarity_score'];
            $new_readiness = $json['readiness_score'];
            $new_matches = json_encode($json['matched_sentences'] ?? []);
            
            echo "<h3>✅ ML API Response:</h3>";
            echo "<table border='1' style='border-collapse: collapse;'>";
            echo "<tr><th>Metric</th><th>Old Value</th><th>New Value</th></tr>";
            echo "<tr><td>Similarity Score</td><td>" . round($row['similarity_score'] * 100, 2) . "%</td><td><strong>" . round($new_similarity * 100, 2) . "%</strong></td></tr>";
            echo "<tr><td>Readiness Score</td><td>" . round($row['readiness_score'] * 100, 2) . "%</td><td><strong>" . round($new_readiness * 100, 2) . "%</strong></td></tr>";
            echo "</table>";
            
            // Update database
            $update_stmt = $conn->prepare("UPDATE intellectual_properties SET similarity_score = ?, readiness_score = ?, matched_sentences = ? WHERE tracking_id = ?");
            $update_stmt->bind_param('ddss', $new_similarity, $new_readiness, $new_matches, $tracking_id);
            
            if ($update_stmt->execute()) {
                echo "<p style='color: green; font-weight: bold;'>✅ Database updated successfully!</p>";
                echo "<p><a href='admin_dashboard.php'>← Back to Dashboard</a></p>";
            } else {
                echo "<p style='color: red;'>❌ Failed to update database: " . $update_stmt->error . "</p>";
            }
            $update_stmt->close();
            
        } else {
            echo "<p style='color: red;'>❌ ML API returned error: " . ($json['error'] ?? 'Unknown') . "</p>";
        }
    } else {
        echo "<p style='color: red;'>❌ ML API request failed (HTTP $http_code)</p>";
    }
    
} else {
    echo "<p style='color: red;'>❌ No project file found</p>";
}

$conn->close();
?>
