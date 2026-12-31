<?php

define('MB_RUNNING', true);
// stderr carries the JSON state the test parses, so keep error_log() out of it
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

class App
{
    public $db;
    public $user;

    public function __construct()
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE neighborhub_products (id INTEGER PRIMARY KEY, name TEXT, price REAL, description TEXT, type TEXT, meta TEXT)');
        $this->db->exec("INSERT INTO neighborhub_products VALUES (1, 'Test Sandwich', 10.00, '', 'default', '{}')");
        $this->user = (object)['id' => 7, 'is_admin' => false];
    }

    public static function getInstance($name = null)
    {
        return $GLOBALS['neighborhub_test_app'];
    }

    public function includeModel($model): void {}
    public function includeClass($class): void {}
}

class Merchant
{
    public static $mode = '';

    public static function getMerchantById($id)
    {
        return (object)[
            'sandbox_mode' => 1,
            'delivery_assignment_mode' => self::$mode === 'manual-delivery' ? 'manual' : 'disabled',
            'platform_flat_fee' => 0,
            'platform_fee_rate' => 0.04,
        ];
    }

    public static function getOperationalStatus($merchant)
    {
        return self::$mode === 'closed'
            ? ['status' => 'closed', 'message' => 'Temporarily paused']
            : ['status' => 'open', 'message' => 'Open'];
    }

    public static function canScheduleOrders($merchant): array
    {
        return ['allowed' => self::$mode !== 'closed', 'message' => ''];
    }
}

class Menu
{
    public static $mode = '';

    public static function productHasActiveMenuAssignment($productId, $merchantId): bool
    {
        return self::$mode !== 'unavailable';
    }
}

class Customer
{
    public static function getCustomerByUserId($userId)
    {
        return (object)['id' => 42, 'delivery_locations' => []];
    }

    public static function update($customerId, array $update): bool
    {
        return true;
    }
}

function config($key)
{
    return 'https://example.test';
}

$mode = $argv[1] ?? 'success';
putenv('STRIPE_SECRET_KEY');
require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/order.model.php';
Merchant::$mode = $mode;
Menu::$mode = $mode;
$GLOBALS['neighborhub_test_app'] = new App();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = [];
$_POST = [
    'action' => 'create_checkout_session',
    'merchant_id' => 10,
    'basket' => [
        'items' => [[
            'product_id' => 1,
            'quantity' => 2,
            'unit_price' => 0.01,
            'base_price' => 0.01,
            'merchant_lat' => 30,
            'merchant_lon' => -97,
        ]],
    ],
    'totals' => ['tips' => 0],
    'delivery' => $mode === 'manual-delivery',
    'delivery_address' => $mode === 'manual-delivery' ? '123 Synthetic Street' : '',
    'delivery_lat' => $mode === 'manual-delivery' ? 30.0 : '',
    'delivery_lon' => $mode === 'manual-delivery' ? -97.0 : '',
    'delivery_notes' => $mode === 'manual-delivery' ? 'Ring bell' : '',
    'customer_phone' => '',
    'return_url' => $mode === 'manual-delivery'
        ? 'https://example.test/?app=neighborhub&view=customer&p=dashboard'
        : 'https://example.test/?app=neighborhub&view=merchant&p=pos&merchant_id=10',
    'cancel_url' => $mode === 'manual-delivery'
        ? 'https://example.test/?app=neighborhub&view=customer&p=dashboard'
        : 'https://example.test/?app=neighborhub&view=merchant&p=pos&merchant_id=10',
];
$_REQUEST = ['action' => 'create_checkout_session'];
if ($mode === 'guest-delivery') {
    $_GET = ['action' => 'accept_delivery'];
    $_REQUEST = $_GET;
}
$_SESSION = [];

register_shutdown_function(static function (): void {
    fwrite(STDERR, json_encode([
        'status' => http_response_code() ?: 200,
        'session' => $_SESSION,
    ]));
});

require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
