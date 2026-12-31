<?php
/**
 * PHPUnit Bootstrap File
 * Sets up the testing environment for MediaBrain application
 */

// Set test environment
define('TESTING', true);
define('MB_RUNNING', true);

// Start output buffering to prevent headers already sent issues
if (!ob_get_level()) {
    ob_start();
}

// Set up basic session for testing
if (session_status() === PHP_SESSION_NONE) {
    // Use memory-based sessions for testing
    ini_set('session.save_handler', 'files');
    ini_set('session.save_path', sys_get_temp_dir());
    session_start();
}

// Load the autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load test environment variables FIRST (highest priority)
$testEnvFile = __DIR__ . '/../.env.test';
if (file_exists($testEnvFile)) {
    $lines = file($testEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Remove quotes if present
            if ((strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)) {
                $value = substr($value, 1, -1);
            }
            // .env.test takes precedence
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

// Then load regular .env (fallback)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && strpos($line, '#') !== 0) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Remove quotes if present
            if ((strpos($value, '"') === 0 && strrpos($value, '"') === strlen($value) - 1) ||
                (strpos($value, "'") === 0 && strrpos($value, "'") === strlen($value) - 1)) {
                $value = substr($value, 1, -1);
            }
            // Only set if not already from .env.test
            if (!isset($_ENV[$key])) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
}

// Initialize database connection
function initTestDatabase() {
    try {
        // Determine where tests are running from
        $isWindowsHost = strpos(php_uname(), 'Windows') !== false;
        
        // Database configuration
        $dbName = getenv('DB_NAME') ?? 'cloudeats-app-test';
        $dbUser = getenv('DB_USER') ?? 'cloudeats_user';
        $dbPass = getenv('DB_PASS') ?? 'peir_WWoops5692ls';
        $dbPort = getenv('DB_PORT') ?? 3306;

        // Tests write and delete rows, so never let them touch a live database.
        if (!preg_match('/[-_]test$/', (string)$dbName)) {
            echo "Refusing to run tests against '$dbName': set DB_NAME to a *-test database in .env.test\n";
            return null;
        }
        
        // Host determination:
        // - If running in Docker: use db_mediabrain
        // - If running on Windows: use 127.0.0.1 (Docker Desktop localhost)
        // - If running on Linux: use docker-compose hostname or localhost
        $dbHost = getenv('DB_HOST');
        
        if (!$dbHost) {
            if ($isWindowsHost) {
                // Windows (Docker Desktop): localhost maps to container
                $dbHost = '127.0.0.1';
            } else {
                // Linux/CI: try Docker hostname first
                $dbHost = 'db_mediabrain';
            }
        }

        $dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4";
        
        try {
            $pdo = new PDO(
                $dsn,
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            echo "✓ Connected to test database: $dbName@$dbHost:$dbPort\n";
            return $pdo;
        } catch (PDOException $e) {
            // Try fallback if primary fails
            if ($dbHost !== 'localhost') {
                $dsn = "mysql:host=localhost;port=$dbPort;dbname=$dbName;charset=utf8mb4";
                try {
                    $pdo = new PDO(
                        $dsn,
                        $dbUser,
                        $dbPass,
                        [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                            PDO::ATTR_EMULATE_PREPARES => false,
                        ]
                    );
                    echo "✓ Connected to test database via localhost fallback\n";
                    return $pdo;
                } catch (PDOException $e2) {
                    throw $e2;
                }
            }
            throw $e;
        }
    } catch (PDOException $e) {
        echo "\n❌ Database connection failed: " . $e->getMessage() . "\n";
        echo "   Host: $dbHost\n";
        echo "   Port: $dbPort\n";
        echo "   Database: $dbName\n";
        echo "   User: $dbUser\n";
        echo "\nTroubleshooting:\n";
        echo "   1. Is Docker running? (docker ps)\n";
        echo "   2. Does 'cloudeats-app-test' database exist? (docker exec db_mediabrain mysql -u root -p -e \"SHOW DATABASES;\")\n";
        echo "   3. Are DB_USER/DB_PASS credentials correct?\n";
        echo "\nAttempting to continue with mock database...\n\n";
        return null;
    }
}

// Load MediaBrain core files directly
require_once __DIR__ . '/../html/includes/AuthManager.php';
require_once __DIR__ . '/../html/includes/util.php';
require_once __DIR__ . '/mocks/App.php';

// Load AssetManager for neighborhub app
if (file_exists(__DIR__ . '/../html/apps/neighborhub/includes/classes/assetmanager.class.php')) {
    require_once __DIR__ . '/../html/apps/neighborhub/includes/classes/assetmanager.class.php';
}

// Load NotificationService class
if (file_exists(__DIR__ . '/../html/apps/neighborhub/includes/classes/NotificationService.class.php')) {
    require_once __DIR__ . '/../html/apps/neighborhub/includes/classes/NotificationService.class.php';
}

// Load Neighborhub model files for testing
$neighborhubModelsDir = __DIR__ . '/../html/apps/neighborhub/includes/models';
if (file_exists($neighborhubModelsDir)) {
    $modelFiles = [
        'notification.model.php',
        'merchant.model.php',
        'customer.model.php',
        'order.model.php',
        'menu.model.php',
        'menucategory.model.php',
        'menuitem.model.php',
        'product.model.php',
        'courier.model.php',
        'merchantstorefront.model.php'
    ];
    
    foreach ($modelFiles as $modelFile) {
        $filePath = $neighborhubModelsDir . '/' . $modelFile;
        if (file_exists($filePath)) {
            require_once $filePath;
        }
    }
}

// Set up database on App singleton
$db = initTestDatabase();
App::getInstance()->db = $db;

// For integration tests, create a global function alias
if (!function_exists('mb_require')) {
    function mb_require($path) {
        // Mock implementation for testing
        return true;
    }
}

// Set up test database/storage paths
define('TEST_DATA_DIR', __DIR__ . '/data');
if (!file_exists(TEST_DATA_DIR)) {
    mkdir(TEST_DATA_DIR, 0755, true);
}

// Helper function to clean up test data
function cleanupTestData() {
    $files = glob(TEST_DATA_DIR . '/*');
    foreach ($files as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
}

// Helper function to create test user session
function createTestUserSession($username = 'testuser', $isAdmin = false) {
    $_SESSION['user'] = [
        'username' => $username,
        'role' => $isAdmin ? 'admin' : 'user',
        'is_admin' => $isAdmin
    ];
    return $_SESSION['user'];
}

// Helper function to clear session
function clearTestSession() {
    $_SESSION = [];
}

// Set up error reporting for tests
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "PHPUnit bootstrap loaded successfully\n";
?>