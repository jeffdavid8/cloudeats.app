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

$tokenActions = ['get_courier_location', 'get_order', 'cancel_order', 'reorder_items'];
$notificationActions = ['get_notifications', 'get_unread_notification_count', 'mark_notification_read',
    'mark_all_notifications_read', 'dismiss_notification', 'delete_notification',
    'delete_all_dismissed_notifications'];
if (getenv('HOLODECK_INSTANCE') !== '1' || !in_array($argc, [4, 5], true)
    || !in_array($argv[1], ['confirm_order', 'mark_ready_for_pickup', 'accept_delivery', 'complete_delivery',
        'update_location', 'mark_arrived', 'get_order_ticket', 'promote_scheduled_order', 'cancel_scheduled_order',
        'get_available_jobs', 'get_system_state', ...$tokenActions, ...$notificationActions], true)
    || ($argc === 5 && !(
        ($argv[4] === '--race' && in_array($argv[1], ['accept_delivery', 'complete_delivery'], true))
        || ($argv[1] === 'complete_delivery' && in_array($argv[4], ['left_at_door', 'handed_to_customer'], true))
        || ($argv[1] === 'update_location' && preg_match('/^-?[0-9.]+,-?[0-9.]+,[0-9.]+$/D', $argv[4]))
        || (in_array($argv[1], $tokenActions, true) && preg_match('/^[0-9a-f]+$/D', $argv[4]))
        || (in_array($argv[1], $notificationActions, true) && preg_match('/^[0-9]+$/D', $argv[4]))
    ))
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
if ($argv[1] === 'complete_delivery') {
    $_POST['delivery_method'] = $argc === 5 && $argv[4] !== '--race'
        ? $argv[4]
        : 'handed_to_customer';
}
if ($argv[1] === 'update_location') {
    [$_POST['latitude'], $_POST['longitude'], $_POST['accuracy']] = explode(',', $argv[4]);
}
if (in_array($argv[1], $tokenActions, true) && $argc === 5) {
    $_POST['tracking_token'] = $argv[4];
}
if ($argv[1] === 'get_system_state') {
    // A client-supplied identity that the API must ignore
    $_POST['user_id'] = 1;
}
if (in_array($argv[1], $notificationActions, true)) {
    $_POST['user_type'] = 'merchant';
    $_POST['merchant_id'] = 1;
    if ($argc === 5) {
        $_POST['notification_id'] = $argv[4];
    }
}
if (in_array($argv[1], ['confirm_order', 'mark_ready_for_pickup'], true)) {
    $_POST['merchant_id'] = 1;
}
$_REQUEST = $_GET;

require '/probe/html/apps/neighborhub/includes/models/order.model.php';
require '/probe/html/apps/neighborhub/includes/models/courier.model.php';
require '/probe/html/apps/neighborhub/includes/models/notification.model.php';
if ($argc === 5 && $argv[4] === '--race') {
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
