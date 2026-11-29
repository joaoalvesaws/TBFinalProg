<?php

    
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


require 'firebase.php';
require 'notificacao.php';

$token = 'e_wCL1etQ_SefVfzSgZqJO:APA91bGb1g8NSIt4w5MUbpCT9A9hc_Z2H72QgrAxBnTgzomIoHtdn7agnM1mK7BrDTjDc7Kl1qLyzNmqccUQoSE5ezAL_B0OYyS4c5MBML77vLO0gfPRad4';

enviarNotificacao(
    $messaging,
    $token,
    'Teste Kosmos',
    'Push enviado pelo PHP 🚀'
);

echo 'OK';