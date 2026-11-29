<?php

require 'conexao.php';
require 'includes/push.php';

$stmt = $pdo->query("
    SELECT
        e.usuario_id,
        ev.nome,
        ev.data
    FROM escalas e
    JOIN eventos ev ON ev.id = e.evento_id
    WHERE e.status IN ('ENVIADA', 'ACEITA')
      AND ev.data = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
");

while ($row = $stmt->fetch()) {

    enviarPushUsuario(
        $pdo,
        (int)$row['usuario_id'],
        'Lembrete de Escala',
        'Você está escalado para "' . $row['nome'] . '" amanhã.'
    );
}