<?php
// ml_proxy.php - Proxy for ML API calls
header('Content-Type: application/json');

// ML API Configuration
define('ML_API_URL', 'http://localhost:5000'); // Update with your ML API URL

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Get input data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

// Prepare data for ML API
$data = [
    'title' => $input['title'] ?? '',
    'abstract' => $input['abstract'] ?? '',
    'existing_abstracts' => $input['existing_abstracts'] ?? [],
    'inventors' => $input['inventors'] ?? '',
    'description' => $input['description'] ?? '',
    'claims' => $input['claims'] ?? ''
];

// Call ML API
$ch = curl_init(ML_API_URL . '/predict');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Content-Length: ' . strlen(json_encode($data))
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($httpCode == 200 && !$error) {
    echo $response;
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'ML API unavailable',
        'details' => $error ?: 'HTTP ' . $httpCode
    ]);
}
?>