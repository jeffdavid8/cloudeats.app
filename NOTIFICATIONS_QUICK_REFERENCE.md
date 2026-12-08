# Notifications System - Quick Reference

## Notification Flow Diagram

```
┌─────────────────────────────────────────────────────────────────┐
│                    NOTIFICATION TRIGGER                         │
└─────────────────────────────────────────────────────────────────┘

┌──────────────────────┐
│  Order State Change  │
│  (order.model.php)   │
└──────────┬───────────┘
           │
           ├─ create() ──────► Order created with merchant offline
           │                   ↓
           │            NotificationService::notifyMerchantScheduledOrderPlaced()
           │                   ↓
           │            Notification::create() [recipientType='merchant']
           │
           ├─ accept() ──────► Merchant accepts scheduled order
           │                   ↓
           │            NotificationService::notifyCustomerScheduledOrderAccepted()
           │                   ↓
           │            Notification::create() [recipientType='customer']
           │
           └─ reject() ──────► Merchant rejects scheduled order
                               ↓
                        NotificationService::notifyCustomerScheduledOrderRejected()
                               ↓
                        Notification::create() [recipientType='customer']

┌─────────────────────────────────────────────────────────────────┐
│                   DATABASE STORAGE                              │
│            neighborhub_notifications table                      │
│  (Stored: ID, UUID, RecipientID, Type, Title, Message, etc)   │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                   BROWSER POLLING                               │
│         notification-poller.js (3-second interval)              │
│    GET /?api=neighborhub&action=get_notifications              │
└──────────────────────┬──────────────────────────────────────────┘
                       │
        ┌──────────────┼──────────────┐
        │              │              │
   ┌────▼───────┐  ┌──▼───────┐  ┌──▼──────────┐
   │ Badge      │  │ Dropdown │  │ Noti Center │
   │ Updates    │  │ Updates  │  │ Updates     │
   │ (unread    │  │ (list)   │  │ (full list) │
   │  count)    │  │          │  │             │
   └────────────┘  └──────────┘  └─────────────┘
```

## Notification Types Summary

| Type | Trigger | Recipient | Priority | Action |
|------|---------|-----------|----------|--------|
| **scheduled_order_placed** | Customer places order while merchant offline | Merchant | HIGH | View dashboard |
| **scheduled_order_accepted** | Merchant accepts scheduled order | Customer | NORMAL | Track order |
| **scheduled_order_rejected** | Merchant rejects scheduled order | Customer | HIGH | View history |
| **order_ready** | Order is ready (not yet implemented) | Customer | HIGH | Track order |

## Code Locations Quick Map

```
html/apps/neighborhub/
├── includes/
│   ├── classes/
│   │   └── NotificationService.php ◄── CREATE notification logic
│   │       ├── notifyMerchantScheduledOrderPlaced()
│   │       ├── notifyCustomerScheduledOrderAccepted()
│   │       ├── notifyCustomerScheduledOrderRejected()
│   │       └── notifyCustomerOrderReady()
│   │
│   └── models/
│       ├── notification.model.php ◄── DATABASE operations
│       │   ├── Notification::create()
│       │   ├── Notification::getForUser()
│       │   ├── Notification::getUnreadCount()
│       │   ├── Notification::markAsRead()
│       │   └── Notification::delete()
│       │
│       └── order.model.php ◄── TRIGGER POINTS
│           ├── Order::create() [Line 1045]
│           ├── Order::updateScheduledStatus() [Line 1235, 1328]
│           └── [MORE STATE CHANGES]
│
├── js/
│   └── notification-poller.js ◄── BROWSER POLLING
│       ├── NotificationPoller.connect()
│       ├── NotificationPoller.poll()
│       ├── NotificationPoller.on()
│       └── NotificationPoller.emit()
│
├── views/
│   ├── components/header/
│   │   ├── notification_badge.php ◄── UI: Badge
│   │   └── header_right.php ◄── UI: Header dropdown
│   │
│   └── pages/
│       └── notifications_center.php ◄── UI: Full page
│
├── neighborhub.api.php ◄── API endpoint
│   └── case 'get_notifications': [Line 1932]
│
└── neighborhub.app.php ◄── App config
    └── Loads notification-poller.js
```

## How to Add a New Notification

### 1️⃣ Create the Service Method
**File:** `includes/classes/NotificationService.php`

```php
public static function notifyYourEvent($recipientId, $orderId, $context = [])
{
    try {
        // Get data
        $order = Order::getById($orderId);
        
        // Create notification
        return Notification::create(
            $recipientId,
            'customer',                    // recipient type
            'your_notification_type',      // unique type
            'Title Text',                  // display title
            'Message text here',           // display message
            $orderId,                      // related order
            '/?app=neighborhub&p=action',  // action URL
            'icon-name',                   // icon
            'high',                        // priority
            ['key' => 'value'],            // metadata
            null                           // expires_at
        );
    } catch (Exception $e) {
        error_log("Error: " . $e->getMessage());
        return false;
    }
}
```

