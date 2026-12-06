<?php

define('MB_RUNNING', true);

class App
{
    public PDO $db;
    public object $user;

    public static function getInstance($name = null): self
    {
        return $GLOBALS['confirm_app'];
    }

    public function includeModel($name): void {}
    public function includeClass($name): void {}
}

class Order
{
    public static array $order;

    public static function getOrderById($id): array
    {
        return self::$order;
    }

    public static function confirmOrder($id): bool
    {
        self::$order['state'] = 'CONFIRMED';
        return true;
    }

    public static function confirmHolodeckDelivery($id, $merchantId): bool
    {
        if (self::$order['sandbox_mode'] !== true || self::$order['stripe_payment_intent_id'] !== null) {
            return false;
        }
        return self::confirmOrder($id);
    }
}

class Vault
{
    public static function addFundsToUser(...$arguments): void
    {
        $GLOBALS['calls'][] = 'vault_deposit';
    }
}

class StripeStub
{
    public static function setApiKey($key): void
    {
        $GLOBALS['calls'][] = 'stripe_key';
    }
}

class PaymentIntentStub
{
    public string $status = 'requires_capture';

    public static function retrieve($id): self
    {
        $GLOBALS['calls'][] = 'stripe_retrieve';
        return new self();
    }

    public function capture(): void
    {
        $GLOBALS['calls'][] = 'stripe_capture';
    }
}

class NeighborhubReporting
{
    public function __construct($db) {}
    public function recordEvent(...$args): void {}
}

function render($template, $variables, $return = false): string
{
    return 'Synthetic order card';
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['sandbox', 'live', 'holodeck', 'holodeck-safe'], true)) {
    throw new RuntimeException('Invalid confirmation test mode.');
}
class_alias(StripeStub::class, 'Stripe\Stripe');
class_alias(PaymentIntentStub::class, 'Stripe\PaymentIntent');
$app = new App();
$app->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$app->db->exec("CREATE TABLE neighborhub_merchant_users (id INTEGER, user_id INTEGER, merchant_id INTEGER, status TEXT, staff_role TEXT)");
$app->db->exec("INSERT INTO neighborhub_merchant_users VALUES (1, 7, 10, 'active', 'owner')");
$app->db->exec('CREATE TABLE neighborhub_orders (id INTEGER, merchant_id INTEGER)');
$app->db->exec('INSERT INTO neighborhub_orders VALUES (5, 10)');
$app->user = (object) ['id' => 7, 'is_admin' => false];
$GLOBALS['confirm_app'] = $app;
$GLOBALS['calls'] = [];
Order::$order = [
    'id' => 5, 'merchant_id' => 10, 'order_type' => 'ONLINE',
    'sandbox_mode' => $mode !== 'live', 'stripe_payment_intent_id' => $mode === 'holodeck-safe' ? null : 'synthetic_intent',
    'state' => 'PENDING_CONFIRMATION', 'total_amount' => 10,
];
if (in_array($mode, ['holodeck', 'holodeck-safe'], true)) {
    putenv('HOLODECK_INSTANCE=1');
} else {
    putenv('HOLODECK_INSTANCE');
}
$_SESSION = ['user' => ['id' => 7]];
$_GET = ['action' => 'confirm_order'];
$_REQUEST = $_GET;
$_POST = ['order_id' => 5, 'merchant_id' => 10];
$_SERVER['REQUEST_METHOD'] = 'POST';
register_shutdown_function(static function (): void {
    fwrite(STDERR, json_encode([
        'status' => http_response_code() ?: 200,
        'calls' => $GLOBALS['calls'],
        'state' => Order::$order['state'],
    ], JSON_THROW_ON_ERROR));
});
require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
