<?php
include 'db_connect.php';
include 'includes/utils.php';
session_start();

function extractTextFromPDF($filePath) {
    if (!file_exists($filePath)) return '';
    $text = shell_exec("pdftotext " . escapeshellarg($filePath) . " -");
    return $text ?: '';
}

// ---------------------------------------------------------------
// ML helper functions
// ---------------------------------------------------------------

// Fetch all other (non-deleted) applications of the same classification as reference docs
function getReferenceDocs($conn, $ip_id, $classification) {
    $docs = ['abstracts' => [], 'titles' => [], 'embeddings' => []];
    $stmt = $conn->prepare("
        SELECT title,
            CASE WHEN full_text IS NOT NULL AND full_text != '' THEN full_text ELSE abstract END AS reference_text,
            embedding
        FROM intellectual_properties
        WHERE ip_id != ? AND classification = ? AND deleted_at IS NULL
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("is", $ip_id, $classification);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        if (!empty($r['reference_text'])) {
            $docs['abstracts'][]  = $r['reference_text'];
            $docs['titles'][]     = $r['title'];
            $docs['embeddings'][] = !empty($r['embedding']) ? json_decode($r['embedding'], true) : null;
        }
    }
    $stmt->close();
    return $docs;
}

// Evaluate using PDF (+ optional title/abstract). Returns array of column => value, or null on failure.
function evalFromPdf($conn, $ip_id, $classification, $pdfPath, $title = '', $abstract = '') {
    $docs = getReferenceDocs($conn, $ip_id, $classification);
    $post = ['file' => new CURLFile(realpath($pdfPath), 'application/pdf', basename($pdfPath))];

    if (trim($abstract) !== '') $post['abstract'] = $abstract;
    if (trim($title) !== '')    $post['title'] = $title;

    foreach ($docs['abstracts'] as $i => $t) $post["existing_abstracts[$i]"] = $t;
    foreach ($docs['titles'] as $i => $t)    $post["existing_titles[$i]"] = $t;

    $cached = false;
    foreach ($docs['embeddings'] as $i => $emb) {
        if ($emb !== null) {
            $post["existing_embeddings[$i]"] = json_encode($emb);
            $cached = true;
        } else {
            $post["existing_embeddings[$i]"] = "";
        }
    }
    if ($cached) $post['use_cached_embeddings'] = 'true';

    $ch = curl_init("http://127.0.0.1:5000/predict-pdf");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_TIMEOUT        => 120,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_errno($ch) ? curl_error($ch) : null;
    curl_close($ch);

    if ($err) {
        error_log("process_update.php predict-pdf cURL error: $err");
        return null;
    }

    $r = json_decode($resp, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($r) || ($r['status'] ?? '') !== 'Success') {
        error_log("process_update.php predict-pdf invalid response: " . substr((string)$resp, 0, 500));
        return null;
    }

    return [
        'similarity_score'   => (float)($r['similarity_score'] ?? 0.0),
        'readiness_score'    => (float)($r['readiness_score'] ?? 0.0),
        'embedding'          => json_encode($r['new_document_embedding'] ?? []),
        'full_text'          => $r['extracted_text'] ?? '',
        'matched_sentences'  => json_encode($r['matched_sentences'] ?? []),
        'most_similar_title' => $r['most_similar_title'] ?? null,
    ];
}

// Evaluate using abstract only (used when there is no usable PDF)
function evalFromAbstract($conn, $ip_id, $classification, $title, $abstract) {
    $docs = getReferenceDocs($conn, $ip_id, $classification);

    $ch = curl_init("http://127.0.0.1:5000/predict");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'title'               => $title,
            'description'         => $abstract,
            'existing_abstracts'  => $docs['abstracts'],
            'existing_embeddings' => $docs['embeddings'],
        ]),
        CURLOPT_TIMEOUT        => 60,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_errno($ch) ? curl_error($ch) : null;
    curl_close($ch);

    if ($err) {
        error_log("process_update.php predict cURL error: $err");
        return null;
    }

    $r = json_decode($resp, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($r) || ($r['status'] ?? '') !== 'Success') {
        error_log("process_update.php predict invalid response: " . substr((string)$resp, 0, 500));
        return null;
    }

    return [
        'similarity_score' => (float)($r['similarity_score'] ?? 0.0),
        'readiness_score'  => (float)($r['readiness_score'] ?? 0.0),
        'embedding'        => json_encode($r['new_document_embedding'] ?? []),
    ];
}

// Append evaluation columns to the UPDATE builder
function pushEval(array $eval, array &$updates, array &$params, string &$types) {
    foreach ($eval as $col => $val) {
        $updates[] = "$col = ?";
        $params[]  = $val;
        $types    .= in_array($col, ['similarity_score', 'readiness_score']) ? 'd' : 's';
    }
    
    // CLEAR highlighted_pdf when ML analysis changes
    // (because matched_sentences changed, so old highlights are invalid)
    $updates[] = "highlighted_pdf = NULL";
    $updates[] = "highlights_updated_at = NULL";
    // IMPORTANT: Also clear chairperson highlights since they're for the old PDF
    $updates[] = "chairperson_highlights = NULL";
}

