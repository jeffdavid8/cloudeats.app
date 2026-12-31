<?php

define('MB_RUNNING', true);

class App
{
    public PDO $db;
    public object $user;

    public function __construct(string $path, int $userId)
    {
        $this->db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
        $this->user = (object) ['id' => $userId, 'is_admin' => false];
    }

    public static function getInstance($name = null)
    {
        return $GLOBALS['roles_test_app'];
    }

    public function includeClass($name): void {}
}

$userId = (int) $argv[2];
$GLOBALS['roles_test_app'] = new App($argv[1], $userId);
$_SESSION = ['user' => ['id' => $userId]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = json_decode(base64_decode($argv[3]), true, 512, JSON_THROW_ON_ERROR);
$_GET = ['action' => 'manage_staff_members'];
$_REQUEST = $_GET;

register_shutdown_function(static function (): void {
    fwrite(STDERR, "\nHTTP_STATUS=" . (http_response_code() ?: 200));
});
require __DIR__ . '/../../html/apps/neighborhub/neighborhub.api.php';
