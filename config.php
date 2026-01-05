
<?php
// config.php

// DB CREDENTIALS
$host = 'localhost';
$db   = 'airajmaster';
$user = 'admin';
$pass = 'Admin@123';

// OPTIMIZED CONNECTION
$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    die(json_encode(['error' => "DB Connection Failed: " . $e->getMessage()]));
}

// OLLAMA HELPER
function callOllama($endpoint, $data) {
    $ch = curl_init("http://localhost:11434" . $endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        return ['error' => 'Ollama Error: ' . curl_error($ch)];
    }
    curl_close($ch);
    return json_decode($response, true);
}
?>