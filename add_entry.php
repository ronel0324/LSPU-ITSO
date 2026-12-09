<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'start_ml.php';
include 'db_connect.php';
date_default_timezone_set('Asia/Manila');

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
$created_at = date('Y-m-d H:i:s');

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

// File upload function
function uploadFile($fileInput) {
    if (!empty($_FILES[$fileInput]['name'])) {
        $targetDir = "uploads/";
        $ext = pathinfo($_FILES[$fileInput]["name"], PATHINFO_EXTENSION);
        $fileName = bin2hex(random_bytes(16)) . '.' . $ext; // non-guessable, unique
        $targetFilePath = $targetDir . $fileName;
        if (move_uploaded_file($_FILES[$fileInput]["tmp_name"], $targetFilePath)) return $fileName;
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
    // Only fetch records with same classification + limit to recent records
    $result = $conn->query("
        SELECT title,
            CASE 
                WHEN full_text IS NOT NULL AND full_text != '' THEN full_text
                ELSE abstract 
            END AS reference_text,
            embedding,
            created_at
        FROM intellectual_properties
        WHERE classification = '$classification'
        ORDER BY created_at DESC
        LIMIT 200
    ");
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
}

// Default values
$suggested_classification = $classification;
$similarity_score          = 0.0;
$readiness_score           = 0.0;
$readiness_interpretation = "N/A";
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

    $matched_sentences   = [];
    $total_flagged       = 0;
    $most_similar_title  = $hash_match['title'] ?? null; // ito tama pa rin, totoong si b ang na-match
    $matched_sentences_json = json_encode([]);

    $readiness_score = 0.0;
    $readiness_interpretation = "N/A";

    $readiness_ch = curl_init("http://127.0.0.1:5000/predict-readiness-only");
    curl_setopt($readiness_ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($readiness_ch, CURLOPT_POST, true);
    curl_setopt($readiness_ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($readiness_ch, CURLOPT_POSTFIELDS, json_encode([
        "full_text"       => $full_text,
        "similarity_score" => $similarity_score
    ]));
    $readiness_response = curl_exec($readiness_ch);
    curl_close($readiness_ch);

    if ($readiness_response !== false) {
        $readiness_json = json_decode($readiness_response, true);
        if ($readiness_json && ($readiness_json['status'] ?? '') === 'Success') {
            $readiness_score = (float)($readiness_json['readiness_score'] ?? 0.0);
            $readiness_interpretation = $readiness_json['readiness_interpretation'] ?? 'N/A';
        }
    }

} elseif (!empty($project_file)) {
    // Call ML API via cURL (PDF-based)
    $ml_api_url = "http://127.0.0.1:5000/predict-pdf";

    $postFields = [
        'file' => new CURLFile(realpath("uploads/" . $project_file), 'application/pdf', $project_file),
    ];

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
            $matched_sentences         = $json['matched_sentences'] ?? [];
            $total_flagged             = (int)($json['total_flagged_sentences'] ?? 0);
            $most_similar_title        = $json['most_similar_title'] ?? null;
            $full_text                 = $json['extracted_text'] ?? '';
            $matched_sentences_json    = json_encode($json['matched_sentences'] ?? []);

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
        "title"              => $title,
        "description"        => $abstract,
        "existing_abstracts" => $existing_abstracts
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

error_log("FULL_TEXT LENGTH: " . strlen($full_text));
error_log("EMBEDDING SIZE: " . strlen($embedding_json));

// Get current user ID (track who submitted this application)
$created_by_user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

// Insert into database
$sql = "INSERT INTO intellectual_properties 
(title, abstract, full_text, authors, applicant_name, classification, 
suggested_classification, similarity_score, readiness_score, endorsement_letter, 
status, application_form, submitted, application_fee, issued_certificate, 
project_file, date_submitted_to_itso, date_submitted_to_ipophil, expiration_date, 
department_id, campus_id, embedding, matched_sentences, most_similar_title, file_hash, created_at, created_by_user_id) 
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
if (!$stmt) die("Prepare failed: " . $conn->error);

$conn->autocommit(FALSE);

$stmt->bind_param(
    "sssssssddsssissssssissssssi",
    $title, $abstract, $full_text, $authorsList, $applicant_name, $classification,
    $suggested_classification, $similarity_score, $readiness_score, $endorsement_letter, $status,
    $application_form, $submitted, $application_fee, $issued_certificate, $project_file,
    $date_submitted_to_itso, $date_submitted_to_ipophil, $expiration_date, $department_id, $campus_id,
    $embedding_json, $matched_sentences_json, $most_similar_title, $file_hash, $created_at, $created_by_user_id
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
                                    <p class="small mb-0 text-muted">Interpretation: <strong><?php echo $readiness_interpretation; ?></strong></p>
                                </div>
                            </div>
                        </div>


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

                        <!-- Download Highlighted PDF Button -->
                        <?php if (!empty($full_text)): ?>
                            <div class="mt-3">
                                <a href="generate_highlighted_pdf.php?ip_id=<?php echo $lastId; ?>" target="_blank" class="btn btn-success btn-lg w-100">
                                    <i class="fas fa-download me-2"></i> Download Highlighted PDF
                                </a>
                                <p class="small text-muted mt-1 text-center">PDF includes all ML model highlights and analysis results</p>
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
        </script>
    </body>
    </html>
    <?php
    exit;
} else {
    die("Execute failed: " . $stmt->error);
}
?>