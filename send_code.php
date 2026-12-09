<?php
session_start();
header('Content-Type: application/json');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'includes/PHPMailer/src/Exception.php';
require 'includes/PHPMailer/src/PHPMailer.php';
require 'includes/PHPMailer/src/SMTP.php';

$config = require 'includes/mail_config.php';

const RESEND_COOLDOWN = 30;   // seconds between sends (keep in sync with COOLDOWN in register.php)
const MAX_SENDS       = 5;    // max sends per window
const SEND_WINDOW     = 900;  // 15 minutes
const CODE_TTL        = 600;  // code valid for 10 minutes

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request.']);
    exit;
}

// Lowercase so it matches the comparison in process_register.php
$email = strtolower(trim($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'Invalid email address.']);
    exit;
}

$now = time();

// Cooldown is session-wide (not per-email) so changing the email can't bypass it
$last = $_SESSION['code_sent_at'] ?? 0;
if ($now - $last < RESEND_COOLDOWN) {
    $wait = RESEND_COOLDOWN - ($now - $last);
    echo json_encode([
        'success'     => false,
        'error'       => "Please wait {$wait}s before requesting a new code.",
        'retry_after' => $wait
    ]);
    exit;
}

// Cap total sends within the window
$log = array_values(array_filter(
    $_SESSION['send_log'] ?? [],
    fn($t) => $now - $t < SEND_WINDOW
));
if (count($log) >= MAX_SENDS) {
    echo json_encode(['success' => false, 'error' => 'Too many requests. Please try again in a few minutes.']);
    exit;
}

$code = random_int(100000, 999999);

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = $config['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $config['username'];
    $mail->Password   = $config['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $config['port'];
    $mail->CharSet    = 'UTF-8';
    $mail->Timeout    = 10; // don't let the request hang if SMTP is slow

    $mail->setFrom($config['username'], $config['from_name']);
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = 'Your ITSO Verification Code';
    $mail->Body    = '
    <div style="font-family: Arial, sans-serif; max-width: 520px; margin: 0 auto; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;">
        <div style="background-color: #1a5632; padding: 20px; text-align: center;">
            <h1 style="color: #ffffff; margin: 0; font-size: 20px;">ITSO Tracking and Registration System</h1>
        </div>
        <div style="padding: 28px; color: #333333; line-height: 1.6; text-align: center;">
            <p style="margin: 0 0 8px;">Use this code to verify your email address:</p>
            <p style="margin: 20px 0; font-size: 34px; font-weight: bold; letter-spacing: 8px; color: #1a5632; background-color: #f2f8f4; padding: 14px; border-radius: 6px;">' . $code . '</p>
            <p style="font-size: 13px; color: #777777; margin: 0;">This code expires in 10 minutes. If you did not request this, you can safely ignore this email.</p>
        </div>
        <div style="background-color: #f5f5f5; padding: 12px; text-align: center; font-size: 12px; color: #888888;">
            LSPU Innovation and Technology Support Office
        </div>
    </div>';
    $mail->AltBody = "Your ITSO verification code is $code. It expires in 10 minutes.";

    $mail->send();

    // Save session state ONLY after a successful send
    $log[] = $now;
    $_SESSION['send_log']              = $log;
    $_SESSION['verification_code']     = password_hash((string)$code, PASSWORD_DEFAULT);
    $_SESSION['verification_expires']  = $now + CODE_TTL;
    $_SESSION['verification_attempts'] = 0; // reset on every new code
    $_SESSION['code_sent_at']          = $now;
    $_SESSION['email_temp']            = $email;

    echo json_encode(['success' => true, 'retry_after' => RESEND_COOLDOWN]);
} catch (Exception $e) {
    error_log('Mailer Error: ' . $mail->ErrorInfo); // server log only
    echo json_encode(['success' => false, 'error' => 'Unable to send email. Please try again later.']);
}