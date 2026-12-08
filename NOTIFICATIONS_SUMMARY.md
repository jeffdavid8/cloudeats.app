# Notifications System - Complete Reference

## Quick Start: Finding Notifications

### 🔍 Where notifications are **triggered**
→ [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) - See all notification trigger points

### 📋 Where notifications are **created**
1. **Service Layer:** `includes/classes/NotificationService.php`
   - `notifyMerchantScheduledOrderPlaced()`
   - `notifyCustomerScheduledOrderAccepted()`
   - `notifyCustomerScheduledOrderRejected()`
   - `notifyCustomerOrderReady()` (not yet triggered)

2. **Model Layer:** `includes/models/notification.model.php`
   - `Notification::create()` - Inserts into database

3. **Model Triggers:** `includes/models/order.model.php`
   - Line 1045: Scheduled order placed
   - Line 1235: Scheduled order accepted
   - Line 1328: Scheduled order rejected

### 🌐 How notifications are **retrieved**
1. **API Endpoint:** `GET /?api=neighborhub&action=get_notifications`
2. **Polling:** `js/notification-poller.js` (3-second interval)
3. **Display:** 
   - `views/components/header/notification_badge.php` - Badge & dropdown
   - `views/pages/notifications_center.php` - Full history page

---

## 📚 Documentation Files

| File | Purpose |
|------|---------|
| [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) | **WHERE** notifications are triggered; architecture overview; API docs |
| [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) | **HOW** to find code; visual diagrams; quick lookup; debugging |
| [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) | **WHAT** code looks like; complete implementations; testing examples |
| [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md) | **WHY** we switched from WebSockets; polling architecture |

---

## 🎯 Notification Types

### Currently Implemented

| Type | Recipient | When | Action |
|------|-----------|------|--------|
| **scheduled_order_placed** | Merchant | Customer places order while merchant offline | View dashboard |
| **scheduled_order_accepted** | Customer | Merchant accepts scheduled order | Track order |
| **scheduled_order_rejected** | Customer | Merchant rejects scheduled order | View history |

### Ready to Implement
| Type | Recipient | When | Action |
|------|-----------|------|--------|
| **order_ready** | Customer | Merchant marks order ready for pickup | Track order |

---

## 🛠️ How to Add a New Notification

### 1. Create the Service Method
```php
// File: includes/classes/NotificationService.php
public static function notifyYourEvent($recipientId, $orderId) {
    try {
        // Get data
        $order = Order::getById($orderId);
        
        // Create notification
        return Notification::create(
            $recipientId,
            'customer',  // or 'merchant'
            'your_notification_type',
            'Display Title',
            'Display message',
            $orderId,
            '/?app=neighborhub&p=action',
            'icon',
            'high',      // priority
            ['context' => 'data'],
            null
        );
    } catch (Exception $e) {
        error_log("Error: " . $e->getMessage());
        return false;
    }
}
```

### 2. Call at the Right Trigger Point
```php
// File: includes/models/order.model.php (or relevant model)
// In the method where your event happens...
NotificationService::notifyYourEvent($customerId, $orderId);
```

### 3. Test
1. Trigger the event in your app
2. Check database: `SELECT * FROM neighborhub_notifications WHERE notification_type = 'your_type';`
3. Browser should update within 3 seconds (polling interval)
4. Click notification and verify action URL works

---

## 📊 Database Schema

```
neighborhub_notifications
├── id (PK)
├── uuid (UNIQUE)
├── recipient_id → users.id
├── recipient_type (merchant|customer)
├── notification_type (key: identifies event type)
├── order_id (nullable)
├── title (display text)
├── message (display text)
├── action_url (click action)
├── icon (display icon)
├── priority (low|normal|high|urgent)
├── metadata (JSON - extra context)
├── status (unread|read|dismissed)
├── created_at
├── read_at
├── dismissed_at
└── expires_at
```

---

## 🔄 Notification Flow

```
Order Event
    ↓
NotificationService::notify*()
    ↓
Notification::create() [DB INSERT]
    ↓
Stored in neighborhub_notifications table
    ↓
Browser polls every 3 seconds (notification-poller.js)
    ↓
GET /?api=neighborhub&action=get_notifications
    ↓
UI components update:
  - Badge (unread count)
  - Dropdown (notification list)
  - Notifications Center (full page)
    ↓
User clicks notification
    ↓
Opens action_url & marks as read
```

---

## 🔍 Finding Code

### To find WHERE notifications are triggered:
```bash
grep -r "NotificationService::notify" html/apps/neighborhub/
```

### To find WHAT notification types exist:
```bash
grep -r "notification_type" sql/schema.sql html/apps/neighborhub/includes/
```

### To find HOW notifications are displayed:
```bash
find html/apps/neighborhub/views -name "*notification*"
```

