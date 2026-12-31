<?php
if (!defined('MB_RUNNING')) exit;

require_once dirname(__DIR__, 4) . '/includes/classes/DatabaseSchemaInstaller.class.php';

$app = App::getInstance();
$database = $app->db->query('SELECT DATABASE()')->fetchColumn();
if (!is_string($database) || $database === '') {
  throw new RuntimeException('Unable to determine the target database.');
}

$token = $_SESSION['schema_install_token'] ?? null;
$submittedToken = $_POST['schema_install_token'] ?? null;
$confirmedDatabase = $_POST['schema_install_database'] ?? null;
$confirmedBackup = $_POST['schema_install_backup'] ?? null;

echo '<h1>Install Database</h1>';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  $token = bin2hex(random_bytes(32));
  $_SESSION['schema_install_token'] = $token;
  echo '<p><strong>Warning: this rebuild drops the tables in the schema, including users, orders, and migration history. Their data will be lost.</strong></p>';
  echo '<p>Use a separate empty database for reconstruction. The schema installer does not reconcile migration history.</p>';
  echo '<p><a class="btn" href="?app=admin&amp;p=download_db&amp;type=json">Download a database backup</a></p>';
  echo '<form method="post" action="?app=admin&amp;p=install_db">';
  echo '<input type="hidden" name="schema_install_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
  echo '<p>Type the target database name <strong>' . htmlspecialchars($database, ENT_QUOTES, 'UTF-8') . '</strong> to confirm:</p>';
  echo '<input type="text" name="schema_install_database" required>';
  echo '<p><label><input type="checkbox" name="schema_install_backup" value="yes" required><span>I have a verified backup and understand this rebuild deletes data.</span></label></p>';
  echo '<button class="btn red" type="submit">Rebuild Database</button></form>';
  return;
}

unset($_SESSION['schema_install_token']);
if (!is_string($token) || !is_string($submittedToken) || !hash_equals($token, $submittedToken)
    || !is_string($confirmedDatabase) || $confirmedDatabase !== $database || $confirmedBackup !== 'yes') {
  http_response_code(400);
  echo '<p>Confirmation failed. No schema statements were executed.</p>';
  return;
}

$schemaFile = SQL_PATH . '/schema.sql';
$schemaSql = is_file($schemaFile) ? file_get_contents($schemaFile) : false;
if ($schemaSql === false) {
  http_response_code(500);
  error_log('Unable to read database schema: ' . $schemaFile);
  echo '<p>Unable to read the database schema. No schema statements were executed.</p>';
  return;
}

try {
  $log = DatabaseSchemaInstaller::install($app->db, $schemaSql);
  echo '<h2>Schema statements completed</h2><pre>';
  foreach ($log as $line) {
    echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . "\n";
  }
  echo '</pre><p>Migration history has not been reconciled. Do not import data or apply migrations until the schema and migration history have been reviewed.</p>';
} catch (Throwable $exception) {
  http_response_code(500);
  error_log($exception->getMessage());
  echo '<h2>Database installation failed</h2><p>The database may be partially rebuilt. Stop and inspect it before retrying.</p><pre>'
    . htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>';
}
