<?
// Secure the entry point
if (!defined('MB_RUNNING')) exit;

function init_db($title)
{
  echo "<h1>$title</h1>";
  //$_SESSION['admin_key'] = NULL;
  //exit();
  $key = get_var('key', false);
  if (((!$key) || ($key != $_SESSION['admin_key'])) && (!isset($_SESSION['bypass_admin_key']))) {
    $key = rand(100000, 999999);
    $_SESSION['admin_key'] = $key;
    echo '<a class="btn" href="?app=admin&p=download_db&type=json">Download a Backup of the Database First!</a><br/><br/>';
    echo '<a class="btn" href="?app=admin&p=install_db&key=' . $key . '">Install Database</a>';
    die();
  }
  $_SESSION['admin_key'] = NULL;

  echo " <br><br><br><br>                                  ( . Y . ) <br><br>";
  echo 'Here we gooooo!  ------------~~~~~~~';
}

init_db('INSTALL DATABASE');
$app = App::getInstance();

$result = [];
$log = [];

// Read and execute schema.sql
$schemaFile = SQL_PATH . '/schema.sql';
if (!file_exists($schemaFile)) {
  $result['error'] = "Schema file not found: $schemaFile";
  echo "<pre>";
  echo htmlspecialchars(json_encode($result, JSON_PRETTY_PRINT));
  echo "</pre>";
  exit;
}

$schemaSql = file_get_contents($schemaFile);

// Split by semicolon and execute each statement
foreach (explode(';', $schemaSql) as $statement) {
  $q = trim($statement);
  
  // Skip empty statements and comments
  if (!$q || str_starts_with($q, '--')) {
    continue;
  }

  try {
    error_log('-----------------------------------------------------');
    error_log('Running Schema Query');
    error_log($q);
    error_log('-----------------------------------------------------');
    
    $app->db->exec($q);
    
    $log[] = '✓ ' . substr($q, 0, 80) . '...';
  } catch (PDOException $e) {
    error_log('-----------------------------------------------------');
    error_log('ERROR: ' . $e->getMessage());
    error_log('Query: ' . $q);
    error_log('-----------------------------------------------------');
    
    $log[] = '✗ ERROR: ' . $e->getMessage();
    $result['errors'] = isset($result['errors']) ? $result['errors'] . "\n" . $e->getMessage() : $e->getMessage();
  }
}

$result['schema'] = 'schema.sql executed';
$result['log'] = $log;

echo "TABLES_CREATED.  <br><br>";
echo "<h2>Execution Log:</h2>";
echo "<pre>";
foreach ($log as $line) {
  echo htmlspecialchars($line) . "\n";
}
echo "</pre>";

if (isset($result['errors'])) {
  echo "<h2 style='color: red;'>Errors Encountered:</h2>";
  echo "<pre>";
  echo htmlspecialchars($result['errors']);
  echo "</pre>";
}
