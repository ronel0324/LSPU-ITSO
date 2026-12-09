<?php
// PRODUCTION: Disable error display for JSON API endpoint
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error_log.txt');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../db_connect.php';

// Set JSON header
header('Content-Type: application/json');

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

$rejected_count = 0;
$result_rejected = $conn->query("SELECT COUNT(*) as rejected_count FROM intellectual_properties WHERE status = 'Pending' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_rejected && $result_rejected->num_rows > 0) {
    $rejected_count = $result_rejected->fetch_assoc()['rejected_count'];
}

$ongoing_count = 0;
$result_ongoing = $conn->query("SELECT COUNT(*) as ongoing_count FROM intellectual_properties WHERE status = 'Ongoing' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_ongoing && $result_ongoing->num_rows > 0) {
    $ongoing_count = $result_ongoing->fetch_assoc()['ongoing_count'];
}

$for_revision_count = 0;
$result_for_revision = $conn->query("SELECT COUNT(*) as for_revision_count FROM intellectual_properties WHERE status = 'For Revision' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
if ($result_for_revision && $result_for_revision->num_rows > 0) {
    $for_revision_count = $result_for_revision->fetch_assoc()['for_revision_count'];
}

$user_count = 0;
$result_users = $conn->query("SELECT COUNT(*) as user_count FROM users WHERE status = 'approved' $campusFilterSql");
if ($result_users && $result_users->num_rows > 0) {
    $user_count = $result_users->fetch_assoc()['user_count'];
}

// Return JSON response
echo json_encode([
    'success' => true,
    'counts' => [
        'approved' => $approved_count,
        'pending' => $rejected_count,
        'ongoing' => $ongoing_count,
        'for_revision' => $for_revision_count,
        'users' => $user_count
    ]
]);
?>
