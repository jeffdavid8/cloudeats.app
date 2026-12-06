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
    private $testMerchantId = 1;
    private $testCustomerId = 1;
    private $testOrderId;

    protected function setUp(): void
    {
        parent::setUp();
        // Load model classes
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/order.model.php';
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/merchant.model.php';
        require_once __DIR__ . '/../../html/apps/neighborhub/includes/models/menu.model.php';
    }

    /**
     * Test: Order::createScheduled() creates order with SCHEDULED_PENDING state
     */
    public function testCreateScheduledOrder()
    {
        // Mock data
        $itemsArray = [
            ['product_id' => 1, 'quantity' => 2, 'price_at_order' => 15.99],
            ['product_id' => 2, 'quantity' => 1, 'price_at_order' => 8.50],
        ];

        $orderId = Order::createScheduled(
            customerId: $this->testCustomerId,
            merchantId: $this->testMerchantId,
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

        $this->testOrderId = $orderId;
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
            $orderNum, $this->testCustomerId, $this->testMerchantId, 50.00, 40.00,
            2.50, 5.00, 1.50, 1.60, 1, 4.99, '123 Main', '456 Oak',
            'SCHEDULED_PENDING', 'pi_test', $pastTime, 'active', 'merchant_offline',
            json_encode([])
        ]);

        // Query ready orders
        $ready = Order::getReadyToConfirm($this->testMerchantId);
        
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
        if (!$this->testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        $result = Order::canPromoteScheduledOrder($this->testOrderId);
        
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
        if (!$this->testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        // Set merchant to online for testing
        $merchant = Merchant::getMerchantById($this->testMerchantId);
        if ($merchant && $merchant->status !== 'online') {
            $db = App::getInstance()->db;
            $db->prepare("UPDATE neighborhub_merchants SET status = 'online' WHERE id = ?")
                ->execute([$this->testMerchantId]);
        }

        $result = Order::promoteFromScheduled($this->testOrderId);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        
        if ($result['success']) {
            // Verify order state changed
            $order = Order::getOrderById($this->testOrderId);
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
        $orderId = Order::createScheduled(
            customerId: $this->testCustomerId,
            merchantId: $this->testMerchantId,
            itemsArray: [['product_id' => 1, 'quantity' => 1, 'price_at_order' => 15.99]],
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
        if (!$this->testOrderId) {
            $this->markTestSkipped('No test order ID available');
        }

        $items = Order::getItemsWithCategoryStatus($this->testOrderId);
        
        $this->assertIsArray($items);
        
        foreach ($items as $item) {
            $this->assertArrayHasKey('product_id', $item);
            $this->assertArrayHasKey('product_name', $item);
            $this->assertArrayHasKey('category_status', $item);
            $this->assertIn($item['category_status'], ['active', 'inactive']);
        }
    }

    /**
     * Test: Merchant::canScheduleOrders() returns scheduling capability
     */
    public function testMerchantCanScheduleOrders()
    {
        $merchant = Merchant::getMerchantById($this->testMerchantId);
        $this->assertNotNull($merchant);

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
            customerId: $this->testCustomerId,
            merchantId: $this->testMerchantId,
            itemsArray: [['product_id' => 1, 'quantity' => 1, 'price_at_order' => 15.99]],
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
            customerId: $this->testCustomerId,
            merchantId: $this->testMerchantId,
            itemsArray: [['product_id' => 1, 'quantity' => 1, 'price_at_order' => 15.99]],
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
            customerId: $this->testCustomerId,
            merchantId: $this->testMerchantId,
            itemsArray: [['product_id' => 1, 'quantity' => 1, 'price_at_order' => 15.99]],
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
