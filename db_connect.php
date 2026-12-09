<?php
/**
 * Database Connection Configuration
 * SECURITY: Use environment variables for credentials in production
 */

// Load credentials from environment variables (production best practice)
$servername = getenv('DB_HOST') ?: 'localhost';
$username = getenv('DB_USER') ?: 'root'; // ⚠️ Change in production!
$password = getenv('DB_PASS') ?: '';     // ⚠️ Change in production!
$database = getenv('DB_NAME') ?: 'ip_monitoring';

// Security check: Warn if using default credentials
if ($username === 'root' && empty($password)) {
    error_log("⚠️ SECURITY WARNING: Using default database credentials (root with no password). Change this in production!");
}

$conn = new mysqli($servername, $username, $password, $database);

// Set character encoding to prevent SQL injection via charset
$conn->set_charset("utf8mb4");

// Handle connection errors securely
if ($conn->connect_error) {
    // Log the actual error for debugging
    error_log("Database Connection Failed: " . $conn->connect_error);
    
    // Display generic error to user (don't leak system details)
    die("Database connection error. Please contact the system administrator.");
}

$departmentNames = [
    'CCS' => 'College of Computer Studies',
    'CFND' => 'College of Food Nutrition and Dietetics',
    'CIT' => 'College of Industrial Technology',
    'CTE' => 'College of Teacher Education',
    'CA' => 'College of Agriculture',
    'CAS' => 'College of Arts and Sciences',
    'CBAA' => 'College of Business Administration and Accountancy',
    'COE' => 'College of Engineering',
    'CCJE' => 'College of Criminal Justice Education',
    'COF' => 'College of Fisheries',
    'CHMT' => 'College of Hospitality Management and Tourism',
    'CNAH' => 'College of Nursing and Allied Health',
];

?>
