# System Notifications - Trigger Points Guide

## Overview
This document maps out exactly where and how system notifications are created throughout the CloudEats application.

## Architecture

### 1. **Notification Model** (Database Layer)
**File:** `html/apps/neighborhub/includes/models/notification.model.php`

**Key Method:** `Notification::create()`
```php
public static function create(
    $recipientId,           // User ID receiving notification
    $recipientType,         // 'merchant' or 'customer'
    $notificationType,      // Type (e.g., 'scheduled_order_placed')
    $title,                 // Display title
    $message,               // Display message
    $orderId = null,        // Related order ID
    $actionUrl = null,      // Click action URL
    $icon = null,           // Icon/emoji
    $priority,              // 'low', 'normal', 'high', 'urgent'
    $metadata = [],         // Extra context (JSON)
    $expiresAt = null       // Auto-remove date
)
```

**Database Table:** `neighborhub_notifications`
- `id` - Primary key
- `uuid` - Unique identifier
- `recipient_id` - User receiving the notification
- `recipient_type` - 'merchant' or 'customer'
- `notification_type` - Type of notification (see below)
- `order_id` - Related order (nullable)
- `title` - Display title
- `message` - Display message
- `action_url` - URL to open when clicked
- `icon` - Icon class or emoji
- `priority` - low/normal/high/urgent
- `metadata` - Additional context (JSON)
- `status` - unread/read/dismissed (default: unread)
- `created_at` - When notification was created
- `read_at` - When user marked as read
- `dismissed_at` - When user dismissed it
- `expires_at` - Auto-removal date

---

## Notification Types & Triggers

### Type 1: **Scheduled Order Placed** 
**Trigger Type:** When customer places an order while merchant is offline

**Method:** `NotificationService::notifyMerchantScheduledOrderPlaced()`
```php
public static function notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId)
```

**Called From:** 
- `Order::create()` in [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php):1045

**When This Triggers:**
1. Customer places a new order
2. Merchant status is **offline** or no active menus
3. Order is created with `scheduled_status = 'active'`
4. Order scheduled_for timestamp is set

**Notification Details:**
- **Recipient:** Merchant (primary user)
- **Type:** `'scheduled_order_placed'`
- **Priority:** `'high'`
- **Title:** `"New Scheduled Order from {customer_name}"`
- **Message:** `"Order #{order_number} is waiting for your acceptance. Scheduled for: {date}"`
- **Action URL:** `/?app=neighborhub&p=merchant-dashboard&section=scheduled-orders`
- **Icon:** `'schedule'`
- **Metadata Includes:**
  - `order_number`
  - `customer_name`
  - `customer_id`
  - `scheduled_for`
  - `total_amount`

**Code Location:** [order.model.php:1045](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php:1045)

---

### Type 2: **Scheduled Order Accepted**
**Trigger Type:** When merchant accepts a scheduled order

**Method:** `NotificationService::notifyCustomerScheduledOrderAccepted()`
```php
public static function notifyCustomerScheduledOrderAccepted($orderId, $customerId)
```

**Called From:**
- `Order::updateScheduledStatus()` in [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php):1235

**When This Triggers:**
1. Merchant accepts a scheduled order
2. Order state transitions to `'CONFIRMED'`
3. `scheduled_status` changes to `'confirmed'`

**Notification Details:**
- **Recipient:** Customer
- **Type:** `'scheduled_order_accepted'`
- **Priority:** `'normal'`
- **Title:** `"Order Accepted!"`
- **Message:** `"Your order #{order_number} has been accepted and will be ready on {scheduled_for}"`
- **Action URL:** `/?app=neighborhub&p=order-tracking&order_id={orderId}`
- **Icon:** `'check-circle'`
- **Metadata Includes:**
  - `order_number`
  - `scheduled_for`
  - `total_amount`

**Code Location:** [order.model.php:1235](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php:1235)

---

### Type 3: **Scheduled Order Rejected**
**Trigger Type:** When merchant rejects/cancels a scheduled order

**Method:** `NotificationService::notifyCustomerScheduledOrderRejected()`
```php
public static function notifyCustomerScheduledOrderRejected($orderId, $customerId, $reason = '')
```

**Called From:**
- `Order::updateScheduledStatus()` in [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php):1328

**When This Triggers:**
1. Merchant rejects/cancels a scheduled order
2. Order state transitions to `'CANCELLED'`
3. `scheduled_status` changes to `'cancelled'`
4. Payment is refunded (Stripe)

**Notification Details:**
- **Recipient:** Customer
- **Type:** `'scheduled_order_rejected'`
- **Priority:** `'high'`
- **Title:** `"Order Rejected"`
- **Message:** `"Your order #{order_number} was rejected by the merchant. Payment has been refunded. Reason: {reason}"`
- **Action URL:** `/?app=neighborhub&p=order-history`
- **Icon:** `'x-circle'`
- **Metadata Includes:**
  - `order_number`
  - `reason`
  - `total_amount`

**Code Location:** [order.model.php:1328](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php:1328)

---

### Type 4: **Order Ready** (Not Yet Triggered)
**Trigger Type:** When order is ready for pickup/delivery

**Method:** `NotificationService::notifyCustomerOrderReady()`
```php
public static function notifyCustomerOrderReady($orderId, $customerId)
```

**Status:** ⚠️ **Method Exists But Not Called Anywhere Yet**

**Expected to Trigger When:**
1. Merchant marks order as `'READY_FOR_PICKUP'`
2. Order is prepared and ready for customer

