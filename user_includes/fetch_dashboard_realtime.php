<?php
// PRODUCTION: Disable error display for JSON API endpoint
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error_log.txt');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable error logging for debugging
error_log("Coordinator Dashboard Realtime: Request received from " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

include __DIR__ . '/../db_connect.php';

// Set JSON header
header('Content-Type: application/json');

// Check if database connection exists
if (!isset($conn) || $conn->connect_error) {
    echo json_encode([
        'success' => false,
        'error' => 'Database connection failed'
    ]);
    exit;
}

// ---- Coordinator filters ----
$role = $_SESSION['role'] ?? '';
$department_id = $_SESSION['department_id'] ?? '';
$campus_id = $_SESSION['campus_id'] ?? '';
$user_id = $_SESSION['user_id'] ?? null;

// Helper function to bind coordinator filter params (same logic as coord_dashboard.php)
function bindCoordFilter($stmt, $department_id, $campus_id, $user_id, $prefixParams = []) {
    $params = $prefixParams;
    $types = str_repeat('i', count($prefixParams));

    if (!empty($department_id)) {
        $params[] = $department_id;
        $types .= 'i';
    }
    if (!empty($campus_id)) {
        $params[] = $campus_id;
        $types .= 'i';
    }
    if ($user_id && (!empty($department_id) || !empty($campus_id))) {
        $params[] = $user_id;
        $types .= 'i';
    } elseif ($user_id && empty($department_id) && empty($campus_id)) {
        $params[] = $user_id;
        $types .= 'i';
    }

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    return !empty($params);
}

// Build filter SQL for Coordinator (same logic as coord_dashboard.php)
$hasFilter = ($role === 'Coordinator');
if ($role === 'Coordinator') {
    $dept_campus_conditions = [];
    if (!empty($department_id)) $dept_campus_conditions[] = "department_id = ?";
    if (!empty($campus_id)) $dept_campus_conditions[] = "campus_id = ?";

    if (!empty($dept_campus_conditions) && $user_id) {
        $filter_sql = " AND ((" . implode(" AND ", $dept_campus_conditions) . ") OR created_by_user_id = ?)";
    } elseif (!empty($dept_campus_conditions)) {
        $filter_sql = " AND (" . implode(" AND ", $dept_campus_conditions) . ")";
    } elseif ($user_id) {
        $filter_sql = " AND created_by_user_id = ?";
    } else {
        $filter_sql = "";
        $hasFilter = false;
    }
} else {
    $filter_sql = "";
    $hasFilter = false;
}

// ---- Status counts ----
$status_counts = [
    'Pending' => 0,
    'Ongoing' => 0,
    'Completed' => 0,
    'For Revision' => 0,
    'Total' => 0,
    'CompletedThisMonth' => 0
];

$sql = "SELECT status, COUNT(*) AS cnt 
        FROM intellectual_properties 
        WHERE deleted_at IS NULL
        {$filter_sql} 
        GROUP BY status";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $status = $r['status'];
    $cnt = (int)$r['cnt'];
    if (isset($status_counts[$status])) {
        $status_counts[$status] = $cnt;
    }
}
$stmt->close();

// Total IPs
$sql = "SELECT COUNT(*) AS cnt FROM intellectual_properties WHERE deleted_at IS NULL {$filter_sql}";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
$status_counts['Total'] = (int)($res->fetch_assoc()['cnt'] ?? 0);
$stmt->close();

// ---- Completed This Month ----
$sql = "SELECT COUNT(*) AS cnt 
        FROM intellectual_properties 
        WHERE status = 'Completed'
          AND YEAR(date_submitted_to_itso) = YEAR(CURDATE())
          AND MONTH(date_submitted_to_itso) = MONTH(CURDATE())
          AND deleted_at IS NULL
          {$filter_sql}";
$stmt = $conn->prepare($sql);
if ($hasFilter) {
    bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
}
$stmt->execute();
$res = $stmt->get_result();
$status_counts['CompletedThisMonth'] = (int)($res->fetch_assoc()['cnt'] ?? 0);
$stmt->close();

// ---- Fetch "For Revision" applications list ----
$for_revision_list = [];
$sql_revision_list = "SELECT tracking_id, title, status, date_submitted_to_itso
                      FROM intellectual_properties 
                      WHERE status = 'For Revision' AND deleted_at IS NULL {$filter_sql}
                      ORDER BY date_submitted_to_itso DESC
                      LIMIT 10";
$stmt = $conn->prepare($sql_revision_list);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $for_revision_list[] = [
        'tracking_id' => $r['tracking_id'],
        'title' => $r['title'],
        'status' => $r['status'],
        'date' => date("M d, Y", strtotime($r['date_submitted_to_itso']))
    ];
}
$stmt->close();

// ---- Recent notifications ----
$recent_notifications = [];
$notif_filter_sql = "";
if (!empty($department_id)) {
    $notif_filter_sql = " AND department_id = ?";
}

$sql = "SELECT id, title, message, created_at 
        FROM notifications 
        WHERE 1=1 {$notif_filter_sql}
        ORDER BY created_at DESC 
        LIMIT 3";
$stmt = $conn->prepare($sql);
if (!empty($department_id)) {
    $stmt->bind_param('i', $department_id);
}
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $recent_notifications[] = $r;
$stmt->close();

// ---- Recent IP submissions (ordered by updated_at para makita yung status changes) ----
$recent_ips = [];
$sql = "SELECT ip_id, tracking_id, title, applicant_name, date_submitted_to_itso, status, updated_at
        FROM intellectual_properties 
        WHERE deleted_at IS NULL {$filter_sql} 
        ORDER BY updated_at DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $recent_ips[] = $r;
$stmt->close();

// ---- Combine into unified activity feed ----
$activities = [];
foreach ($recent_notifications as $n) {
    $activities[] = [
        'type' => 'notification',
        'title' => $n['title'],
        'message' => $n['message'],
        'date' => $n['created_at']
    ];
}
foreach ($recent_ips as $ip) {
    $activities[] = [
        'type' => 'ip_submission',
        'title' => $ip['title'],
        'message' => $ip['applicant_name'] . ' — ' . $ip['status'],
        'date' => $ip['updated_at'] ?? $ip['date_submitted_to_itso'] ?? date('Y-m-d H:i:s')
    ];
}
usort($activities, fn($a, $b) => strtotime($b['date']) - strtotime($a['date']));
$activities = array_slice($activities, 0, 5);

// Return JSON response
echo json_encode([
    'success' => true,
    'timestamp' => date('Y-m-d H:i:s'),
    'counts' => $status_counts,
    'for_revision_list' => $for_revision_list,
    'recent_activity' => $activities
]);
?>