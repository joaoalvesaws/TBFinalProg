<?php

require __DIR__ . '/vendor/autoload.php';

use Kreait\Firebase\Factory;

$firebase = (new Factory)
    ->withServiceAccount(__DIR__ . '/private/firebase.json');

$messaging = $firebase->createMessaging();