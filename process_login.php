<?php
ini_set('session.cookie_lifetime', 0);
session_start();
require_once 'includes/csrf.php'; // CSRF protection
include 'db_connect.php';
include 'functions.php';

function loginFail($message) {
    $_SESSION['login_error'] = $message;
    header("Location: login.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    csrf_protect(); // Verify CSRF token

    $loginInput = trim($_POST['username']); // user can enter username or email
    $password = $_POST['password'];

    // Check for username OR email
    $sql = "SELECT u.*, c.campus_name 
            FROM users u 
            LEFT JOIN campuses c ON u.campus_id = c.campus_id
            WHERE u.username = ? OR u.email = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $loginInput, $loginInput);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {

            // Check account status
            if ($row['status'] === 'approved') {
                // Store all user info in session
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['department_id'] = $row['department_id'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['campus_id'] = $row['campus_id'];
                $_SESSION['campus_name'] = $row['campus_name'];

                // Redirect based on role
                if ($row['role'] == "Chairperson" || $row['role'] == "Director") {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: index.php");
                }
                exit();
            } elseif ($row['status'] === 'pending') {
                loginFail('Your account is still pending approval by the ITSO admin.');
            } elseif ($row['status'] === 'rejected') {
                loginFail('Your account has been rejected. Please contact the ITSO admin.');
            } else {
                loginFail('Unknown account status. Please contact support.');
            }
        } else {
            // Generic message — huwag ihiwalay sa "no user found" para hindi ma-enumerate ang existing accounts
            loginFail('Invalid username or password.');
        }
    } else {
        loginFail('Invalid username or password.');
    }

    $stmt->close();
}
$conn->close();