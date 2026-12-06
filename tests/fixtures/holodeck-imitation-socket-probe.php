<?php

define('MB_RUNNING', true);
require_once '/probe/html/includes/classes/HolodeckDatabase.class.php';

try {
    HolodeckDatabase::connect();
    echo "DATABASE=holodeck_imitation\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
