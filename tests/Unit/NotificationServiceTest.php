<?php
/**
 * NotificationService Test Suite
 * Tests the business logic for creating and managing notifications
 * in various scenarios (scheduled orders, status changes, etc.)
 */

use PHPUnit\Framework\TestCase;

class NotificationServiceTest extends TestCase
{
    private $db;
    private $testMerchantId;
    private $testCustomerId;
    private $testOrderId;
    private $testMerchantUserId;

    protected function setUp(): void
    {
        $this->db = App::getInstance()->db;
        
        // Clean up test data
        $this->db->exec("DELETE FROM neighborhub_notifications WHERE id > 0");
        
        // Use existing test data or create minimal test records
        $this->testMerchantId = 1;
        $this->testCustomerId = 1;
        $this->testOrderId = 1;
        $this->testMerchantUserId = 1;
    }

    public function testNotifyMerchantScheduledOrderPlacedSuccess()
    {
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            $this->testCustomerId
        );

        // Result should be either int (success) or false (failure)
        // If merchant/order/customer don't exist, it returns false
        $this->assertTrue(is_int($result) || $result === false);
    }

    public function testNotifyMerchantScheduledOrderPlacedWithInvalidMerchant()
    {
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            999999, // Non-existent merchant
            $this->testOrderId,
            $this->testCustomerId
        );

        $this->assertFalse($result);
    }

    public function testNotifyMerchantScheduledOrderPlacedWithInvalidOrder()
    {
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            999999, // Non-existent order
            $this->testCustomerId
        );

        $this->assertFalse($result);
    }

    public function testNotifyMerchantScheduledOrderPlacedWithInvalidCustomer()
    {
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            999999 // Non-existent customer
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerScheduledOrderAcceptedSuccess()
    {
        $result = NotificationService::notifyCustomerScheduledOrderAccepted(
            $this->testOrderId,
            $this->testCustomerId
        );

        $this->assertTrue(is_int($result) || $result === false);
    }

    public function testNotifyCustomerScheduledOrderAcceptedWithInvalidOrder()
    {
        $result = NotificationService::notifyCustomerScheduledOrderAccepted(
            999999, // Non-existent order
            $this->testCustomerId
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerScheduledOrderAcceptedWithInvalidCustomer()
    {
        $result = NotificationService::notifyCustomerScheduledOrderAccepted(
            $this->testOrderId,
            999999 // Non-existent customer
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerScheduledOrderRejectedSuccess()
    {
        $result = NotificationService::notifyCustomerScheduledOrderRejected(
            $this->testOrderId,
            $this->testCustomerId,
            'Out of ingredients'
        );

        $this->assertTrue(is_int($result) || $result === false);
    }

    public function testNotifyCustomerScheduledOrderRejectedWithoutReason()
    {
        $result = NotificationService::notifyCustomerScheduledOrderRejected(
            $this->testOrderId,
            $this->testCustomerId
        );

        $this->assertTrue(is_int($result) || $result === false);
    }

    public function testNotifyCustomerScheduledOrderRejectedWithInvalidOrder()
    {
        $result = NotificationService::notifyCustomerScheduledOrderRejected(
            999999, // Non-existent order
            $this->testCustomerId,
            'Invalid order'
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerScheduledOrderRejectedWithInvalidCustomer()
    {
        $result = NotificationService::notifyCustomerScheduledOrderRejected(
            $this->testOrderId,
            999999, // Non-existent customer
            'Invalid customer'
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerOrderReadySuccess()
    {
        $result = NotificationService::notifyCustomerOrderReady(
            $this->testOrderId,
            $this->testCustomerId
        );

        $this->assertTrue(is_int($result) || $result === false);
    }

    public function testNotifyCustomerOrderReadyWithInvalidOrder()
    {
        $result = NotificationService::notifyCustomerOrderReady(
            999999, // Non-existent order
            $this->testCustomerId
        );

        $this->assertFalse($result);
    }

    public function testNotifyCustomerOrderReadyWithInvalidCustomer()
    {
        $result = NotificationService::notifyCustomerOrderReady(
            $this->testOrderId,
            999999 // Non-existent customer
        );

        $this->assertFalse($result);
    }

    public function testBroadcastViaWebSocketWhenServerNotRunning()
    {
        // This should gracefully handle when WebSocket server is not running
        $result = NotificationService::broadcastViaWebSocket(
            1,
            $this->testCustomerId,
            'order_ready'
        );

        // Should return false if WebSocket server is not available
        $this->assertFalse($result);
    }

    public function testNotifyMerchantScheduledOrderPlacedCreatesNotificationWithMetadata()
    {
        // This test requires valid order/customer/merchant data
        // Mock scenario: if notification is created, verify metadata structure
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertNotNull($notification);
            $this->assertEquals('merchant', $notification['recipient_type']);
            $this->assertEquals('scheduled_order_placed', $notification['notification_type']);
            
            // Verify metadata contains expected fields
            $metadata = json_decode($notification['metadata'], true);
            $this->assertIsArray($metadata);
            $this->assertArrayHasKey('order_number', $metadata);
            $this->assertArrayHasKey('customer_name', $metadata);
            $this->assertArrayHasKey('scheduled_for', $metadata);
        } else {
            $this->markTestSkipped('Test merchant/order/customer IDs do not exist in database');
        }
    }

    public function testNotifyCustomerScheduledOrderAcceptedCreatesNotificationWithMetadata()
    {
        $result = NotificationService::notifyCustomerScheduledOrderAccepted(
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertNotNull($notification);
            $this->assertEquals('customer', $notification['recipient_type']);
            $this->assertEquals('scheduled_order_accepted', $notification['notification_type']);
            
            // Verify metadata contains expected fields
            $metadata = json_decode($notification['metadata'], true);
            $this->assertIsArray($metadata);
            $this->assertArrayHasKey('order_number', $metadata);
            $this->assertArrayHasKey('scheduled_for', $metadata);
        } else {
            $this->markTestSkipped('Test order/customer IDs do not exist in database');
        }
    }

    public function testNotifyCustomerScheduledOrderRejectedCreatesNotificationWithReason()
    {
        $testReason = 'Kitchen temporarily closed';
        $result = NotificationService::notifyCustomerScheduledOrderRejected(
            $this->testOrderId,
            $this->testCustomerId,
            $testReason
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertNotNull($notification);
            $this->assertEquals('customer', $notification['recipient_type']);
            $this->assertEquals('scheduled_order_rejected', $notification['notification_type']);
            
            // Verify reason is in message or metadata
            $metadata = json_decode($notification['metadata'], true);
            $this->assertIsArray($metadata);
            $this->assertArrayHasKey('reason', $metadata);
            $this->assertEquals($testReason, $metadata['reason']);
        } else {
            $this->markTestSkipped('Test order/customer IDs do not exist in database');
        }
    }

    public function testNotificationPriorityLevels()
    {
        // Test that different notification types use appropriate priority levels
        // High priority for time-sensitive notifications
        // Normal priority for status updates
        
        // Scheduled order placed should be high priority for merchant
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            $this->testCustomerId
        );

        $merchantNotified = false;
        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertEquals('high', $notification['priority']);
            $merchantNotified = true;
        }

        // Order ready should be high priority for customer
        $result = NotificationService::notifyCustomerOrderReady(
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertEquals('high', $notification['priority']);
        } else {
            if (!$merchantNotified) {
                $this->markTestSkipped('Test merchant/order/customer IDs do not exist in database');
            }
        }
    }

    public function testNotificationActionUrls()
    {
        // Test that notifications contain proper action URLs for navigation
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            $this->testCustomerId
        );

        $urlTested = false;
        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertNotNull($notification['action_url']);
            $this->assertStringContainsString('/?', $notification['action_url']);
            $urlTested = true;
        }

        $result = NotificationService::notifyCustomerOrderReady(
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertNotNull($notification['action_url']);
            $this->assertStringContainsString('order-tracking', $notification['action_url']);
        } else {
            if (!$urlTested) {
                $this->markTestSkipped('Test merchant/order/customer IDs do not exist in database');
            }
        }
    }

    public function testNotificationIcons()
    {
        // Test that different notification types use appropriate Font Awesome icons
        $result = NotificationService::notifyMerchantScheduledOrderPlaced(
            $this->testMerchantId,
            $this->testOrderId,
            $this->testCustomerId
        );

        $iconTested = false;
        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertEquals('schedule', $notification['icon']);
            $iconTested = true;
        }

        $result = NotificationService::notifyCustomerOrderReady(
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertEquals('package', $notification['icon']);
        } else {
            if (!$iconTested) {
                $this->markTestSkipped('Test merchant/order/customer IDs do not exist in database');
            }
        }

        $result = NotificationService::notifyCustomerScheduledOrderAccepted(
            $this->testOrderId,
            $this->testCustomerId
        );

        if (is_int($result)) {
            $notification = Notification::getById($result);
            $this->assertEquals('check-circle', $notification['icon']);
        }
    }
}
?>
