<?php

define('MB_RUNNING', true);
require '/probe/html/includes/classes/HolodeckDatabase.class.php';
require_once '/probe/holodeck/WalkInQuoteAssertion.php';
require_once '/probe/holodeck/WalkInOrderAssertion.php';
require_once '/probe/holodeck/WalkInSideEffectAssertion.php';

function probeRequest(int $port, string $action, array $body, string $session, ?string $token): array
{
    $headers = "Content-Type: application/json\r\nHost: simulation.invalid\r\nCookie: PHPSESSID={$session}\r\n";
    if ($token !== null) {
        $headers .= "Authorization: Bearer {$token}\r\n";
    }
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => $headers,
        'content' => json_encode($body, JSON_THROW_ON_ERROR),
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $response = file_get_contents("http://127.0.0.1:{$port}/?api=neighborhub&action={$action}", false, $context);
    if ($response === false || !isset($http_response_header[0])
        || !preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0], $match)) {
        throw new RuntimeException('Unable to receive the checkout API response.');
    }
    $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid checkout API response.');
    }
    return [(int) $match[1], $decoded];
}

function probeSession(string $path, ?int $userId): array
{
    session_save_path($path);
    session_id(bin2hex(random_bytes(16)));
    if (!session_start()) {
        throw new RuntimeException('Unable to create a synthetic session.');
    }
    $token = bin2hex(random_bytes(16));
    $_SESSION = ['csrf_token' => $token];
    if ($userId !== null) {
        $_SESSION['user'] = ['id' => $userId, 'username' => 'synthetic', 'is_admin' => false];
    }
    $id = session_id();
    session_write_close();
    return [$id, $token];
}

function probeQueue(int $port, string $session, string $token, int $orderId, ?string $expected): void
{
    [$status, $result] = probeRequest($port, 'get_pending_orders', ['merchant_id' => 1], $session, $token);
    if ($status !== 200 || ($result['success'] ?? null) !== true || !is_array($result['orders'] ?? null)) {
        throw new RuntimeException('Unable to read the synthetic kitchen queue: ' . json_encode($result));
    }
    $found = [];
    foreach (['pending', 'confirmed', 'ready'] as $group) {
        if (!is_array($result['orders'][$group] ?? null)) {
            throw new RuntimeException('Invalid kitchen queue group: ' . $group);
        }
        foreach ($result['orders'][$group] as $entry) {
            if ((int) ($entry['id'] ?? 0) === $orderId) {
                $found[] = $group;
                if (!str_contains($entry['html'] ?? '', 'SANDBOX')
                    || !str_contains($entry['html'] ?? '', 'WALK-IN')) {
                    throw new RuntimeException('The synthetic kitchen card is missing simulation labels.');
                }
                if ($group !== 'ready' && !str_contains($entry['html'] ?? '', 'Simulated Sandwich')) {
                    throw new RuntimeException('The synthetic kitchen card is missing its fixture item.');
                }
                if ($group === 'ready' && !str_contains($entry['html'] ?? '', 'Handed to Customer')) {
                    throw new RuntimeException('The ready card is missing the walk-in handoff control.');
                }
            }
        }
    }
    if ($found !== ($expected === null ? [] : [$expected])) {
        throw new RuntimeException('The synthetic order is in the wrong kitchen queue.');
    }
}

function probeDeliveryQueue(int $port, string $session, string $token, int $orderId, string $expected): void
{
    [$status, $result] = probeRequest($port, 'get_pending_orders', ['merchant_id' => 1], $session, $token);
    if ($status !== 200 || ($result['success'] ?? null) !== true || !is_array($result['orders'] ?? null)) {
        throw new RuntimeException('Unable to read the delivery kitchen queue.');
    }
    $found = [];
    foreach (['pending', 'confirmed', 'ready'] as $group) {
        if (!is_array($result['orders'][$group] ?? null)) {
            throw new RuntimeException('Invalid delivery kitchen queue group.');
        }
        foreach ($result['orders'][$group] as $entry) {
            if ((int) ($entry['id'] ?? 0) === $orderId) {
                $found[] = $group;
                $html = $entry['html'] ?? '';
                if (!is_string($html) || !str_contains($html, 'SANDBOX')
                    || str_contains($html, 'WALK-IN')
                    || ($group !== 'ready' && !str_contains($html, 'Simulated Sandwich'))
                    || ($group === 'ready' && !str_contains($html, 'Awaiting Courier'))) {
                    throw new RuntimeException('The delivery kitchen card is incorrect.');
                }
            }
        }
    }
    if ($found !== [$expected]) {
        throw new RuntimeException('The delivery order is in the wrong kitchen queue.');
    }
}

