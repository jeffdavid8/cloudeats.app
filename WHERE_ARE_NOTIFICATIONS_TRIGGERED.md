# Where to Find System Notifications - Complete Navigation

## 🎯 Answer: How to Find Where Notifications Are Triggered

Notifications are triggered in **three main locations**:

### Location 1: **Order Model** (The Trigger Points)
📁 **File:** `html/apps/neighborhub/includes/models/order.model.php`

**What happens here:** When order states change, notifications are sent

| Event | Line | Method | Calls |
|-------|------|--------|-------|
| Customer places scheduled order | 1045 | `Order::create()` | `NotificationService::notifyMerchantScheduledOrderPlaced()` |
| Merchant accepts scheduled order | 1235 | `Order::updateScheduledStatus()` | `NotificationService::notifyCustomerScheduledOrderAccepted()` |
| Merchant rejects scheduled order | 1328 | `Order::updateScheduledStatus()` | `NotificationService::notifyCustomerScheduledOrderRejected()` |

**Example:**
```php
// Line 1045 in order.model.php
if ($isScheduled) {
    NotificationService::notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId);
}
```

---

### Location 2: **Notification Service** (The Creation Logic)
📁 **File:** `html/apps/neighborhub/includes/classes/NotificationService.php`

**What happens here:** Notifications are assembled and created

**Available Methods:**
- `notifyMerchantScheduledOrderPlaced()` - Notify merchant of new scheduled order
- `notifyCustomerScheduledOrderAccepted()` - Notify customer their order was accepted
- `notifyCustomerScheduledOrderRejected()` - Notify customer their order was rejected
- `notifyCustomerOrderReady()` - Notify customer order is ready (ready to implement)

**Example Structure:**
```php
public static function notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId)
{
    // 1. Get data
    $order = Order::getById($orderId);
    
    // 2. Create notification
    return Notification::create(
        $merchantUser['user_id'],      // recipient
        'merchant',                     // recipient type
        'scheduled_order_placed',       // notification type
        $title,                         // display title
        $message,                       // display message
        $orderId,                       // related order
        $actionUrl,                     // what happens when clicked
        $icon,                          // display icon
        $priority,                      // importance level
        $metadata                       // extra context
    );
}
```

---

### Location 3: **Notification Model** (Database Storage)
📁 **File:** `html/apps/neighborhub/includes/models/notification.model.php`

**What happens here:** Notifications are stored in the database

**Database Table:** `neighborhub_notifications`

**Main Method:** `Notification::create()`
```php
public static function create(
    $recipientId,           // Who gets this
    $recipientType,         // 'merchant' or 'customer'
    $notificationType,      // Type (scheduled_order_placed, etc)
    $title,                 // Display title
    $message,               // Display message
    $orderId = null,        // Related order
    $actionUrl = null,      // Click action URL
    $icon = null,           // Icon to display
    $priority,              // Priority level
    $metadata = [],         // Extra context (JSON)
    $expiresAt = null       // Auto-remove date
)
```

**Other Useful Methods:**
- `Notification::getForUser()` - Fetch notifications for a user
- `Notification::getUnreadCount()` - Count unread notifications
- `Notification::markAsRead()` - Mark notification as read
- `Notification::dismiss()` - Dismiss a notification
- `Notification::delete()` - Delete a notification

---

## 🔄 Complete Flow Map

```
┌─────────────────────────────────────────────────────────┐
│ 1. TRIGGER POINT - order.model.php                      │
│    └─ Order state changes (create, accept, reject)      │
└──────────────────┬──────────────────────────────────────┘
                   │ calls
                   ▼
┌─────────────────────────────────────────────────────────┐
│ 2. SERVICE - NotificationService.php                    │
│    └─ Assembles notification data                       │
│    └─ Builds title, message, metadata                   │
│    └─ Determines recipient and priority                 │
└──────────────────┬──────────────────────────────────────┘
                   │ calls
                   ▼
┌─────────────────────────────────────────────────────────┐
│ 3. MODEL - notification.model.php                       │
│    └─ Notification::create()                            │
│    └─ Inserts into database                             │
│    └─ Stores in neighborhub_notifications table         │
└──────────────────┬──────────────────────────────────────┘
                   │ stored
                   ▼
┌─────────────────────────────────────────────────────────┐
│ 4. DATABASE                                             │
│    └─ neighborhub_notifications table                   │
│    └─ Status: unread (default)                          │
│    └─ Ready for retrieval                               │
└──────────────────┬──────────────────────────────────────┘
                   │ polls every 3 seconds
                   ▼
┌─────────────────────────────────────────────────────────┐
│ 5. BROWSER - notification-poller.js                     │
│    └─ Calls API: get_notifications                      │
│    └─ Detects new notifications                         │
│    └─ Emits events to UI                                │
└──────────────────┬──────────────────────────────────────┘
                   │ updates
                   ▼
┌─────────────────────────────────────────────────────────┐
│ 6. USER INTERFACE                                       │
│    ├─ notification_badge.php (badge + dropdown)         │
│    ├─ header_right.php (header area)                    │
│    └─ notifications_center.php (full page)              │
└─────────────────────────────────────────────────────────┘
```

---

## 🔎 Quick Search Guide

### "I want to find WHERE a notification is triggered"
👉 Go to `order.model.php` and search for `NotificationService::`
- Lines 1045, 1235, 1328

