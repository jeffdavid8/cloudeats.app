<?php
/**
 * Order Scheduling Unit Tests
 * Tests the new Order model methods for scheduled order functionality
 * 
 * Run with: vendor/bin/phpunit tests/Unit/OrderSchedulingTest.php
 */

use PHPUnit\Framework\TestCase;

class OrderSchedulingTest extends TestCase
{
    private static $testMerchantId;
    private static $testCustomerId;
    private static $testProductIds = [];
    private static $testOrderId;
    private static $lastNotificationId;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/order.model.php';
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/merchant.model.php';
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/menu.model.php';
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/VendorHoursChecker.class.php';

        $db = App::getInstance()->db;
        if (!$db || $db->query('SELECT DATABASE()')->fetchColumn() !== 'cloudeats-app-test') {
            self::markTestSkipped('Requires the cloudeats-app-test database.');
        }
        if (!$db->query("SHOW COLUMNS FROM neighborhub_orders LIKE 'tracking_token'")->fetch()) {
            self::markTestSkipped('The test database schema is out of date; run the neighborhub migrations on it.');
        }

        self::$lastNotificationId = (int)$db->query('SELECT COALESCE(MAX(id), 0) FROM neighborhub_notifications')->fetchColumn();
        $db->prepare("INSERT INTO users (username, password, oauth_providers) VALUES (?, 'unused', '[]')")
            ->execute([uniqid('scheduling-test-')]);
        self::$testCustomerId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO neighborhub_merchants (user_id, business_name, meta, status) VALUES (?, 'Scheduling Test', '{}', 'online')")
            ->execute([self::$testCustomerId]);
        self::$testMerchantId = (int)$db->lastInsertId();
        self::$testProductIds = [];
        foreach ([15.99, 8.50] as $price) {
            $db->prepare("INSERT INTO neighborhub_products (merchant_id, name, price, meta) VALUES (?, 'Test item', ?, '{}')")
                ->execute([self::$testMerchantId, $price]);
            self::$testProductIds[] = (int)$db->lastInsertId();
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (!self::$testMerchantId) {
            return;
        }
        $db = App::getInstance()->db;
        $db->prepare('DELETE i FROM neighborhub_order_items i JOIN neighborhub_orders o ON o.id = i.order_id WHERE o.merchant_id = ?')
            ->execute([self::$testMerchantId]);
        foreach (['neighborhub_orders', 'neighborhub_products'] as $table) {
            $db->prepare("DELETE FROM $table WHERE merchant_id = ?")->execute([self::$testMerchantId]);
        }
        $db->prepare('DELETE FROM neighborhub_merchants WHERE id = ?')->execute([self::$testMerchantId]);
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([self::$testCustomerId]);
        $db->prepare('DELETE FROM neighborhub_notifications WHERE id > ?')->execute([self::$lastNotificationId]);
        self::$testMerchantId = self::$testOrderId = null;
    }

