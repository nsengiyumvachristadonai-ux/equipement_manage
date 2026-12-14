<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config/databases.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../models/AuthService.php';

try {
    $database = new Database();
    $controller = new AuthController(
        $database->getConnection(),
        AuthService::getSigningSecret()
    );
    $controller->handle();
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'erreur lors de l\'opération de la base de données']);
} catch (RuntimeException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Authentication is not configured']);
}
