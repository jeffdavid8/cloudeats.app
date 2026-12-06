<?php

define('MB_RUNNING', true);

class App
{
    public PDO $db;

    public static function getInstance($name = null)
    {
        return $GLOBALS['courier_test_app'];
    }
}

$app = new App();
$app->db = new PDO(getenv('POS_TEST_MYSQL_DSN'), getenv('POS_TEST_MYSQL_USER'), getenv('POS_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$GLOBALS['courier_test_app'] = $app;
require __DIR__ . '/../../html/apps/neighborhub/includes/models/order.model.php';

$jobs = Order::getAvailableOrders();
echo json_encode([
    'jobs' => $jobs === false ? false : array_map(static fn(array $job): int => (int) $job['id'], $jobs),
    'walk_in_claimed' => Order::acceptDeliveryJob((int) $argv[1], 1),
    'delivery_claimed' => Order::acceptDeliveryJob((int) $argv[2], 1),
], JSON_THROW_ON_ERROR);
