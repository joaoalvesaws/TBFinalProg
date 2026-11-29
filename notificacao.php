<?php

use Kreait\Firebase\Messaging\CloudMessage;

function enviarNotificacao($messaging, $token, $titulo, $mensagem)
{
    $message = CloudMessage::fromArray([
        'token' => $token,
        'notification' => [
            'title' => $titulo,
            'body'  => $mensagem,
        ],
        'android' => [
            'priority' => 'high'
        ]
    ]);

    return $messaging->send($message);
}