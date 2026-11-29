<?php

require_once __DIR__ . '/../firebase.php';
require_once __DIR__ . '/../notificacao.php';

function enviarPushUsuario(PDO $pdo, int $usuarioId, string $titulo, string $mensagem): void
{
    global $messaging;

    $stmt = $pdo->prepare("
        SELECT token
        FROM dispositivos
        WHERE usuario_id = ?
    ");

    $stmt->execute([$usuarioId]);

    $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tokens as $token) {

        try {

            enviarNotificacao(
                $messaging,
                $token,
                $titulo,
                $mensagem
            );

        } catch (\Kreait\Firebase\Exception\Messaging\NotFound $e) {

            $pdo->prepare("
                DELETE FROM dispositivos
                WHERE token = ?
            ")->execute([$token]);

        }

    }

}