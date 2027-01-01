<?php
define('MB_RUNNING', true);
define('ROOT_PATH', __DIR__);
ini_set('display_errors', 'Off');
//error_reporting(E_ALL);
error_reporting(E_ALL && ~E_WARNING && ~E_NOTICE);
date_default_timezone_set('America/Indiana/Indianapolis');

// A lightweight liveness endpoint that remains available during maintenance.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($requestPath === '/healthz' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo "ok\n";
    }
    exit;
}

if (getenv('HOLODECK_INSTANCE') === '1') {
    require_once __DIR__ . '/includes/classes/HolodeckRequestPolicy.class.php';
    if (!HolodeckRequestPolicy::allows($_SERVER['REQUEST_METHOD'] ?? '', $_GET)) {
        error_log('Holodeck rejected a request outside the permitted walk-in workflow.');
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['success' => false, 'error' => 'This request is not available in Holodeck.']);
        exit;
    }
}

// Set the absolute path to your log file
require_once __DIR__ . '/includes/mb.bootstrap.php';

MaintenanceMode::enforce();

use MediaBrain\Services\AnalyticsService;

$blacklistEndpoints = [
    'get_merchant_operational_status',
    'list_customer_orders',
    'get_system_state',
    'get_pending_orders',
    'get_notifications'
];

$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
$api = strtolower(trim($_GET['api'] ?? ''));
$action = strtolower(trim($_GET['action'] ?? ''));

$isStatusRefresh = (
    $api === 'neighborhub' &&
    in_array($action, $blacklistEndpoints, true)
);

if (!$isStatusRefresh) {
    try {
        $analytics = AnalyticsService::getInstance();
        $analytics->trackPageView();
    } catch (\Throwable $e) { // \Throwable catches both Exceptions and PHP Errors
        error_log('Analytics tracking error: ' . $e->getMessage());
    }
}


// Handle API requests first (before any app initialization)
$api_app = get_var('api');
if (!empty($api_app)) {
    // Route to app-specific API file
    $api_file = __DIR__ . "/apps/{$api_app}/{$api_app}.api.php";

    if (file_exists($api_file)) {
        $isEmailVerification = $api_app === 'neighborhub'
            && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && ($_GET['action'] ?? '') === 'verify_registration';
        $isStripeWebhook = $api_app === 'neighborhub'
            && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && ($_GET['action'] ?? '') === 'stripe_webhook';

        if ($isEmailVerification || $isStripeWebhook) {
            include $api_file;
            exit;
        }

        // Set basic headers for API response
        //setJsonHeader();
        //$csrf_token = $params['data']['csrf_token'] ?? $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? $_REQUEST['csrf_token'] ?? '';

        // Use AuthManager for CSRF validation
        $auth = App::getInstance($api_app)->getAuthManager();

        if (validate_csrf_request()) {
            include $api_file;
            exit;
        } else {
            // Generate a fresh token if one isn't in the new container's session yet
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }

            // Use 419 (or 200) instead of 403 so global 401/403 login redirects don't fire
            http_response_code(419);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => empty($csrf_token) ? 'CSRF token required' : 'CSRF token expired',
                'code' => 'CSRF_MISMATCH',
                'new_csrf_token' => $_SESSION['csrf_token']
            ]);
            exit; // Use exit instead of return so the rest of the page doesn't render
        }
    } else if ($api_app === 'mediabrain') {
        include 'api.php';
        exit;
    } else {
        // API file not found
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => "API not found for app: {$api_app}"]);
        exit;
    }
}



// Handle app requests - authentication check happens in AppController
mb_require('includes/AppController.php');

try {
    $appController = new AppController(get_var('app', 'neighborhub'));
    $appController->handleRequest();
} catch (Exception $e) {
    // Create minimal app instance for error display
    render('components/head.php');
?>

    <body>
        <?php
        echo '<div class="container" style="margin-top: 20px;">';
        echo '<div class="card red lighten-4">';
        echo '<div class="card-content">';
        echo '<span class="card-title red-text">App Loading Error</span>';
        echo '<p><strong>App:</strong> ' . htmlspecialchars($app_name) . '</p>';
        echo '<p><strong>Error:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '<p><strong>File:</strong> ' . htmlspecialchars($e->getFile()) . ':' . $e->getLine() . '</p>';
        echo '<details><summary>Stack Trace</summary><pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre></details>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        render('components/footer.php');
        ?>
    </body>

    </html>
<?php
}
exit();

?>