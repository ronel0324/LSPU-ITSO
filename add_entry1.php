<?php
session_start();
require_once 'includes/csrf.php'; // CSRF protection
// PRODUCTION: Disable error display, log errors only
error_reporting(E_ALL);
ini_set('display_errors', 0); // ✅ FIXED: Changed to 0 for production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log.txt');

include 'start_ml.php';
include 'db_connect.php';
date_default_timezone_set('Asia/Manila');

// CSRF Protection for form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
}

$title = $_POST['title'] ?? '';
$abstract = $_POST['abstract'] ?? ''; 
$authors = $_POST['authors'] ?? [];
if (!is_array($authors)) $authors = [$authors];
$authorsList = implode(", ", $authors);

$applicant_name = $_POST['applicant_name'] ?? '';
$classification = $_POST['classification'] ?? '';
$status = $_POST['status'] ?? '';
$date_submitted_to_itso = $_POST['date_submitted_to_itso'] ?? null;
$submitted = isset($_POST['submitted_to_ipophil']) ? 1 : 0;
$date_submitted_to_ipophil = !empty($_POST['date_submitted_to_ipophil']) ? $_POST['date_submitted_to_ipophil'] : null;
$department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : NULL;
$campus_id = !empty($_POST['campus_id']) ? (int)$_POST['campus_id'] : NULL;
$campus_present = !empty($campus_id);
$department_present = !empty($department_id);
$created_at = date('Y-m-d H:i:s');

// Track who created this application for routing "For Revision" back to submitter
$created_by_user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

if (!empty($date_submitted_to_itso)) {
    $date_submitted_to_itso .= ' ' . date('H:i:s');
} else {
    $date_submitted_to_itso = date('Y-m-d H:i:s');
}

// Expiration calculation
function calculateExpiration($classification, $date_submitted_to_ipophil) {
    if (empty($date_submitted_to_ipophil)) return null;
    $years = [
        "Copyright" => 50,
        "Patent" => 20,
        "Trademark" => 10,
        "Utility Model" => 7,
        "Industrial Design" => 5
    ];
    return date('Y-m-d', strtotime("+{$years[$classification]} years", strtotime($date_submitted_to_ipophil)));
}
$expiration_date = calculateExpiration($classification, $date_submitted_to_ipophil);

// File upload function with MIME type validation
function uploadFile($fileInput) {
    // Whitelist allowed extensions and MIME types
    $allowed_extensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    $allowed_mimes = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'image/jpeg',
        'image/png',
        'image/jpg'
    ];
    
    if (!empty($_FILES[$fileInput]['name'])) {
        // Check if file was actually uploaded
        if (!is_uploaded_file($_FILES[$fileInput]['tmp_name'])) {
            error_log("File upload error: Not a valid uploaded file - $fileInput");
            return null;
        }
        
        // Validate file size (10MB max)
        $max_size = 10485760; // 10MB in bytes
        if ($_FILES[$fileInput]['size'] > $max_size) {
            error_log("File upload error: File too large - $fileInput (" . $_FILES[$fileInput]['size'] . " bytes)");
            return null;
        }
        
        // Validate MIME type using finfo (most reliable)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $_FILES[$fileInput]['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mime, $allowed_mimes)) {
            error_log("File upload error: Invalid MIME type - $fileInput (MIME: $mime)");
            return null;
        }
        
        // Validate file extension
        $ext = strtolower(pathinfo($_FILES[$fileInput]["name"], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed_extensions)) {
            error_log("File upload error: Invalid extension - $fileInput (Extension: $ext)");
            return null;
        }
        
        // Double-check: extension must match MIME type
        $mime_extension_map = [
            'application/pdf' => ['pdf'],
            'application/msword' => ['doc'],
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png']
        ];
        
        if (isset($mime_extension_map[$mime]) && !in_array($ext, $mime_extension_map[$mime])) {
            error_log("File upload error: Extension-MIME mismatch - $fileInput (MIME: $mime, Extension: $ext)");
            return null;
        }
        
        $targetDir = "uploads/";
        $fileName = bin2hex(random_bytes(16)) . '.' . $ext; // non-guessable, unique
        $targetFilePath = $targetDir . $fileName;
        
        if (move_uploaded_file($_FILES[$fileInput]["tmp_name"], $targetFilePath)) {
            return $fileName;
        } else {
            error_log("File upload error: move_uploaded_file failed - $fileInput");
        }
    }
    return null;
}


