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
error_log("Admin Dashboard Realtime: Request received from " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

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

// --- Campus scoping (Chairperson lang, Director makikita lahat) ---
$currentCampusId = $_SESSION['campus_id'] ?? null;
$campusFilterSql = "";
if ($_SESSION['role'] === 'Chairperson' && !empty($currentCampusId)) {
    // Include applications where campus matches OR (campus is NULL but submitter is from chairperson's campus)
    $campusFilterSql = " AND (campus_id = " . (int)$currentCampusId . " 
                         OR (campus_id IS NULL AND created_by_user_id IN (SELECT id FROM users WHERE campus_id = " . (int)$currentCampusId . ")))";
}

// --- Statistics ---
$approved_count = 0;
$result_approved = $conn->query("SELECT COUNT(*) as approved_count FROM intellectual_properties WHERE status = 'Completed' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_approved && $result_approved->num_rows > 0) {
    $approved_count = $result_approved->fetch_assoc()['approved_count'];
}

$pending_count = 0;
$result_pending = $conn->query("SELECT COUNT(*) as pending_count FROM intellectual_properties WHERE status = 'Pending' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_pending && $result_pending->num_rows > 0) {
    $pending_count = $result_pending->fetch_assoc()['pending_count'];
}

$ongoing_count = 0;
$result_ongoing = $conn->query("SELECT COUNT(*) as ongoing_count FROM intellectual_properties WHERE status = 'Ongoing' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_ongoing && $result_ongoing->num_rows > 0) {
    $ongoing_count = $result_ongoing->fetch_assoc()['ongoing_count'];
}

$all_count = 0;
$result_all = $conn->query("SELECT COUNT(*) as all_count FROM intellectual_properties WHERE tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_all && $result_all->num_rows > 0) {
    $all_count = $result_all->fetch_assoc()['all_count'];
}

// Calculate approval rate
$totalSubmissions = $all_count;
$totalApproved = $approved_count;
$averageApprovalRate = ($totalSubmissions > 0) ? round(($totalApproved / $totalSubmissions) * 100, 1) : 0;

// Return JSON response
echo json_encode([
    'success' => true,
    'timestamp' => date('Y-m-d H:i:s'),
    'counts' => [
        'all' => $all_count,
        'approved' => $approved_count,
        'pending' => $pending_count,
        'ongoing' => $ongoing_count,
        'approval_rate' => $averageApprovalRate
    ]
]);
?>