### To find WHEN polling happens:
```bash
cat html/apps/neighborhub/js/notification-poller.js
```

---

## 🧪 Testing

### Manual Test
1. Place a scheduled order
2. Watch browser developer console
3. Should see polling happening every 3 seconds
4. New notification should appear in dropdown within 3 seconds
5. Badge count should update

### Database Test
```sql
-- Get all notifications for user 5
SELECT * FROM neighborhub_notifications 
WHERE recipient_id = 5 
ORDER BY created_at DESC;

-- Get unread count
SELECT COUNT(*) FROM neighborhub_notifications 
WHERE recipient_id = 5 AND status = 'unread';

-- Get specific type
SELECT * FROM neighborhub_notifications 
WHERE notification_type = 'scheduled_order_placed';
```

### Browser Console
```javascript
// Should see:
// "Notification polling connected" - once on page load
// "Notification received:" - when new notification arrives
// NO WebSocket errors (we migrated to polling!)
```

---

## 🚀 Key Files to Know

| File | Purpose | Key Functions |
|------|---------|----------------|
| `includes/classes/NotificationService.php` | Create notifications | `notifyMerchantScheduledOrderPlaced()`, etc |
| `includes/models/notification.model.php` | Database operations | `Notification::create()`, `getForUser()` |
| `includes/models/order.model.php` | Trigger points | Calls NotificationService in create/update methods |
| `js/notification-poller.js` | Browser polling | Fetches notifications every 3 seconds |
| `views/components/header/notification_badge.php` | Badge UI | Shows unread count and dropdown |
| `views/pages/notifications_center.php` | Full notifications page | Shows all notifications |
| `neighborhub.api.php` | API endpoint | Line 1932: `get_notifications` action |
| `sql/schema.sql` | Database definition | Table structure for notifications |

---

## 💡 Common Tasks

### "I need to trigger a notification when X happens"
1. Find where X happens in the code
2. Add a new method to NotificationService
3. Call it from that location
4. Test with manual order flow

### "I need to change a notification message"
1. Find the NotificationService method
2. Edit the `$title` and `$message` variables
3. Restart app (or just reload if only copy text)

### "Notifications aren't showing up"
1. Check database: `SELECT * FROM neighborhub_notifications LIMIT 1;`
2. Check browser console for polling messages
3. Check API endpoint: `GET /?api=neighborhub&action=get_notifications`
4. Check status: should be `'unread'` not `'read'` or `'dismissed'`

### "I want to add a new notification type"
See [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md) for step-by-step guide with actual code

### "How do I know when polling is working?"
- Browser console should show polling messages
- API requests in Network tab every 3 seconds to `get_notifications`
- Notification count updates in real-time

---

## 🎓 Learning Path

**Complete Beginner?**
1. Start with [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) for overview
2. Read the visual diagrams
3. Look at the file location map

**Want to Add a Notification?**
1. Read [NOTIFICATIONS_CODE_EXAMPLES.md](NOTIFICATIONS_CODE_EXAMPLES.md)
2. Find an existing notification that's similar
3. Copy the pattern and modify for your event

**Deep Dive?**
1. Read [NOTIFICATIONS_TRIGGER_GUIDE.md](NOTIFICATIONS_TRIGGER_GUIDE.md) for complete architecture
2. Study each notification type with actual code
3. Review the polling implementation
4. Check the API endpoint documentation

**Debugging Issues?**
1. See [NOTIFICATIONS_QUICK_REFERENCE.md](NOTIFICATIONS_QUICK_REFERENCE.md) - Debugging section
2. Use the SQL queries provided
3. Check browser console logs
4. Verify API endpoint is working

---

## 🔗 Related Docs

- [NOTIFICATIONS_POLLING_MIGRATION.md](NOTIFICATIONS_POLLING_MIGRATION.md) - Why we use polling instead of WebSockets
- [ORDER_SCHEDULING_COMPLETE.md](ORDER_SCHEDULING_COMPLETE.md) - Order scheduling feature overview
- [PHASE_1A_COMPLETE_ORDER_MODEL.md](PHASE_1A_COMPLETE_ORDER_MODEL.md) - Order model implementation

---

## ✅ Checklist: Implementing a New Notification

- [ ] Create NotificationService method
- [ ] Add notification type name (e.g., 'your_event')
- [ ] Define title and message text
- [ ] Choose icon and priority
- [ ] Gather metadata/context
- [ ] Find trigger point in code
- [ ] Call notification method
- [ ] Test with manual event
- [ ] Verify in database
- [ ] Check UI updates
- [ ] Test action URL
- [ ] Document notification type

---

**Last Updated:** 2026-12-07  
**Notifications:** 4 implemented + 1 ready for implementation  
**Polling Interval:** 3 seconds (optimized for real-time feel)  
**Transport:** AJAX polling (migrated from WebSockets Dec 7, 2026)