$application_form    = uploadFile("application_form");
$endorsement_letter  = uploadFile("endorsement_letter");
$application_fee     = uploadFile("application_fee");
$issued_certificate  = uploadFile("issued_certificate");
$project_file        = uploadFile("project_file");


$conn->query("SET time_zone = '+08:00'");


// Server-side guard: kailangan ng abstract kung walang PDF
if (empty($project_file) && trim($abstract) === '') {
    die("Abstract is required kung walang Project File (PDF) na iaattach.");
}


// -------------------- (B) FILE-HASH CHECK --------------------
$file_hash = null;
$hash_match = null; // matched DB row, kung meron

if (!empty($project_file)) {
    $project_file_path = "uploads/" . $project_file;
    if (file_exists($project_file_path)) {
        $file_hash = hash_file('sha256', $project_file_path);
    }
}

if (!empty($file_hash)) {
    $hashStmt = $conn->prepare("
        SELECT title, full_text, embedding, similarity_score, readiness_score,
               matched_sentences, most_similar_title
        FROM intellectual_properties
        WHERE file_hash = ?
        LIMIT 1
    ");
    $hashStmt->bind_param("s", $file_hash);
    $hashStmt->execute();
    $hashResult = $hashStmt->get_result();
    $hash_match = $hashResult->fetch_assoc();
    $hashStmt->close();
}

error_log("FILE_HASH: " . ($file_hash ?? 'NULL') . " | MATCH: " . ($hash_match ? 'YES' : 'NO'));


// Fetch existing abstracts + titles WITH cached embeddings
// (Skipped entirely kung may exact file_hash match na — di na kailangan tumawag pa sa Flask para dito.)
$existing_abstracts = [];
$existing_titles = [];
$existing_embeddings = [];  // Store cached embeddings

if (!$hash_match) {
    // Only fetch records with same classification
    // FIXED: Use prepared statement instead of direct concatenation
    $stmt = $conn->prepare("
        SELECT title,
            CASE 
                WHEN full_text IS NOT NULL AND full_text != '' THEN full_text
                ELSE abstract 
            END AS reference_text,
            embedding,
            created_at
        FROM intellectual_properties
        WHERE classification = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("s", $classification);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        if (!empty($row['reference_text'])) {
            $existing_abstracts[] = $row['reference_text'];
            $existing_titles[]    = $row['title'];

            // Only decode embeddings that exist (optimization)
            if (!empty($row['embedding'])) {
                $existing_embeddings[] = json_decode($row['embedding'], true);
            } else {
                $existing_embeddings[] = null;
            }
        }
    }
    $stmt->close();
}

// Default values
$suggested_classification = $classification;
$similarity_score          = 0.0;
$readiness_score           = 0.0;
$readiness_interpretation = "N/A";
$readiness_factors         = null;   // NEW: breakdown of why the readiness score is what it is
$matched_sentences         = [];
$total_flagged             = 0;
$most_similar_title        = null;
$full_text                 = '';
$new_embedding             = null;
$matched_sentences_json    = json_encode([]);


if ($hash_match) {
    // REUSE MATCHED RECORD (walang OCR/SBERT)
    $full_text          = $hash_match['full_text'] ?? '';
    $new_embedding       = !empty($hash_match['embedding']) ? json_decode($hash_match['embedding'], true) : null;
    $similarity_score    = 1.0; // eksaktong file match
    $matched_sentences   = []; // NO sentence comparison for exact file hash match
    $total_flagged       = 0;  // NO flagged sentences for exact duplicate
    $most_similar_title  = $hash_match['title'] ?? null;
    $matched_sentences_json = json_encode([]);

    $readiness_score = 0.0;
    $readiness_interpretation = "N/A";

    $readiness_ch = curl_init("http://127.0.0.1:5000/predict-readiness-only");
    curl_setopt($readiness_ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($readiness_ch, CURLOPT_POST, true);
    curl_setopt($readiness_ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($readiness_ch, CURLOPT_POSTFIELDS, json_encode([
        "full_text"                => $full_text,
        "similarity_score"         => $similarity_score,
        "project_file_present"     => true,                       // NEW
        "application_form_present" => !empty($application_form),  // NEW
        "campus_present"            => $campus_present,              // NEW
        "department_present"        => $department_present         // NEW
    ]));
    $readiness_response = curl_exec($readiness_ch);
    curl_close($readiness_ch);

    if ($readiness_response !== false) {
        $readiness_json = json_decode($readiness_response, true);
        if ($readiness_json && ($readiness_json['status'] ?? '') === 'Success') {
            $readiness_score = (float)($readiness_json['readiness_score'] ?? 0.0);
            $readiness_interpretation = $readiness_json['readiness_interpretation'] ?? 'N/A';
            $readiness_factors = $readiness_json['readiness_factors'] ?? null;   // NEW
        }
    }

} elseif (!empty($project_file)) {
    // Call ML API via cURL (PDF-based)
    $ml_api_url = "http://127.0.0.1:5000/predict-pdf";

    $postFields = [
        'file' => new CURLFile(realpath("uploads/" . $project_file), 'application/pdf', $project_file),
    ];

    // NEW: tell Flask whether the application form was uploaded (affects completeness)
    $postFields['application_form_present'] = !empty($application_form) ? 'true' : 'false';
    $postFields['campus_present']           = $campus_present ? 'true' : 'false';
    $postFields['department_present']       = $department_present ? 'true' : 'false';

    // Send existing abstracts/titles
    foreach ($existing_abstracts as $index => $abstract_text) {
        $postFields["existing_abstracts[$index]"] = $abstract_text;
    }
    foreach ($existing_titles as $index => $title_text) {
        $postFields["existing_titles[$index]"] = $title_text;
    }

    // Send cached embeddings (if available) to Flask
    $has_cached_embeddings = false;
    foreach ($existing_embeddings as $index => $embedding) {
        if ($embedding !== null) {
            $postFields["existing_embeddings[$index]"] = json_encode($embedding);
            $has_cached_embeddings = true;
        } else {
            $postFields["existing_embeddings[$index]"] = "";
        }
    }

    if ($has_cached_embeddings) {
        $postFields["use_cached_embeddings"] = "true";
    }

    $ch = curl_init($ml_api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    curl_setopt($ch, CURLOPT_HEADER, false);

    $max_retries = 3;
    $response = false;
    for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
        $response = curl_exec($ch);
        if ($response !== false) break;
        sleep(1);
    }

    curl_close($ch);

    error_log("RESPONSE (predict-pdf): " . substr($response, 0, 500));

    if ($response !== false) {
        $json = json_decode($response, true);

        if ($json && isset($json['status']) && $json['status'] === 'Success') {
            $similarity_score          = (float)($json['similarity_score'] ?? 0.0);
            $readiness_score           = (float)($json['readiness_score'] ?? 0.0);
            $readiness_interpretation = $json['readiness_interpretation'] ?? 'N/A';
            $readiness_factors         = $json['readiness_factors'] ?? null;   // NEW
            $matched_sentences         = $json['matched_sentences'] ?? [];
            $total_flagged             = (int)($json['total_flagged_sentences'] ?? 0);
            $most_similar_title        = $json['most_similar_title'] ?? null;
            $full_text                 = $json['extracted_text'] ?? '';
            $matched_sentences_json    = json_encode($json['matched_sentences'] ?? []);

            error_log("READINESS_FACTORS: " . json_encode($readiness_factors));

            if (isset($json['new_document_embedding']) && !empty($json['new_document_embedding'])) {
                $new_embedding = $json['new_document_embedding'];
            }
        }
    }

} else {
    // Walang PDF -- Call ML API via cURL (JSON-based, title+abstract)
    // Ginagamit kapag walang na-upload na project_file.
    $ml_api_url = "http://127.0.0.1:5000/predict";

    $payload = [
        "title"                    => $title,
        "description"              => $abstract,
        "existing_abstracts"       => $existing_abstracts,
        "existing_embeddings"      => $existing_embeddings,
        "project_file_present"     => false,                       // NEW
        "application_form_present" => !empty($application_form),   // NEW
        "campus_present"            => $campus_present,              // NEW
        "department_present"        => $department_present         // NEW
    ];

    $ch = curl_init($ml_api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HEADER, false);

    $max_retries = 3;
    $response = false;
    for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
        $response = curl_exec($ch);
        if ($response !== false) break;
        sleep(1);
    }

    curl_close($ch);

    error_log("RESPONSE (predict, no PDF): " . substr($response, 0, 500));

    if ($response !== false) {
        $json = json_decode($response, true);

        if ($json && isset($json['status']) && $json['status'] === 'Success') {
            $similarity_score          = (float)($json['similarity_score'] ?? 0.0);
            $readiness_score           = (float)($json['readiness_score'] ?? 0.0);
            $readiness_interpretation = $json['readiness_interpretation'] ?? 'N/A';
            $readiness_factors         = $json['readiness_factors'] ?? null;   // NEW
            $matched_sentences         = $json['matched_sentences'] ?? [];
            $total_flagged             = (int)($json['total_flagged_sentences'] ?? 0);

            $most_similar_title = null;
            if (!empty($json['most_similar_abstract'])) {
                $snippet = rtrim($json['most_similar_abstract'], '.');
                foreach ($existing_abstracts as $idx => $ref_text) {
                    if (strpos($ref_text, substr($snippet, 0, 50)) === 0 && isset($existing_titles[$idx])) {
                        $most_similar_title = $existing_titles[$idx];
                        break;
                    }
                }
            }

            $full_text              = $title . '. ' . $abstract; // walang PDF -- title+abstract na ang "full_text"
            $matched_sentences_json = json_encode($json['matched_sentences'] ?? []);

            if (isset($json['new_document_embedding']) && !empty($json['new_document_embedding'])) {
                $new_embedding = $json['new_document_embedding'];
            }
        }
    }
}


// Prepare embedding JSON for database (use computed/reused embedding or empty array)
$embedding_json = $new_embedding !== null ? json_encode($new_embedding) : json_encode([]);

$readiness_factors_json = !empty($readiness_factors) ? json_encode($readiness_factors) : null;

error_log("FULL_TEXT LENGTH: " . strlen($full_text));
error_log("EMBEDDING SIZE: " . strlen($embedding_json));

// Insert into database
$sql = "INSERT INTO intellectual_properties 
(title, abstract, full_text, authors, applicant_name, classification, 
suggested_classification, similarity_score, readiness_score, endorsement_letter, 
status, application_form, submitted, application_fee, issued_certificate, 
project_file, date_submitted_to_itso, date_submitted_to_ipophil, expiration_date, 
department_id, campus_id, embedding, matched_sentences, most_similar_title, file_hash, created_at, created_by_user_id, readiness_factors) 
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
if (!$stmt) die("Prepare failed: " . $conn->error);

$conn->autocommit(FALSE);

$stmt->bind_param(
    "sssssssddsssissssssissssssis",
    $title, $abstract, $full_text, $authorsList, $applicant_name, $classification,
    $suggested_classification, $similarity_score, $readiness_score, $endorsement_letter, $status,
    $application_form, $submitted, $application_fee, $issued_certificate, $project_file,
    $date_submitted_to_itso, $date_submitted_to_ipophil, $expiration_date, $department_id, $campus_id,
    $embedding_json, $matched_sentences_json, $most_similar_title, $file_hash, $created_at, $created_by_user_id, $readiness_factors_json
);


if ($stmt->execute()) {
    $lastId = $stmt->insert_id;
    $year = date("Y");
    $tracking_id = "ITSO-" . $year . "-" . str_pad($lastId, 3, "0", STR_PAD_LEFT);


    $updateSql = "UPDATE intellectual_properties SET tracking_id = ? WHERE ip_id = ?";
    $updateStmt = $conn->prepare($updateSql);
    $updateStmt->bind_param("si", $tracking_id, $lastId);
    $updateStmt->execute();
    $updateStmt->close();
    
    $conn->commit();
    $conn->autocommit(TRUE);

    include 'functions.php';
    logAccess(
        $conn,
        'create_application',
        'add_application',
        "Tracking ID: {$tracking_id} | Title: {$title}"
    );
    
    $stmt->close();
    $conn->close();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Application Submitted</title>
        <link href="assets/libs/bootstrap/bootstrap.min.css" rel="stylesheet">
        <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
        <script src="assets/js/prevent-drag-hang.js"></script>
        <style>
            body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
            .card { border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
            .metric-box { border-left: 5px solid #0d6efd; background-color: #f1f7fe; padding: 15px; border-radius: 5px; }
            .high-similarity { border-left-color: #dc3545; background-color: #fdf3f4; }
        </style>
    </head>
    <body>
        <div class="container my-5">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card p-5 text-center bg-white">

                        <div class="text-success mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" fill="currentColor" class="bi bi-check-circle-fill" viewBox="0 0 16 16">
                              <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0zm-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
                            </svg>
                        </div>


                        <h2 class="fw-bold mb-2">Application Submitted Successfully!</h2>
                        <p class="text-muted">Tracking ID: <span class="badge bg-secondary fs-6"><?php echo $tracking_id; ?></span></p>

                        <?php if ($hash_match): ?>
                        <div class="alert alert-info mt-3 text-start">
                            <strong>ℹ️ Exact file match detected.</strong> This file is identical to an existing record
                            (<em><?php echo htmlspecialchars($hash_match['title'] ?? ''); ?></em>).
                        </div>
                        <?php endif; ?>


                        <hr class="my-4">


                        <h4 class="text-start mb-3 fw-semibold">ITSO Model Analysis Results</h4>


                        <!-- Metric Cards -->
                        <div class="row text-start g-3">
                            <div class="col-md-6">
                <div class="metric-box <?php echo ($similarity_score >= 0.70) ? 'high-similarity' : ''; ?>">
                                    <small class="text-muted d-block fw-bold">Semantic Similarity Score</small>
                                    <span class="fs-3 fw-bold"><?php echo round($similarity_score * 100, 1); ?>%</span>
                                    <p class="small mb-0 text-muted">Compared against current document archives.</p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="metric-box" style="border-left-color: #198754; background-color: #f2f9f5;">
                                    <small class="text-muted d-block fw-bold">IP Registration Readiness</small>
                                    <span class="fs-3 fw-bold text-success"><?php echo round($readiness_score * 100, 1); ?>%</span>
                                </div>
                            </div>
                        </div>


                        <!-- NEW: WHY THIS READINESS SCORE? (explainability for the panel) -->
                        <?php if (!empty($readiness_factors['factors'])): ?>
                        <div class="mt-3 text-start">
                            <div class="p-3 rounded" style="border-left: 5px solid #198754; background-color: #f2f9f5;">
                                <small class="fw-bold d-block mb-2"></small>
                                <table class="table table-sm mb-2 bg-transparent">
                                    <tbody>
                                        <tr>
                                            <td>Baseline (average prediction)</td>
                                            <td class="text-end"><?php echo number_format((float)$readiness_factors['baseline'], 1); ?>%</td>
                                        </tr>
                                        <?php foreach ($readiness_factors['factors'] as $f): $imp = (float)$f['impact']; ?>
                                        <tr>
                                            <td>
                                                <?php echo htmlspecialchars($f['label']); ?>
                                                <span class="text-muted">(<?php echo htmlspecialchars($f['value_display']); ?>)</span>
                                            </td>
                                            <td class="text-end fw-bold <?php echo $imp >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo ($imp >= 0 ? '+' : '') . number_format($imp, 1); ?> pts
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if (abs((float)($readiness_factors['adjustment'] ?? 0)) >= 0.05): ?>
                                        <tr>
                                            <td>Adjusted to valid range (0–100%)</td>
                                            <td class="text-end"><?php echo number_format((float)$readiness_factors['adjustment'], 1); ?> pts</td>
                                        </tr>
                                        <?php endif; ?>
                                        <tr class="fw-bold">
                                            <td>Readiness score</td>
                                            <td class="text-end"><?php echo number_format((float)$readiness_factors['final'], 1); ?>%</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p class="small text-muted mb-0"><?php echo htmlspecialchars($readiness_factors['summary'] ?? ''); ?></p>
                            </div>
                        </div>
                        <?php endif; ?>


                        <!-- View Similarity Report Button (only shown if may flagged sentences) -->
                        <?php if ($similarity_score >= 0.70 && !empty($matched_sentences)): ?>
                            <div class="mt-4">
                                <button type="button" class="btn btn-danger btn-lg w-100" data-bs-toggle="modal" data-bs-target="#similarityModal">
                                    🔴 View Similarity Report
                                    <span class="badge bg-white text-danger ms-2"><?php echo $total_flagged; ?> flagged sentence<?php echo $total_flagged > 1 ? 's' : ''; ?></span>
                                </button>
                                <p class="small text-danger mt-1 text-center">⚠️ High similarity detected — possible duplicate</p>
                            </div>
                        <?php elseif ($similarity_score >= 0.40 && !empty($matched_sentences)): ?>
                            <div class="mt-4">
                                <button type="button" class="btn btn-warning btn-lg w-100" data-bs-toggle="modal" data-bs-target="#similarityModal">
                                    🟡 View Related Work Report
                                    <span class="badge bg-white text-warning ms-2"><?php echo $total_flagged; ?> related sentence<?php echo $total_flagged > 1 ? 's' : ''; ?></span>
                                </button>
                                <p class="small text-warning mt-1 text-center">ℹ️ Related existing work detected — not a duplicate</p>
                            </div>
                        <?php endif; ?>

                                                <?php if (!empty($project_file) && !empty($matched_sentences)): ?>
                            <div class="mt-3 d-grid">
                                <button type="button" class="btn btn-primary btn-lg" id="btnDownloadHl">
                                    ⬇️ Download Highlighted PDF
                                </button>
                            </div>
                        <?php endif; ?>

                        <!-- Return to Dashboard -->
                        <div class="mt-3 d-grid">
                            <?php
                            $redirectUrl = "login.php";
                            if (isset($_SESSION['role'])) {
                                $redirectUrl = in_array($_SESSION['role'], ['Chairperson', 'Director'], true)
                                    ? "admin_dashboard.php?page=create_application"
                                    : "index.php?page=create_application";
                            }
                            ?>
                            <a href="<?php echo $redirectUrl; ?>" class="btn btn-outline-secondary btn-lg">Return to Dashboard</a>
                        </div>


                    </div>
                </div>
            </div>
        </div>


        <!-- SIMILARITY REPORT MODAL -->
        <?php if (!empty($matched_sentences)): ?>
        <div class="modal fade" id="similarityModal" tabindex="-1" aria-labelledby="similarityModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">


                    <div class="modal-header <?php echo $similarity_score >= 0.70 ? 'bg-danger' : 'bg-warning'; ?> text-white">
                        <h5 class="modal-title">
                            <?php echo $similarity_score >= 0.70 ? '🔴 Similarity Report' : '🟡 Related Work Report'; ?> 
                            — <?php echo round($similarity_score * 100, 1); ?>% Match
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>


                    <div class="modal-body">

                        <?php if ($most_similar_title): ?>
                        <div class="alert alert-danger mb-4">
                            <strong>⚠️ Most Similar Existing Record:</strong><br>
                            <span class="fs-6"><?php echo htmlspecialchars($most_similar_title); ?></span>
                        </div>
                        <?php endif; ?>


                        <p class="text-muted small mb-4">
                            The following sentences from your submission are semantically similar to the existing record above.
                            Higher percentage means stronger similarity.
                        </p>

                        <!-- Sentence-by-sentence comparison -->
                        <?php foreach ($matched_sentences as $match): ?>
                        <div class="card mb-3 border-danger border-opacity-50">
                            <div class="card-header d-flex justify-content-between align-items-center py-2"
                                 style="background-color: #fff0f0;">
                                <span class="small fw-bold text-danger">Sentence Similarity</span>
                                <span class="badge bg-danger"><?php echo round($match['score'] * 100, 1); ?>%</span>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="p-3 rounded h-100"
                                             style="background-color: #fff8e1; border-left: 4px solid #ffc107;">
                                            <small class="fw-bold text-warning-emphasis d-block mb-2">
                                                📄 Your Submission
                                            </small>
                                            <p class="mb-0 small"><?php echo htmlspecialchars($match['submitted']); ?></p>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="p-3 rounded h-100"
                                             style="background-color: #fdf0f0; border-left: 4px solid #dc3545;">
                                            <small class="fw-bold text-danger d-block mb-2">
                                                📁 <?php echo htmlspecialchars($most_similar_title ?? 'Existing Record'); ?>
                                            </small>
                                            <p class="mb-0 small"><?php echo htmlspecialchars($match['reference']); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>


                </div>
            </div>
        </div>
        <?php endif; ?>

        <script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
        <script>
            // Clear draft from localStorage after successful submission
            localStorage.removeItem('itso_application_draft_chairperson');
            localStorage.removeItem('itso_application_step_chairperson');
            
            <?php if ($similarity_score >= 0.70): ?>
                Swal.fire({
                    icon: 'error',
                    title: '🔴 Potential Duplicate Flagged!',
                    html: 'The submitted document has a <strong><?php echo round($similarity_score * 100, 1); ?>%</strong> similarity score.<br><br>This may be a duplicate of an existing record. Please review the similarity report.',
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'View Report'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var modal = new bootstrap.Modal(document.getElementById('similarityModal'));
                        modal.show();
                    }
                });
                <?php elseif ($similarity_score >= 0.40): ?>
                Swal.fire({
                    icon: 'warning',
                    title: '🟡 Related Work Detected',
                    html: 'The submitted document has a <strong><?php echo round($similarity_score * 100, 1); ?>%</strong> similarity score.<br><br>This is not a duplicate but shares related concepts with existing records.',
                    confirmButtonColor: '#ffc107',
                    confirmButtonText: 'View Related Work'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var modal = new bootstrap.Modal(document.getElementById('similarityModal'));
                        modal.show();
                    }
                });
                <?php endif; ?>

                            // Download highlighted PDF (generates first, then downloads)
            const btnHl = document.getElementById('btnDownloadHl');
            if (btnHl) {
                btnHl.addEventListener('click', async function () {
                    const label = btnHl.innerHTML;
                    btnHl.disabled = true;
                    btnHl.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Generating highlighted PDF...';
                    try {
                        const res = await fetch('generate_highlighted_pdf.php?ip_id=<?php echo (int)$lastId; ?>&silent=1');
                        const d = await res.json();
                        if (!d.success) throw new Error(d.error || 'Failed to generate PDF');
                        if (!d.file) throw new Error('No highlights to include for this application');

                        const a = document.createElement('a');
                        a.href = 'uploads/' + encodeURIComponent(d.file);
                        a.download = d.file;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                    } catch (err) {
                        Swal.fire({ icon: 'error', title: 'Error', text: err.message });
                    } finally {
                        btnHl.disabled = false;
                        btnHl.innerHTML = label;
                    }
                });
            }
        </script>
    </body>
    </html>
    <?php
    exit;
} else {
    die("Execute failed: " . $stmt->error);
}
?>