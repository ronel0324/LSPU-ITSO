<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function sendResponse($success, $message) {
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}

$role = $_SESSION['role'] ?? '';

// --- Chairperson at Director lang ang pwedeng gumamit nito ---
if (!in_array($role, ['Chairperson', 'Director'], true)) {
    sendResponse(false, 'Session expired or unauthorized.');
}

// --- Chairperson: kailangan may campus_id ---
if ($role === 'Chairperson' && empty($_SESSION['campus_id'])) {
    sendResponse(false, 'Session expired or unauthorized.');
}

if (!file_exists('../db_connect.php')) {
    sendResponse(false, 'DB File Missing');
}

include '../db_connect.php';

/**
 * Ibinabalik ang tamang WHERE condition + extra bind param(s)
 * base sa role ng naka-login na user.
 *
 * - Chairperson: makikita/ma-manage LANG ang applications na tugma
 *   sa sarili niyang campus_id.
 * - Director: FULL OVERRIDE — makikita/ma-manage ang applications
 *   ng LAHAT ng campus, walang restriction.
 */
function getScopeCondition($role) {
    if ($role === 'Director') {
        return [
            'sql' => "1=1",
            'extraTypes' => '',
            'extraParams' => []
        ];
    }
    // Chairperson
    $campus_id = $_SESSION['campus_id'];
    return [
        'sql' => "campus_id = ?",
        'extraTypes' => 'i',
        'extraParams' => [$campus_id]
    ];
}

try {
    $action = $_POST['action'] ?? '';
    $scope = getScopeCondition($role);

    if ($action === 'soft_delete') {
        $ip_id = (int)$_POST['ip_id'];

        $sql = "UPDATE intellectual_properties SET deleted_at = NOW() 
                WHERE ip_id = ? AND {$scope['sql']}";
        $stmt = $conn->prepare($sql);
        if (!$stmt) sendResponse(false, "DB Prepare Error");

        $types = 'i' . $scope['extraTypes'];
        $params = array_merge([$ip_id], $scope['extraParams']);
        $stmt->bind_param($types, ...$params);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                sendResponse(true, "Deleted");
            } else {
                $msg = $role === 'Director'
                    ? "Not found"
                    : "Not found or not in your campus";
                sendResponse(false, $msg);
            }
        } else {
            sendResponse(false, "Execute Failed");
        }
        $stmt->close();

    } elseif ($action === 'restore') {
        $rawIds = $_POST['ip_ids'] ?? '[]';
        $ip_ids = is_array($rawIds) ? $rawIds : json_decode(stripslashes($rawIds), true);
        if (empty($ip_ids) || !is_array($ip_ids)) sendResponse(false, 'No items selected');

        $safe_ids = array_map('intval', $ip_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));

        $sql = "UPDATE intellectual_properties SET deleted_at = NULL 
                WHERE ip_id IN ($placeholders) AND {$scope['sql']}";
        $stmt = $conn->prepare($sql);
        if (!$stmt) sendResponse(false, "DB Error");

        $types = str_repeat('i', count($safe_ids)) . $scope['extraTypes'];
        $params = array_merge($safe_ids, $scope['extraParams']);
        $stmt->bind_param($types, ...$params);

        if ($stmt->execute()) sendResponse(true, 'Items restored.');
        else sendResponse(false, "Restore Failed");
        $stmt->close();

    } elseif ($action === 'permanent_delete') {
        $rawIds = $_POST['ip_ids'] ?? '[]';
        $ip_ids = is_array($rawIds) ? $rawIds : json_decode(stripslashes($rawIds), true);
        if (empty($ip_ids) || !is_array($ip_ids)) sendResponse(false, 'No items selected');

        $safe_ids = array_map('intval', $ip_ids);
        $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));

        $types = str_repeat('i', count($safe_ids)) . $scope['extraTypes'];
        $params = array_merge($safe_ids, $scope['extraParams']);

        $selectSql = "SELECT endorsement_letter, application_form, application_fee, issued_certificate, project_file 
                       FROM intellectual_properties 
                       WHERE ip_id IN ($placeholders) AND {$scope['sql']}";
        $stmt = $conn->prepare($selectSql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($file = $res->fetch_assoc()) {
            foreach ($file as $f) {
                if ($f && $f !== '0' && $f !== 'X') {
                    $path = '../uploads/' . $f;
                    if (file_exists($path)) @unlink($path);
                }
            }
        }
        $stmt->close();

        $deleteSql = "DELETE FROM intellectual_properties 
                       WHERE ip_id IN ($placeholders) AND {$scope['sql']}";
        $stmt = $conn->prepare($deleteSql);
        $stmt->bind_param($types, ...$params);

        if ($stmt->execute()) sendResponse(true, 'Permanently deleted.');
        else sendResponse(false, "Delete Failed");
        $stmt->close();
    } else {
        sendResponse(false, 'Invalid action');
    }

} catch (Exception $e) {
    sendResponse(false, 'System Error: ' . $e->getMessage());
}

if (isset($conn) && $conn) $conn->close();