**Notification Details:**
- **Recipient:** Customer
- **Type:** `'order_ready'`
- **Priority:** `'high'`
- **Title:** `"Order Ready!"`
- **Message:** `"Your order #{order_number} is ready for {delivery_type}!"`
- **Action URL:** `/?app=neighborhub&p=order-tracking&order_id={orderId}`
- **Icon:** `'package'`
- **Metadata Includes:**
  - `order_number`
  - `delivery_requested` (bool)

**Code Location:** [NotificationService.php:280-320](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\classes\NotificationService.php:280)

---

## How to Find & Add New Notifications

### Step 1: Identify the Event
Determine when you want a notification sent:
- Order state change?
- Merchant status change?
- Delivery update?

### Step 2: Create a NotificationService Method
Add a new static method to [NotificationService.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\classes\NotificationService.php):

```php
public static function notifyYourEvent($recipientId, $orderId)
{
    try {
        // Fetch necessary data
        $order = Order::getById($orderId);
        $user = User::getById($recipientId);
        
        // Prepare metadata
        $metadata = [
            'order_number' => $order['order_number'],
            // ... other context
        ];
        
        // Create notification
        return Notification::create(
            $recipientId,
            'customer',  // or 'merchant'
            'your_notification_type',
            'Display Title',
            'Display message text',
            $orderId,
            '/?app=neighborhub&p=action-page',
            'icon-class',
            'high',  // priority
            $metadata,
            null  // expires_at
        );
    } catch (Exception $e) {
        error_log("NotificationService::notifyYourEvent() error: " . $e->getMessage());
        return false;
    }
}
```

### Step 3: Call the Method at the Right Place
Find where the event happens and call your notification:

For **order state changes**, edit [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php) in the appropriate update method:

```php
// After order status is updated...
NotificationService::notifyYourEvent($order['customer_id'], $orderId);
```

### Step 4: Test
1. Trigger the event
2. Check `neighborhub_notifications` table for new record
3. Verify notification appears in customer/merchant UI
4. Click notification and verify action URL works

---

## Notification Retrieval & Display

### API Endpoint
**Endpoint:** `GET /?api=neighborhub&action=get_notifications`

**Parameters:**
```
user_id: (int) - User ID [from session]
user_type: (string) - 'customer' or 'merchant'
status: (string) - 'unread', 'read', 'dismissed', 'all' (default: 'unread')
limit: (int) - Results per page (default: 50)
offset: (int) - Pagination offset (default: 0)
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 123,
      "uuid": "uuid-string",
      "recipient_id": 5,
      "notification_type": "scheduled_order_placed",
      "order_id": 456,
      "title": "New Scheduled Order from Alice",
      "message": "Order #ORD123 is waiting...",
      "action_url": "/?app=neighborhub&p=merchant-dashboard",
      "icon": "schedule",
      "priority": "high",
      "metadata": "{...}",
      "status": "unread",
      "created_at": "2026-12-07 23:14:11"
    }
  ],
  "count": 1
}
```

### UI Components That Display Notifications
1. **Notification Badge** - [notification_badge.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\views\components\header\notification_badge.php)
   - Shows unread count
   - Displays notification dropdown

2. **Header Right Component** - [header_right.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\views\components\header\header_right.php)
   - Notification badge in top nav
   - Quick access to notifications

3. **Notifications Center** - [notifications_center.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\views\pages\notifications_center.php)
   - Full notification history
   - Mark as read/dismiss options
   - Filter by type

---

## Polling System

### Notification Polling
**File:** `html/apps/neighborhub/js/notification-poller.js`

- **Interval:** 3 seconds
- **Endpoint:** `GET /?api=neighborhub&action=get_notifications`
- **Updates:** Notification badge, dropdown, notifications center

### How Polling Works
1. Browser polls every 3 seconds
2. Fetches unread notifications for current user
3. Compares with last known ID to detect new ones
4. Triggers `'notification'` event in UI
5. UI components update in real-time

---

## Table Reference

### neighborhub_notifications
```sql
CREATE TABLE neighborhub_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) UNIQUE NOT NULL,
    recipient_id INT NOT NULL,
    recipient_type VARCHAR(20) NOT NULL,
    notification_type VARCHAR(100) NOT NULL,
    order_id INT,
    title VARCHAR(255) NOT NULL,
    message TEXT,
    action_url VARCHAR(500),
    icon VARCHAR(100),
    priority VARCHAR(20) DEFAULT 'normal',
    metadata JSON,
    status VARCHAR(20) DEFAULT 'unread',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME,
    dismissed_at DATETIME,
    expires_at DATETIME,
    FOREIGN KEY (recipient_id) REFERENCES users(id),
    INDEX idx_recipient (recipient_id, status),
    INDEX idx_created (created_at)
);
```

---

## Quick Reference: Where to Find Things

| What | File | Line |
|------|------|------|
| Notification creation | [notification.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\notification.model.php) | - |
| Notification service | [NotificationService.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\classes\NotificationService.php) | - |
| Trigger: Order create | [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php) | 1045 |
| Trigger: Order accept | [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php) | 1235 |
| Trigger: Order reject | [order.model.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\includes\models\order.model.php) | 1328 |
| API endpoint | [neighborhub.api.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\neighborhub.api.php) | 1932 |
| Polling engine | [notification-poller.js](C:\docker-dev\cloudeats.app\html\apps\neighborhub\js\notification-poller.js) | - |
| Notification badge UI | [notification_badge.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\views\components\header\notification_badge.php) | - |
| Notifications center UI | [notifications_center.php](C:\docker-dev\cloudeats.app\html\apps\neighborhub\views\pages\notifications_center.php) | - |
