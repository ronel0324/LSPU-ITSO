<?php
session_start();
require_once 'includes/csrf.php'; // CSRF protection
include 'db_connect.php';

const MAX_CODE_ATTEMPTS = 5;

function fail(string $msg): void {
    $_SESSION['old'] = [
        'username'      => $_POST['username'] ?? '',
        'email'         => $_POST['email'] ?? '',
        'role'          => $_POST['role'] ?? '',
        'campus'        => $_POST['campus'] ?? '',
        'department_id' => $_POST['department_id'] ?? '',
    ];
    header("Location: register.php?error=" . urlencode($msg));
    exit();
}

function clear_verification(): void {
    unset(
        $_SESSION['verification_code'],
        $_SESSION['verification_expires'],
        $_SESSION['verification_attempts'],
        $_SESSION['email_temp']
    );
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: register.php");
    exit();
}

csrf_protect(); // Verify CSRF token

$username   = trim($_POST['username'] ?? '');
$email      = strtolower(trim($_POST['email'] ?? ''));
$role       = $_POST['role'] ?? '';
$campus_id  = intval($_POST['campus'] ?? 0);
$rawPass    = $_POST['password'] ?? '';
$input_code = trim($_POST['verification_code'] ?? '');
$status     = "pending";

// ---- Basic server-side validation ----
if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail("Invalid username or email.");
}
if (strlen($rawPass) < 8) {
    fail("Password must be at least 8 characters.");
}
if (!in_array($role, ['Director', 'Chairperson', 'Coordinator'], true)) {
    fail("Invalid role.");
}

// ---- Department logic: Director & Chairperson = walang specific dept ----
if ($role === "Director" || $role === "Chairperson") {
    $department_id = 0;
} else {
    $department_id = (isset($_POST['department_id']) && $_POST['department_id'] !== '')
        ? intval($_POST['department_id'])
        : 0;

    if ($department_id === 0) {
        fail("Please select a department.");
    }
}

// ---- Verify code ----
if (empty($_SESSION['verification_code']) || empty($_SESSION['email_temp'])) {
    fail("Please request a verification code first.");
}

// The code must belong to the email being submitted
if (strtolower($_SESSION['email_temp']) !== $email) {
    fail("Email changed. Please request a new verification code.");
}

if (time() > ($_SESSION['verification_expires'] ?? 0)) {
    clear_verification();
    fail("Verification code expired. Please request a new one.");
}

$attempts = $_SESSION['verification_attempts'] ?? 0;
if ($attempts >= MAX_CODE_ATTEMPTS) {
    clear_verification();
    fail("Too many incorrect attempts. Please request a new code.");
}

// The session stores a password_hash() of the code, so password_verify() is required
if (!password_verify($input_code, $_SESSION['verification_code'])) {
    $_SESSION['verification_attempts'] = $attempts + 1;
    fail("Invalid verification code.");
}

// ---- Check if username or email already exists ----
$stmt = $conn->prepare("SELECT 1 FROM users WHERE username = ? OR email = ? LIMIT 1");
$stmt->bind_param("ss", $username, $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $stmt->close();
    fail("Username or email is already registered.");
}
$stmt->close();

// ---- Insert new user ----
$password = password_hash($rawPass, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "INSERT INTO users (username, email, campus_id, password, department_id, role, status)
     VALUES (?, ?, ?, ?, ?, ?, ?)"
);
$stmt->bind_param("ssisiss", $username, $email, $campus_id, $password, $department_id, $role, $status);

if ($stmt->execute()) {
    clear_verification();
    $stmt->close();
    $conn->close();
    header("Location: login.php?success=" . urlencode("Registered successfully! You can now log in."));
    exit();
}

error_log('Register insert failed: ' . $stmt->error); // server log only
$stmt->close();
$conn->close();
fail("Something went wrong. Please try again.");