### "I want to find HOW a notification is created"
👉 Go to `NotificationService.php` and look at methods like:
- `notifyMerchantScheduledOrderPlaced()`
- `notifyCustomerScheduledOrderAccepted()`

### "I want to find WHAT happens with the notification"
👉 Go to `notification.model.php` and see `Notification::create()`
- Inserts into `neighborhub_notifications` table

### "I want to find HOW the UI displays notifications"
👉 Check these files:
1. `views/components/header/notification_badge.php` - Badge & dropdown
2. `views/pages/notifications_center.php` - Full history
3. `js/notification-poller.js` - Polling engine

### "I want to find the API that fetches notifications"
👉 Go to `neighborhub.api.php`, line 1932
- Action: `get_notifications`
- Endpoint: `GET /?api=neighborhub&action=get_notifications`

---

## 📋 All Notification Types

| Type | Recipient | File | Line | Method |
|------|-----------|------|------|--------|
| `scheduled_order_placed` | Merchant | order.model.php | 1045 | `notifyMerchantScheduledOrderPlaced()` |
| `scheduled_order_accepted` | Customer | order.model.php | 1235 | `notifyCustomerScheduledOrderAccepted()` |
| `scheduled_order_rejected` | Customer | order.model.php | 1328 | `notifyCustomerScheduledOrderRejected()` |
| `order_ready` | Customer | (not triggered) | - | `notifyCustomerOrderReady()` |

---

## 🗂️ File Organization

```
html/apps/neighborhub/
│
├── includes/
│   ├── classes/
│   │   └── NotificationService.php ◄── CREATE notification logic
│   │       ├── notifyMerchantScheduledOrderPlaced()
│   │       ├── notifyCustomerScheduledOrderAccepted()
│   │       ├── notifyCustomerScheduledOrderRejected()
│   │       ├── notifyCustomerOrderReady()
│   │       └── broadcastViaWebSocket() (optional broadcast)
│   │
│   └── models/
│       ├── notification.model.php ◄── DATABASE operations
│       │   ├── Notification::create()
│       │   ├── Notification::getForUser()
│       │   ├── Notification::getUnreadCount()
│       │   ├── Notification::markAsRead()
│       │   ├── Notification::dismiss()
│       │   └── Notification::delete()
│       │
│       └── order.model.php ◄── TRIGGER POINTS
│           ├── Line 1045: Order::create()
│           ├── Line 1235: Order::updateScheduledStatus()
│           └── Line 1328: Order::updateScheduledStatus()
│
├── js/
│   └── notification-poller.js ◄── BROWSER POLLING
│       ├── NotificationPoller.connect()
│       ├── NotificationPoller.poll()
│       ├── NotificationPoller.on()
│       ├── NotificationPoller.emit()
│       └── NotificationPoller.disconnect()
│
├── views/
│   ├── components/
│   │   └── header/
│   │       ├── notification_badge.php ◄── UI: Badge + dropdown
│   │       └── header_right.php ◄── UI: Header notifications
│   │
│   └── pages/
│       └── notifications_center.php ◄── UI: Full notifications page
│
├── neighborhub.api.php ◄── API endpoint
│   ├── Line 1932: case 'get_notifications'
│   ├── Line 1957: case 'get_unread_notification_count'
│   ├── Line 1981: case 'mark_notification_read'
│   ├── Line 2004: case 'mark_all_notifications_read'
│   ├── Line 2025: case 'dismiss_notification'
│   ├── Line 2048: case 'delete_notification'
│   └── Line 2071: case 'delete_all_dismissed_notifications'
│
└── neighborhub.app.php ◄── App configuration
    └── Loads notification-poller.js

sql/
└── schema.sql
    └── neighborhub_notifications table definition
```

---

## 🎓 Documentation Map

**You Are Here:** Finding WHERE notifications are triggered

**Next Steps:**

| Goal | Document |
|------|----------|
| I want a **complete overview** | [NOTIFICATIONS_SUMMARY.md](NOTIFICATIONS_SUMMARY.md) |
| I want **detailed architecture** | [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) |
| I want to **add a notification** | [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) |
| I want **quick reference** | [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) |
| I want to know **why we use polling** | [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md) |

---

## 🚀 To Add a New Notification

### 1️⃣ Add method to NotificationService
```php
// File: NotificationService.php
public static function notifyYourEvent($recipientId, $orderId) {
    // Implementation here
}
```

### 2️⃣ Call it at trigger point
```php
// File: order.model.php (or relevant model)
NotificationService::notifyYourEvent($customerId, $orderId);
```

### 3️⃣ Test
- Trigger the event
- Check database
- Verify UI updates within 3 seconds
- Click and verify action URL works

**See [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) for step-by-step guide with actual code**

---

## ✅ Verification Checklist

You now know:
- [ ] Where notifications are **triggered** (order.model.php lines 1045, 1235, 1328)
- [ ] Where notifications are **created** (NotificationService.php)
- [ ] Where notifications are **stored** (notification.model.php → database)
- [ ] Where notifications are **retrieved** (API endpoint, polling)
- [ ] Where notifications are **displayed** (UI components)
- [ ] How to **add a new notification** (create method → call at trigger)

---

**Last Updated:** 2026-12-07  
**WebSocket Status:** Migrated to AJAX polling (no errors!)  
**Polling Interval:** 3 seconds  
**Notification Types:** 3 active + 1 ready to implement
