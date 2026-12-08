# Notifications - Code Examples & Full Implementation

## 1. Scheduled Order Placed Notification

### Where it's triggered
**File:** `includes/models/order.model.php` (Order::create method)
**Line:** 1045

### The trigger code
```php
// In Order::create() method
if ($isScheduled) {
    // Order is scheduled for later
    NotificationService::notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId);
}
```

### The notification service method
**File:** `includes/classes/NotificationService.php`

```php
public static function notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId)
{
    try {
        // Get order details
        $order = Order::getById($orderId);
        if (!$order) {
            return false;
        }

        // Get customer details
        $customer = Customer::getById($customerId);
        if (!$customer) {
            return false;
        }

        // Get merchant user ID (admin user of the merchant)
        $merchantUser = Merchant::getPrimaryUser($merchantId);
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
            $merchantUser['user_id'],
            'merchant',
            'scheduled_order_placed',
            $title,
            $message,
            $orderId,
            "/?app=neighborhub&p=merchant-dashboard&section=scheduled-orders",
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
```

### Example notification in database
```
id:                 1
uuid:              "12345678-1234-5678-1234-567812345678"
recipient_id:      4 (merchant's user_id)
recipient_type:    "merchant"
notification_type: "scheduled_order_placed"
order_id:          456
title:             "New Scheduled Order from Alice Johnson"
message:           "Order #ORD202612070001 is waiting for your acceptance. Scheduled for: Dec 7, 2026 @ 6:00 PM"
action_url:        "/?app=neighborhub&p=merchant-dashboard&section=scheduled-orders"
icon:              "schedule"
priority:          "high"
metadata:          {
                     "order_number": "ORD202612070001",
                     "customer_name": "Alice Johnson",
                     "customer_id": 5,
                     "scheduled_for": "2026-12-07 18:00:00",
                     "total_amount": "45.99"
                   }
status:            "unread"
created_at:        "2026-12-07 23:14:11"
read_at:           null
dismissed_at:      null
expires_at:        null
```

---

## 2. Scheduled Order Accepted Notification

### Where it's triggered
**File:** `includes/models/order.model.php` (Order::updateScheduledStatus method)
**Line:** 1235

### The trigger code
```php
// In Order::updateScheduledStatus() method when status changes to 'confirmed'
if ($newStatus === 'confirmed') {
    // Merchant accepted the scheduled order
    NotificationService::notifyCustomerScheduledOrderAccepted($orderId, $order['customer_id']);
}
```

### The notification service method
**File:** `includes/classes/NotificationService.php`

```php
public static function notifyCustomerScheduledOrderAccepted($orderId, $customerId)
{
    try {
        // Get order details
        $order = Order::getById($orderId);
        if (!$order) {
            return false;
        }

        // Get customer user ID
        $customer = Customer::getById($customerId);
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
            "/?app=neighborhub&p=order-tracking&order_id={$orderId}",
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
```

### Example notification in database
```
id:                 2
recipient_id:      5 (customer's user_id)
recipient_type:    "customer"
notification_type: "scheduled_order_accepted"
order_id:          456
title:             "Order Accepted!"
message:           "Your order #ORD202612070001 has been accepted and will be ready on 2026-12-07 18:00:00"
action_url:        "/?app=neighborhub&p=order-tracking&order_id=456"
icon:              "check-circle"
priority:          "normal"
metadata:          {
                     "order_number": "ORD202612070001",
                     "scheduled_for": "2026-12-07 18:00:00",
                     "total_amount": "45.99"
                   }
status:            "unread"
created_at:        "2026-12-07 23:20:00"
```

---

## 3. Scheduled Order Rejected Notification

### Where it's triggered
**File:** `includes/models/order.model.php` (Order::updateScheduledStatus method)
**Line:** 1328

### The trigger code
```php
// In Order::updateScheduledStatus() method when status changes to 'cancelled'
if ($newStatus === 'cancelled') {
    // Merchant rejected the scheduled order
    NotificationService::notifyCustomerScheduledOrderRejected(
        $orderId, 
        $order['customer_id'], 
        'Merchant was unable to fulfill this order'
    );
    
    // Also refund the payment
    if ($order['stripe_payment_intent_id']) {
        // Handle Stripe refund...
    }
}
```

### The notification service method
**File:** `includes/classes/NotificationService.php`

```php
public static function notifyCustomerScheduledOrderRejected($orderId, $customerId, $reason = '')
{
    try {
        // Get order details
        $order = Order::getById($orderId);
        if (!$order) {
            return false;
        }

        // Get customer user ID
        $customer = Customer::getById($customerId);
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
            "/?app=neighborhub&p=order-history",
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
```

### Example notification in database
```
id:                 3
recipient_id:      5 (customer's user_id)
recipient_type:    "customer"
notification_type: "scheduled_order_rejected"
order_id:          456
title:             "Order Rejected"
message:           "Your order #ORD202612070001 was rejected by the merchant. Payment has been refunded. Reason: Merchant was unable to fulfill this order"
action_url:        "/?app=neighborhub&p=order-history"
icon:              "x-circle"
priority:          "high"
metadata:          {
                     "order_number": "ORD202612070001",
                     "reason": "Merchant was unable to fulfill this order",
                     "total_amount": "45.99"
                   }
status:            "unread"
created_at:        "2026-12-07 23:30:00"
```

