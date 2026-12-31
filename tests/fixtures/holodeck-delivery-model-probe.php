<?php

define('MB_RUNNING', true);
require '/probe/html/includes/classes/HolodeckDatabase.class.php';

class App
{
    public PDO $db;
    public array $context = [];

    public static function getInstance($name = null): self
    {
        return $GLOBALS['delivery_app'];
    }

    public function includeModel($model): void {}
    public function includeClass($class): void {}
    public function set($name, $value): void
    {
        $this->context[$name] = $value;
    }
    public function completeCheckout(): void
    {
        include '/probe/html/apps/neighborhub/actions/order/create.order.action.php';
    }
}

class Merchant
{
    public static function getMerchantById($id): object
    {
        return (object)[
            'platform_fee_rate' => 0.04,
            'platform_flat_fee' => 0,
            'address' => '1 Synthetic Merchant Street',
        ];
    }
}

class NeighborhubReporting
{
    public function __construct($db) {}
    public function recordEvent(...$args): void {}
}

function get_var($name, $default = null)
{
    return $_GET[$name] ?? $default;
}

function session_notify($message, $type = 'info'): void
{
    $_SESSION['notifications'][] = ['message' => $message, 'type' => $type];
}

function verifyDelivery(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function deliveryApi(
    string $action,
    int $userId,
    int $orderId,
    int $expectedStatus,
    string $deliveryMethod = 'handed_to_customer',
    string $position = ''
): array
{
    $command = [PHP_BINARY, '/probe/tests/fixtures/holodeck-delivery-api-worker.php',
        $action, (string) $userId, (string) $orderId];
    if ($action === 'complete_delivery') {
        $command[] = $deliveryMethod;
    } elseif ($position !== '') {
        $command[] = $position;
    }
    $process = proc_open(
        $command,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the delivery API worker.');
    }
    $body = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !preg_match('/HTTP_STATUS=(\d+)\s*$/D', $error, $matches)
        || (int) $matches[1] !== $expectedStatus) {
        throw new RuntimeException("Unexpected {$action} response: exit={$exitCode}, body={$body}, error={$error}");
    }
    $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    verifyDelivery(is_array($response) && ($response['success'] ?? null) === ($expectedStatus === 200),
        'Invalid delivery API response.');
    return $response;
}

