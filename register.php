<?php
// Security headers MUST be set BEFORE session_start()
require_once 'includes/security-headers.php';

session_start();
require_once 'includes/csrf.php'; // CSRF protection
include 'db_connect.php';
$campusQuery = "SELECT campus_id, campus_name FROM campuses";
$campusResult = $conn->query($campusQuery);

// Ibalik ang laman ng form kapag may error galing sa server
$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);

$pending = !empty($_SESSION['verification_code'])
        && !empty($_SESSION['email_temp'])
        && time() < ($_SESSION['verification_expires'] ?? 0);

// Kapag ibang email ang na-submit kumpara sa pinadalhan ng code, hindi na pending
if ($pending && isset($old['email'])
    && strtolower(trim($old['email'])) !== strtolower($_SESSION['email_temp'])) {
    $pending = false;
}

$emailValue = $old['email'] ?? ($pending ? $_SESSION['email_temp'] : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register | ITSO System</title>
  <link rel="icon" type="image/png" href="ITSO.png">
  <link href='assets/libs/boxicons/boxicons.min.css' rel='stylesheet'>
  <link rel="stylesheet" href="assets/css/login_signup.css?v=<?= filemtime(__DIR__ . '/assets/css/login_signup.css') ?>">
  <script src="assets/js/prevent-drag-hang.js"></script>
</head>
<body>
  <div class="wrapper">
    <div class="info-text register">
      <img src="assets/imgs/itsolog.png" alt="ITSO Logo">
    </div>

    <div class="form-box register">
      <h2>Create Account</h2>
      <p class="subtitle">Sign up to get started</p>
      <form action="process_register.php" method="POST">
        <?php echo csrf_field(); ?>
        <div class="input-box">
          <i class='bx bxs-user'></i>
          <input type="text" name="username" autocomplete="off" required
                 value="<?= htmlspecialchars($old['username'] ?? '') ?>">
          <label>Username</label>
        </div><br>
        <div class="email-row">
          <div class="input-box">
            <i class='bx bxs-envelope'></i>
            <input type="email" name="email" autocomplete="off" required
                   value="<?= htmlspecialchars($emailValue) ?>">
            <label>Gmail</label>
          </div>
          <button type="button" id="sendCodeBtn" class="send-code-btn">
            <?= $pending ? 'Resend Code' : 'Send Code' ?>
          </button>
        </div>
        <div class="input-box" id="codeBox" style="display:<?= $pending ? 'block' : 'none' ?>;">
          <i class='bx bxs-key'></i>
          <input type="text" name="verification_code" autocomplete="one-time-code"
                inputmode="numeric" maxlength="6" <?= $pending ? 'required' : '' ?>>
          <label>Enter Verification Code</label>
        </div>
        <p class="verify-message" id="verifyMessage" style="display:none;"></p>

        <div class="input-box">
          <input type="password" id="regPassword" name="password" required minlength="8">
          <label>Password</label>
          <i class='bx bx-show toggle-password' id="toggleRegPasswordIcon"></i>
        </div>

        <!-- ROLE -->
        <div class="input-box select-box">
          <select name="role" id="role" required>
            <option value="">Select Role</option>
            <?php foreach (['Director', 'Chairperson', 'Coordinator'] as $r): ?>
              <option value="<?= $r ?>" <?= ($old['role'] ?? '') === $r ? 'selected' : '' ?>><?= $r ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- CAMPUS -->
        <div class="input-box select-box" id="campusBox">
          <select name="campus" id="campus" required>
            <option value="">Select Campus</option>
            <?php while ($campus = $campusResult->fetch_assoc()): ?>
              <option value="<?= htmlspecialchars($campus['campus_id']); ?>"
                <?= (string)($old['campus'] ?? '') === (string)$campus['campus_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($campus['campus_name']); ?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <!-- DEPARTMENT -->
        <div class="input-box select-box" id="departmentBox">
          <select name="department_id" id="department_id">
            <option value="">Select Department</option>
          </select>
        </div>

        <button type="submit" class="btn" id="registerBtn"
                style="display:<?= $pending ? 'block' : 'none' ?>;">Register</button>

        <p class="error-message">
          <?php if (isset($_GET['error'])) echo htmlspecialchars($_GET['error'], ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <div class="logreg-link">
          <p>Already have an account? <a href="login.php">Login</a></p>
        </div>
      </form>
    </div>
  </div>

  <!-- JS CONDITION HANDLER -->
  <script>
    const role = document.getElementById('role');
    const campus = document.getElementById('campus');
    const department_id = document.getElementById('department_id');
    const departmentBox = document.getElementById('departmentBox');
    const campusBox = document.getElementById('campusBox');

function updateFieldVisibility() {
  const value = role.value;

  if (value === 'Director') {
    campusBox.style.display = 'none';
    departmentBox.style.display = 'none';
    campus.removeAttribute('required');
    department_id.removeAttribute('required');
  } else if (value === 'Chairperson') {
    campusBox.style.display = 'block';
    departmentBox.style.display = 'none';
    campus.setAttribute('required', 'required');
    department_id.removeAttribute('required');
  } else if (value === 'Coordinator') {
    campusBox.style.display = 'block';
    departmentBox.style.display = 'block';
    campus.setAttribute('required', 'required');
    department_id.setAttribute('required', 'required');
  } else {
    campusBox.style.display = 'block';
    departmentBox.style.display = 'block';
    campus.removeAttribute('required');
    department_id.removeAttribute('required');
  }
}

    role.addEventListener('change', updateFieldVisibility);
    document.addEventListener('DOMContentLoaded', updateFieldVisibility);

const campusSelect = document.getElementById('campus');
const departmentSelect = document.getElementById('department_id');

function loadDepartments(campusId, selectedId = '') {
  if (!campusId) return;
  departmentSelect.innerHTML = '<option value="">Loading...</option>';

  fetch(`fetch_departments.php?campus_id=${campusId}`)
    .then(res => res.json())
    .then(data => {
      departmentSelect.innerHTML = '<option value="">Select Department</option>';
      data.forEach(dept => {
        const opt = document.createElement('option');
        opt.value = dept.department_id;
        opt.textContent = dept.department_name;
        if (String(dept.department_id) === String(selectedId)) opt.selected = true;
        departmentSelect.appendChild(opt);
      });
    })
    .catch(err => {
      console.error(err);
      departmentSelect.innerHTML = '<option value="">Select Department</option>';
    });
}

campusSelect.addEventListener('change', () => loadDepartments(campusSelect.value));

// Ibalik ang department pagka-error
loadDepartments(campusSelect.value, <?= json_encode($old['department_id'] ?? '') ?>);

const sendCodeBtn   = document.getElementById('sendCodeBtn');
const codeBox       = document.getElementById('codeBox');
const codeInput     = codeBox.querySelector('input');
const registerBtn   = document.getElementById('registerBtn');
const emailInput    = document.querySelector('input[name="email"]');
const verifyMessage = document.getElementById('verifyMessage');

const COOLDOWN = 30;
let cooldownTimer = null;
let sentTo = <?= json_encode($pending ? $_SESSION['email_temp'] : null) ?>;

function showVerifyMessage(text, type) {
  verifyMessage.textContent = text;
  verifyMessage.className = 'verify-message ' + type;
  verifyMessage.style.display = 'block';
}

function startCooldown(seconds = COOLDOWN) {
  let left = seconds;
  sendCodeBtn.disabled = true;
  sendCodeBtn.textContent = `Resend in ${left}s`;
  clearInterval(cooldownTimer);
  cooldownTimer = setInterval(() => {
    left--;
    if (left <= 0) {
      clearInterval(cooldownTimer);
      sendCodeBtn.disabled = false;
      sendCodeBtn.textContent = sentTo ? 'Resend Code' : 'Send Code';
    } else {
      sendCodeBtn.textContent = `Resend in ${left}s`;
    }
  }, 1000);
}

function resetVerification() {
  clearInterval(cooldownTimer);
  sendCodeBtn.disabled = false;
  sendCodeBtn.textContent = 'Send Code';
  codeBox.style.display = 'none';
  codeInput.value = '';
  codeInput.removeAttribute('required');
  registerBtn.style.display = 'none';
  verifyMessage.style.display = 'none';
  sentTo = null;
}

emailInput.addEventListener('input', () => {
  if (sentTo && emailInput.value.trim().toLowerCase() !== sentTo.toLowerCase()) resetVerification();
});

sendCodeBtn.addEventListener('click', () => {
  const email = emailInput.value.trim();
  verifyMessage.style.display = 'none';

  if (!email || !emailInput.checkValidity()) {
    showVerifyMessage('Please enter a valid email.', 'error');
    return;
  }

  sendCodeBtn.disabled = true;
  sendCodeBtn.innerHTML = '<i class="bx bx-loader bx-spin"></i> Sending...';

  fetch('send_code.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: `email=${encodeURIComponent(email)}`
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      sentTo = email;
      codeBox.style.display = 'block';
      codeInput.setAttribute('required', 'required');
      registerBtn.style.display = 'block';
      showVerifyMessage('Code sent! Check your inbox or spam folder.', 'success');
      startCooldown(data.retry_after);
    } else {
      showVerifyMessage(data.error, 'error');
      if (data.retry_after) {
        startCooldown(data.retry_after);
      } else {
        sendCodeBtn.disabled = false;
        sendCodeBtn.textContent = sentTo ? 'Resend Code' : 'Send Code';
      }
    }
  })
  .catch(err => {
    console.error(err);
    showVerifyMessage('An error occurred. Please try again.', 'error');
    sendCodeBtn.disabled = false;
    sendCodeBtn.textContent = sentTo ? 'Resend Code' : 'Send Code';
  });
});

const toggleRegIcon = document.getElementById('toggleRegPasswordIcon');
const regPassword = document.getElementById('regPassword');

if (toggleRegIcon && regPassword) {
  toggleRegIcon.addEventListener('click', function () {
    if (regPassword.type === 'password') {
      regPassword.type = 'text';
      toggleRegIcon.classList.replace('bx-show', 'bx-hide');
    } else {
      regPassword.type = 'password';
      toggleRegIcon.classList.replace('bx-hide', 'bx-show');
    }
  });
}
  </script>

<?php include 'includes/cookie-consent.php'; ?>

</body>
</html>