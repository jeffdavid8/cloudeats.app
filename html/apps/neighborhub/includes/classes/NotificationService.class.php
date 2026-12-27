<?php
if (!defined('MB_RUNNING')) exit;

/**
 * NotificationService
 * 
 * Handles the business logic for creating notifications in various scenarios
 * (scheduled orders, status changes, etc.)
 */
class NotificationService
{
    /**
     * Notify merchant when a scheduled order is placed while they're offline
     *
     * @param int $merchantId - Merchant ID
     * @param int $orderId - Order ID
     * @param int $customerId - Customer ID (for context)
     * @return int|false Notification ID on success
     */
    public static function notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId)
    {
        try {
            $merchant = Merchant::getMerchantById($merchantId);

            // Get order details
            $order = Order::getOrderById($orderId);
            if (!$order) {
                return false;
            }

            // Get customer details
            $customer = Customer::getCustomerById($customerId, 'array');
            if (!$customer) {
                return false;
            }

            // Get merchant user ID (admin user of the merchant)
            $merchantUser = User::getById($merchant->user_id);
            if (!$merchantUser) {
                return false;
            }

            $title = "New Scheduled Order from {$customer['name']}";
            $message = "Order #{$order['order_number']} is waiting for your acceptance. Scheduled for: " . self::formatDateTime($order['scheduled_for']);
            
            $metadata = [
                'order_number' => $order['order_number'],
                'customer_name' => $customer['name'],
                'customer_id' => $customerId,
                'scheduled_for' => $order['scheduled_for'],
                'total_amount' => $order['total_amount']
            ];

            return Notification::create(
                $merchant->id,
                'merchant',
                'scheduled_order_placed',
                $title,
                $message,
                $orderId,
                "/?app=neighborhub&view=merchant&merchant_id={$merchant->id}&p=dashboard&scheduled-order={$orderId}",
                'schedule',
                'high',
                $metadata,
                null // No expiration - merchant must see this
            );
        } catch (Exception $e) {
            error_log("NotificationService::notifyMerchantScheduledOrderPlaced() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Notify customer when their scheduled order is accepted by merchant
     *
     * @param int $orderId - Order ID
     * @param int $customerId - Customer ID
     * @return int|false Notification ID on success
     */
    public static function notifyCustomerScheduledOrderAccepted($orderId, $customerId)
    {
        try {
            // Get order details
            $order = Order::getOrderById($orderId);
            if (!$order) {
                return false;
            }

            // Get customer user ID
            $customer = Customer::getCustomerById($customerId);
            if (!$customer) {
                return false;
            }

            $title = "Order Accepted!";
            $message = "Your order #{$order['order_number']} has been accepted and will be ready on {$order['scheduled_for']}";
            
            $metadata = [
                'order_number' => $order['order_number'],
                'scheduled_for' => $order['scheduled_for'],
                'total_amount' => $order['total_amount']
            ];

            return Notification::create(
                $customer['user_id'],
                'customer',
                'scheduled_order_accepted',
                $title,
                $message,
                $orderId,
                "/?app=neighborhub&view=customer&p=dashboard&order_tracking={$orderId}",
                'check-circle',
                'normal',
                $metadata,
                null
            );
        } catch (Exception $e) {
            error_log("NotificationService::notifyCustomerScheduledOrderAccepted() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Notify customer when their scheduled order is rejected by merchant
     *
     * @param int $orderId - Order ID
     * @param int $customerId - Customer ID
     * @param string $reason - Reason for rejection
     * @return int|false Notification ID on success
     */
    public static function notifyCustomerScheduledOrderRejected($orderId, $customerId, $reason = '')
    {
        try {
            // Get order details
            $order = Order::getOrderById($orderId);
            if (!$order) {
                return false;
            }

            // Get customer user ID
            $customer = Customer::getCustomerById($customerId, 'array');
            if (!$customer) {
                return false;
            }

            $title = "Order Rejected";
            $message = "Your order #{$order['order_number']} was rejected by the merchant. Payment has been refunded.";
            if ($reason) {
                $message .= " Reason: {$reason}";
            }
            
            $metadata = [
                'order_number' => $order['order_number'],
                'reason' => $reason,
                'total_amount' => $order['total_amount']
            ];

            return Notification::create(
                $customer['user_id'],
                'customer',
                'scheduled_order_rejected',
                $title,
                $message,
                $orderId,
                "/?app=neighborhub&view=customer&p=dashboard&order_denied={$orderId}",
                'x-circle',
                'high',
                $metadata,
                null
            );
        } catch (Exception $e) {
            error_log("NotificationService::notifyCustomerScheduledOrderRejected() error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Notify customer when their order is ready for pickup/delivery
     *
     * @param int $orderId - Order ID
     * @param int $customerId - Customer ID
     * @return int|false Notification ID on success
     */
    public static function notifyCustomerOrderReady($orderId, $customerId)
    {
        try {
            // Get order details
            $order = Order::getOrderById($orderId);
            if (!$order) {
                return false;
            }

            // Get customer user ID
            $customer = Customer::getCustomerById($customerId);
            if (!$customer) {
                return false;
            }

            $title = "Order Ready!";
            $deliveryType = $order['delivery_requested'] ? "pickup/delivery" : "pickup";
            $message = "Your order #{$order['order_number']} is ready for {$deliveryType}!";
            
            $metadata = [
                'order_number' => $order['order_number'],
                'delivery_requested' => $order['delivery_requested']
            ];

            return Notification::create(
                $customer['user_id'],
                'customer',
                'order_ready',
                $title,
                $message,
                $orderId,
                "/?app=neighborhub&view=customer&p=dashboard&order_ready={$orderId}",
                'package',
                'high',
                $metadata,
                null
            );
        } catch (Exception $e) {
            error_log("NotificationService::notifyCustomerOrderReady() error: " . $e->getMessage());
            return false;
        }
    }
    

    /**
     * Format a datetime string for user display
     *
     * @param string $dateTime
     * @return string
     */
    private static function formatDateTime($dateTime)
    {
        try {
            $dt = new DateTime($dateTime);
            return $dt->format('M d, Y @ g:i A');
        } catch (Exception $e) {
            return $dateTime;
        }
    }

    /**
     * Broadcast notification via WebSocket (real-time push)
     * 
     * @param int $notificationId - Notification ID
     * @param int $recipientId - User ID to receive notification
     * @param string $type - Notification type
     * @return bool Success
     */
    public static function broadcastViaWebSocket($notificationId, $recipientId, $type)
    {
        try {
            // Connect to WebSocket server and send broadcast
            $wsHost = 'localhost';
            $wsPort = 8080;
            
            // Check if WebSocket server is running
            if (!@fsockopen($wsHost, $wsPort, $errno, $errstr, 2)) {
                // WebSocket server not running, that's OK - polling will work
                return false;
            }

            // Server is running, send broadcast message
            $message = json_encode([
                'type' => 'broadcast_notification',
                'notification_id' => $notificationId,
                'recipient_id' => $recipientId,
                'notification_type' => $type,
                'timestamp' => date('Y-m-d H:i:s')
            ]);

            // HTTP POST to trigger broadcast endpoint
            $ch = curl_init("http://{$wsHost}:{$wsPort}/broadcast");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $message);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_TIMEOUT, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 1);
            
            @curl_exec($ch);
            @curl_close($ch);

            return true;
        } catch (Exception $e) {
            error_log("WebSocket broadcast failed (OK - polling fallback): " . $e->getMessage());
            return false;
        }
    }
}
?>
