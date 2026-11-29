<?php

file_put_contents(
    __DIR__ . '/token_log.txt',
    date('Y-m-d H:i:s')
    . PHP_EOL
    . 'GET=' . print_r($_GET, true)
    . PHP_EOL
    . 'POST=' . print_r($_POST, true)
    . PHP_EOL
    . 'RAW=' . file_get_contents('php://input')
    . PHP_EOL
    . 'UA=' . ($_SERVER['HTTP_USER_AGENT'] ?? '')
    . PHP_EOL
    . str_repeat('-', 50)
    . PHP_EOL,
    FILE_APPEND
);

echo 'ok';