function probeDeliveryCourierApi(string $action, int $orderId): array
{
    $process = proc_open(
        [PHP_BINARY, '/probe/tests/fixtures/holodeck-delivery-api-worker.php', $action, '1', (string) $orderId],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start synthetic courier worker.');
    }
    $body = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || !preg_match('/HTTP_STATUS=200\s*$/D', $error)) {
        throw new RuntimeException('Synthetic courier action failed: ' . $error . ' ' . $body);
    }
    $result = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($result) || ($result['success'] ?? null) !== true
        || (int) ($result['order_id'] ?? 0) !== $orderId) {
        throw new RuntimeException('Invalid synthetic courier response.');
    }
    return $result;
}

function probeDeliveryMerchantHttp(
    PDO $db,
    int $port,
    string $staffSession,
    string $staffToken,
    string $guestSession,
    string $guestToken,
    string $otherSession,
    string $otherToken
): void {
    $customerId = 0;
    $orderId = 0;
    $courierId = 0;
    try {
        $process = proc_open(
            [PHP_BINARY, '-d', 'short_open_tag=1', '/probe/tests/fixtures/holodeck-delivery-model-probe.php', '--prepare-http'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start synthetic delivery checkout.');
        }
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Synthetic delivery checkout failed: ' . $error);
        }
        $created = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($created) || !is_int($created['order_id'] ?? null) || $created['order_id'] <= 0
            || !is_int($created['customer_id'] ?? null) || $created['customer_id'] <= 0
            || !is_string($created['notes'] ?? null)
            || !preg_match('/^Synthetic delivery instructions [a-f0-9]{16}$/D', $created['notes'])) {
            throw new RuntimeException('Invalid synthetic delivery checkout result.');
        }
        $customerId = $created['customer_id'];
        $orderId = $created['order_id'];
        $statement = $db->prepare(
            "SELECT customer_id, order_notes, state, total_amount, delivery_requested
             FROM neighborhub_orders WHERE id = ?"
        );
        $statement->execute([$orderId]);
        $createdOrder = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$createdOrder || (int) $createdOrder['customer_id'] !== $customerId
            || $createdOrder['order_notes'] !== $created['notes']
            || $createdOrder['state'] !== 'PENDING_CONFIRMATION'
            || $createdOrder['total_amount'] !== '26.21' || (int) $createdOrder['delivery_requested'] !== 1) {
            throw new RuntimeException('The HTTP workflow did not receive the checkout-created delivery order.');
        }
        $action = ['merchant_id' => 1, 'order_id' => $orderId];
        $order = $db->prepare('SELECT state, stripe_payment_intent_id, sandbox_mode FROM neighborhub_orders WHERE id = ?');
        $before = (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn();
        probeDeliveryQueue($port, $staffSession, $staffToken, $orderId, 'pending');
        foreach ([
            [$staffSession, null, 401],
            [$staffSession, 'invalid', 401],
            [$guestSession, $guestToken, 401],
            [$otherSession, $otherToken, 403],
        ] as [$session, $token, $expected]) {
            [$status] = probeRequest($port, 'confirm_order', $action, $session, $token);
            if ($status !== $expected) {
                throw new RuntimeException('Delivery confirmation did not enforce session, CSRF, or staff access.');
            }
        }
        $setIntent = $db->prepare('UPDATE neighborhub_orders SET stripe_payment_intent_id = ? WHERE id = ?');
        $setIntent->execute(['synthetic-intent', $orderId]);
        [$status, $rejected] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
        $order->execute([$orderId]);
        $unchanged = $order->fetch(PDO::FETCH_ASSOC);
        if ($status !== 409 || ($rejected['success'] ?? null) !== false
            || ($unchanged['state'] ?? null) !== 'PENDING_CONFIRMATION'
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $before) {
            throw new RuntimeException('An unsafe or unauthorized delivery confirmation changed the order.');
        }
        $setIntent->execute([null, $orderId]);
        [$status, $confirmed] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
        $order->execute([$orderId]);
        if ($status !== 200 || ($confirmed['success'] ?? null) !== true
            || !str_contains($confirmed['card'] ?? '', 'SANDBOX')
            || ($order->fetch(PDO::FETCH_ASSOC)['state'] ?? null) !== 'CONFIRMED') {
            throw new RuntimeException('Synthetic delivery HTTP confirmation failed.');
        }
        probeDeliveryQueue($port, $staffSession, $staffToken, $orderId, 'confirmed');
        [$status] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
        if ($status !== 409) {
            throw new RuntimeException('Repeated delivery confirmation was not rejected.');
        }
        [$status] = probeRequest($port, 'mark_ready_for_pickup', $action, $otherSession, $otherToken);
        if ($status !== 403) {
            throw new RuntimeException('Delivery readiness did not reject non-staff access.');
        }
        [$status, $ready] = probeRequest($port, 'mark_ready_for_pickup', $action, $staffSession, $staffToken);
        $order->execute([$orderId]);
        if ($status !== 200 || ($ready['success'] ?? null) !== true
            || !str_contains($ready['card'] ?? '', 'Awaiting Courier')
            || ($order->fetch(PDO::FETCH_ASSOC)['state'] ?? null) !== 'READY_FOR_PICKUP') {
            throw new RuntimeException('Synthetic delivery HTTP readiness failed.');
        }
        probeDeliveryQueue($port, $staffSession, $staffToken, $orderId, 'ready');
        $eventQuery = $db->prepare('SELECT properties FROM neighborhub_usage_events WHERE dedupe_key IN (?, ?) ORDER BY id');
        $eventQuery->execute([
            hash('sha256', 'order-state-' . $orderId . '-CONFIRMED'),
            hash('sha256', 'order-state-' . $orderId . '-READY_FOR_PICKUP'),
        ]);
        $events = array_map(
            static fn(string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR),
            $eventQuery->fetchAll(PDO::FETCH_COLUMN)
        );
        if (count($events) !== 2
            || count($events[0]) !== 2 || ($events[0]['from_state'] ?? null) !== 'PENDING_CONFIRMATION'
            || ($events[0]['to_state'] ?? null) !== 'CONFIRMED'
            || count($events[1]) !== 2 || ($events[1]['from_state'] ?? null) !== 'CONFIRMED'
            || ($events[1]['to_state'] ?? null) !== 'READY_FOR_PICKUP') {
            throw new RuntimeException('Unexpected delivery merchant state events.');
        }
        $db->exec("INSERT INTO neighborhub_couriers (user_id, business_name, status, meta)
            VALUES (1, 'Synthetic HTTP Journey Courier', 'available', '{}')");
        $courierId = (int) $db->lastInsertId();
        $accepted = probeDeliveryCourierApi('accept_delivery', $orderId);
        if ((int) ($accepted['courier_id'] ?? 0) !== $courierId) {
            throw new RuntimeException('The checkout-created order was accepted by an unexpected courier.');
        }
        probeDeliveryCourierApi('complete_delivery', $orderId);
        $check = $db->prepare(
            'SELECT state, courier_id, delivered_at, order_notes FROM neighborhub_orders WHERE id = ?'
        );
        $check->execute([$orderId]);
        $delivered = $check->fetch(PDO::FETCH_ASSOC);
        $courier = $db->prepare('SELECT total_deliveries FROM neighborhub_couriers WHERE id = ?');
        $courier->execute([$courierId]);
        if (!$delivered || $delivered['state'] !== 'DELIVERED'
            || (int) $delivered['courier_id'] !== $courierId || $delivered['delivered_at'] === null
            || $delivered['order_notes'] !== $created['notes'] || (int) $courier->fetchColumn() !== 1) {
            throw new RuntimeException('The checkout-created delivery was not completed correctly.');
        }
    } finally {
        if ($orderId > 0) {
            $db->prepare('DELETE FROM neighborhub_orders WHERE id = ?')->execute([$orderId]);
        }
        if ($customerId > 0) {
            $db->prepare('DELETE FROM neighborhub_customers WHERE id = ?')->execute([$customerId]);
        }
        if ($courierId > 0) {
            $db->prepare('DELETE FROM neighborhub_couriers WHERE id = ?')->execute([$courierId]);
        }
    }
}

