<?php
include 'db_connect.php';
date_default_timezone_set('Asia/Manila');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'includes/PHPMailer/src/PHPMailer.php';
require 'includes/PHPMailer/src/SMTP.php';
require 'includes/PHPMailer/src/Exception.php';

if(isset($_POST['email'])) {
    $email = $_POST['email'];

    // Check if email exists
    $stmt = $conn->prepare("SELECT id, username FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if($result->num_rows === 0){
        echo json_encode(['success' => false, 'error' => 'Email not found']);
        exit;
    }

    $user = $result->fetch_assoc();

    // Generate token & expiry
    $token = bin2hex(random_bytes(16));
    $expires = date("Y-m-d H:i:s", strtotime('+30 minutes'));

    // Save token in DB
    $stmt = $conn->prepare("UPDATE users SET reset_token=?, reset_expires=? WHERE email=?");
    $stmt->bind_param("sss", $token, $expires, $email);
    $stmt->execute();

    // Reset link
    $resetLink = "http://localhost/ITSO_SYSTEMS/reset_password.php?token=$token";

    // Send email via PHPMailer
    $mail = new PHPMailer(true);
    try {
        //Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lspu.itsosystem@gmail.com'; // <-- your Gmail
        $mail->Password   = 'brnr eool ppig dfov';    // <-- app password
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;

        //Recipients
        $mail->setFrom('lspu.itsosystem@gmail.com', 'ITSO System');
        $mail->addAddress($email, $user['username']);

        //Content
        $mail->isHTML(true);
        $mail->Subject = 'ITSO System - Password Reset';
        $mail->Body    = "
            <p>Hello {$user['username']},</p>
            <p>We received a request to reset your password.</p>
            <p>Click the link below to reset your password (valid for 30 minutes):</p>
            <p><a href='$resetLink'>$resetLink</a></p>
            <p>If you didn't request this, you can ignore this email.</p>
        ";

        $mail->send();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $mail->ErrorInfo]);
    }
}
?>