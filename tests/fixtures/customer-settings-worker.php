<?php

define('MB_RUNNING', true);
require __DIR__ . '/../../html/includes/util.php';
require __DIR__ . '/../../html/apps/neighborhub/includes/models/customer.model.php';

if (!function_exists('getallheaders')) {
    function getallheaders() { return []; }
}

class App
{
    public PDO $db;

    public static function getInstance($name = null): self
    {
        static $app;
        if (!$app) {
            $app = new self();
            $app->db = new PDO('sqlite::memory:');
            $app->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $app->db->sqliteCreateFunction('NOW', static function () { return '2026-01-01'; });
            $app->db->exec("CREATE TABLE neighborhub_customers (id INTEGER, user_id INTEGER, display_name TEXT, phone TEXT, delivery_locations TEXT, status TEXT, updated_at TEXT)");
            $app->db->exec("INSERT INTO neighborhub_customers VALUES (12, 7, 'Original', '123', '[]', 'paused', NULL), (99, 8, 'Other', '456', '[]', 'active', NULL)");
        }
        return $app;
    }

    public function includeModel($name): void {}
    public function includeClass($name): void {}
}

$scenario = $argv[1];
$app = App::getInstance();
if (str_starts_with($scenario, 'locations-')) {
    $stored = '[{"address":"First","latitude":"40","longitude":"-85","delivery_notes":"Door","extra":{"nested":{}}},{"address":"Second","latitude":"41","longitude":"-86","delivery_notes":""}]';
    if ($scenario === 'locations-empty') $stored = '{}';
    if ($scenario === 'locations-null') $stored = 'null';
    if ($scenario === 'locations-malformed') $stored = '{"unexpected":true}';
    if ($scenario === 'locations-invalid-default') $stored = '[{"address":"First","latitude":"40","longitude":"-85"},{"address":"Second"}]';
    $stmt = $app->db->prepare('UPDATE neighborhub_customers SET delivery_locations = ? WHERE id = 12');
    $stmt->execute([$stored]);
}
if ($scenario === 'failure' || $scenario === 'locations-failure') {
    $app->db->exec("CREATE TRIGGER reject_update BEFORE UPDATE ON neighborhub_customers BEGIN SELECT RAISE(FAIL, 'test failure'); END");
}
$_SESSION = ['csrf_token' => 'test-token'];
if (!in_array($scenario, ['guest', 'locations-guest'], true)) {
    $_SESSION['user'] = ['id' => in_array($scenario, ['missing', 'locations-missing'], true) ? 9 : 7];
}
$_SERVER['REQUEST_METHOD'] = $scenario === 'get' || in_array($scenario, ['locations-read', 'locations-empty', 'locations-null', 'locations-malformed'], true) ? 'GET' : 'POST';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (in_array($scenario, ['csrf', 'locations-csrf'], true) ? 'bad-token' : 'test-token');
$_GET = ['action' => 'update_customer_settings'];
$_POST = [
    'display_name' => $scenario === 'long' ? str_repeat('a', 256) : ' Updated ',
    'phone' => $scenario === 'invalid' ? ['555'] : ' 555 ',
    'customer_id' => 99,
    'user_id' => 8,
    'status' => 'active',
];
if (str_starts_with($scenario, 'locations-')) {
    $read = $_SERVER['REQUEST_METHOD'] === 'GET';
    $_GET['action'] = $read ? 'get_customer_delivery_locations' : 'update_customer_delivery_locations';
    $operation = [
        'locations-add' => 'add', 'locations-edit' => 'edit', 'locations-remove' => 'remove',
        'locations-default' => 'default', 'locations-invalid-default' => 'default',
    ][$scenario] ?? 'edit';
    $_POST = [
        'operation' => $operation,
        'index' => 1,
        'version' => $scenario === 'locations-stale' ? str_repeat('0', 64) : hash('sha256', $stored),
        'user_id' => 8,
        'location' => [
            'address' => ' Updated Address ', 'latitude' => $scenario === 'locations-invalid' ? 91 : '40.5',
            'longitude' => '-85.5', 'delivery_notes' => ' Side door ', 'extra' => 'do not trust',
        ],
    ];
    if ($scenario === 'locations-edit') $_POST['index'] = 0;
}
$_REQUEST = $_GET;

register_shutdown_function(static function () use ($app): void {
    $rows = $app->db->query('SELECT id, display_name, phone, status FROM neighborhub_customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $locations = $app->db->query('SELECT delivery_locations FROM neighborhub_customers ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    fwrite(STDERR, "\nRESULT:" . json_encode(['status' => http_response_code() ?: 200, 'rows' => $rows, 'stored_locations' => $locations]));
});
require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
