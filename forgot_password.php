<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password | ITSO System</title>
  <link rel="stylesheet" href="assets/css/login_signup.css">
  <link href='assets/libs/boxicons/boxicons.min.css' rel='stylesheet'>
  <script src="assets/js/prevent-drag-hang.js"></script>
  <!-- i-adjust ang path kung iba ang location ng sweetalert2 mo -->
  <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
</head>
<body>
  <div class="wrapper">
    <div class="info-text login">
      <img src="assets/imgs/itsolog.png" alt="ITSO Logo">
    </div>

    <div class="form-box login">
      <h2>Forgot Password</h2>
      <p class="subtitle">Enter your email to reset your password</p>

      <div class="input-box">
        <i class='bx bxs-envelope'></i>
        <input type="email" id="emailInput" required placeholder="Enter your email">
        <label>Email</label>
      </div>

      <button type="button" id="sendCodeBtn" class="btn">Send Reset Link</button>

      <div class="logreg-link">
        <p>Remember your password? <a href="login.php">Login</a></p>
      </div>

      <!-- optional display of the reset link for testing -->
      <div id="resetLinkContainer" style="margin-top:15px; color:#0bb5b5; word-break: break-all;"></div>
    </div>
  </div>

<script>
const sendCodeBtn = document.getElementById('sendCodeBtn');
const emailInput = document.getElementById('emailInput');
const resetLinkContainer = document.getElementById('resetLinkContainer');

const BTN_LABEL = 'Send Reset Link';
const BRAND_COLOR = '#28453D';

sendCodeBtn.addEventListener('click', () => {
    const email = emailInput.value.trim();

    if (!email) {
        Swal.fire({
            icon: 'warning',
            title: 'Email required',
            text: 'Please enter your email.',
            confirmButtonColor: BRAND_COLOR
        });
        return;
    }

    // Show loading
    sendCodeBtn.disabled = true;
    sendCodeBtn.textContent = 'Sending...';

    fetch('process_forgot.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `email=${encodeURIComponent(email)}`
    })
    .then(res => res.json())
    .then(data => {
        sendCodeBtn.disabled = false;
        sendCodeBtn.textContent = BTN_LABEL;

        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Reset link sent',
                text: 'Reset link has been sent to your email.',
                confirmButtonColor: BRAND_COLOR
            });
            // For testing: optionally display the link
            // resetLinkContainer.innerHTML = `Reset Link: <a href="${data.link}">${data.link}</a>`;
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: data.error || 'Unable to send reset link.',
                confirmButtonColor: BRAND_COLOR
            });
        }
    })
    .catch(err => {
        sendCodeBtn.disabled = false;
        sendCodeBtn.textContent = BTN_LABEL;
        console.error(err);
        Swal.fire({
            icon: 'error',
            title: 'Something went wrong',
            text: 'Please try again later.',
            confirmButtonColor: BRAND_COLOR
        });
    });
});
</script>
</body>
</html>