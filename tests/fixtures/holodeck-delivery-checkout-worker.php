<?php

define('MB_RUNNING', true);
require '/probe/html/includes/classes/HolodeckDatabase.class.php';

class App
{
    public PDO $db;
    public object $user;

    public static function getInstance($name = null): self
    {
        return $GLOBALS['delivery_checkout_app'];
    }

    public function includeModel($name): void {}
    public function includeClass($name): void {}
}

class Merchant
{
    public static function getMerchantById($id): ?object
    {
        $statement = App::getInstance()->db->prepare(
            'SELECT id, sandbox_mode, delivery_assignment_mode, platform_flat_fee, platform_fee_rate
             FROM neighborhub_merchants WHERE id = ?'
        );
        $statement->execute([$id]);
        $merchant = $statement->fetch(PDO::FETCH_OBJ);
        return $merchant ?: null;
    }

    public static function getOperationalStatus($merchant): array
    {
        return ['status' => 'open', 'message' => 'Synthetic merchant is open'];
    }
}

class NeighborhubReporting
{
    public function __construct($db) {}
    public function recordEvent(...$args): void {}
}

class StripeCheckoutCanary
{
    public static function setApiKey($key): never
    {
        throw new RuntimeException('Unexpected Stripe call in the synthetic checkout test.');
    }
}

function config($key): string
{
    return 'https://simulation.invalid';
}

if (getenv('HOLODECK_INSTANCE') !== '1' || $argc !== 2
    || !preg_match('/^Synthetic delivery instructions [a-f0-9]{16}$/D', $argv[1])) {
    throw new RuntimeException('Invalid synthetic delivery checkout request.');
}
$app = new App();
$app->db = HolodeckDatabase::connect();
$identity = $app->db->query('SELECT DATABASE() AS db, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
$merchant = $app->db->query('SELECT sandbox_mode, delivery_assignment_mode FROM neighborhub_merchants WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
if (!$identity || $identity['db'] !== 'holodeck_imitation'
    || !str_starts_with($identity['account'], 'holodeck_imitation@')
    || !$merchant || (int) $merchant['sandbox_mode'] !== 1 || $merchant['delivery_assignment_mode'] !== 'manual') {
    throw new RuntimeException('The checkout worker requires the synthetic manual-delivery merchant.');
}
$app->user = (object) ['id' => 1, 'is_admin' => false];
$GLOBALS['delivery_checkout_app'] = $app;
putenv('STRIPE_SECRET_KEY');
putenv('STRIPE_FEE_PERCENT=0.029');
putenv('STRIPE_FEE_FLAT=0.30');
class_alias(StripeCheckoutCanary::class, 'Stripe\Stripe');
require '/probe/html/apps/neighborhub/includes/models/order.model.php';
require '/probe/html/apps/neighborhub/includes/models/customer.model.php';
require '/probe/html/apps/neighborhub/includes/models/menu.model.php';
$_SESSION = ['user' => ['id' => 1]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['action' => 'create_checkout_session'];
$_REQUEST = $_GET;
$_POST = [
    'merchant_id' => 1,
    'basket' => ['items' => [[
        'product_id' => 1, 'quantity' => 2, 'unit_price' => 0.01,
        'merchant_lat' => 30, 'merchant_lon' => -97,
    ]]],
    'totals' => ['tips' => 0],
    'delivery' => true,
    'delivery_address' => '2 Synthetic Customer Street',
    'delivery_lat' => 30,
    'delivery_lon' => -97,
    'delivery_notes' => $argv[1],
    'customer_phone' => '',
];
register_shutdown_function(static function (): void {
    fwrite(STDERR, "\nCHECKOUT_STATE=" . base64_encode(json_encode([
        'status' => http_response_code() ?: 200,
        'session' => $_SESSION,
    ], JSON_THROW_ON_ERROR)) . "\n");
});
require '/probe/html/apps/neighborhub/neighborhub.api.php';
