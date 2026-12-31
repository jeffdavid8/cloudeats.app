<?php

// requireAdmin() exits when it denies access, so it can only be tested in its own process.
define('MB_RUNNING', true);
require __DIR__ . '/../mocks/App.php';
require __DIR__ . '/../../html/includes/AuthManager.php';

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, is_admin INTEGER)');
$db->exec("INSERT INTO users VALUES (1, 'admin', 'admin', 1), (2, 'normaluser', 'user', 0)");
App::getInstance()->authManager = new AuthManager($db);

[, $userId, $isApi] = $argv;
$_SESSION = $userId === '0' ? [] : ['user' => ['id' => (int)$userId, 'username' => 'admin']];
$_GET = $isApi === '1' ? ['api' => 'admin'] : [];
register_shutdown_function(static function (): void {
    echo '|' . (http_response_code() ?: 200);
});

AuthManager::requireAdmin();
echo 'allowed';
