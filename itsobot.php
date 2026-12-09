<?php
// Suppress any output before JSON
ob_start();

session_start();
include 'db_connect.php';

// Clear any output buffer and set JSON header
ob_end_clean();
header('Content-Type: application/json');

// Check connection
if (!isset($conn) || $conn->connect_error) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed."
    ]);
    exit;
}

$tracking_id = trim($_POST['tracking_id'] ?? $_GET['tracking_id'] ?? '');

if (empty($tracking_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Please provide a Tracking ID."
    ]);
    exit;
}

$stmt = $conn->prepare("SELECT title, status, date_submitted_to_itso, date_submitted_to_ipophil, expiration_date 
                        FROM intellectual_properties 
                        WHERE tracking_id = ? AND deleted_at IS NULL LIMIT 1");
if (!$stmt) {
    echo json_encode([
        "success" => false,
        "message" => "Database query failed."
    ]);
    exit;
}

$stmt->bind_param("s", $tracking_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();

    $title = htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8');
    $status = $row['status'];
    $expiration_date = $row['expiration_date'];

    // Format ITSO date
    $itso_date = !empty($row['date_submitted_to_itso']) && $row['date_submitted_to_itso'] !== '0000-00-00'
        ? date("F j, Y", strtotime($row['date_submitted_to_itso']))
        : "N/A";

    // Format IPOPHIL date
    if (empty($row['date_submitted_to_ipophil']) || $row['date_submitted_to_ipophil'] === '0000-00-00') {
        $ipophil_date = "N/A";
    } else {
        $ipophil_date = date("F j, Y", strtotime($row['date_submitted_to_ipophil']));
    }

    // Check kung expired
    if (!empty($expiration_date) && $expiration_date !== '0000-00-00' && strtotime($expiration_date) < time()) {
        echo json_encode([
            "success" => true,
            "message" => "Your application '{$title}' has expired on " . date("F j, Y", strtotime($expiration_date)) . "."
        ]);
    } else {
        echo json_encode([
            "success" => true,
            "message" => "Application '{$title}' is currently '{$status}'. Submitted to ITSO on {$itso_date} and to IPOPHIL on {$ipophil_date}."
        ]);
    }

} else {
    echo json_encode([
        "success" => false,
        "message" => "Tracking ID '{$tracking_id}' not found. Please check and try again."
    ]);
}

$stmt->close();
$conn->close();
?>
