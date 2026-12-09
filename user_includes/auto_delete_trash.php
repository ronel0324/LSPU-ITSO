<?php
// This script will permanently delete items in the trash older than 30 days
include 'db_connect.php';

// 1. Get files to delete from server
 $stmt = $conn->prepare("SELECT endorsement_letter, application_form, application_fee, issued_certificate, project_file FROM intellectual_properties WHERE deleted_at IS NOT NULL AND deleted_at <= DATE_SUB(NOW(), INTERVAL 30 DAY)");
 $stmt->execute();
 $res = $stmt->get_result();

while ($file = $res->fetch_assoc()) {
    $dirs = ['uploads/'];
    foreach ($file as $f) {
        if ($f && $f !== '0' && $f !== 'X') {
            foreach ($dirs as $dir) {
                $path = $dir . $f;
                if (file_exists($path)) unlink($path);
            }
        }
    }
}
 $stmt->close();

// 2. Delete from database
 $stmt = $conn->prepare("DELETE FROM intellectual_properties WHERE deleted_at IS NOT NULL AND deleted_at <= DATE_SUB(NOW(), INTERVAL 30 DAY)");
if ($stmt->execute()) {
    echo "Auto-delete executed successfully at " . date('Y-m-d H:i:s');
} else {
    echo "Error executing auto-delete.";
}
 $stmt->close();
// Don't close $conn here - it's still needed by the parent script
?>
