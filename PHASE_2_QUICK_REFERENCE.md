# Phase 2 Quick Reference Guide

## What's New

### Database
- `neighborhub_notifications` table
- Stores in-app notifications with status tracking
- Supports recipient types and notification types

### Models
- `Notification` - Core CRUD operations
- `NotificationService` - Business logic for triggering notifications

### API Endpoints
```
GET  /api?action=get_notifications               # Get user's notifications
GET  /api?action=get_unread_notification_count   # Get unread count
POST /api?action=mark_notification_read          # Mark as read
POST /api?action=mark_all_notifications_read     # Mark all as read
POST /api?action=dismiss_notification            # Dismiss notification
```

## How to Use

### Create a Notification
```php
$notificationId = Notification::create(
    $userId,
    'customer',  // 'merchant' or 'customer'
    'order_ready',
    'Your Order is Ready!',
    'Pick up your order at the counter',
    $orderId,  // Related order
    '/?app=neighborhub&p=order-tracking&order_id=' . $orderId,
    'package',  // Icon
    'high',  // Priority: low, normal, high, urgent
    ['order_number' => 'ORD-123'],  // Metadata
    null  // Expires at
);
```

### Retrieve Notifications
```php
// Get unread notifications for a customer
$notifications = Notification::getForUser($userId, 'customer', 'unread', 50, 0);

// Get all notifications
$notifications = Notification::getForUser($userId, 'customer', 'all', 50, 0);

// Get unread count
$count = Notification::getUnreadCount($userId, 'customer');
```

### Mark as Read
```php
// Mark single notification
Notification::markAsRead($notificationId);

// Mark all as read
Notification::markAllAsRead($userId, 'customer');
```

### Automatic Notifications

These happen automatically in order workflows:

**When customer places scheduled order:**
```php
Order::createScheduled(...); // Automatically notifies merchant
```

**When merchant accepts scheduled order:**
```php
Order::promoteFromScheduled($orderId); // Automatically notifies customer
```

**When merchant rejects scheduled order:**
```php
Order::cancelScheduled($orderId, 'merchant_rejected'); // Automatically notifies customer
```

## Notification Types

| Type | Recipient | When | Priority |
|------|-----------|------|----------|
| `scheduled_order_placed` | Merchant | Customer places scheduled order | HIGH |
| `scheduled_order_accepted` | Customer | Merchant accepts order | NORMAL |
| `scheduled_order_rejected` | Customer | Merchant rejects order | HIGH |
| `order_ready` | Customer | Order ready for pickup/delivery | HIGH |

## Status Values

- `unread` - New, not yet read
- `read` - User has seen it
- `dismissed` - User dismissed it
- `archived` - Hidden from view

## Priority Levels

- `low` - Can wait
- `normal` - Regular priority
- `high` - Needs attention soon
- `urgent` - Immediate attention needed

## Key Methods

### Notification Model
```php
Notification::create(...)                    // Create notification
Notification::getForUser(...)                // Get notifications
Notification::getUnreadCount(...)            // Count unread
Notification::markAsRead(...)                // Mark as read
Notification::markAllAsRead(...)             // Mark all as read
Notification::dismiss(...)                   // Dismiss notification
Notification::delete(...)                    // Delete notification
Notification::getById(...)                   // Get single notification
Notification::cleanupExpired(...)            // Remove expired
```

### NotificationService
```php
NotificationService::notifyMerchantScheduledOrderPlaced(...)
NotificationService::notifyCustomerScheduledOrderAccepted(...)
NotificationService::notifyCustomerScheduledOrderRejected(...)
NotificationService::notifyCustomerOrderReady(...)
```

## API Response Format

```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "uuid": "550e8400-e29b-41d4-a716-446655440000",
      "recipient_id": 5,
      "recipient_type": "customer",
      "notification_type": "order_ready",
      "title": "Order Ready!",
      "message": "Your order is ready for pickup",
      "action_url": "/?app=neighborhub&p=order-tracking&order_id=123",
      "icon": "package",
      "priority": "high",
      "status": "unread",
      "metadata": {"order_number": "ORD-123"},
      "created_at": "2024-11-24 12:30:45",
      "read_at": null,
      "dismissed_at": null,
      "expires_at": null
    }
  ],
  "count": 1
}
```

## Frontend Integration Example

```javascript
// Get unread count
fetch('?app=neighborhub&api=neighborhub&action=get_unread_notification_count&user_type=customer')
  .then(r => r.json())
  .then(data => {
    // Update notification badge
    document.getElementById('notification-badge').textContent = data.unread_count;
  });

// Get notifications
fetch('?app=neighborhub&api=neighborhub&action=get_notifications&user_type=customer&status=unread')
  .then(r => r.json())
  .then(data => {
    // Display notifications in UI
    data.data.forEach(notif => {
      console.log(notif.title + ': ' + notif.message);
    });
  });

// Mark as read
fetch('?app=neighborhub&api=neighborhub&action=mark_notification_read&notification_id=1', {
  method: 'POST'
})
  .then(r => r.json())
  .then(data => console.log(data.success ? 'Marked as read' : 'Failed'));
```

## Configuration

No new environment variables needed. Uses existing database connection.

## Testing

```bash
# Run notification tests
vendor/bin/phpunit tests/Unit/NotificationTest.php

# Check database
mysql> SELECT * FROM neighborhub_notifications LIMIT 10;
```

## Troubleshooting

**Q: Notifications not appearing?**  
A: Check that:
1. Database table exists: `neighborhub_notifications`
2. User ID is correctly passed to Notification::create()
3. API endpoint returns notifications without error

**Q: How to send email notifications too?**  
A: Phase 3+ will add email channel. For now, only in-app.

**Q: Can I schedule notifications for later?**  
A: Phase 2 sends immediately. Future phases will support scheduling.

**Q: How long are notifications kept?**  
A: Indefinitely. Use `Notification::delete()` or set `expires_at` to auto-cleanup.

## Next Phase

Phase 3 will add:
- Frontend notification UI (bell icon, drawer, center)
- Real-time updates (WebSocket or polling)
- Email notifications
- SMS notifications

---

For detailed documentation, see `PHASE_2_NOTIFICATIONS_COMPLETE.md`
