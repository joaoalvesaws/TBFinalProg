<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require 'conexao.php';
require 'firebase.php';
require 'notificacao.php';

$stmt = $pdo->prepare("
    SELECT token
    FROM dispositivos
    WHERE usuario_id = ?
");

$stmt->execute([5]);

$token = trim($stmt->fetchColumn());

echo "<pre>";
echo $token;
echo "\nTamanho: " . strlen($token);
echo "</pre>";

try {

    enviarNotificacao(
        $messaging,
        $token,
        'Teste PHP',
        'Mensagem enviada pelo PHP'
    );

    echo '<br>ENVIADO';

} catch (\Throwable $e) {

    echo '<pre>';
    echo $e->getMessage();
    echo '</pre>';
}