<?php

$host = 'sql313.infinityfree.com';

echo "Host: $host <br>";
echo "IP: " . gethostbyname($host) . "<br>";

$porta = 3306;

$fp = @fsockopen($host, $porta, $errno, $errstr, 10);

if ($fp) {
    echo "Porta aberta";
    fclose($fp);
} else {
    echo "Erro: $errno - $errstr";
}
