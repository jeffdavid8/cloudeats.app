<?php

define('MB_RUNNING', true);
require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/WalkInCheckout.class.php';

$db = new PDO(getenv('POS_TEST_MYSQL_DSN'), getenv('POS_TEST_MYSQL_USER'), getenv('POS_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

try {
    $result = (new WalkInCheckout($db))->complete(10, 7, $argv[1]);
    echo json_encode(['order_id' => $result['order_id']], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage());
    exit(1);
}
