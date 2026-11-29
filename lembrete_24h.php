<?php

require_once __DIR__ . '/includes/sessao.php';
require_once __DIR__ . '/includes/push.php';

$stmt = $pdo->query("
    SELECT
        e.id,
        e.usuario_id,
        ev.nome
    FROM escalas e
    JOIN eventos ev ON ev.id = e.evento_id
    WHERE e.status IN ('ENVIADA', 'ACEITA')
      AND ev.data = CURDATE()
      AND e.lembrete_24h_enviado = 0
");

while ($row = $stmt->fetch()) {

    try {

        enviarPushUsuario(
            $pdo,
            (int)$row['usuario_id'],
            'Lembrete de Escala',
            'Você está escalado para "' . $row['nome'] . '" amanhã.'
        );

        $upd = $pdo->prepare("
            UPDATE escalas
               SET lembrete_24h_enviado = 1
             WHERE id = ?
        ");

        $upd->execute([
            (int)$row['id']
        ]);

        echo "OK - Escala {$row['id']}<br>";

    } catch (\Throwable $e) {

        error_log(
            '[LEMBRETE 24H] ' . $e->getMessage()
        );

    }
}