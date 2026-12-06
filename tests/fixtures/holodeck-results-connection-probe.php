<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/ResultsDatabase.php';

try {
    $db = ResultsDatabase::connect();
    echo 'DATABASE=' . $db->query('SELECT DATABASE()')->fetchColumn() . "\n";
    echo 'ACCOUNT=' . $db->query('SELECT CURRENT_USER()')->fetchColumn() . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
