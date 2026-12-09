<?php
session_start();
include '../db_connect.php';

header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

try {
    if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['Chairperson', 'Director'], true)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
        exit();
    }

    $currentRole = $_SESSION['role'];
    $currentCampusId = $_SESSION['campus_id'] ?? null;

    // Validate required fields (campus_id/department_id ay OPTIONAL na ngayon —
    // pwede itong iwang blangko, magiging NULL sa database)
    $ip_id = $_POST['ip_id'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $abstract = trim($_POST['abstract'] ?? '');
    $authors = trim($_POST['authors'] ?? '');
    $classification = $_POST['classification'] ?? '';
    $applicant_name = trim($_POST['applicant_name'] ?? '');

    if (empty($ip_id) || empty($title) || empty($authors) || empty($classification) || empty($applicant_name)) {
        echo json_encode(['success' => false, 'message' => 'Required fields are missing']);
        exit();
    }

    // Campus/Department: blangko sa form = NULL sa database
    $campus_id_post = (!empty($_POST['campus_id'])) ? (int)$_POST['campus_id'] : null;

    // ---- SECURITY CHECK: verify na existing ang application, AT kung Chairperson,
    // dapat kabilang sa sarili niyang campus OR (NULL campus pero submitter from their campus) ----
    $checkStmt = $conn->prepare("
        SELECT ip.ip_id, ip.campus_id, ip.created_by_user_id, u.campus_id as submitter_campus_id 
        FROM intellectual_properties ip
        LEFT JOIN users u ON ip.created_by_user_id = u.id
        WHERE ip.ip_id = ?
    ");
    $checkStmt->bind_param("i", $ip_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $existingApp = $checkResult->fetch_assoc();
    $checkStmt->close();

    if (!$existingApp) {
        echo json_encode(['success' => false, 'message' => 'Application not found']);
        exit();
    }

    if ($currentRole === 'Chairperson') {
        if (empty($currentCampusId)) {
            echo json_encode(['success' => false, 'message' => 'No campus assigned to your account.']);
            exit();
        }
        
        // Allow edit if:
        // 1. Application campus matches chairperson's campus, OR
        // 2. Application has NULL campus but submitter is from chairperson's campus
        $appCampusId = $existingApp['campus_id'];
        $submitterCampusId = $existingApp['submitter_campus_id'];
        
        $hasAccess = false;
        if ($appCampusId !== null && (int)$appCampusId === (int)$currentCampusId) {
            $hasAccess = true; // Case 1: campus matches
        } elseif ($appCampusId === null && $submitterCampusId !== null && (int)$submitterCampusId === (int)$currentCampusId) {
            $hasAccess = true; // Case 2: NULL campus but submitter from their campus
        }
        
        if (!$hasAccess) {
            echo json_encode(['success' => false, 'message' => 'Access denied. You can only edit applications within your own campus.']);
            exit();
        }

        // Bonus: pigilan din na "ilipat" ng Chairperson ang application papunta sa ibang campus
        if ($campus_id_post !== null && (int)$campus_id_post !== (int)$currentCampusId) {
            echo json_encode(['success' => false, 'message' => 'You cannot reassign this application to a different campus.']);
            exit();
        }
    }

    // Get optional fields
    $email = trim($_POST['email'] ?? '');
    $department_id = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;

    // For dates, keep the existing value if empty is submitted
    // First, get the current values from database
    $currentStmt = $conn->prepare("SELECT date_submitted_to_itso, date_submitted_to_ipophil FROM intellectual_properties WHERE ip_id = ?");
    $currentStmt->bind_param("i", $ip_id);
    $currentStmt->execute();
    $currentResult = $currentStmt->get_result();
    $currentData = $currentResult->fetch_assoc();
    $currentStmt->close();

    // Use submitted value if provided, otherwise keep current value
    $date_submitted_to_itso = !empty($_POST['date_submitted_to_itso']) ? $_POST['date_submitted_to_itso'] : $currentData['date_submitted_to_itso'];
    $date_submitted_to_ipophil = !empty($_POST['date_submitted_to_ipophil']) ? $_POST['date_submitted_to_ipophil'] : $currentData['date_submitted_to_ipophil'];
    $submitted = isset($_POST['submitted_to_ipophil']) ? 1 : 0;

    // Handle file uploads
    $uploadDir = '../uploads/';
    $fileFields = ['application_form', 'project_file', 'endorsement_letter', 'application_fee', 'issued_certificate'];
    $uploadedFiles = [];

    foreach ($fileFields as $field) {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
            $tmpName = $_FILES[$field]['tmp_name'];
            $originalName = basename($_FILES[$field]['name']);
            
            // Validate MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $tmpName);
            finfo_close($finfo);
            
            $allowed_mimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'image/jpeg',
                'image/png'
            ];
            
            if (!in_array($mime, $allowed_mimes)) {
                throw new Exception("Invalid file type for $field. Only PDF, DOC, DOCX, JPG, PNG allowed.");
            }
            
            // Validate file extension
            $fileExtension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $allowed_extensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
            
            if (!in_array($fileExtension, $allowed_extensions)) {
                throw new Exception("Invalid file extension for $field.");
            }
            
            // Validate file size (10MB max)
            if ($_FILES[$field]['size'] > 10485760) {
                throw new Exception("File $field is too large. Maximum 10MB allowed.");
            }
            
            $newFileName = time() . '_' . substr(md5(uniqid()), 0, 20) . '.' . $fileExtension;
            $targetPath = $uploadDir . $newFileName;

            if (in_array($field, ['application_form', 'project_file', 'endorsement_letter'])) {
                if (strtolower($fileExtension) !== 'pdf') {
                    echo json_encode(['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' must be a PDF file']);
                    exit();
                }
            }

            if (move_uploaded_file($tmpName, $targetPath)) {
                $uploadedFiles[$field] = $newFileName;
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to upload ' . str_replace('_', ' ', $field)]);
                exit();
            }
        }
    }

    $sql = "UPDATE intellectual_properties SET 
        title = ?,
        abstract = ?,
        authors = ?,
        email = ?,
        classification = ?,
        applicant_name = ?,
        campus_id = ?,
        department_id = ?,
        date_submitted_to_itso = ?,
        date_submitted_to_ipophil = ?,
        submitted = ?";

    if (isset($uploadedFiles['application_form'])) $sql .= ", application_form = ?";
    if (isset($uploadedFiles['project_file'])) $sql .= ", project_file = ?";
    if (isset($uploadedFiles['endorsement_letter'])) $sql .= ", endorsement_letter = ?";
    if (isset($uploadedFiles['application_fee'])) $sql .= ", application_fee = ?";
    if (isset($uploadedFiles['issued_certificate'])) $sql .= ", issued_certificate = ?";

    $sql .= ", updated_at = NOW() WHERE ip_id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database prepare error: ' . $conn->error]);
        exit();
    }

    $params = [
        $title,
        $abstract,
        $authors,
        $email,
        $classification,
        $applicant_name,
        $campus_id_post,
        $department_id,
        $date_submitted_to_itso,
        $date_submitted_to_ipophil,
        (int)$submitted
    ];
    $types = 'ssssssiissi';

    if (isset($uploadedFiles['application_form'])) { $params[] = $uploadedFiles['application_form']; $types .= 's'; }
    if (isset($uploadedFiles['project_file'])) { $params[] = $uploadedFiles['project_file']; $types .= 's'; }
    if (isset($uploadedFiles['endorsement_letter'])) { $params[] = $uploadedFiles['endorsement_letter']; $types .= 's'; }
    if (isset($uploadedFiles['application_fee'])) { $params[] = $uploadedFiles['application_fee']; $types .= 's'; }
    if (isset($uploadedFiles['issued_certificate'])) { $params[] = $uploadedFiles['issued_certificate']; $types .= 's'; }

    $params[] = (int)$ip_id;
    $types .= 'i';

    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Application updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Execute error: ' . $stmt->error]);
    }

    $stmt->close();
    $conn->close();

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Exception: ' . $e->getMessage()]);
}