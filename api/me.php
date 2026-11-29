<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../includes/sessao.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);

    echo json_encode([
        'erro' => 'nao autenticado'
    ]);
    exit;
}

echo json_encode([
    'usuario_id' => (int) $_SESSION['usuario_id']
]);