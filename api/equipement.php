<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config/databases.php';
require_once __DIR__ . '/../models/AuthService.php';
require_once __DIR__ . '/../controllers/EquipController.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    $auth = new AuthService($db, AuthService::getSigningSecret());
    $authenticatedUser = $auth->getAuthenticatedUser();
    if ($authenticatedUser === null) {
        http_response_code(401);
        echo json_encode(['message' => 'Authentication required']);
        exit;
    }

    $controller = new EquipController($db, $authenticatedUser);
    $controller->handle();
} catch (PDOException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Erreur lors de l\'opération de la base de données']);
} catch (RuntimeException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Authentication is not configured']);
}
