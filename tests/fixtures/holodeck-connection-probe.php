<?php

define('MB_RUNNING', true);
$_SERVER['HTTP_HOST'] = $argv[1] ?? 'simulation.invalid';
$_SERVER['HTTPS'] = 'off';
$_SERVER['REQUEST_METHOD'] = 'CLI';
$_SERVER['REQUEST_URI'] = '/';

require_once '/probe/html/includes/util.php';
require_once '/probe/html/includes/SecurityHeaders.php';
require_once '/probe/html/includes/AuthManager.php';
require_once '/probe/html/includes/app.php';

try {
    $app = App::getInstance();
    $result = $app->db->query('SELECT DATABASE()')->fetchColumn();
    echo "DATABASE={$result}\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