function probeCheckpoint(string $step): void
{
    static $index = 0;
    $steps = ['quote', 'confirm', 'accept', 'ready', 'handoff'];
    if (($steps[$index] ?? null) !== $step) {
        throw new RuntimeException('Unexpected synthetic checkout checkpoint order.');
    }
    $index++;
    if (getenv('HOLODECK_TEST_TRACE') === '1') {
        echo 'checkpoint:' . $step . "\n";
    }
}

$server = null;
$serverLog = null;
$failed = false;
$successMessage = null;
try {
    if (getenv('HOLODECK_INSTANCE') !== '1') {
        throw new RuntimeException('Holodeck mode is required.');
    }
    $db = HolodeckDatabase::connect();
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'holodeck_imitation'
        || (int) $db->query('SELECT sandbox_mode FROM neighborhub_merchants WHERE id = 1')->fetchColumn() !== 1) {
        throw new RuntimeException('Unexpected synthetic database or merchant.');
    }
    $sessionPath = '/run/holodeck/storage/http-probe-sessions';
    if (!is_dir($sessionPath) && !mkdir($sessionPath, 0700) && !is_dir($sessionPath)) {
        throw new RuntimeException('Unable to create synthetic session storage.');
    }
    $vaultCanary = getenv('HOLODECK_TEST_VAULT_CANARY') === '1';
    $stripeCanary = getenv('HOLODECK_TEST_STRIPE_CANARY') === '1';
    if ($vaultCanary && $stripeCanary) {
        throw new RuntimeException('Run payment canaries independently.');
    }
    $vaultMarker = $sessionPath . '/' . bin2hex(random_bytes(16)) . '.vault';
    $stripeMarker = $sessionPath . '/' . bin2hex(random_bytes(16)) . '.stripe';
    if ($vaultCanary) {
        putenv('HOLODECK_TEST_VAULT_MARKER=' . $vaultMarker);
    }
    if ($stripeCanary) {
        putenv('HOLODECK_TEST_STRIPE_MARKER=' . $stripeMarker);
    }
    [$staffSession, $staffToken] = probeSession($sessionPath, 1);
    [$guestSession, $guestToken] = probeSession($sessionPath, null);
    [$otherSession, $otherToken] = probeSession($sessionPath, 999);

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) {
        throw new RuntimeException('Unable to select a loopback port.');
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if (!is_string($address) || !preg_match('/^127\.0\.0\.1:(\d+)$/D', $address, $match)) {
        throw new RuntimeException('Unable to identify the loopback port.');
    }
    $port = (int) $match[1];
    $serverLog = tmpfile();
    if ($serverLog === false) {
        throw new RuntimeException('Unable to allocate server output.');
    }
    $serverCommand = ['php', '-d', 'short_open_tag=1', '-d', 'session.save_path=' . $sessionPath];
    if ($vaultCanary) {
        array_push($serverCommand, '-d', 'auto_prepend_file=/probe/tests/fixtures/holodeck-vault-canary.php');
    }
    if ($stripeCanary) {
        array_push($serverCommand, '-d', 'auto_prepend_file=/probe/tests/fixtures/holodeck-stripe-canary.php');
    }
    array_push($serverCommand, '-S', '127.0.0.1:' . $port, '-t', '/probe/html', '/probe/holodeck/LoopbackRouter.php');
    $server = proc_open(
        $serverCommand,
        [0 => ['pipe', 'r'], 1 => $serverLog, 2 => $serverLog],
        $pipes,
        '/probe/html'
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Unable to start the loopback application.');
    }
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $error, 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        if (!proc_get_status($server)['running']) {
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('The loopback application did not become ready.');
    }
    if (!proc_get_status($server)['running']) {
        throw new RuntimeException('The loopback application stopped unexpectedly.');
    }

    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
    foreach ([
        '/includes/app.php',
        '/apps/neighborhub/neighborhub.api.php',
        '/index.php/extra',
        '/%69ndex.php',
        '/missing.txt',
    ] as $path) {
        $response = file_get_contents("http://127.0.0.1:{$port}{$path}", false, $context);
        if ($response !== "Not found.\n" || !isset($http_response_header[0])
            || !str_contains($http_response_header[0], ' 404 ')) {
            throw new RuntimeException('The loopback router did not reject a direct path.');
        }
    }
    $health = file_get_contents("http://127.0.0.1:{$port}/healthz", false, $context);
    if ($health !== "ok\n" || !isset($http_response_header[0])
        || !str_contains($http_response_header[0], ' 200 ')) {
        throw new RuntimeException('The loopback application liveness endpoint failed.');
    }
    $page = file_get_contents("http://127.0.0.1:{$port}/index.php?app=admin", false, $context);
    if ($page === false || !isset($http_response_header[0])
        || !str_contains($http_response_header[0], ' 403 ')
        || json_decode($page, true, 512, JSON_THROW_ON_ERROR) !== [
            'success' => false, 'error' => 'This request is not available in Holodeck.',
        ]) {
        throw new RuntimeException('The loopback router did not pass index requests through the request policy.');
    }
    foreach (['create_checkout_session', 'accept_delivery', 'complete_delivery', 'stripe_webhook', 'geocode_proxy'] as $blockedAction) {
        [$status, $blocked] = probeRequest($port, $blockedAction, [], $staffSession, $staffToken);
        if ($status !== 403 || $blocked !== ['success' => false, 'error' => 'This request is not available in Holodeck.']) {
            throw new RuntimeException('Holodeck did not reject an unlisted API action.');
        }
    }
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
    $page = file_get_contents("http://127.0.0.1:{$port}/?app=admin", false, $context);
    if ($page === false || !isset($http_response_header[0])
        || !str_contains($http_response_header[0], ' 403 ')
        || json_decode($page, true, 512, JSON_THROW_ON_ERROR) !== [
            'success' => false, 'error' => 'This request is not available in Holodeck.',
        ]) {
        throw new RuntimeException('Holodeck did not reject a non-workflow page.');
    }
    [$status, $override] = probeRequest(
        $port, 'get_pending_orders', ['merchant_id' => 1, 'action' => 'create_checkout_session'], $staffSession, $staffToken
    );
    if ($status !== 200 || ($override['success'] ?? null) !== true || !isset($override['orders'])) {
        throw new RuntimeException('A request body changed the allowlisted route.');
    }
    $form = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\nHost: simulation.invalid\r\n"
            . "Cookie: PHPSESSID={$staffSession}; action=create_checkout_session\r\n"
            . "Authorization: Bearer {$staffToken}\r\n",
        'content' => http_build_query(['merchant_id' => 1, 'action' => 'create_checkout_session']),
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $response = file_get_contents(
        "http://127.0.0.1:{$port}/?api=neighborhub&action=get_pending_orders", false, $form
    );
    if ($response === false || !isset($http_response_header[0])
        || !str_contains($http_response_header[0], ' 200 ')) {
        throw new RuntimeException('A form or cookie changed the allowlisted route.');
    }
    $formResult = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    if (($formResult['success'] ?? null) !== true || !isset($formResult['orders'])) {
        throw new RuntimeException('A form or cookie changed the allowlisted route response.');
    }

    $request = [
        'merchant_id' => 1,
        'quote_id' => bin2hex(random_bytes(16)),
        'payment_method' => 'CASH',
        'items' => [['product_id' => 1, 'quantity' => 1, 'price' => '0.01']],
    ];
    $ordersBefore = (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn();
    $quotesBefore = (int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn();
    $vaultBefore = (int) $db->query('SELECT COUNT(*) FROM memory_anchors')->fetchColumn();
    $sideEffects = new WalkInSideEffectAssertion($db);
    $sideEffectBaseline = $sideEffects->capture();
    [$status] = probeRequest($port, 'quote_pos_order', $request, $staffSession, null);
    if ($status !== 401) {
        throw new RuntimeException('Checkout did not reject missing CSRF authorization.');
    }
    [$status] = probeRequest($port, 'quote_pos_order', $request, $staffSession, 'invalid');
    if ($status !== 401) {
        throw new RuntimeException('Checkout did not reject invalid CSRF authorization.');
    }
    [$status] = probeRequest($port, 'quote_pos_order', $request, $guestSession, $guestToken);
    if ($status !== 401) {
        throw new RuntimeException('Checkout did not reject an unauthenticated session.');
    }
    [$status] = probeRequest($port, 'quote_pos_order', $request, $otherSession, $otherToken);
    if ($status !== 403) {
        throw new RuntimeException('Checkout did not reject non-staff access.');
    }
    if ((int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn() !== $quotesBefore
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== $ordersBefore) {
        throw new RuntimeException('A rejected checkout request changed the synthetic database.');
    }
    $db->exec('UPDATE neighborhub_merchants SET sandbox_mode = 0 WHERE id = 1');
    try {
        [$status, $rejected] = probeRequest($port, 'quote_pos_order', $request, $staffSession, $staffToken);
        if ($status !== 409 || ($rejected['success'] ?? null) !== false
            || ($rejected['error'] ?? null) !== 'Holodeck requires a sandbox merchant for walk-in checkout.'
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn() !== $quotesBefore
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== $ordersBefore) {
            throw new RuntimeException('A non-sandbox merchant was not safely rejected.');
        }
    } finally {
        $db->exec('UPDATE neighborhub_merchants SET sandbox_mode = 1 WHERE id = 1');
    }
    [$status, $result] = probeRequest($port, 'quote_pos_order', $request, $staffSession, $staffToken);
    if ($status !== 200 || ($result['success'] ?? null) !== true || !is_array($result['quote'] ?? null)) {
        throw new RuntimeException('Synthetic quote API response check failed.');
    }
    WalkInQuoteAssertion::verify($result['quote'], $request['quote_id']);
    $sideEffects->assertUnchanged($sideEffectBaseline);
    probeCheckpoint('quote');
    $completion = ['merchant_id' => 1, 'quote_id' => $request['quote_id'], 'payment_confirmed' => false];
    [$status] = probeRequest($port, 'create_pos_order', $completion, $staffSession, $staffToken);
    if ($status !== 400) {
        throw new RuntimeException('Checkout accepted a payment without explicit confirmation.');
    }
    if ((int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== $ordersBefore) {
        throw new RuntimeException('An unconfirmed payment created an order.');
    }
    $completion['payment_confirmed'] = true;
    $tamper = $db->prepare('UPDATE neighborhub_pos_quotes SET sandbox_mode = ? WHERE id = ?');
    $tamper->execute([0, $request['quote_id']]);
    try {
        [$status, $rejected] = probeRequest($port, 'create_pos_order', $completion, $staffSession, $staffToken);
        if ($status !== 409 || ($rejected['success'] ?? null) !== false
            || ($rejected['error'] ?? null) !== 'Holodeck requires a simulated walk-in quote and order.'
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== $ordersBefore) {
            throw new RuntimeException('A non-sandbox quote was not safely rejected.');
        }
    } finally {
        $tamper->execute([1, $request['quote_id']]);
    }
    [$status, $result] = probeRequest($port, 'create_pos_order', $completion, $staffSession, $staffToken);
    $order = $result['order'] ?? [];
    if ($status !== 200 || ($result['success'] ?? null) !== true || !isset($order['order_id'])
        || ($order['total_cents'] ?? null) !== 1083) {
        throw new RuntimeException('Unexpected synthetic HTTP completion: ' . json_encode($result));
    }
    [$status, $retry] = probeRequest($port, 'create_pos_order', $completion, $staffSession, $staffToken);
    if ($status !== 200 || ($retry['order'] ?? null) !== $order) {
        throw new RuntimeException('The HTTP checkout retry did not return the same order.');
    }
    $eventsBefore = (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn();
    [$status, $handoff] = probeRequest(
        $port,
        'complete_walk_in',
        ['merchant_id' => 1, 'order_id' => $order['order_id']],
        $staffSession,
        $staffToken
    );
    if ($status !== 409 || ($handoff['success'] ?? null) !== false
        || ($handoff['error'] ?? null) !== 'Walk-in order is not ready for handoff.'
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $eventsBefore) {
        throw new RuntimeException('A premature handoff was not rejected without a state event.');
    }
    $query = $db->prepare(
        'SELECT merchant_id, customer_id, state, order_type, payment_method, payment_status,
                payment_recorded_by, sandbox_mode, subtotal_amount, sales_tax, tips, total_amount,
                delivery_requested, courier_id, locked_by_courier_id, locked_at, stripe_payment_intent_id,
                delivered_at, processing_fee, platform_fee, delivery_fee
         FROM neighborhub_orders WHERE id = ?'
    );
    $itemQuery = $db->prepare('SELECT product_id, quantity, price_at_order, subtotal FROM neighborhub_order_items WHERE order_id = ?');
    $assertOrder = static function (int $orderId, string $step) use ($query, $itemQuery): void {
        $query->execute([$orderId]);
        $itemQuery->execute([$orderId]);
        WalkInOrderAssertion::verify($query->fetch(PDO::FETCH_ASSOC), $itemQuery->fetchAll(PDO::FETCH_ASSOC), $step);
    };
    $orderId = (int) $order['order_id'];
    $assertOrder($orderId, 'confirm');
    $count = $db->prepare('SELECT COUNT(*) FROM neighborhub_pos_quotes WHERE id = ? AND order_id = ?');
    $count->execute([$request['quote_id'], $order['order_id']]);
    if ((int) $count->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== $ordersBefore + 1
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn() !== $quotesBefore + 1) {
        throw new RuntimeException('Unexpected persisted HTTP checkout.');
    }
    $sideEffects->assertUnchanged($sideEffectBaseline);
    probeQueue($port, $staffSession, $staffToken, $orderId, 'pending');
    probeCheckpoint('confirm');
    $action = ['merchant_id' => 1, 'order_id' => $orderId];
    [$status] = probeRequest($port, 'confirm_order', $action, $otherSession, $otherToken);
    if ($status !== 403) {
        throw new RuntimeException('Kitchen acceptance did not reject non-staff access.');
    }
    $query->execute([$orderId]);
    if (($query->fetch(PDO::FETCH_ASSOC)['state'] ?? null) !== 'PENDING_CONFIRMATION'
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $eventsBefore) {
        throw new RuntimeException('Rejected kitchen acceptance changed the order or recorded an event.');
    }
    [$status, $accepted] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
    if ($status !== 200 || ($accepted['success'] ?? null) !== true
        || !str_contains($accepted['card'] ?? '', 'SANDBOX')) {
        throw new RuntimeException('Unable to accept the synthetic order: ' . json_encode($accepted));
    }
    $assertOrder($orderId, 'accept');
    probeQueue($port, $staffSession, $staffToken, $orderId, 'confirmed');
    $sideEffects->assertUnchanged($sideEffectBaseline);
    probeCheckpoint('accept');
    [$status] = probeRequest($port, 'mark_ready_for_pickup', $action, $otherSession, $otherToken);
    if ($status !== 403) {
        throw new RuntimeException('Marking ready did not reject non-staff access.');
    }
    [$status, $ready] = probeRequest($port, 'mark_ready_for_pickup', $action, $staffSession, $staffToken);
    if ($status !== 200 || ($ready['success'] ?? null) !== true
        || !str_contains($ready['card'] ?? '', 'SANDBOX')) {
        throw new RuntimeException('Unable to mark the synthetic order ready: ' . json_encode($ready));
    }
    if (getenv('HOLODECK_TEST_FAIL_READY_ASSERTION') === '1') {
        $query->execute([$orderId]);
        $itemQuery->execute([$orderId]);
        $altered = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($altered)) {
            throw new RuntimeException('Unable to prepare the synthetic assertion failure.');
        }
        $altered['payment_status'] = 'PAID';
        WalkInOrderAssertion::verify($altered, $itemQuery->fetchAll(PDO::FETCH_ASSOC), 'ready');
        throw new LogicException('An altered synthetic order was accepted.');
    }
    $assertOrder($orderId, 'ready');
    probeQueue($port, $staffSession, $staffToken, $orderId, 'ready');
    $sideEffects->assertUnchanged($sideEffectBaseline);
    probeCheckpoint('ready');
    [$status] = probeRequest($port, 'complete_walk_in', $action, $otherSession, $otherToken);
    if ($status !== 403) {
        throw new RuntimeException('Walk-in handoff did not reject non-staff access.');
    }
    [$status, $handoff] = probeRequest($port, 'complete_walk_in', $action, $staffSession, $staffToken);
    if ($status !== 200 || ($handoff['success'] ?? null) !== true) {
        throw new RuntimeException('Unable to hand off the synthetic order: ' . json_encode($handoff));
    }
    $assertOrder($orderId, 'handoff');
    probeQueue($port, $staffSession, $staffToken, $orderId, null);
    [$status] = probeRequest($port, 'complete_walk_in', $action, $staffSession, $staffToken);
    if ($status !== 409) {
        throw new RuntimeException('A repeated handoff was not rejected.');
    }
    $sideEffects->assertUnchanged($sideEffectBaseline);
    $eventQuery = $db->prepare(
        'SELECT properties FROM neighborhub_usage_events WHERE event_type = ? AND merchant_id = ?
         AND dedupe_key IN (?, ?, ?) ORDER BY id'
    );
    $eventQuery->execute([
        'order_state_changed', 1,
        hash('sha256', 'order-state-' . $orderId . '-CONFIRMED'),
        hash('sha256', 'order-state-' . $orderId . '-READY_FOR_PICKUP'),
        hash('sha256', 'order-state-' . $orderId . '-DELIVERED'),
    ]);
    $events = array_map(
        static fn(string $properties): array => json_decode($properties, true, 512, JSON_THROW_ON_ERROR),
        $eventQuery->fetchAll(PDO::FETCH_COLUMN)
    );
    $transitions = [
        ['PENDING_CONFIRMATION', 'CONFIRMED'],
        ['CONFIRMED', 'READY_FOR_PICKUP'],
        ['READY_FOR_PICKUP', 'DELIVERED'],
    ];
    if (count($events) !== count($transitions)) {
        throw new RuntimeException('Unexpected number of synthetic kitchen state events.');
    }
    foreach ($transitions as $index => [$from, $to]) {
        if (count($events[$index]) !== 2 || ($events[$index]['from_state'] ?? null) !== $from
            || ($events[$index]['to_state'] ?? null) !== $to) {
            throw new RuntimeException('Unexpected synthetic kitchen state transition.');
        }
    }
    probeCheckpoint('handoff');
    probeDeliveryMerchantHttp(
        $db, $port, $staffSession, $staffToken, $guestSession, $guestToken, $otherSession, $otherToken
    );
    if ($vaultCanary) {
        if (!is_file($vaultMarker . '.ready') || file_get_contents($vaultMarker . '.ready') !== "ready\n") {
            throw new RuntimeException('The Vault canary was not installed in the HTTP server.');
        }
        if (file_exists($vaultMarker)) {
            throw new RuntimeException('The sandbox walk-in workflow unexpectedly invoked Vault.');
        }
        $control = $db->prepare(
            "UPDATE neighborhub_orders SET state = 'PENDING_CONFIRMATION', order_type = 'ONLINE', sandbox_mode = 0 WHERE id = ?"
        );
        $control->execute([$orderId]);
        if ($control->rowCount() !== 1) {
            throw new RuntimeException('Unable to prepare the synthetic Vault deposit control.');
        }
        $eventCount = (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn();
        [$status, $controlResult] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
        $query->execute([$orderId]);
        if ($status !== 409 || ($controlResult['success'] ?? null) !== false
            || ($query->fetch(PDO::FETCH_ASSOC)['state'] ?? null) !== 'PENDING_CONFIRMATION'
            || file_exists($vaultMarker)
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $eventCount) {
            throw new RuntimeException('Holodeck did not block the Vault deposit before changing the order.');
        }
        $control = $db->prepare(
            "UPDATE neighborhub_orders SET state = 'CONFIRMED', order_type = 'WALK_IN', sandbox_mode = 0 WHERE id = ?"
        );
        $control->execute([$orderId]);
        if ($control->rowCount() !== 1) {
            throw new RuntimeException('Unable to prepare the synthetic Vault transfer control.');
        }
        [$status, $controlResult] = probeRequest($port, 'mark_ready_for_pickup', $action, $staffSession, $staffToken);
        $query->execute([$orderId]);
        if ($status !== 409 || ($controlResult['success'] ?? null) !== false
            || ($query->fetch(PDO::FETCH_ASSOC)['state'] ?? null) !== 'CONFIRMED'
            || file_exists($vaultMarker)
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $eventCount) {
            throw new RuntimeException('Holodeck did not block Vault settlement before changing the order.');
        }
        if ((int) $db->query('SELECT COUNT(*) FROM memory_anchors')->fetchColumn() !== $vaultBefore) {
            throw new RuntimeException('The Vault canary controls changed the synthetic ledger.');
        }
        require '/probe/tests/fixtures/holodeck-vault-canary.php';
        foreach (['addFundsToUser', 'transfer'] as $method) {
            try {
                Vault::$method();
                throw new LogicException('Vault canary did not reject the direct positive control.');
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'Test Vault canary rejected ' . $method . '.') {
                    throw $exception;
                }
            }
        }
        if (file_get_contents($vaultMarker) !== "addFundsToUser\ntransfer\n") {
            throw new RuntimeException('Vault canary positive controls were not recorded.');
        }
    }
    if ($stripeCanary) {
        if (!is_file($stripeMarker . '.ready') || file_get_contents($stripeMarker . '.ready') !== "ready\n") {
            throw new RuntimeException('The Stripe canary was not installed in the HTTP server.');
        }
        if (file_exists($stripeMarker)) {
            throw new RuntimeException('The sandbox walk-in workflow unexpectedly invoked the Stripe capture path.');
        }
        $control = $db->prepare(
            "UPDATE neighborhub_orders SET state = 'PENDING_CONFIRMATION', stripe_payment_intent_id = ? WHERE id = ?"
        );
        $control->execute(['synthetic-canary-intent', $orderId]);
        if ($control->rowCount() !== 1) {
            throw new RuntimeException('Unable to prepare the synthetic Stripe capture control.');
        }
        $eventCount = (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn();
        [$status, $controlResult] = probeRequest($port, 'confirm_order', $action, $staffSession, $staffToken);
        $query->execute([$orderId]);
        $controlOrder = $query->fetch(PDO::FETCH_ASSOC);
        if ($status !== 409 || ($controlResult['success'] ?? null) !== false
            || file_exists($stripeMarker)
            || ($controlOrder['state'] ?? null) !== 'PENDING_CONFIRMATION'
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_usage_events')->fetchColumn() !== $eventCount
            || (int) $db->query('SELECT COUNT(*) FROM memory_anchors')->fetchColumn() !== $vaultBefore) {
            throw new RuntimeException('Holodeck did not block Stripe capture before changing the order.');
        }
        require '/probe/tests/fixtures/holodeck-stripe-canary.php';
        \Stripe\Stripe::setApiKey('synthetic');
        $canaryIntent = \Stripe\PaymentIntent::retrieve('synthetic');
        try {
            $canaryIntent->capture();
            throw new LogicException('Stripe canary did not reject the direct positive control.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Test Stripe canary rejected capture.') {
                throw $exception;
            }
        }
        if (file_get_contents($stripeMarker) !== "setApiKey\nretrieve\ncapture\n") {
            throw new RuntimeException('Stripe canary positive control was not recorded.');
        }
    }
    $analyticsFile = '/run/holodeck/storage/analytics/analytics_visits.json';
    if (!is_file($analyticsFile)) {
        throw new RuntimeException('HTTP analytics was not written to isolated storage.');
    }
    $visits = json_decode(file_get_contents($analyticsFile), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($visits) || count($visits) < 1 || file_exists('/probe/html/json/analytics_visits.json')) {
        throw new RuntimeException('HTTP analytics did not remain in isolated storage.');
    }
    if ($vaultCanary) {
        $successMessage = "HTTP Vault canary verified\n";
    } elseif ($stripeCanary) {
        $successMessage = "HTTP Stripe canary verified\n";
    } else {
        $successMessage = "HTTP checkout and kitchen verified\n";
    }
} catch (Throwable $exception) {
    $failed = true;
    if (getenv('HOLODECK_TEST_FAIL_READY_ASSERTION') === '1'
        && $exception->getMessage() === 'Synthetic order state or identity check failed.'
        && isset($query, $orderId)) {
        $query->execute([$orderId]);
        $failedOrder = $query->fetch(PDO::FETCH_ASSOC);
        $handoffEvents = $db->prepare('SELECT COUNT(*) FROM neighborhub_usage_events WHERE dedupe_key = ?');
        $handoffEvents->execute([hash('sha256', 'order-state-' . $orderId . '-DELIVERED')]);
        if (($failedOrder['state'] ?? null) === 'READY_FOR_PICKUP'
            && ($failedOrder['payment_status'] ?? null) === 'SIMULATED'
            && array_key_exists('delivered_at', $failedOrder) && $failedOrder['delivered_at'] === null
            && (int) $handoffEvents->fetchColumn() === 0) {
            echo "failure-control:order-still-ready\n";
        }
    }
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    if (is_resource($serverLog)) {
        rewind($serverLog);
        fwrite(STDERR, stream_get_contents($serverLog));
    }
} finally {
    if (is_resource($server)) {
        $status = proc_get_status($server);
        if (!$status['running']) {
            $failed = true;
            fwrite(STDERR, "Loopback application stopped before teardown.\n");
        } elseif (!proc_terminate($server)) {
            $failed = true;
            fwrite(STDERR, "Unable to terminate the loopback application.\n");
        }
        $deadline = hrtime(true) + 5_000_000_000;
        do {
            $status = proc_get_status($server);
            if (!$status['running']) {
                break;
            }
            usleep(10000);
        } while (hrtime(true) < $deadline);
        if ($status['running']) {
            $failed = true;
            fwrite(STDERR, "Loopback application did not stop within the teardown deadline.\n");
        } else {
            proc_close($server);
        }
    }
    if (is_resource($serverLog)) {
        if (!fclose($serverLog)) {
            $failed = true;
            fwrite(STDERR, "Unable to close loopback application output.\n");
        }
    }
    if (getenv('HOLODECK_TEST_FAIL_TEARDOWN') === '1') {
        $failed = true;
        fwrite(STDERR, "Injected loopback teardown failure.\n");
    }
}
if ($failed) {
    exit(1);
}
if ($successMessage === null) {
    fwrite(STDERR, "Loopback application probe did not complete.\n");
    exit(1);
}
echo $successMessage;
