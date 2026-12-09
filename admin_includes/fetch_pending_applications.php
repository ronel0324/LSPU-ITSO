<?php
// PRODUCTION: Disable error display for JSON API endpoint
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error_log.txt');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
include __DIR__ . '/../db_connect.php';

// --- Auth check (kaparehas ng process_trash.php) ---
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['Chairperson', 'Director'], true)) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode([]);
    exit();
}
if ($role === 'Chairperson' && empty($_SESSION['campus_id'])) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode([]);
    exit();
}

// -----------------------
// PAGINATION SETTINGS (dapat kaparehas ng table_pending.php)
// -----------------------
$per_page = 5;
$ppage = isset($_GET['ppage']) ? max(1, (int)$_GET['ppage']) : 1;
$offset = ($ppage - 1) * $per_page;

// --- Campus scope (Chairperson: sariling campus lang; Director: lahat) ---
$scopeSql = "1=1";
$scopeTypes = '';
$scopeParams = [];
if ($role === 'Chairperson') {
    $scopeSql = "ip.campus_id = ?";
    $scopeTypes = 'i';
    $scopeParams = [$_SESSION['campus_id']];
}

$sql = "
  SELECT ip.*, c.campus_name, d.department_name
  FROM intellectual_properties ip
  LEFT JOIN campuses c ON ip.campus_id = c.campus_id
  LEFT JOIN departments d ON ip.department_id = d.department_id
  WHERE ip.status = 'Pending' AND ip.deleted_at IS NULL
    AND {$scopeSql}
  ORDER BY ip.created_at ASC, ip.ip_id ASC
  LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$types = $scopeTypes . 'ii';
$params = array_merge($scopeParams, [$per_page, $offset]);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
while ($row = $result->fetch_assoc()) {
  $row['has_pdf'] = !empty($row['project_file']);
  $data[] = $row;
}

header('Content-Type: application/json');
echo json_encode($data);