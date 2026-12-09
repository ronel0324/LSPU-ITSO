<?php
/**
 * Database Migration Script
 * Run this file ONCE to add the new columns for PDF highlighting feature
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db_connect.php';

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>Database Migration - PDF Highlights</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .box {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .success { color: #198754; background: #d1e7dd; padding: 15px; border-radius: 5px; border-left: 4px solid #198754; }
        .error { color: #dc3545; background: #f8d7da; padding: 15px; border-radius: 5px; border-left: 4px solid #dc3545; }
        .info { color: #0d6efd; background: #cfe2ff; padding: 15px; border-radius: 5px; border-left: 4px solid #0d6efd; }
        h1 { color: #0d6efd; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 5px; overflow-x: auto; }
        .step { background: #f8f9fa; padding: 10px; margin: 10px 0; border-left: 4px solid #0d6efd; }
    </style>
</head>
<body>
    <h1>🗄️ Database Migration - PDF Highlights Feature</h1>";

// Check if already migrated
echo "<div class='box'>
        <h2>Step 1: Checking Current Database</h2>";

$check_query = "SHOW COLUMNS FROM intellectual_properties LIKE 'chairperson_highlights'";
$check_result = $conn->query($check_query);

if ($check_result && $check_result->num_rows > 0) {
    echo "<div class='info'>
            <strong>ℹ️ Column already exists!</strong><br>
            The database has already been migrated. No action needed.
          </div>";
    echo "</div>";
    
    // Show existing columns
    echo "<div class='box'>
            <h2>Current Columns:</h2>";
    $columns = $conn->query("SHOW COLUMNS FROM intellectual_properties WHERE Field LIKE '%highlight%' OR Field = 'highlighted_pdf'");
    if ($columns && $columns->num_rows > 0) {
        echo "<ul>";
        while ($col = $columns->fetch_assoc()) {
            echo "<li><strong>" . $col['Field'] . "</strong> - " . $col['Type'] . "</li>";
        }
        echo "</ul>";
    }
    echo "</div>";
    
    echo "<div class='box'>
            <div class='success'>
                ✅ <strong>Migration Status: ALREADY COMPLETED</strong><br>
                You can now use the PDF highlighting feature!
            </div>
            <p style='margin-top: 20px;'>
                <a href='test_highlight_feature.php' style='background: #0d6efd; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                    → Test Feature Now
                </a>
            </p>
          </div>";
} else {
    echo "<div class='info'>
            <strong>ℹ️ Migration needed</strong><br>
            The columns don't exist yet. Starting migration...
          </div>";
    echo "</div>";
    
    // Start migration
    echo "<div class='box'>
            <h2>Step 2: Running Migration</h2>";
    
    $migrations = [
        [
            'name' => 'Add chairperson_highlights column',
            'sql' => "ALTER TABLE `intellectual_properties` 
                      ADD COLUMN `chairperson_highlights` LONGTEXT NULL 
                      COMMENT 'JSON array of sentences marked by Chair/Director for revision' 
                      AFTER `matched_sentences`"
        ],
        [
            'name' => 'Add highlighted_pdf column',
            'sql' => "ALTER TABLE `intellectual_properties` 
                      ADD COLUMN `highlighted_pdf` VARCHAR(255) NULL 
                      COMMENT 'Path to auto-generated PDF with highlights' 
                      AFTER `chairperson_highlights`"
        ],
        [
            'name' => 'Add highlights_updated_at column',
            'sql' => "ALTER TABLE `intellectual_properties` 
                      ADD COLUMN `highlights_updated_at` DATETIME NULL 
                      COMMENT 'Last time chairperson highlights were modified' 
                      AFTER `highlighted_pdf`"
        ],
        [
            'name' => 'Initialize empty JSON arrays',
            'sql' => "UPDATE `intellectual_properties` 
                      SET `chairperson_highlights` = '[]' 
                      WHERE `chairperson_highlights` IS NULL"
        ]
    ];
    
    $success_count = 0;
    $errors = [];
    
    foreach ($migrations as $migration) {
        echo "<div class='step'>";
        echo "▶️ " . $migration['name'] . "...<br>";
        
        if ($conn->query($migration['sql'])) {
            echo "<span style='color: #198754;'>✅ Success</span>";
            $success_count++;
        } else {
            $error = $conn->error;
            echo "<span style='color: #dc3545;'>❌ Failed: " . htmlspecialchars($error) . "</span>";
            $errors[] = $migration['name'] . ": " . $error;
        }
        echo "</div>";
    }
    
    echo "</div>";
    
    // Summary
    echo "<div class='box'>";
    if (count($errors) == 0) {
        echo "<div class='success'>
                <h2>✅ Migration Completed Successfully!</h2>
                <p>All " . $success_count . " migration steps completed.</p>
                <p><strong>New columns added:</strong></p>
                <ul>
                    <li>chairperson_highlights (LONGTEXT)</li>
                    <li>highlighted_pdf (VARCHAR 255)</li>
                    <li>highlights_updated_at (DATETIME)</li>
                </ul>
              </div>";
        
        echo "<h3>Next Steps:</h3>
              <ol>
                <li>Install PyMuPDF: <code>pip install PyMuPDF</code></li>
                <li><a href='test_highlight_feature.php'>Test the feature</a></li>
                <li>Try downloading a highlighted PDF from Pending Applications</li>
              </ol>";
    } else {
        echo "<div class='error'>
                <h2>⚠️ Migration Completed with Errors</h2>
                <p>" . $success_count . " of " . count($migrations) . " steps succeeded.</p>
                <p><strong>Errors:</strong></p>
                <ul>";
        foreach ($errors as $error) {
            echo "<li>" . htmlspecialchars($error) . "</li>";
        }
        echo "</ul>
              </div>";
    }
    echo "</div>";
}

// Show verification
echo "<div class='box'>
        <h2>Verification</h2>
        <p>Checking final database structure...</p>";

$verify = $conn->query("DESCRIBE intellectual_properties");
if ($verify) {
    $found_columns = [];
    $target_columns = ['chairperson_highlights', 'highlighted_pdf', 'highlights_updated_at'];
    
    while ($col = $verify->fetch_assoc()) {
        if (in_array($col['Field'], $target_columns)) {
            $found_columns[] = $col['Field'];
        }
    }
    
    if (count($found_columns) == count($target_columns)) {
        echo "<div class='success'>✅ All required columns are present in the database!</div>";
    } else {
        echo "<div class='error'>⚠️ Some columns are missing: " . implode(', ', array_diff($target_columns, $found_columns)) . "</div>";
    }
}

echo "</div>";

echo "<div class='box' style='background: #f8f9fa;'>
        <h3>📚 Documentation</h3>
        <ul>
            <li><a href='test_highlight_feature.php' target='_blank'>Test Highlight Feature</a></li>
            <li><a href='INSTALL_PYMUPDF.md' target='_blank'>PyMuPDF Installation Guide</a></li>
            <li><a href='QUICK_START_GUIDE.md' target='_blank'>Quick Start Guide</a></li>
        </ul>
      </div>";

echo "</body></html>";

$conn->close();
?>
