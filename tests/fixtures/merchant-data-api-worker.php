<?php

define('MB_RUNNING', true);
require __DIR__ . '/../../html/includes/util.php';

if (!function_exists('getallheaders')) {
    function getallheaders() { return []; }
}

class FixtureInputStream
{
    public $context;
    private int $position = 0;
    public function stream_open($path, $mode, $options, &$openedPath): bool { return $path === 'php://input'; }
    public function stream_read($count): string
    {
        $chunk = substr($GLOBALS['fixtureBody'], $this->position, $count);
        $this->position += strlen($chunk);
        return $chunk;
    }
    public function stream_eof(): bool { return $this->position >= strlen($GLOBALS['fixtureBody']); }
    public function stream_stat(): array { return []; }
}

class App
{
    public PDO $db;
    public object $user;

    public static function getInstance($name = null): self
    {
        static $app;
        if (!$app) {
            $app = new self();
            $app->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $app->db->exec("CREATE TABLE neighborhub_merchant_users (merchant_id INTEGER, user_id INTEGER, staff_role TEXT, status TEXT)");
            $app->db->exec("INSERT INTO neighborhub_merchant_users VALUES (8, 1, 'owner', 'active'), (8, 2, 'staff', 'active'), (8, 3, 'owner', 'inactive')");
            $app->user = (object)['is_admin' => false];
        }
        return $app;
    }
    public function includeModel($name): void {}
    public function includeClass($name): void {}
}

class MerchantDataTransfer
{
    public function __construct(PDO $db) {}
    public function export(int $merchantId, array $sections): array
    {
        return ['merchant_id' => $merchantId, 'sections' => $sections];
    }
    public function process(...$args): array
    {
        if (!in_array($GLOBALS['scenario'], ['preview', 'valid-import'], true)) {
            fwrite(STDERR, 'Unexpected transfer execution');
        }
        return ['summary' => [], 'fingerprint' => 'fingerprint'];
    }
}

$scenario = $argv[1];
$userId = ['staff' => 2, 'inactive' => 3, 'admin' => 4][$scenario] ?? 1;
$merchantId = in_array($scenario, ['cross-merchant', 'admin'], true) ? 9 : 8;
$action = in_array($scenario, ['forged-preview', 'valid-import'], true)
    ? 'merchant_data_import'
    : ($scenario === 'preview' ? 'merchant_data_preview' : 'merchant_data_export');
$request = ['merchant_id' => $merchantId, 'sections' => ['general']];
if ($action !== 'merchant_data_export') {
    $request['file'] = ['different' => 'file'];
}
if ($action === 'merchant_data_import') {
    $request['preview_token'] = 'fixture-token';
}
$GLOBALS['fixtureBody'] = json_encode($request, JSON_THROW_ON_ERROR);
if ($scenario === 'oversized') {
    $GLOBALS['fixtureBody'] = str_repeat('x', 5 * 1024 * 1024 + 1);
}
$_SESSION = [
    'csrf_token' => 'test-token',
    'merchant_data_preview' => [
        'token' => 'fixture-token', 'binding' => str_repeat('0', 64),
        'fingerprint' => 'fingerprint', 'expires' => time() + 60,
    ],
];
if ($scenario === 'valid-import') {
    $_SESSION['merchant_data_preview']['binding'] = hash('sha256', json_encode(
        [$merchantId, $userId, $request['sections'], $request['file']],
        JSON_THROW_ON_ERROR
    ));
}
if ($scenario !== 'guest') {
    $_SESSION['user'] = ['id' => $userId, 'is_admin' => $scenario === 'admin'];
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . ($scenario === 'csrf' ? 'bad-token' : 'test-token');
$_GET = ['action' => $action];
$_REQUEST = $_GET;

stream_wrapper_unregister('php');
stream_wrapper_register('php', FixtureInputStream::class);
register_shutdown_function(static function (): void {
    stream_wrapper_restore('php');
    fwrite(STDERR, "\n" . (http_response_code() ?: 200));
});
require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
