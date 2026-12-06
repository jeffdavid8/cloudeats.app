<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/WalkInQuoteAssertion.php';
require_once '/probe/holodeck/WalkInOrderAssertion.php';
require_once '/probe/holodeck/WalkInSideEffectAssertion.php';
$_SERVER['HTTP_HOST'] = 'simulation.invalid';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

try {
    if (getenv('HOLODECK_INSTANCE') !== '1') {
        throw new RuntimeException('Holodeck mode is required.');
    }
    require '/probe/html/includes/mb.bootstrap.php';
    require '/probe/html/apps/neighborhub/includes/models/menu.model.php';
    require '/probe/html/apps/neighborhub/includes/classes/WalkInCheckout.class.php';

    $db = App::getInstance()->db;
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'holodeck_imitation') {
        throw new RuntimeException('Unexpected imitation database.');
    }
    $merchant = $db->query('SELECT sandbox_mode FROM neighborhub_merchants WHERE id = 1')->fetchColumn();
    if ((int) $merchant !== 1) {
        throw new RuntimeException('The synthetic merchant must be in sandbox mode.');
    }
    $sideEffects = new WalkInSideEffectAssertion($db);
    $sideEffectBaseline = $sideEffects->capture();
    $db->beginTransaction();
    try {
        $db->exec("INSERT INTO memory_anchors (uuid, content, architect_id, content_type)
                   VALUES ('00000000-0000-4000-8000-000000000001', '{}', 1, 'observation')");
        $controlBaseline = $sideEffects->capture();
        $db->exec("UPDATE memory_anchors SET content = '{\"synthetic\":true}'
                   WHERE uuid = '00000000-0000-4000-8000-000000000001'");
        try {
            $sideEffects->assertUnchanged($controlBaseline);
            throw new LogicException('A same-count synthetic vault modification was accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Synthetic walk-in changed protected side-effect data.') {
                throw $exception;
            }
        }
    } finally {
        $db->rollBack();
    }
    $sideEffects->assertUnchanged($sideEffectBaseline);
    $tables = $db->query(
        "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $counts = [];
    foreach ($tables as $table) {
        if (in_array($table, ['neighborhub_pos_quotes', 'neighborhub_orders', 'neighborhub_order_items'], true)) {
            continue;
        }
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        $counts[$table] = (int) $db->query("SELECT COUNT(*) FROM {$quoted}")->fetchColumn();
    }
    $request = [
        'quote_id' => bin2hex(random_bytes(16)),
        'payment_method' => 'CASH',
        'tips' => '0.00',
        'items' => [['product_id' => 1, 'quantity' => 1, 'price' => '0.01']],
    ];
    $checkout = new WalkInCheckout($db);
    try {
        $checkout->quote(1, 1, $request, false);
        throw new LogicException('A non-sandbox Holodeck quote was accepted.');
    } catch (DomainException $exception) {
        if ($exception->getMessage() !== 'Holodeck requires a sandbox merchant for walk-in checkout.') {
            throw $exception;
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn() !== 0) {
        throw new RuntimeException('Rejected quote changed the database.');
    }
    $db->beginTransaction();
    try {
        $changed = $db->exec('UPDATE neighborhub_menus SET is_active = 0 WHERE merchant_id = 1');
        if ($changed !== 1) {
            throw new RuntimeException('Expected one synthetic menu to deactivate.');
        }
        try {
            $checkout->quote(1, 1, $request, true);
            throw new RuntimeException('Checkout accepted a product without an active menu.');
        } catch (DomainException $exception) {
            if ($exception->getMessage() !== 'A selected product is no longer available for this merchant.') {
                throw $exception;
            }
        }
    } finally {
        $db->rollBack();
    }
    $quote = $checkout->quote(1, 1, $request, true);
    WalkInQuoteAssertion::verify($quote, $request['quote_id']);
    $alterQuote = $db->prepare('UPDATE neighborhub_pos_quotes SET sandbox_mode = ?, quote_json = ? WHERE id = ?');
    foreach ([
        [0, $quote],
        [1, array_replace($quote, ['sandbox_mode' => false])],
        [1, array_diff_key($quote, ['sandbox_mode' => true])],
    ] as [$sandbox, $altered]) {
        $alterQuote->execute([$sandbox, json_encode($altered, JSON_THROW_ON_ERROR), $request['quote_id']]);
        foreach ([
            static fn() => $checkout->quote(1, 1, $request, true),
            static fn() => $checkout->complete(1, 1, $request['quote_id']),
        ] as $operation) {
            try {
                $operation();
                throw new LogicException('An inconsistent Holodeck quote was accepted.');
            } catch (DomainException $exception) {
                if ($exception->getMessage() !== 'Holodeck requires a simulated walk-in quote and order.') {
                    throw $exception;
                }
            }
        }
        if ($db->inTransaction()
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== 0
            || (int) $db->query('SELECT COUNT(*) FROM neighborhub_order_items')->fetchColumn() !== 0) {
            throw new RuntimeException('Rejected completion modified data or left a transaction open.');
        }
    }
    $alterQuote->execute([1, json_encode($quote, JSON_THROW_ON_ERROR), $request['quote_id']]);
    $order = $checkout->complete(1, 1, $request['quote_id']);
    if ($order !== $checkout->complete(1, 1, $request['quote_id'])
        || !isset($order['order_id']) || $order['total_cents'] !== 1083) {
        throw new RuntimeException('Checkout retry did not return the same order.');
    }
    $db->prepare("UPDATE neighborhub_orders SET payment_status = 'PAID' WHERE id = ?")->execute([$order['order_id']]);
    try {
        foreach ([
            static fn() => $checkout->quote(1, 1, $request, true),
            static fn() => $checkout->complete(1, 1, $request['quote_id']),
        ] as $operation) {
            try {
                $operation();
                throw new LogicException('A non-simulated completed order was accepted.');
            } catch (DomainException $exception) {
                if ($exception->getMessage() !== 'Holodeck requires a simulated walk-in quote and order.') {
                    throw $exception;
                }
            }
        }
        if ($db->inTransaction()) {
            throw new RuntimeException('Rejected retry left a transaction open.');
        }
    } finally {
        $db->prepare("UPDATE neighborhub_orders SET payment_status = 'SIMULATED' WHERE id = ?")->execute([$order['order_id']]);
    }
    $query = $db->prepare(
        'SELECT merchant_id, customer_id, state, order_type, payment_method, payment_status,
                payment_recorded_by, sandbox_mode, subtotal_amount, sales_tax, tips, total_amount,
                delivery_requested, courier_id, locked_by_courier_id, locked_at, stripe_payment_intent_id,
                delivered_at, processing_fee, platform_fee, delivery_fee
         FROM neighborhub_orders WHERE id = ?'
    );
    $query->execute([$order['order_id']]);
    $persisted = $query->fetch(PDO::FETCH_ASSOC);
    $item = $db->prepare('SELECT product_id, quantity, price_at_order, subtotal FROM neighborhub_order_items WHERE order_id = ?');
    $item->execute([$order['order_id']]);
    $items = $item->fetchAll(PDO::FETCH_ASSOC);
    WalkInOrderAssertion::verify($persisted, $items, 'confirm');
    $sideEffects->assertUnchanged($sideEffectBaseline);
    if ((int) $db->query('SELECT COUNT(*) FROM neighborhub_order_items')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_pos_quotes')->fetchColumn() !== 1) {
        throw new RuntimeException('Unexpected checkout item or duplicate order.');
    }
    $quoteLink = $db->prepare('SELECT order_id FROM neighborhub_pos_quotes WHERE id = ?');
    $quoteLink->execute([$request['quote_id']]);
    if ((int) $quoteLink->fetchColumn() !== (int) $order['order_id']) {
        throw new RuntimeException('The quote is not linked to the completed order.');
    }
    foreach ($counts as $table => $count) {
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        if ((int) $db->query("SELECT COUNT(*) FROM {$quoted}")->fetchColumn() !== $count) {
            throw new RuntimeException('Checkout modified the row count of ' . $table . '.');
        }
    }
    $normalRequest = $request;
    $normalRequest['quote_id'] = bin2hex(random_bytes(16));
    putenv('HOLODECK_INSTANCE');
    try {
        $normalQuote = $checkout->quote(1, 1, $normalRequest, false);
        $normalOrder = $checkout->complete(1, 1, $normalRequest['quote_id']);
        $statement = $db->prepare('SELECT sandbox_mode, payment_status FROM neighborhub_orders WHERE id = ?');
        $statement->execute([$normalOrder['order_id']]);
        $stored = $statement->fetch(PDO::FETCH_ASSOC);
        if ($normalQuote['sandbox_mode'] !== false || !$stored
            || (int) $stored['sandbox_mode'] !== 0 || $stored['payment_status'] !== 'PAID'
            || $checkout->complete(1, 1, $normalRequest['quote_id']) !== $normalOrder) {
            throw new RuntimeException('Ordinary non-sandbox checkout behavior changed.');
        }
    } finally {
        putenv('HOLODECK_INSTANCE=1');
        $statement = $db->prepare('SELECT order_id FROM neighborhub_pos_quotes WHERE id = ?');
        $statement->execute([$normalRequest['quote_id']]);
        $normalOrderId = $statement->fetchColumn();
        $db->prepare('DELETE FROM neighborhub_pos_quotes WHERE id = ?')->execute([$normalRequest['quote_id']]);
        if ($normalOrderId !== false && $normalOrderId !== null) {
            $db->prepare('DELETE FROM neighborhub_order_items WHERE order_id = ?')->execute([$normalOrderId]);
            $db->prepare('DELETE FROM neighborhub_orders WHERE id = ?')->execute([$normalOrderId]);
        }
    }
    echo "synthetic checkout verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
