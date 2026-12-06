<?php

define('MB_RUNNING', true);

class App
{
    public PDO $db;
    public object $user;

    public function __construct(int $userId)
    {
        $this->db = new PDO(getenv('POS_TEST_MYSQL_DSN'), getenv('POS_TEST_MYSQL_USER'), getenv('POS_TEST_MYSQL_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $this->user = (object) ['id' => $userId, 'is_admin' => false];
    }

    public static function getInstance($name = null)
    {
        return $GLOBALS['pos_test_app'];
    }

    public function includeModel($name): void {}
    public function includeClass($name): void
    {
        if ($name === 'WalkInCheckout') {
            require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/WalkInCheckout.class.php';
        }
    }
}

class Merchant
{
    public static function getMerchantById($id)
    {
        return $id === 10 ? (object) ['sandbox_mode' => false] : null;
    }
}

class Menu
{
    public static function productHasActiveMenuAssignment($productId, $merchantId): bool
    {
        return true;
    }
}

class Order
{
    public static function getOrderById($id)
    {
        $statement = App::getInstance()->db->prepare('SELECT * FROM neighborhub_orders WHERE id = ?');
        $statement->execute([$id]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    public static function confirmOrder($id): bool
    {
        $statement = App::getInstance()->db->prepare("UPDATE neighborhub_orders SET state = 'CONFIRMED' WHERE id = ? AND state = 'PENDING_CONFIRMATION'");
        $statement->execute([$id]);
        return $statement->rowCount() === 1;
    }

    public static function denyOrder($id, $reason): bool
    {
        $statement = App::getInstance()->db->prepare("UPDATE neighborhub_orders SET state = 'CANCELLED' WHERE id = ? AND state = 'PENDING_CONFIRMATION'");
        $statement->execute([$id]);
        return $statement->rowCount() === 1;
    }
}

class Vault
{
    public static function addFundsToUser(...$args): void
    {
        throw new RuntimeException('Walk-in payments must not credit the vault.');
    }
}

function render($template, $variables, $return = false): string
{
    return '<div>Test order</div>';
}

$userId = (int) $argv[2];
$GLOBALS['pos_test_app'] = new App($userId);
$_SESSION = ['user' => ['id' => $userId]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = json_decode(base64_decode($argv[3]), true, 512, JSON_THROW_ON_ERROR);
$_GET = ['action' => $argv[1]];
$_REQUEST = $_GET;

register_shutdown_function(static function (): void {
    fwrite(STDERR, "\nHTTP_STATUS=" . (http_response_code() ?: 200));
});
require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
