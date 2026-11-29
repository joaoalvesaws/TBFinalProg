<?php

    ini_set('display_errors', 1);
error_reporting(E_ALL);

    
    
require __DIR__ . '/../includes/sessao.php';
require __DIR__ . '/../conexao.php';

header('Content-Type: application/json');

$usuario = usuarioAtual();

if (!$usuario) {

    echo 'NAO LOGADO';

    exit;
}

$token = trim($_POST['token'] ?? '');

if ($token === '') {
    http_response_code(400);
    exit('token vazio');
}

$stmt = $pdo->prepare("
    INSERT INTO dispositivos(usuario_id, token)
    VALUES(?, ?)
    ON DUPLICATE KEY UPDATE
        usuario_id = VALUES(usuario_id)
");

$stmt->execute([
    $usuario['id'],
    $token
]);

echo json_encode([
    'ok' => true
]);