date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip_id = (int)($_POST['ip_id'] ?? 0);
    $title = $_POST['title'] ?? '';
    $abstract = $_POST['abstract'] ?? '';
    $classification = $_POST['classification'] ?? '';
    $date_submitted_to_ipophil = !empty($_POST['date_submitted_to_ipophil']) ? $_POST['date_submitted_to_ipophil'] : null;

    $expiration_date = calculateExpiration($classification, $date_submitted_to_ipophil);

    // -------------------- Handle file uploads --------------------
    $fields = ['endorsement_letter', 'application_form', 'application_fee', 'issued_certificate', 'project_file'];
    $updates = [];
    $params  = [];
    $types   = "";
    $pdfText = '';

    $project_file_reuploaded = false;
    $new_project_file_path = null;
    $file_hash = null;
    $hash_match = null;

    foreach ($fields as $field) {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {

            $filename = basename($_FILES[$field]['name']);
            $filePath = 'uploads/' . $filename;
            move_uploaded_file($_FILES[$field]['tmp_name'], $filePath);

            $updates[] = "$field = ?";
            $params[]  = $filename;
            $types    .= "s";

            if ($field === 'project_file') {
                $project_file_reuploaded = true;
                $new_project_file_path = $filePath;

                // Compute file hash for duplicate detection
                if (file_exists($filePath)) {
                    $file_hash = hash_file('sha256', $filePath);

                    // Check if this exact file exists in database
                    $hashStmt = $conn->prepare("
                        SELECT title, full_text, embedding, similarity_score, readiness_score,
                               matched_sentences, most_similar_title
                        FROM intellectual_properties
                        WHERE file_hash = ? AND ip_id != ? AND deleted_at IS NULL
                        LIMIT 1
                    ");
                    $hashStmt->bind_param("si", $file_hash, $ip_id);
                    $hashStmt->execute();
                    $hashResult = $hashStmt->get_result();
                    $hash_match = $hashResult->fetch_assoc();
                    $hashStmt->close();

                    // Update file_hash in database
                    $updates[] = "file_hash = ?";
                    $params[]  = $file_hash;
                    $types    .= "s";

                    error_log("UPDATE: FILE_HASH computed: " . $file_hash . " | MATCH: " . ($hash_match ? 'YES' : 'NO'));
                }
            }

            if ($field === 'application_form') {
                $pdfText = extractTextFromPDF($filePath);
            }
        }
    }

    if (!empty($title)) {
        $updates[] = "title = ?";
        $params[]  = $title;
        $types    .= "s";
    }

    $authors = $_POST['authors'] ?? [];
    if (!is_array($authors)) $authors = [$authors];
    $authors = array_filter(array_map('trim', $authors), fn($a) => $a !== '');
    if (!empty($authors)) {
        $authorsList = implode(", ", $authors);
        $updates[] = "authors = ?";
        $params[]  = $authorsList;
        $types    .= "s";
    }

    if ($date_submitted_to_ipophil !== null) {
        $updates[] = "date_submitted_to_ipophil = ?";
        $params[]  = $date_submitted_to_ipophil;
        $types    .= "s";
    }
    if ($expiration_date !== null) {
        $updates[] = "expiration_date = ?";
        $params[]  = $expiration_date;
        $types    .= "s";
    }

    // --- Classification ---
    if (!empty($classification)) {
        $updates[] = "classification = ?";
        $params[]  = $classification;
        $types    .= "s";
    }

    // --- Abstract ---
    if (isset($_POST['abstract'])) {
        $updates[] = "abstract = ?";
        $params[]  = $abstract;
        $types    .= "s";
    }

    // --- Applicant Name ---
    if (!empty($_POST['applicant_name'])) {
        $updates[] = "applicant_name = ?";
        $params[]  = trim($_POST['applicant_name']);
        $types    .= "s";
    }

    // --- Author Email ---
    if (isset($_POST['email'])) {
        $updates[] = "email = ?";
        $params[]  = trim($_POST['email']);
        $types    .= "s";
    }

    // --- Campus ---
    if (!empty($_POST['campus_id'])) {
        $updates[] = "campus_id = ?";
        $params[]  = (int)$_POST['campus_id'];
        $types    .= "i";
    }

    // --- Department ---
    if (!empty($_POST['department_id'])) {
        $updates[] = "department_id = ?";
        $params[]  = (int)$_POST['department_id'];
        $types    .= "i";
    }

    // --- Date Submitted to ITSO ---
    $date_submitted_to_itso = !empty($_POST['date_submitted_to_itso']) ? $_POST['date_submitted_to_itso'] : null;
    if ($date_submitted_to_itso !== null) {
        $updates[] = "date_submitted_to_itso = ?";
        $params[]  = $date_submitted_to_itso;
        $types    .= "s";
    }

    // --- Submitted to IPOPHIL checkbox ---
    $submitted_flag = isset($_POST['submitted_to_ipophil']) ? 1 : 0;
    $updates[] = "submitted = ?";
    $params[]  = $submitted_flag;
    $types    .= "i";

    // --- Fetch current record (status, project_file, abstract) ---
    $stmt_check = $conn->prepare("SELECT status, project_file, abstract FROM intellectual_properties WHERE ip_id = ?");
    $stmt_check->bind_param("i", $ip_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $row = $result_check->fetch_assoc();
    $stmt_check->close();
    $current_status = $row['status'] ?? '';
    $existing_project_file = $row['project_file'] ?? '';
    $old_abstract = trim($row['abstract'] ?? '');

    // --- VALIDATION: Abstract required if there is no Project File (existing or new) ---
    $has_existing_project_file = !empty($existing_project_file)
        && $existing_project_file !== '0'
        && $existing_project_file !== 'X';

    $has_project_file = $project_file_reuploaded || $has_existing_project_file;

    if (!$has_project_file && trim($abstract) === '') {
        echo "<script>
            alert('Abstract is required when there is no Project File (PDF). Please provide an abstract or upload a Project File.');
            window.history.back();
        </script>";
        exit;
    }

    // CLEAR highlighted_pdf when new project_file is uploaded
    // Add this AFTER all field updates to ensure it's in the UPDATE query
    if ($project_file_reuploaded) {
        $updates[] = "highlighted_pdf = NULL";
        $updates[] = "highlights_updated_at = NULL";
        // ALSO clear old ML data since it's for the old PDF
        $updates[] = "matched_sentences = NULL";
        $updates[] = "similarity_score = 0";
        $updates[] = "readiness_score = 0";
        // IMPORTANT: Clear chairperson highlights too! (they're for the OLD PDF)
        $updates[] = "chairperson_highlights = NULL";
        error_log("CLEARING highlighted_pdf, ML data, AND chairperson_highlights - new project_file uploaded");
    }

    // --- STATUS RULE ---
    if (strtolower($current_status) === 'for revision') {
        $updates[] = "status = ?";
        $params[]  = 'Pending';
        $types    .= "s";
        $updates[] = "remarks = ?";
        $params[]  = '';
        $types    .= "s";
    }

    // -------------------- RE-EVALUATION --------------------
    // Triggered only when the abstract changed or a new Project File was uploaded.
    $abstract_changed = trim($abstract) !== $old_abstract;
    $needs_reeval     = $project_file_reuploaded || $abstract_changed;
    $reeval_failed    = false;

    if ($needs_reeval) {
        $eval = null;

        // Pick the PDF to use: the newly uploaded one, otherwise the existing one (PDF only)
        $pdf_path = null;
        if ($project_file_reuploaded && $new_project_file_path) {
            $pdf_path = $new_project_file_path;
        } elseif ($has_existing_project_file) {
            $candidate = 'uploads/' . basename($existing_project_file);
            if (is_file($candidate) && strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) === 'pdf') {
                $pdf_path = $candidate;
            }
        }

        if ($pdf_path) {
            // Reuse a duplicate file's analysis only if the PDF is the only thing that changed
            if ($hash_match && $project_file_reuploaded && !$abstract_changed) {
                error_log("UPDATE: Reusing ML analysis from matched file hash");
                $eval = [
                    'similarity_score'   => (float)($hash_match['similarity_score'] ?? 0.0),
                    'readiness_score'    => (float)($hash_match['readiness_score'] ?? 0.0),
                    'embedding'          => $hash_match['embedding'] ?? json_encode([]),
                    'full_text'          => $hash_match['full_text'] ?? '',
                    'matched_sentences'  => $hash_match['matched_sentences'] ?? json_encode([]),
                    'most_similar_title' => $hash_match['most_similar_title'] ?? null,
                ];
            } else {
                $eval = evalFromPdf($conn, $ip_id, $classification, $pdf_path, $title, $abstract);
            }
        } else {
            // No usable PDF (none, or ZIP): evaluate by abstract
            $eval = evalFromAbstract($conn, $ip_id, $classification, $title, $abstract);
        }

        if ($eval) {
            pushEval($eval, $updates, $params, $types);
        } else {
            // Existing scores in the DB stay untouched
            $reeval_failed = true;
        }
    }

    // -------------------- Update Database --------------------
    if (!empty($updates)) {
        $update_sql = "UPDATE intellectual_properties SET " . implode(', ', $updates) . " WHERE ip_id = ?";
        $stmt = $conn->prepare($update_sql);
        $types .= "i";
        $params[] = $ip_id;
        $stmt->bind_param($types, ...$params);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = $reeval_failed
                ? "Application updated, but the re-evaluation failed. Scores were not refreshed. Please try again."
                : ($needs_reeval ? "Application updated and re-evaluated!" : "Application updated successfully!");
            header("Location: index.php?page=coord_content");
            exit;
        } else {
            error_log("process_update.php DB error: " . $stmt->error);
            die("Error updating record. Please try again.");
        }
    } else {
        echo "<script>
            alert('No updates made.');
            window.history.back();
        </script>";
        exit;
    }

} else {
    echo "Invalid request.";
}