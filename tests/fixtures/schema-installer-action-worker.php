<?php

define('MB_RUNNING', true);

class SchemaInstallerTestResult
{
    public function fetchColumn(): string
    {
        return 'schema_install_test';
    }
}

class SchemaInstallerTestDb
{
    public function query(string $sql): SchemaInstallerTestResult
    {
        if ($sql !== 'SELECT DATABASE()') {
            throw new RuntimeException('Unexpected query');
        }
        return new SchemaInstallerTestResult();
    }
}

class App
{
    public SchemaInstallerTestDb $db;

    public static function getInstance(): self
    {
        $app = new self();
        $app->db = new SchemaInstallerTestDb();
        return $app;
    }
}

$case = $argv[1];
$_SESSION = ['schema_install_token' => 'valid-token'];
$_SERVER['REQUEST_METHOD'] = $case === 'get' ? 'GET' : 'POST';
$_POST = [
    'schema_install_token' => $case === 'token' ? 'wrong' : 'valid-token',
    'schema_install_database' => $case === 'database' ? 'wrong' : 'schema_install_test',
    'schema_install_backup' => $case === 'backup' ? 'no' : 'yes',
];

ob_start();
require __DIR__ . '/../../html/apps/admin/actions/db/install_db.action.php';
$output = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'output' => $output], JSON_THROW_ON_ERROR);
