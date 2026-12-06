<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/classes/DatabaseMigrationRunner.class.php';
require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/WalkInCheckout.class.php';

final class WalkInPosMigrationTest extends TestCase
{
    private function api(string $action, int $userId, array $request): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/walk-in-pos-api-worker.php', $action, (string) $userId, base64_encode(json_encode($request, JSON_THROW_ON_ERROR))],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        self::assertMatchesRegularExpression('/HTTP_STATUS=(\d+)$/', $error);
        preg_match('/HTTP_STATUS=(\d+)$/', $error, $matches);
        return [(int) $matches[1], json_decode($output, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testMigrationSupportsAnonymousOrdersAndCanBeRetried(): void
    {
        $dsn = getenv('POS_TEST_MYSQL_DSN');
        if (!$dsn) {
            $this->markTestSkipped('Set POS_TEST_MYSQL_DSN to an empty isolated pos_test_ database.');
        }
        $db = new PDO($dsn, getenv('POS_TEST_MYSQL_USER'), getenv('POS_TEST_MYSQL_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!str_starts_with($database, 'pos_test_')) {
            self::fail('POS migration tests require an isolated database named pos_test_*.');
        }
        $tableCount = (int) $db->query(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
        )->fetchColumn();
        self::assertSame(0, $tableCount, 'The POS migration test database must be empty.');

        $db->exec("CREATE TABLE neighborhub_merchants (id INT NOT NULL PRIMARY KEY, business_name VARCHAR(100) NOT NULL) ENGINE=InnoDB");
        $db->exec(
            "CREATE TABLE neighborhub_orders (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                order_number VARCHAR(100) NOT NULL UNIQUE,
                customer_id INT NOT NULL,
                merchant_id INT NOT NULL,
                subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                sales_tax DECIMAL(10,2) NOT NULL DEFAULT 0,
                tips DECIMAL(10,2) NOT NULL DEFAULT 0,
                total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                processing_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
                platform_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
                delivery_requested TINYINT NOT NULL DEFAULT 0,
                delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
                pickup_address TEXT, delivery_address TEXT, order_notes TEXT,
                order_phone VARCHAR(50), courier_id INT, locked_by_courier_id INT, locked_at DATETIME, delivered_at DATETIME,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                state VARCHAR(50) NOT NULL DEFAULT 'PENDING_CONFIRMATION',
                sandbox_mode TINYINT NOT NULL DEFAULT 0,
                meta JSON NOT NULL,
                payment_method VARCHAR(30) NOT NULL DEFAULT 'STRIPE'
            ) ENGINE=InnoDB"
        );
        $db->exec("INSERT INTO neighborhub_merchants VALUES (10, 'Test Merchant')");
        $db->exec("INSERT INTO neighborhub_orders (id, order_number, customer_id, merchant_id, meta) VALUES (1, 'existing', 42, 10, '{}')");

        $migration = require __DIR__ . '/../../html/apps/neighborhub/migrations/20261115090000_walk_in_pos.php';
        $migration['up']($db);
        $migration['up']($db);
        $migration['verify']($db);

        $existing = $db->query('SELECT * FROM neighborhub_orders WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(42, (int) $existing['customer_id']);
        self::assertSame('STRIPE', $existing['payment_method']);
        self::assertSame('UNTRACKED', $existing['payment_status']);
        $db->exec(
            "INSERT INTO neighborhub_orders (id, order_number, merchant_id, customer_id, payment_method, order_type, payment_status, meta)
             VALUES (2, 'new', 10, NULL, 'CASH', 'WALK_IN', 'PAID', '{}')"
        );
        self::assertNull($db->query('SELECT customer_id FROM neighborhub_orders WHERE id = 2')->fetchColumn());

        $db->exec(
            "CREATE TABLE neighborhub_products (
                id INT PRIMARY KEY, merchant_id INT NOT NULL, name VARCHAR(100) NOT NULL,
                price DECIMAL(10,2) NOT NULL, meta JSON NOT NULL, is_available TINYINT NOT NULL
            ) ENGINE=InnoDB"
        );
        $db->exec(
            "CREATE TABLE neighborhub_order_items (
                id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, product_id INT NOT NULL,
                quantity INT NOT NULL, customer_notes VARCHAR(50), price_at_order DECIMAL(10,2),
                subtotal DECIMAL(10,2) NOT NULL, meta JSON NOT NULL,
                FOREIGN KEY (order_id) REFERENCES neighborhub_orders(id),
                FOREIGN KEY (product_id) REFERENCES neighborhub_products(id)
            ) ENGINE=InnoDB"
        );
        $db->exec("INSERT INTO neighborhub_products VALUES (1, 10, 'Sandwich', 10.00, '{}', 1)");
        $db->exec(
            "CREATE TABLE neighborhub_merchant_users (
                id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
                merchant_id INT NOT NULL, staff_role VARCHAR(30), status VARCHAR(30)
            ) ENGINE=InnoDB"
        );
        $db->exec("INSERT INTO neighborhub_merchant_users (user_id, merchant_id, staff_role, status) VALUES (7, 10, 'owner', 'active')");
        $checkout = new WalkInCheckout($db, static fn(): bool => true);
        $request = [
            'quote_id' => str_repeat('a', 32),
            'payment_method' => 'CASH',
            'tips' => '1.00',
            'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 0.01]],
        ];
        $quote = $checkout->quote(10, 7, $request, false);
        self::assertSame(2000, $quote['subtotal_cents']);
        self::assertSame(165, $quote['tax_cents']);
        self::assertSame(2265, $quote['total_cents']);
        $db->exec('UPDATE neighborhub_products SET price = 100 WHERE id = 1');
        self::assertEquals($quote, $checkout->quote(10, 7, $request, false));
        $changed = $request;
        $changed['tips'] = '2.00';
        try {
            $checkout->quote(10, 7, $changed, false);
            self::fail('Expected reuse of a quote ID with different data to fail.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('different request', $exception->getMessage());
        }
        try {
            $checkout->complete(10, 8, $request['quote_id']);
            self::fail('Expected another staff member to be unable to complete the quote.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('not found', $exception->getMessage());
        }
        $completed = $checkout->complete(10, 7, $request['quote_id']);
        self::assertSame($completed, $checkout->complete(10, 7, $request['quote_id']));
        $order = $db->query('SELECT * FROM neighborhub_orders WHERE id = ' . (int) $completed['order_id'])->fetch(PDO::FETCH_ASSOC);
        self::assertSame('PENDING_CONFIRMATION', $order['state']);
        self::assertSame('PAID', $order['payment_status']);
        self::assertSame('22.65', $order['total_amount']);
        self::assertSame('10.00', $db->query('SELECT price_at_order FROM neighborhub_order_items')->fetchColumn());

        $request['quote_id'] = str_repeat('b', 32);
        $request['payment_method'] = 'EXTERNAL_CARD';
        $sandbox = $checkout->quote(10, 7, $request, true);
        self::assertTrue($sandbox['sandbox_mode']);
        $sandboxOrder = $checkout->complete(10, 7, $request['quote_id']);
        self::assertSame('SIMULATED', $db->query(
            'SELECT payment_status FROM neighborhub_orders WHERE id = ' . (int) $sandboxOrder['order_id']
        )->fetchColumn());

        $request['quote_id'] = str_repeat('d', 32);
        $checkout->quote(10, 7, $request, true);
        $workers = [];
        for ($i = 0; $i < 2; $i++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/../fixtures/walk-in-pos-concurrency-worker.php', $request['quote_id']],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            $workers[] = [$process, $pipes];
        }
        $orderIds = [];
        foreach ($workers as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $error);
            $orderIds[] = json_decode($output, true, 512, JSON_THROW_ON_ERROR)['order_id'];
        }
        self::assertSame($orderIds[0], $orderIds[1]);

        $apiRequest = [
            'merchant_id' => 10,
            'quote_id' => str_repeat('e', 32),
            'payment_method' => 'EXTERNAL_CARD',
            'items' => [['product_id' => 1, 'quantity' => 1]],
            'tips' => '0.00',
        ];
        self::assertSame(403, $this->api('quote_pos_order', 8, $apiRequest)[0]);
        [$status, $apiQuote] = $this->api('quote_pos_order', 7, $apiRequest);
        self::assertSame(200, $status);
        self::assertTrue($apiQuote['success']);
        self::assertSame(400, $this->api('create_pos_order', 7, $apiRequest)[0]);
        [$status, $created] = $this->api('create_pos_order', 7, [
            'merchant_id' => 10, 'quote_id' => $apiRequest['quote_id'], 'payment_confirmed' => true,
        ]);
        self::assertSame(200, $status);
        $apiOrderId = $created['order']['order_id'];
        self::assertSame(409, $this->api('deny_order', 7, ['merchant_id' => 10, 'order_id' => $apiOrderId])[0]);
        [$status, $denied] = $this->api('deny_order', 7, [
            'merchant_id' => 10, 'order_id' => $apiOrderId, 'manual_refund_acknowledged' => true,
        ]);
        self::assertSame(200, $status);
        self::assertStringContainsString('manually', $denied['message']);

        $apiRequest['quote_id'] = str_repeat('f', 32);
        self::assertSame(200, $this->api('quote_pos_order', 7, $apiRequest)[0]);
        [, $created] = $this->api('create_pos_order', 7, [
            'merchant_id' => 10, 'quote_id' => $apiRequest['quote_id'], 'payment_confirmed' => true,
        ]);
        self::assertSame(200, $this->api('confirm_order', 7, [
            'merchant_id' => 10, 'order_id' => $created['order']['order_id'],
        ])[0]);

        $walkInId = (int) $created['order']['order_id'];
        $db->exec("UPDATE neighborhub_orders SET state = 'READY_FOR_PICKUP' WHERE id = $walkInId");
        $db->exec(
            "INSERT INTO neighborhub_orders (order_number, merchant_id, customer_id, delivery_requested, state, meta)
             VALUES ('delivery', 10, 42, 1, 'READY_FOR_PICKUP', '{}')"
        );
        $deliveryId = (int) $db->lastInsertId();
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/walk-in-courier-worker.php', (string) $walkInId, (string) $deliveryId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        $courierResult = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([$deliveryId], $courierResult['jobs']);
        self::assertFalse($courierResult['walk_in_claimed']);
        self::assertTrue($courierResult['delivery_claimed']);
        self::assertSame(403, $this->api('complete_walk_in', 8, ['merchant_id' => 10, 'order_id' => $walkInId])[0]);
        self::assertSame(200, $this->api('complete_walk_in', 7, ['merchant_id' => 10, 'order_id' => $walkInId])[0]);
        self::assertSame('DELIVERED', $db->query('SELECT state FROM neighborhub_orders WHERE id = ' . $walkInId)->fetchColumn());
        self::assertSame(409, $this->api('complete_walk_in', 7, ['merchant_id' => 10, 'order_id' => $walkInId])[0]);

        $request['quote_id'] = str_repeat('c', 32);
        $checkout->quote(10, 7, $request, true);
        $db->exec('DELETE FROM neighborhub_order_items');
        $db->exec('DELETE FROM neighborhub_products WHERE id = 1');
        $orderCount = (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn();
        try {
            $checkout->complete(10, 7, $request['quote_id']);
            self::fail('Expected order creation to roll back when a product is removed.');
        } catch (PDOException $exception) {
            self::assertSame(0, (int) $db->query(
                "SELECT COUNT(*) FROM neighborhub_pos_quotes WHERE id = '" . $request['quote_id'] . "' AND order_id IS NOT NULL"
            )->fetchColumn());
            self::assertSame($orderCount, (int) $db->query('SELECT COUNT(*) FROM neighborhub_orders')->fetchColumn());
        }
    }
}
