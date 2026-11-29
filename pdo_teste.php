<?php

try {

    $pdo = new PDO(
        "mysql:host=sql313.infinityfree.com;port=3306;dbname=if0_43330794_escalas;charset=utf8mb4",
        "if0_43330794",
        "kosmos2026"
    );

    echo "CONECTADO COM SUCESSO";

} catch (PDOException $e) {

    echo "<pre>";
    echo $e->getMessage();
    echo "</pre>";

}