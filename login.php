<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log.txt');

// Security headers MUST be set BEFORE session_start()
require_once 'includes/security-headers.php';

include "start_ml.php";
session_start();
require_once 'includes/csrf.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <meta name="description" content="ITSO System – online tracking and management for applications.">
  <title>Login | ITSO System</title>
  <link rel="icon" type="image/png" href="assets/ITSO.png">
  <link href='assets/libs/boxicons/boxicons.min.css' rel='stylesheet'>
  <link rel="stylesheet" href="assets/css/login_signup.css">
  <link rel="manifest" href="manifest.json">
  <meta name="theme-color" content="#0f172a">

  <script src="assets/js/prevent-drag-hang.js"></script>
</head>
<body>
  <div class="wrapper">
    <div class="info-text login">
      <img src="assets/imgs/itsolog.png" alt="ITSO Logo">

      <div class="info-footer">
        <p>&copy; <?php echo date("Y"); ?> ITSO System. All Rights Reserved.</p>
      </div>
    </div>

    <div class="form-box login">
      <h2>Welcome Back</h2>
      <p class="subtitle">Sign in to continue to ITSO System</p>
      <form action="process_login.php" method="POST">
        <?php echo csrf_field(); ?>

        <?php if (!empty($_SESSION['login_error'])): ?>
          <p class="login-error">
            <?php echo htmlspecialchars($_SESSION['login_error']); unset($_SESSION['login_error']); ?>
          </p>
        <?php endif; ?>

        <div class="input-box">
          <i class='bx bxs-user'></i>
          <input type="text" name="username" autocomplete="off" required>
          <label>Username/Email</label>
        </div>
        <!-- Password Box -->
        <div class="input-box">
          <input type="password" id="password" name="password" required>
          <label>Password</label>
          <i class='bx bx-show toggle-password' id="togglePasswordIcon"></i>
        </div>

        <!-- Eto yung Forgot Password Link -->
        <div class="remember-forgot">
          <a href="forgot_password.php">Forgot password?</a>
        </div>

        <button type="submit" class="btn">Login</button>
        <div class="logreg-link">
          <p>Don’t have an account? <a href="register.php">Sign up</a></p>
        </div>
      </form>
    </div>
  </div>

  <script>
document.addEventListener("DOMContentLoaded", function () {
  const toggleIcon = document.getElementById("togglePasswordIcon");
  const password = document.getElementById("password");

  if (toggleIcon && password) {
    toggleIcon.addEventListener("click", function () {
      if (password.type === "password") {
        password.type = "text";
        toggleIcon.classList.replace("bx-show", "bx-hide");
      } else {
        password.type = "password";
        toggleIcon.classList.replace("bx-hide", "bx-show");
      }
    });
  } else {
    console.log("Hindi nakita: ", toggleIcon, password);
  }
});

if ('serviceWorker' in navigator) {
  window.addEventListener('load', function() {
    navigator.serviceWorker.register('service-worker.js')
      .then(function(reg) {
        console.log('✅ Service Worker registered successfully! Scope:', reg.scope);
      })
      .catch(function(err) {
        console.error('❌ Service Worker registration failed:', err);
      });
  });
}

  </script>

<?php include 'includes/cookie-consent.php'; ?>

</body>
</html>
