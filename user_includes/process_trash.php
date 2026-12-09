<?php
// SIGURADUHIN: WALANG SINGLE SPACE BAGO ITONG <?php
// I-off muna ang lahat ng error display para hindi makasira ang JSON
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ob_start();

// Force start session nang walang warning
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Validation muna bago mag proceed
if (!isset($_SESSION['role'])) {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Session expired.']);
    exit();
}

// I-try ang database connection
if (!file_exists('../db_connect.php')) {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'DB File Missing']);
    exit();
}

include '../db_connect.php';
header('Content-Type: application/json');

function sendResponse($success, $message) {
    // Ililinis muna lahat ng nakolektang HTML errors bago mag send ng JSON
    if (ob_get_level()) {
        ob_end_clean();
    }
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}

try {
    $action = $_POST['action'] ?? '';

    if ($action === 'soft_delete') {
        $ip_id = (int)$_POST['ip_id'];
        
        $stmt = $conn->prepare("UPDATE intellectual_properties SET deleted_at = NOW() WHERE ip_id = ?");
        if (!$stmt) sendResponse(false, "DB Prepare Error");
        $stmt->bind_param("i", $ip_id);
        
        if ($stmt->execute()) {
            sendResponse(true, "Deleted");
        } else {
            sendResponse(false, "Execute Failed");
        }
        $stmt->close();

    } elseif ($action === 'restore') {
        $rawIds = $_POST['ip_ids'] ?? '[]';
        $ip_ids = is_array($rawIds) ? $rawIds : json_decode(stripslashes($rawIds), true);
        
        if (empty($ip_ids) || !is_array($ip_ids)) {
            sendResponse(false, 'No items selected');
        }

        $safe_ids = array_map('intval', $ip_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));
        $types = str_repeat('i', count($safe_ids));
        
        $stmt = $conn->prepare("UPDATE intellectual_properties SET deleted_at = NULL WHERE ip_id IN ($placeholders)");
        if (!$stmt) sendResponse(false, "DB Error");
        $stmt->bind_param($types, ...$safe_ids);
        
        if ($stmt->execute()) {
            sendResponse(true, 'Items restored.');
        } else {
            sendResponse(false, "Restore Failed");
        }
        $stmt->close();

    } elseif ($action === 'permanent_delete') {
        $rawIds = $_POST['ip_ids'] ?? '[]';
        $ip_ids = is_array($rawIds) ? $rawIds : json_decode(stripslashes($rawIds), true);
        
        if (empty($ip_ids) || !is_array($ip_ids)) {
            sendResponse(false, 'No items selected');
        }

        $safe_ids = array_map('intval', $ip_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));
        $types = str_repeat('i', count($safe_ids));
        
        $stmt = $conn->prepare("SELECT endorsement_letter, application_form, application_fee, issued_certificate, project_file FROM intellectual_properties WHERE ip_id IN ($placeholders)");
        $stmt->bind_param($types, ...$safe_ids);
        $stmt->execute();
        $res = $stmt->get_result();
        
        while ($file = $res->fetch_assoc()) {
            foreach ($file as $f) {
                if ($f && $f !== '0' && $f !== 'X') {
                    $path = 'uploads/' . $f; 
                    if (file_exists($path)) @unlink($path);
                }
            }
        }
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM intellectual_properties WHERE ip_id IN ($placeholders)");
        $stmt->bind_param($types, ...$safe_ids);
        
        if ($stmt->execute()) {
            sendResponse(true, 'Permanently deleted.');
        } else {
            sendResponse(false, "Delete Failed");
        }
        $stmt->close();
    } else {
        sendResponse(false, 'Invalid action');
    }

} catch (Exception $e) {
    sendResponse(false, 'System Error: ' . $e->getMessage());
}

if (isset($conn) && $conn) $conn->close();
?>