function raceDeliveryRequests(PDO $db, int $orderId, string $action, array $couriers): array
{
    verifyDelivery(in_array($action, ['accept_delivery', 'complete_delivery'], true)
        && count($couriers) === 2, 'Invalid synthetic courier race.');
    $workers = [];
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM neighborhub_orders WHERE id = ? FOR UPDATE');
        $lock->execute([$orderId]);
        verifyDelivery((int) $lock->fetchColumn() === $orderId, 'Unable to lock the synthetic race order.');
        foreach ($couriers as [$userId, $courierId]) {
            $process = proc_open(
                [PHP_BINARY, '/probe/tests/fixtures/holodeck-delivery-api-worker.php', $action,
                    (string) $userId, (string) $orderId, '--race'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start a synthetic courier race worker.');
            }
            $workers[] = ['process' => $process, 'pipes' => $pipes, 'courier' => $courierId];
        }
        $connections = [];
        foreach ($workers as $worker) {
            stream_set_timeout($worker['pipes'][2], 10);
            $ready = fgets($worker['pipes'][2]);
            verifyDelivery(is_string($ready) && preg_match('/^READY=(\d+)\s*$/D', $ready, $match) === 1,
                'Synthetic courier race worker did not become ready.');
            $connections[] = (int) $match[1];
        }
        verifyDelivery(count(array_unique($connections)) === 2, 'Race workers share a database connection.');
        foreach ($workers as $worker) {
            verifyDelivery(fwrite($worker['pipes'][0], "start\n") === 6, 'Unable to start synthetic courier race.');
            fclose($worker['pipes'][0]);
        }
        $deadline = microtime(true) + 10;
        $waiting = [];
        do {
            $waiting = [];
            foreach ($db->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sql = (string) $row['Info'];
                if (in_array((int) $row['Id'], $connections, true)
                    && ($action === 'accept_delivery'
                        ? str_contains($sql, 'locked_by_courier_id') && str_contains($sql, 'FOR UPDATE')
                        : str_contains($sql, 'UPDATE neighborhub_orders') && str_contains($sql, "'DELIVERED'"))) {
                    $waiting[] = (int) $row['Id'];
                }
            }
            if (count($waiting) === 2) {
                break;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        verifyDelivery(count($waiting) === 2, 'Both courier requests did not reach the locked order.');
        $db->commit();
        $deadline = microtime(true) + 15;
        $exitCodes = [];
        do {
            foreach ($workers as $index => $worker) {
                if (!array_key_exists($index, $exitCodes)) {
                    $status = proc_get_status($worker['process']);
                    if (!$status['running']) {
                        $exitCodes[$index] = $status['exitcode'];
                    }
                }
            }
            if (count($exitCodes) === 2) {
                break;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        verifyDelivery(count($exitCodes) === 2, 'Synthetic courier race workers did not finish in time.');
        $results = [];
        foreach ($workers as $index => $worker) {
            $body = stream_get_contents($worker['pipes'][1]);
            $error = stream_get_contents($worker['pipes'][2]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            proc_close($worker['process']);
            unset($workers[$index]);
            verifyDelivery($exitCodes[$index] === 0 && preg_match('/HTTP_STATUS=(\d+)\s*$/D', $error, $match) === 1,
                'Synthetic courier race worker failed: ' . $error);
            $status = (int) $match[1];
            $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            verifyDelivery(is_array($response), 'Synthetic courier race returned invalid JSON.');
            $results[] = ['status' => $status, 'response' => $response, 'courier' => $worker['courier']];
        }
        return $results;
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($workers as $worker) {
            proc_terminate($worker['process']);
            foreach ($worker['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($worker['process']);
        }
    }
}

function deliveryCheckout(string $notes, int $customerId): array
{
    $process = proc_open(
        [PHP_BINARY, '/probe/tests/fixtures/holodeck-delivery-checkout-worker.php', $notes],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the delivery checkout worker.');
    }
    $body = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !preg_match('/CHECKOUT_STATE=([A-Za-z0-9+\/=]+)\s*$/D', $error, $matches)) {
        throw new RuntimeException("Delivery checkout worker failed: exit={$exitCode}, body={$body}, error={$error}");
    }
    $state = json_decode(base64_decode($matches[1], true), true, 512, JSON_THROW_ON_ERROR);
    $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    verifyDelivery(($state['status'] ?? null) === 200 && ($response['success'] ?? null) === true,
        'Synthetic checkout was rejected.');
    $url = $response['checkout_url'] ?? '';
    verifyDelivery(is_string($url) && str_starts_with($url, '/?app=neighborhub&')
        && is_string(parse_url($url, PHP_URL_QUERY)), 'Checkout did not return a local success URL.');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $key = $query['session_key'] ?? null;
    verifyDelivery(($query['action'] ?? null) === 'checkout_success' && is_string($key)
        && preg_match('/^[a-f0-9]{32}$/D', $key) === 1 && isset($state['session'][$key]),
        'Checkout did not return its pending session.');
    $order = $state['session'][$key];
    verifyDelivery(is_array($order) && (int) $order['customer_id'] === $customerId
        && $order['sandbox_mode'] === true && $order['delivery_requested'] === 1
        && $order['delivery_location']['address'] === '2 Synthetic Customer Street'
        && $order['delivery_location']['notes'] === $notes
        && (float) $order['subtotal_amount'] === 20.0 && (float) $order['delivery_fee'] === 3.5
        && (float) $order['sales_tax'] === 1.65 && (float) $order['processing_fee'] === 1.06
        && (float) $order['total_amount'] === 26.21
        && (float) $order['merchant_package'][0]['price_at_order'] === 10.0,
        'Synthetic checkout did not preserve the expected pricing and delivery details.');
    return [$key, $state['session']];
}

require '/probe/html/apps/neighborhub/includes/models/order.model.php';

try {
    verifyDelivery(getenv('HOLODECK_INSTANCE') === '1', 'Holodeck mode is required.');
    verifyDelivery($argc === 1 || ($argc === 2 && $argv[1] === '--prepare-http'), 'Invalid delivery probe mode.');
    $prepareHttp = $argc === 2;
    $app = new App();
    $app->db = HolodeckDatabase::connect();
    $GLOBALS['delivery_app'] = $app;
    $db = $app->db;
    $identity = $db->query('SELECT DATABASE() AS db, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
    verifyDelivery($identity && $identity['db'] === 'holodeck_imitation'
        && str_starts_with($identity['account'], 'holodeck_imitation@'), 'Unexpected database identity.');
    $merchant = $db->query('SELECT sandbox_mode, delivery_assignment_mode FROM neighborhub_merchants WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    verifyDelivery($merchant && (int) $merchant['sandbox_mode'] === 1
        && $merchant['delivery_assignment_mode'] === 'manual', 'Expected the synthetic manual-delivery merchant.');

    $db->exec("INSERT INTO neighborhub_customers (user_id, display_name, delivery_locations, meta)
        VALUES (1, 'Synthetic Customer', '[]', '{}')");
    $customerId = (int) $db->lastInsertId();
    $notes = 'Synthetic delivery instructions ' . bin2hex(random_bytes(8));
    [$sessionKey, $_SESSION] = deliveryCheckout($notes, $customerId);
    $_GET = ['session_key' => $sessionKey];
    $locations = $db->prepare('SELECT delivery_locations FROM neighborhub_customers WHERE id = ?');
    $locations->execute([$customerId]);
    $locations = json_decode($locations->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    verifyDelivery(($locations[0]['address'] ?? null) === '2 Synthetic Customer Street'
        && ($locations[0]['delivery_notes'] ?? null) === $notes, 'Customer delivery address was not persisted.');
    $app->completeCheckout();
    verifyDelivery(($app->context['checkout_order_saved'] ?? false) === true
        && ($_SESSION['notifications'][0]['type'] ?? null) === 'success', 'Checkout did not persist the synthetic order.');
    $query = $db->prepare('SELECT * FROM neighborhub_orders WHERE order_notes = ?');
    $query->execute([$notes]);
    $orders = $query->fetchAll(PDO::FETCH_ASSOC);
    verifyDelivery(count($orders) === 1, 'Expected exactly one synthetic delivery order.');
    $order = $orders[0];
    $orderId = (int) $order['id'];
    verifyDelivery((int) $order['customer_id'] === $customerId && (int) $order['merchant_id'] === 1
        && (int) $order['sandbox_mode'] === 1 && (int) $order['delivery_requested'] === 1
        && $order['state'] === 'PENDING_CONFIRMATION' && $order['delivery_address'] === '2 Synthetic Customer Street'
        && $order['delivery_fee'] === '3.50' && $order['total_amount'] === '26.21'
        && $order['stripe_payment_intent_id'] === null, 'Persisted delivery order is incorrect.');
    $items = $db->prepare('SELECT product_id, quantity, price_at_order, subtotal FROM neighborhub_order_items WHERE order_id = ?');
    $items->execute([$orderId]);
    $rows = $items->fetchAll(PDO::FETCH_ASSOC);
    verifyDelivery(count($rows) === 1 && (int) $rows[0]['product_id'] === 1
        && (int) $rows[0]['quantity'] === 2 && $rows[0]['price_at_order'] === '10.00'
        && $rows[0]['subtotal'] === '20.00', 'Persisted delivery item is incorrect.');

    if ($prepareHttp) {
        echo json_encode(['order_id' => $orderId, 'customer_id' => $customerId, 'notes' => $notes], JSON_THROW_ON_ERROR);
        exit(0);
    }
    $db->exec("INSERT INTO neighborhub_couriers (user_id, business_name, status, meta)
        VALUES (1, 'Synthetic Courier', 'available', '{}')");
    $courierId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO users (username, password, oauth_providers, role, is_admin, active)
        VALUES ('holodeck_other_courier', '!', '{}', 'user', 0, 1)");
    $otherUserId = (int) $db->lastInsertId();
    $otherCourier = $db->prepare("INSERT INTO neighborhub_couriers (user_id, business_name, status, meta)
        VALUES (?, 'Synthetic Second Courier', 'available', '{}')");
    $otherCourier->execute([$otherUserId]);
    $otherCourierId = (int) $db->lastInsertId();

    verifyDelivery(!Order::acceptDeliveryJob($orderId, $courierId), 'A pending order was accepted.');
    verifyDelivery(!Order::completeDelivery($orderId, 'handed_to_customer'), 'A pending order was delivered.');
    verifyDelivery((deliveryApi('accept_delivery', 0, $orderId, 401)['error'] ?? null) === 'Authentication required',
        'Guest rejection was not an authentication failure.');
    foreach (['accept_delivery', 'complete_delivery'] as $action) {
        verifyDelivery((deliveryApi($action, 1, 0, 400)['error'] ?? null) === 'order_id parameter is required',
            'Missing order ID was not rejected.');
        verifyDelivery((deliveryApi($action, 999999, $orderId, 403)['error'] ?? null) === 'You are not registered as a courier',
            'Unregistered courier was not rejected.');
    }
    deliveryApi('accept_delivery', 1, $orderId, 409);
    verifyDelivery((deliveryApi('complete_delivery', 1, $orderId, 403)['error'] ?? null) === 'This order is not assigned to you',
        'Unassigned courier was not rejected.');
    foreach (['confirm_order', 'mark_ready_for_pickup'] as $action) {
        verifyDelivery((deliveryApi($action, $otherUserId, $orderId, 403)['error'] ?? null)
            === 'Unauthorized: No active staff record for this merchant', 'Non-staff merchant access was not rejected.');
    }
    verifyDelivery((deliveryApi('mark_ready_for_pickup', 1, $orderId, 400)['error'] ?? null)
        === 'Cannot mark ready. Current state: PENDING_CONFIRMATION', 'A pending order was marked ready.');
    $query->execute([$notes]);
    $unchanged = $query->fetch(PDO::FETCH_ASSOC);
    verifyDelivery($unchanged && $unchanged['state'] === 'PENDING_CONFIRMATION'
        && $unchanged['courier_id'] === null && $unchanged['delivered_at'] === null,
        'Rejected API calls modified the order.');
    $intent = $db->prepare('UPDATE neighborhub_orders SET stripe_payment_intent_id = ? WHERE id = ?');
    $intent->execute(['synthetic-intent', $orderId]);
    try {
        verifyDelivery((deliveryApi('confirm_order', 1, $orderId, 409)['error'] ?? null)
            === 'Holodeck requires a pending sandbox manual-delivery order without a payment intent.',
            'An order with a payment intent was not rejected by the confirmation API.');
    } finally {
        $intent->execute([null, $orderId]);
    }
    foreach ([
        ["UPDATE neighborhub_orders SET stripe_payment_intent_id = 'synthetic-intent' WHERE id = ?", "UPDATE neighborhub_orders SET stripe_payment_intent_id = NULL WHERE id = ?", $orderId],
        ["UPDATE neighborhub_orders SET sandbox_mode = 0 WHERE id = ?", "UPDATE neighborhub_orders SET sandbox_mode = 1 WHERE id = ?", $orderId],
        ["UPDATE neighborhub_orders SET delivery_requested = 0 WHERE id = ?", "UPDATE neighborhub_orders SET delivery_requested = 1 WHERE id = ?", $orderId],
        ["UPDATE neighborhub_orders SET order_type = 'WALK_IN' WHERE id = ?", "UPDATE neighborhub_orders SET order_type = 'ONLINE' WHERE id = ?", $orderId],
        ["UPDATE neighborhub_orders SET customer_id = NULL WHERE id = ?", "UPDATE neighborhub_orders SET customer_id = {$customerId} WHERE id = ?", $orderId],
        ["UPDATE neighborhub_merchants SET sandbox_mode = 0 WHERE id = ?", "UPDATE neighborhub_merchants SET sandbox_mode = 1 WHERE id = ?", 1],
        ["UPDATE neighborhub_merchants SET delivery_assignment_mode = 'auto' WHERE id = ?", "UPDATE neighborhub_merchants SET delivery_assignment_mode = 'manual' WHERE id = ?", 1],
    ] as [$alter, $restore, $id]) {
        $db->prepare($alter)->execute([$id]);
        try {
            verifyDelivery(!Order::confirmHolodeckDelivery($orderId, 1), 'Unsafe delivery confirmation was accepted.');
            $query->execute([$notes]);
            verifyDelivery(($query->fetch(PDO::FETCH_ASSOC)['state'] ?? null) === 'PENDING_CONFIRMATION',
                'Rejected confirmation changed the order.');
        } finally {
            $db->prepare($restore)->execute([$id]);
        }
    }
    verifyDelivery(!Order::confirmHolodeckDelivery($orderId, 999999), 'Wrong merchant confirmation was accepted.');
    putenv('HOLODECK_INSTANCE');
    try {
        try {
            Order::confirmHolodeckDelivery($orderId, 1);
            throw new LogicException('Confirmation outside Holodeck was accepted.');
        } catch (RuntimeException $exception) {
            verifyDelivery($exception->getMessage() === 'Holodeck delivery confirmation requires Holodeck mode.',
                'Unexpected rejection outside Holodeck.');
        }
    } finally {
        putenv('HOLODECK_INSTANCE=1');
    }
    $confirmed = deliveryApi('confirm_order', 1, $orderId, 200);
    verifyDelivery((int) ($confirmed['order_id'] ?? 0) === $orderId, 'Incorrect merchant confirmation response.');
    deliveryApi('confirm_order', 1, $orderId, 409);
    verifyDelivery(!Order::acceptDeliveryJob($orderId, $courierId), 'A non-ready order was accepted.');
    $ready = deliveryApi('mark_ready_for_pickup', 1, $orderId, 200);
    verifyDelivery((int) ($ready['order_id'] ?? 0) === $orderId, 'Incorrect ready API response.');
    verifyDelivery((deliveryApi('mark_ready_for_pickup', 1, $orderId, 400)['error'] ?? null)
        === 'Cannot mark ready. Current state: READY_FOR_PICKUP', 'A repeated ready transition was accepted.');
    $acceptance = raceDeliveryRequests($db, $orderId, 'accept_delivery', [
        [1, $courierId], [$otherUserId, $otherCourierId],
    ]);
    $winner = null;
    $statuses = [];
    foreach ($acceptance as $result) {
        $statuses[] = $result['status'];
        if ($result['status'] === 200) {
            verifyDelivery(($result['response']['success'] ?? null) === true
                && (int) ($result['response']['order_id'] ?? 0) === $orderId
                && (int) ($result['response']['courier_id'] ?? 0) === $result['courier'],
                'Courier race returned the wrong winner.');
            $winner = $result['courier'];
        } else {
            verifyDelivery($result['status'] === 409 && ($result['response']['success'] ?? null) === false,
                'The losing courier was not rejected.');
        }
    }
    sort($statuses);
    verifyDelivery($statuses === [200, 409] && $winner !== null, 'Expected exactly one courier race winner.');
    $winningUser = $winner === $courierId ? 1 : $otherUserId;
    $losingUser = $winningUser === 1 ? $otherUserId : 1;
    deliveryApi('accept_delivery', $losingUser, $orderId, 409);
    verifyDelivery((deliveryApi('complete_delivery', $losingUser, $orderId, 403)['error'] ?? null)
        === 'This order is not assigned to you', 'Another courier was permitted to complete delivery.');
    $query->execute([$notes]);
    $order = $query->fetch(PDO::FETCH_ASSOC);
    verifyDelivery($order && $order['state'] === 'IN_TRANSIT' && (int) $order['courier_id'] === $winner
        && (int) $order['locked_by_courier_id'] === $winner && $order['locked_at'] !== null,
        'Courier assignment was not persisted.');
    verifyDelivery((deliveryApi('complete_delivery', $winningUser, $orderId, 400, 'left_at_door')['error'] ?? null)
        === 'Upload a delivery photo before marking this order as delivered',
        'Doorstep delivery was completed without proof.');
    $query->execute([$notes]);
    verifyDelivery(($query->fetch(PDO::FETCH_ASSOC)['state'] ?? null) === 'IN_TRANSIT',
        'Rejected delivery without proof changed the order state.');

    $db->prepare(
        "UPDATE neighborhub_orders
         SET meta = JSON_SET(COALESCE(meta, '{}'), '$.delivery_location', JSON_OBJECT('lat', '40.000000', 'lon', '-85.000000'))
         WHERE id = ?"
    )->execute([$orderId]);
    $arrivalQuery = $db->prepare(
        'SELECT arrived_at, arrival_method, arrival_candidate_at FROM neighborhub_orders WHERE id = ?'
    );
    $arrival = static function () use ($arrivalQuery, $orderId): array {
        $arrivalQuery->execute([$orderId]);
        return $arrivalQuery->fetch(PDO::FETCH_ASSOC);
    };
    $report = static fn(string $position): array
        => deliveryApi('update_location', $winningUser, 0, 200, position: $position)['arrived_order_ids'];
    foreach (['40.010000,-85.000000,10', '40.000000,-85.000000,500'] as $position) {
        verifyDelivery($report($position) === [] && $arrival()['arrival_candidate_at'] === null,
            'A distant or inaccurate reading counted toward arrival.');
    }
    verifyDelivery($report('40.000200,-85.000000,10') === [] && $report('40.000200,-85.000000,10') === []
        && $arrival()['arrived_at'] === null, 'Arrival was recorded without two spaced readings.');
    $db->prepare('UPDATE neighborhub_orders SET arrival_candidate_at = NOW() - INTERVAL 10 SECOND WHERE id = ?')
        ->execute([$orderId]);
    verifyDelivery($report('40.000200,-85.000000,10') === [$orderId] && $arrival()['arrival_method'] === 'gps',
        'GPS arrival was not detected.');
    deliveryApi('mark_arrived', $losingUser, $orderId, 403);
    deliveryApi('mark_arrived', $winningUser, $orderId, 200);
    verifyDelivery($arrival()['arrival_method'] === 'gps', 'A repeat report replaced the recorded arrival.');
    $db->prepare('UPDATE neighborhub_orders SET arrived_at = NULL, arrival_method = NULL WHERE id = ?')
        ->execute([$orderId]);
    deliveryApi('mark_arrived', $winningUser, $orderId, 200);
    verifyDelivery($arrival()['arrived_at'] !== null && $arrival()['arrival_method'] === 'manual',
        'Manual arrival was not recorded.');

    $token = 'abcdef0123456789';
    $db->prepare('UPDATE neighborhub_orders SET tracking_token = ? WHERE id = ?')->execute([$token, $orderId]);
    $track = static fn(int $userId, int $status, string $token = ''): array
        => deliveryApi('get_courier_location', $userId, $orderId, $status, position: $token);
    $owner = $db->prepare('SELECT user_id FROM neighborhub_customers WHERE id = ?');
    $owner->execute([$customerId]);
    $previousOwner = $owner->fetchColumn();
    $setOwner = $db->prepare('UPDATE neighborhub_customers SET user_id = ? WHERE id = ?');
    // The customer is also one of the racing couriers, so detach them before checking the loser
    $setOwner->execute([null, $customerId]);
    $track(0, 403);
    $track(0, 403, 'ffff');
    $track($losingUser, 403);
    $tracked = $track(0, 200, $token);
    verifyDelivery($tracked['available'] === true && abs($tracked['courier']['lat'] - 40.0002) < 0.00001
        && (float) $tracked['destination']['lat'] === 40.0, 'The tracking link did not return the courier.');
    $setOwner->execute([$losingUser, $customerId]);
    verifyDelivery($track($losingUser, 200)['available'] === true, 'The customer could not track their order.');
    $setOwner->execute([$previousOwner, $customerId]);
    $db->prepare(
        'UPDATE neighborhub_couriers SET last_location_update = NOW() - INTERVAL 1 DAY WHERE id = ?'
    )->execute([$winner]);
    verifyDelivery($track(0, 200, $token)['courier'] === null,
        'A position from before this delivery was shared.');

    $db->exec("INSERT INTO users (username, password, oauth_providers, role, is_admin, active)
        VALUES ('holodeck_stranger', '!', '{}', 'user', 0, 1)");
    $strangerId = (int) $db->lastInsertId();
    $as = static fn(string $action, int $userId, int $status, string $token = ''): array
        => deliveryApi($action, $userId, $orderId, $status, position: $token);
    // A guest-owned order must not match an anonymous visitor (null == null)
    $setOwner->execute([null, $customerId]);
    foreach (['get_order', 'cancel_order', 'reorder_items'] as $action) {
        $as($action, 0, 403);
        $as($action, 0, 403, 'ffff');
        $as($action, $strangerId, 403);
    }
    foreach (['get_order_ticket', 'promote_scheduled_order', 'cancel_scheduled_order', 'get_available_jobs'] as $action) {
        $as($action, $strangerId, 403);
    }
    $as('get_system_state', 0, 400);
    $db->exec("CREATE TABLE neighborhub_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY, uuid VARCHAR(36), recipient_id INT, recipient_type VARCHAR(20),
        notification_type VARCHAR(50), order_id INT, title VARCHAR(255), message TEXT, action_url TEXT,
        icon VARCHAR(50), priority VARCHAR(20), status VARCHAR(20) DEFAULT 'unread', metadata JSON,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, read_at DATETIME, dismissed_at DATETIME,
        expires_at DATETIME)");
    $db->exec("INSERT INTO neighborhub_notifications
        (uuid, recipient_id, recipient_type, notification_type, title, message)
        VALUES (UUID(), 1, 'merchant', 'synthetic', 'Synthetic', 'Synthetic')");
    $notificationId = (string) $db->lastInsertId();
    foreach (['get_notifications', 'get_unread_notification_count', 'mark_all_notifications_read',
        'delete_all_dismissed_notifications'] as $action) {
        deliveryApi($action, $strangerId, 0, 403);
        deliveryApi($action, 1, 0, 200);
    }
    foreach (['mark_notification_read', 'dismiss_notification', 'delete_notification'] as $action) {
        deliveryApi($action, $strangerId, 0, 403, position: $notificationId);
        deliveryApi($action, 1, 0, 200, position: $notificationId);
    }
    $db->exec('DROP TABLE neighborhub_notifications');
    $visible = $as('get_order', 0, 200, $token);
    verifyDelivery(!array_key_exists('tracking_token', $visible['order'])
        && !array_key_exists('stripe_payment_intent_id', $visible['order'])
        && array_keys($visible['merchant']) === ['id', 'business_name', 'phone', 'address', 'city', 'state',
            'zip_code', 'store_hours', 'location'],
        'The order lookup exposed private fields.');
    $as('reorder_items', 0, 200, $token);
    $as('cancel_order', 0, 400, $token);
    $as('get_order', $winningUser, 200);
    $setOwner->execute([$strangerId, $customerId]);
    $as('get_order', $strangerId, 200);
    $as('reorder_items', $strangerId, 200);
    $setOwner->execute([$previousOwner, $customerId]);

    $completion = raceDeliveryRequests($db, $orderId, 'complete_delivery', [
        [$winningUser, $winner], [$winningUser, $winner],
    ]);
    $statuses = [];
    foreach ($completion as $result) {
        $statuses[] = $result['status'];
        if ($result['status'] === 200) {
            verifyDelivery(($result['response']['success'] ?? null) === true
                && (int) ($result['response']['order_id'] ?? 0) === $orderId,
                'Incorrect API completion response.');
        } else {
            verifyDelivery($result['status'] === 500
                && ($result['response']['success'] ?? null) === false
                && ($result['response']['error'] ?? null) === 'Failed to complete delivery',
                'The duplicate concurrent completion was not rejected.');
        }
    }
    sort($statuses);
    verifyDelivery($statuses === [200, 500], 'Expected exactly one successful delivery completion.');
    deliveryApi('complete_delivery', $winningUser, $orderId, 500);
    verifyDelivery($track(0, 200, $token)['available'] === false, 'Tracking continued after delivery.');
    verifyDelivery(!Order::completeDelivery($orderId, 'handed_to_customer'), 'Duplicate delivery completion succeeded.');
    $query->execute([$notes]);
    $order = $query->fetch(PDO::FETCH_ASSOC);
    verifyDelivery($order && $order['state'] === 'DELIVERED' && $order['delivered_at'] !== null
        && $order['delivery_method'] === 'handed_to_customer'
        && (int) $order['courier_id'] === $winner && $order['order_notes'] === $notes,
        'Completed delivery was not persisted.');
    $counts = $db->prepare('SELECT id, total_deliveries FROM neighborhub_couriers WHERE id IN (?, ?) ORDER BY id');
    $counts->execute([$courierId, $otherCourierId]);
    $counts = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
    verifyDelivery((int) $counts[$winner] === 1
        && (int) $counts[$winner === $courierId ? $otherCourierId : $courierId] === 0,
        'Courier delivery counts are incorrect.');
    echo "synthetic delivery model and API lifecycle verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Delivery model probe failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