### 2️⃣ Call the Method at the Event
**File:** `includes/models/order.model.php` (or relevant model)

```php
// In the method where your event happens...
$orderId = $this->id;
$customerId = $this->customer_id;

// Trigger notification
NotificationService::notifyYourEvent($customerId, $orderId);
```

### 3️⃣ Test It
1. Trigger the event
2. Check database: `SELECT * FROM neighborhub_notifications WHERE notification_type = 'your_type';`
3. Verify UI updates within 3 seconds
4. Click notification and verify action URL works

## Database Schema

```sql
-- Notifications table
CREATE TABLE neighborhub_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) UNIQUE NOT NULL,
    recipient_id INT NOT NULL,                    -- Who receives this
    recipient_type VARCHAR(20) NOT NULL,          -- 'customer' or 'merchant'
    notification_type VARCHAR(100) NOT NULL,      -- Type (see above)
    order_id INT,                                 -- Related order
    title VARCHAR(255) NOT NULL,                  -- Display title
    message TEXT,                                 -- Display message
    action_url VARCHAR(500),                      -- Click action
    icon VARCHAR(100),                            -- Icon/emoji
    priority VARCHAR(20) DEFAULT 'normal',        -- low/normal/high/urgent
    metadata JSON,                                -- Extra context
    status VARCHAR(20) DEFAULT 'unread',          -- unread/read/dismissed
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME,
    dismissed_at DATETIME,
    expires_at DATETIME,
    FOREIGN KEY (recipient_id) REFERENCES users(id),
    INDEX idx_recipient (recipient_id, status),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## API Endpoints

### Get Notifications
```
GET /?api=neighborhub&action=get_notifications
Parameters:
  - user_id: (from session)
  - user_type: 'customer' or 'merchant'
  - status: 'unread' (default), 'read', 'dismissed', 'all'
  - limit: 50 (default)
  - offset: 0 (default)

Response:
{
  "success": true,
  "data": [{notification objects}],
  "count": 10
}
```

### Get Unread Count
```
GET /?api=neighborhub&action=get_unread_notification_count
Parameters:
  - user_id: (from session)
  - user_type: 'customer' or 'merchant'

Response:
{
  "success": true,
  "unread_count": 5
}
```

### Mark as Read
```
POST /?api=neighborhub&action=mark_notification_read
Parameters:
  - notification_id: 123
```

### Mark All as Read
```
POST /?api=neighborhub&action=mark_all_notifications_read
Parameters:
  - user_id: (from session)
  - user_type: 'customer' or 'merchant'
```

### Dismiss
```
POST /?api=neighborhub&action=dismiss_notification
Parameters:
  - notification_id: 123
```

## Polling Details

**File:** `js/notification-poller.js`

**How it works:**
1. Polls every 3 seconds
2. Calls `get_notifications` API
3. Tracks last notification ID seen
4. Only emits events for new notifications (by ID)
5. Handles errors gracefully (continues polling)

**Start polling:**
```javascript
NotificationPoller.connect();
```

**Listen for notifications:**
```javascript
NotificationPoller.on('notification', function(data) {
    console.log('New notification:', data);
});
```

**Stop polling:**
```javascript
NotificationPoller.disconnect();
```

## Testing Checklist

- [ ] Database: Notification inserted with correct fields
- [ ] Recipient: Correct user_id receives it
- [ ] Type: notification_type is consistent
- [ ] UI: Badge updates within 3 seconds
- [ ] Dropdown: Shows in notifications list
- [ ] Click: Action URL opens correct page
- [ ] Read: Clicking marks as read
- [ ] Dismiss: Can dismiss notification
- [ ] History: Shows in notifications center
- [ ] Persistence: Reloading page keeps notifications

## Debugging

### Check if notification was created
```sql
SELECT * FROM neighborhub_notifications 
WHERE recipient_id = 5 
ORDER BY created_at DESC 
LIMIT 10;
```

### Check unread count
```sql
SELECT COUNT(*) as unread_count 
FROM neighborhub_notifications 
WHERE recipient_id = 5 AND status = 'unread';
```

### Browser console logs
```javascript
// Should see polling messages every 3 seconds
// Should see "Notification received:" when new notification arrives
// Should NOT see WebSocket errors
```

### Test API directly
```bash
curl "https://cloudeats.app.local/?api=neighborhub&action=get_notifications&user_type=customer" \
  -H "Cookie: PHPSESSID=..."
```
