<?php

define('MB_RUNNING', true);
require '/probe/html/includes/classes/HolodeckDatabase.class.php';

class App
{
    public PDO $db;
    public object $user;

    public static function getInstance($name = null): self
    {
        return $GLOBALS['delivery_api_app'];
    }

    public function includeModel($name): void {}
    public function includeClass($name): void {}
}

class Merchant
{
    public static function getMerchantById($id): object
    {
        return (object) [
            'stripe_api_key' => null,
            'platform_fee_rate' => 4,
            'platform_flat_fee' => 0,
            'user_id' => 1,
        ];
    }
}

class NeighborhubReporting
{
    public function __construct($db) {}
    public function recordEvent(...$args): void {}
}

class Vault
{
    public static function addFundsToUser(...$args): void
    {
        throw new RuntimeException('Unexpected Vault deposit in the synthetic delivery test.');
    }

    public static function transfer(...$args): void
    {
        throw new RuntimeException('Unexpected Vault settlement in the synthetic delivery test.');
    }
}

function render($template, $variables, $return = false): string
{
    return 'Synthetic order card';
}

if (getenv('HOLODECK_INSTANCE') !== '1' || !in_array($argc, [4, 5], true)
    || !in_array($argv[1], ['confirm_order', 'mark_ready_for_pickup', 'accept_delivery', 'complete_delivery'], true)
    || ($argc === 5 && ($argv[4] !== '--race'
        || !in_array($argv[1], ['accept_delivery', 'complete_delivery'], true)))
    || !preg_match('/^[0-9]+$/D', $argv[2]) || !preg_match('/^[0-9]+$/D', $argv[3])) {
    throw new RuntimeException('Invalid synthetic delivery API request.');
}
$app = new App();
$app->db = HolodeckDatabase::connect();
$identity = $app->db->query('SELECT DATABASE() AS db, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
if (!$identity || $identity['db'] !== 'holodeck_imitation'
    || !str_starts_with($identity['account'], 'holodeck_imitation@')) {
    throw new RuntimeException('Unexpected synthetic database identity.');
}
$orderId = (int) $argv[3];
if ($orderId > 0) {
    $check = $app->db->prepare(
        'SELECT o.sandbox_mode, o.delivery_requested, m.sandbox_mode AS merchant_sandbox,
                m.delivery_assignment_mode
         FROM neighborhub_orders o JOIN neighborhub_merchants m ON m.id = o.merchant_id WHERE o.id = ?'
    );
    $check->execute([$orderId]);
    $order = $check->fetch(PDO::FETCH_ASSOC);
    if (!$order || (int) $order['sandbox_mode'] !== 1 || (int) $order['delivery_requested'] !== 1
        || (int) $order['merchant_sandbox'] !== 1 || $order['delivery_assignment_mode'] !== 'manual') {
        throw new RuntimeException('The API worker requires an existing synthetic sandbox delivery order.');
    }
}
$userId = (int) $argv[2];
$app->user = (object) ['id' => $userId, 'is_admin' => false];
$GLOBALS['delivery_api_app'] = $app;
$_SESSION = $userId > 0 ? ['user' => ['id' => $userId]] : [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['action' => $argv[1]];
$_POST = $orderId > 0 ? ['order_id' => $orderId] : [];
if (in_array($argv[1], ['confirm_order', 'mark_ready_for_pickup'], true)) {
    $_POST['merchant_id'] = 1;
}
$_REQUEST = $_GET;

require '/probe/html/apps/neighborhub/includes/models/order.model.php';
require '/probe/html/apps/neighborhub/includes/models/courier.model.php';
if ($argc === 5) {
    fwrite(STDERR, 'READY=' . $app->db->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n");
    stream_set_timeout(STDIN, 15);
    if (fgets(STDIN) !== "start\n") {
        throw new RuntimeException('Synthetic courier race start signal missing.');
    }
}
register_shutdown_function(static function (): void {
    fwrite(STDERR, "\nHTTP_STATUS=" . (http_response_code() ?: 200) . "\n");
});
require '/probe/html/apps/neighborhub/neighborhub.api.php';