---

## 4. Order Ready Notification (Not Yet Implemented)

### Where it SHOULD be triggered
**File:** `includes/models/order.model.php` (Order state transition method)

**When:**
- Merchant marks order as `'READY_FOR_PICKUP'`
- Delivery is requested (order.delivery_requested = 1)

### The notification service method
**File:** `includes/classes/NotificationService.php`

```php
public static function notifyCustomerOrderReady($orderId, $customerId)
{
    try {
        // Get order details
        $order = Order::getById($orderId);
        if (!$order) {
            return false;
        }

        // Get customer user ID
        $customer = Customer::getById($customerId);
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
            "/?app=neighborhub&p=order-tracking&order_id={$orderId}",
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
```

### To implement, add to Order model:
```php
// In Order::updateState() or similar method
// When transitioning to READY_FOR_PICKUP
if ($newState === 'READY_FOR_PICKUP') {
    NotificationService::notifyCustomerOrderReady($this->id, $this->customer_id);
}
```

---

## Notification Retrieval & Usage

### How the browser polls for new notifications

**File:** `js/notification-poller.js`

```javascript
// Initialize polling
NotificationPoller.connect();

// Listen for notifications
NotificationPoller.on('notification', function(data) {
    console.log('Received notification:', data.data);
    
    // data.data contains:
    // {
    //   id: 1,
    //   notification_type: "scheduled_order_placed",
    //   title: "New Scheduled Order from Alice",
    //   message: "Order #ORD... is waiting...",
    //   action_url: "/?app=neighborhub&p=merchant-dashboard&section=scheduled-orders",
    //   priority: "high",
    //   metadata: {...}
    // }
});
```

### How the UI displays notifications

**Component:** `views/components/header/notification_badge.php`

```javascript
// When notification is received
handleNewNotification: function(data) {
    // Update unread count
    this.updateNotificationCount();
    
    // Add to dropdown list
    this.loadNotifications();
    
    // Show toast (optional)
    if (data.data.priority === 'high') {
        M.toast({
            html: data.data.title,
            displayLength: 5000
        });
    }
}
```

---

## Testing a New Notification Type

### Step-by-step test:

1. **Create the NotificationService method:**
   ```php
   public static function notifyYourType($recipientId, $orderId) {
       // ... your implementation
   }
   ```

2. **Call it at the right trigger point:**
   ```php
   NotificationService::notifyYourType($customerId, $orderId);
   ```

3. **Verify in database:**
   ```sql
   SELECT * FROM neighborhub_notifications 
   WHERE notification_type = 'your_notification_type' 
   ORDER BY created_at DESC LIMIT 1;
   ```

4. **Check in browser:**
   - Reload page
   - Should see notification in dropdown within 3 seconds
   - Notification badge should update with unread count

5. **Test action URL:**
   - Click notification
   - Should navigate to action_url
   - Should mark notification as read

6. **Verify persistence:**
   - Reload page
   - Notification should still appear
   - Unless marked as read/dismissed

---

## Important Notes

### Recipients
- **Merchant notifications:** Use `Merchant::getPrimaryUser($merchantId)` to get the merchant's admin user
- **Customer notifications:** Use `Customer::getById($customerId)['user_id']` to get customer's user_id

### Metadata
- Always include order_number and customer/merchant name for context
- Include monetary amounts if relevant
- Include scheduled_for or other important dates
- Use consistent key names across notification types

### Priority Levels
- **low** - Non-urgent info (default)
- **normal** - Standard notifications
- **high** - Important action needed (new orders, rejections, problems)
- **urgent** - Critical issues

### Icons
- Use Material Design icons or emojis
- 'schedule' - for scheduled orders
- 'check-circle' - for confirmations
- 'x-circle' - for rejections
- 'package' - for ready/delivery
- 'alert' - for problems

### Error Handling
- Always wrap in try/catch
- Log errors with descriptive message
- Return false on failure (don't throw)
- Never let notification creation break the main flow

---

## Database Queries for Testing

### Get all notifications for a customer
```sql
SELECT * FROM neighborhub_notifications 
WHERE recipient_id = 5 AND recipient_type = 'customer'
ORDER BY created_at DESC;
```

### Get unread count
```sql
SELECT COUNT(*) FROM neighborhub_notifications 
WHERE recipient_id = 5 AND status = 'unread';
```

### Get specific notification type
```sql
SELECT * FROM neighborhub_notifications 
WHERE notification_type = 'scheduled_order_placed'
ORDER BY created_at DESC LIMIT 10;
```

### Mark all as read
```sql
UPDATE neighborhub_notifications 
SET status = 'read', read_at = NOW()
WHERE recipient_id = 5 AND status = 'unread';
```

### Delete old notifications
```sql
DELETE FROM neighborhub_notifications 
WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```
