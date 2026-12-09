<?php
if (!function_exists('badgeLink')) {
    function badgeLink($file) {
        if ($file != 'X') {
            return "<a href='uploads/{$file}' class='download-badge'>
                        <i class='fas fa-download' style='vertical-align: middle;'></i>Download
                    </a>";
        } else {
            return "<span class='no-file'>X</span>";
        }
    }
}

if (!function_exists('logAccess')) {
    function logAccess($conn, $page, $action = 'page_view', $details = null) {
        $user_id = $_SESSION['user_id'] ?? null;
        $username = $_SESSION['username'] ?? null;
        $role = $_SESSION['role'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

        // Truncate details if too long (prevent database error)
        if ($details !== null && strlen($details) > 5000) {
            $details = substr($details, 0, 4997) . '...';
        }

        $stmt = $conn->prepare(
            "INSERT INTO access_logs (user_id, username, role, ip_address, user_agent, page_visited, action, details)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("isssssss", $user_id, $username, $role, $ip, $userAgent, $page, $action, $details);
        $stmt->execute();
        $stmt->close();
    }
}
?>