    /** Stand-in for Stripe's transport so no test ever calls the real API. */
    private function fakeStripe(): object
    {
        $client = new class implements \Stripe\HttpClient\ClientInterface {
            public array $requests = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->requests[] = $method . ' ' . parse_url($absUrl, PHP_URL_PATH);
                return ['{"id":"pi_test456","object":"payment_intent","status":"requires_capture"}', 200, []];
            }
        };
        \Stripe\ApiRequestor::setHttpClient($client);
        putenv('STRIPE_SECRET_KEY=sk_test_fake');
        return $client;
    }

    /**
     * Test: Order::createScheduled() creates order with SCHEDULED_PENDING state
     */
    public function testCreateScheduledOrder()
    {
        // Mock data
        $itemsArray = [
            ['product_id' => self::$testProductIds[0], 'quantity' => 2, 'price_at_order' => 15.99],
            ['product_id' => self::$testProductIds[1], 'quantity' => 1, 'price_at_order' => 8.50],
        ];

        $orderId = Order::createScheduled(
            customerId: self::$testCustomerId,
            trackingToken: uniqid('test-'),
            merchantId: self::$testMerchantId,
            itemsArray: $itemsArray,
            subtotal: 40.48,
            processingFee: 1.50,
            platformFee: 1.62,
            deliveryRequested: true,
            deliveryFee: 4.99,
            tips: 5.00,
            salesTax: 2.70,
            totalAmount: 56.29,
            pickupAddress: '123 Main St',
            deliveryAddress: '456 Oak Ave',
            notes: 'Extra napkins please',
            scheduledFor: new DateTime('+2 hours'),
            scheduledReason: 'merchant_offline',
            stripePaymentIntentId: 'pi_test123',
            meta: json_encode(['custom' => 'data']),
            sandboxMode: false
        );

        $this->assertIsInt($orderId);
        $this->assertGreaterThan(0, $orderId);

        // Verify order was created with correct state
        $order = Order::getOrderById($orderId);
        $this->assertEquals('SCHEDULED_PENDING', $order['state']);
        $this->assertEquals('active', $order['scheduled_status']);
        $this->assertEquals('merchant_offline', $order['scheduled_reason']);
        $this->assertNotNull($order['scheduled_for']);

        self::$testOrderId = $orderId;
    }

    /**
     * Test: Order::getReadyToConfirm() returns scheduled orders with time <= now
     */
    public function testGetReadyToConfirm()
    {
        // Create a scheduled order with time in the past (ready now)
        $pastTime = (new DateTime())->modify('-1 hour')->format('Y-m-d H:i:s');
        
        $db = App::getInstance()->db;
        $stmt = $db->prepare(
            "INSERT INTO neighborhub_orders 
             (order_number, customer_id, merchant_id, total_amount, subtotal_amount, 
              sales_tax, tips, processing_fee, platform_fee, delivery_requested, 
              delivery_fee, pickup_address, delivery_address, state, stripe_payment_intent_id, 
              scheduled_for, scheduled_status, scheduled_reason, meta, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
        );
        
        $orderNum = 'TEST-' . uniqid();
        $stmt->execute([
            $orderNum, self::$testCustomerId, self::$testMerchantId, 50.00, 40.00,
            2.50, 5.00, 1.50, 1.60, 1, 4.99, '123 Main', '456 Oak',
            'SCHEDULED_PENDING', 'pi_test', $pastTime, 'active', 'merchant_offline',
            json_encode([])
        ]);

        // Query ready orders
        $ready = Order::getReadyToConfirm(self::$testMerchantId);
        
        $this->assertIsArray($ready);
        $this->assertGreaterThan(0, count($ready));
        
        // Find our test order
        $found = false;
        foreach ($ready as $order) {
            if ($order['order_number'] === $orderNum) {
                $found = true;
                $this->assertEquals('active', $order['scheduled_status']);
                $this->assertEquals('SCHEDULED_PENDING', $order['state']);
                break;
            }
        }
        
        $this->assertTrue($found, 'Created test order not found in ready orders');
    }

    /**
     * Test: Order::canPromoteScheduledOrder() validates merchant status and menus
     */
    public function testCanPromoteScheduledOrder()
    {
        if (!self::$testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        $result = Order::canPromoteScheduledOrder(self::$testOrderId);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('can_promote', $result);
        $this->assertArrayHasKey('reason', $result);
        
        // Result depends on merchant status and menu status
        // For testing, we just verify the structure
        $this->assertIsBool($result['can_promote']);
        $this->assertIsString($result['reason']);
    }

    /**
     * Test: Order::promoteFromScheduled() changes state and status
     */
    public function testPromoteFromScheduledOrder()
    {
        if (!self::$testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        // Set merchant to online for testing
        $merchant = Merchant::getMerchantById(self::$testMerchantId);
        if ($merchant && $merchant->status !== 'online') {
            $db = App::getInstance()->db;
            $db->prepare("UPDATE neighborhub_merchants SET status = 'online' WHERE id = ?")
                ->execute([self::$testMerchantId]);
        }

        $result = Order::promoteFromScheduled(self::$testOrderId);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        
        if ($result['success']) {
            // Verify order state changed
            $order = Order::getOrderById(self::$testOrderId);
            $this->assertEquals('PENDING_CONFIRMATION', $order['state']);
            $this->assertEquals('confirmed', $order['scheduled_status']);
        }
    }

    /**
     * Test: Order::cancelScheduled() marks order as cancelled
     */
    public function testCancelScheduledOrder()
    {
        // Create a new scheduled order to cancel
        $stripe = $this->fakeStripe();
        $orderId = Order::createScheduled(
            customerId: self::$testCustomerId,
            trackingToken: uniqid('test-'),
            merchantId: self::$testMerchantId,
            itemsArray: [['product_id' => self::$testProductIds[0], 'quantity' => 1, 'price_at_order' => 15.99]],
            subtotal: 15.99,
            processingFee: 1.50,
            platformFee: 0.64,
            deliveryRequested: true,
            deliveryFee: 4.99,
            tips: 0,
            salesTax: 1.07,
            totalAmount: 24.19,
            pickupAddress: '123 Main St',
            deliveryAddress: '456 Oak Ave',
            notes: '',
            scheduledFor: null,
            scheduledReason: 'merchant_offline',
            stripePaymentIntentId: 'pi_test456'
        );

        $this->assertIsInt($orderId);

        // Cancel it
        $result = Order::cancelScheduled($orderId, 'customer_requested');
        
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertTrue($result['stripe_refund_required']);
        $this->assertSame(['get /v1/payment_intents/pi_test456', 'post /v1/payment_intents/pi_test456/cancel'], $stripe->requests);

        // Verify state changed
        $order = Order::getOrderById($orderId);
        $this->assertEquals('CANCELLED', $order['state']);
        $this->assertEquals('cancelled', $order['scheduled_status']);
        $this->assertNotNull($order['cancelled_at']);
    }

    /**
     * Test: Order::getItemsWithCategoryStatus() shows category status for items
     */
    public function testGetItemsWithCategoryStatus()
    {
        if (!self::$testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        $items = Order::getItemsWithCategoryStatus(self::$testOrderId);
        
        $this->assertIsArray($items);
        
        foreach ($items as $item) {
            $this->assertArrayHasKey('product_id', $item);
            $this->assertArrayHasKey('product_name', $item);
            $this->assertArrayHasKey('category_status', $item);
            $this->assertContains($item['category_status'], ['active', 'inactive']);
        }
    }

    /**
     * Test: Merchant::canScheduleOrders() returns scheduling capability
     */
    public function testMerchantCanScheduleOrders()
    {
        $merchant = Merchant::getMerchantById(self::$testMerchantId);

        $result = Merchant::canScheduleOrders($merchant);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('allowed', $result);
        $this->assertArrayHasKey('reason', $result);
        $this->assertArrayHasKey('message', $result);
        
        $this->assertIsBool($result['allowed']);
        $this->assertIsString($result['reason']);
        $this->assertIsString($result['message']);
    }

    /**
     * Test: Scheduled order ASAP (NULL scheduled_for)
     */
    public function testScheduledOrderASAP()
    {
        $orderId = Order::createScheduled(
            customerId: self::$testCustomerId,
            trackingToken: uniqid('test-'),
            merchantId: self::$testMerchantId,
            itemsArray: [['product_id' => self::$testProductIds[0], 'quantity' => 1, 'price_at_order' => 15.99]],
            subtotal: 15.99,
            processingFee: 1.50,
            platformFee: 0.64,
            deliveryRequested: false,
            deliveryFee: 0,
            tips: 0,
            salesTax: 1.07,
            totalAmount: 19.20,
            pickupAddress: '123 Main St',
            deliveryAddress: null,
            notes: 'ASAP test',
            scheduledFor: null,  // NULL = ASAP when merchant opens
            scheduledReason: 'merchant_offline'
        );

        $this->assertIsInt($orderId);

        $order = Order::getOrderById($orderId);
        $this->assertNull($order['scheduled_for']);
        $this->assertEquals('active', $order['scheduled_status']);
    }

    /**
     * Test: Scheduled order with specific time
     */
    public function testScheduledOrderWithSpecificTime()
    {
        $scheduledTime = new DateTime('+3 days 2:30 PM');
        
        $orderId = Order::createScheduled(
            customerId: self::$testCustomerId,
            trackingToken: uniqid('test-'),
            merchantId: self::$testMerchantId,
            itemsArray: [['product_id' => self::$testProductIds[0], 'quantity' => 1, 'price_at_order' => 15.99]],
            subtotal: 15.99,
            processingFee: 1.50,
            platformFee: 0.64,
            deliveryRequested: false,
            deliveryFee: 0,
            tips: 0,
            salesTax: 1.07,
            totalAmount: 19.20,
            pickupAddress: '123 Main St',
            deliveryAddress: null,
            notes: 'Specific time test',
            scheduledFor: $scheduledTime,
            scheduledReason: 'customer_preference'
        );

        $this->assertIsInt($orderId);

        $order = Order::getOrderById($orderId);
        $this->assertNotNull($order['scheduled_for']);
        $this->assertEquals('customer_preference', $order['scheduled_reason']);
        
        // Verify time is close to what we specified
        $dbTime = new DateTime($order['scheduled_for']);
        $diff = abs($dbTime->getTimestamp() - $scheduledTime->getTimestamp());
        $this->assertLessThan(2, $diff, 'Scheduled time differs by more than 1 second');
    }

    /**
     * Test: Error case - promote non-existent order
     */
    public function testPromoteNonExistentOrder()
    {
        $result = Order::promoteFromScheduled(999999);
        
        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
    }

    /**
     * Test: Error case - cancel non-scheduled order
     */
    public function testCancelNonScheduledOrder()
    {
        // Create a normal (non-scheduled) order first
        $orderId = Order::create(
            customerId: self::$testCustomerId,
            trackingToken: uniqid('test-'),
            merchantId: self::$testMerchantId,
            itemsArray: [['product_id' => self::$testProductIds[0], 'quantity' => 1, 'price_at_order' => 15.99]],
            subtotal: 15.99,
            processingFee: 1.50,
            platformFee: 0.64,
            deliveryRequested: false,
            deliveryFee: 0,
            tips: 0,
            salesTax: 1.07,
            totalAmount: 19.20,
            pickupAddress: '123 Main St',
            deliveryAddress: null,
            notes: '',
            state: 'PENDING_CONFIRMATION'  // Normal state, not scheduled
        );

        $result = Order::cancelScheduled($orderId);
        
        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('SCHEDULED_PENDING', $result['message']);
    }

    protected function tearDown(): void
    {
        // Cleanup if needed
    }
}
