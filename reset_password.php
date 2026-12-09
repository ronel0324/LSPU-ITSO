<?php
include 'db_connect.php';

$token = $_GET['token'] ?? '';

if (!$token) {
    die("Invalid link!");
}

// Check token validity
$stmt = $conn->prepare("SELECT * FROM users WHERE reset_token=? AND reset_expires > NOW()");
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Invalid or expired link!");
}

$user = $result->fetch_assoc();

// Handle AJAX POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    $newPassword = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Server-side guard: dapat magkatugma, huwag umasa sa JS lang
    if ($newPassword === '' || $confirmPassword === '') {
        echo json_encode(['success' => false, 'message' => 'Password fields are required.']);
        exit;
    }

    if ($newPassword !== $confirmPassword) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password=?, reset_token=NULL, reset_expires=NULL WHERE id=?");
    $stmt->bind_param("si", $hashedPassword, $user['id']);
    $stmt->execute();

    // Respond with JSON instead of echoing HTML
    echo json_encode(['success' => true]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password | ITSO System</title>
<link rel="stylesheet" href="assets/css/login_signup.css">
<script src="assets/js/prevent-drag-hang.js"></script>
<style>
    .input-box { position: relative; }
    .toggle-password {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
        user-select: none;
        background: none;
        border: none;
        padding: 4px;
        display: flex;
        align-items: center;
        color: #6b7280;
    }
    .toggle-password:hover { color: #28453D; }
    .toggle-password svg { width: 20px; height: 20px; }
    .field-error {
        color: #dc3545;
        font-size: 12px;
        margin-top: 4px;
        display: none;
    }
</style>
</head>
<body>
<div class="wrapper">
    <div class="info-text login">
        <img src="assets/imgs/itsolog.png" alt="ITSO Logo">
    </div>
    <div class="form-box login">
        <h2>Reset Password</h2>
        <form id="resetForm">
            <div class="input-box">
                <input type="password" name="password" id="password" required>
                <label>New Password</label>
                <button type="button" class="toggle-password" data-target="password" aria-label="Show password">
                    <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;">
                        <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a18.7 18.7 0 0 1 5.06-5.94M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 7 11 7a18.7 18.7 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                    </svg>
                </button>
            </div>

            <div class="input-box">
                <input type="password" name="confirm_password" id="confirm_password" required>
                <label>Confirm New Password</label>
                <button type="button" class="toggle-password" data-target="confirm_password" aria-label="Show password">
                    <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;">
                        <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a18.7 18.7 0 0 1 5.06-5.94M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 7 11 7a18.7 18.7 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                    </svg>
                </button>
            </div>
            <p class="field-error" id="matchError">Passwords do not match.</p>

            <button type="submit" class="btn" id="resetBtn">Reset Password</button>
        </form>
    </div>
</div>

<script>
const form = document.getElementById('resetForm');
const resetBtn = document.getElementById('resetBtn');
const matchError = document.getElementById('matchError');

// Show/hide toggle para sa dalawang password fields
document.querySelectorAll('.toggle-password').forEach(btn => {
    btn.addEventListener('click', function () {
        const targetId = this.getAttribute('data-target');
        const input = document.getElementById(targetId);
        const eyeIcon = this.querySelector('.icon-eye');
        const eyeOffIcon = this.querySelector('.icon-eye-off');

        if (input.type === 'password') {
            input.type = 'text';
            eyeIcon.style.display = 'none';
            eyeOffIcon.style.display = 'block';
        } else {
            input.type = 'password';
            eyeIcon.style.display = 'block';
            eyeOffIcon.style.display = 'none';
        }
    });
});

form.addEventListener('submit', function(e){
    e.preventDefault(); // prevent page reload
    matchError.style.display = 'none';

    const password = form.password.value.trim();
    const confirmPassword = form.confirm_password.value.trim();

    if(!password || !confirmPassword) {
        return alert('Please fill in both password fields.');
    }

    // Client-side match check bago mag-submit
    if (password !== confirmPassword) {
        matchError.style.display = 'block';
        form.confirm_password.focus();
        return;
    }

    resetBtn.disabled = true;
    resetBtn.textContent = 'Saving...';

    fetch(window.location.href, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `password=${encodeURIComponent(password)}&confirm_password=${encodeURIComponent(confirmPassword)}`
    })
    .then(res => res.json())
    .then(data => {
        resetBtn.disabled = false;
        resetBtn.textContent = 'Reset Password';
        if(data.success){
            alert('Password reset successfully!');
            window.location.href = 'login.php'; // redirect to login
        } else {
            alert(data.message || 'Something went wrong. Try again.');
        }
    })
    .catch(err => {
        console.error(err);
        resetBtn.disabled = false;
        resetBtn.textContent = 'Reset Password';
        alert('Something went wrong. Try again.');
    });
});
</script>
</body>
</html>