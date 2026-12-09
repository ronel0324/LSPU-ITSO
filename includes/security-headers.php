<?php
/**
 * Security Headers for ITSO System
 * Philippine Data Privacy Act (RA 10173) Compliant
 * 
 * Include this file BEFORE session_start():
 * require_once 'includes/security-headers.php';
 * session_start();
 */

// ✅ Configure session cookies BEFORE session starts
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,              // Browser session only
        'path' => '/',
        'domain' => '',               // Current domain
        'secure' => false,            // Set to TRUE in production with HTTPS
        'httponly' => true,           // ✅ Prevent JavaScript access
        'samesite' => 'Lax'          // ✅ CSRF protection
    ]);
    
    // Additional session security
    ini_set('session.use_strict_mode', 1);          // ✅ Validate session IDs
    ini_set('session.use_only_cookies', 1);         // No URL-based sessions
    ini_set('session.cookie_httponly', 1);          // ✅ Backup setting
}

// Prevent clickjacking attacks
header("X-Frame-Options: SAMEORIGIN");

// Enable XSS Protection
header("X-XSS-Protection: 1; mode=block");

// Prevent MIME sniffing
header("X-Content-Type-Options: nosniff");

// Referrer Policy (don't leak internal URLs)
header("Referrer-Policy: strict-origin-when-cross-origin");

// Content Security Policy (allows inline scripts and styles for existing code)
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https:; font-src 'self' data: https://fonts.gstatic.com; connect-src 'self' http://localhost:5000");
// Permissions Policy (restrict dangerous features)
header("Permissions-Policy: geolocation=(), microphone=(), camera=()");

// Remove server information
header_remove("X-Powered-By");

// Character encoding
header("Content-Type: text/html; charset=UTF-8");

// Note: Uncomment after HTTPS is configured
// header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
?>