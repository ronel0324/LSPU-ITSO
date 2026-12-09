<?php
session_start();

include 'db_connect.php';
include 'functions.php';

// Log ang logout BAGO i-destroy yung session, habang buhay pa ang session data
logAccess($conn, 'logout.php', 'logout');

// Destroy session
$_SESSION = [];
session_unset();
session_destroy();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Prevent caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Logging out...</title>
    <script src="assets/js/prevent-drag-hang.js"></script>
</head>
<body>
    <script>
        localStorage.clear();
        window.location.href = 'login.php';
    </script>
</body>
</html>
<?php
exit();
?>