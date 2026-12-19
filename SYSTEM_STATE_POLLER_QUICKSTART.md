# System State Poller - Quick Start Guide

## What Is It?

A unified polling system for real-time, non-order-specific updates:
- 📢 Notifications (count + recent items)
- 🚨 System alerts/banners
- 👤 User/merchant online status
- 🔧 Extensible for future datasets

## Key Files

| File | Purpose |
|------|---------|
| `html/apps/neighborhub/js/polling.js` | Contains both `NeighborhubPoller` and `SystemStatePoller` classes |
| `html/apps/neighborhub/neighborhub.api.php` | API handler with new `get_system_state` action |
| `html/apps/neighborhub/views/pages/system_state_test.php` | Test page to verify everything works |

## How to Use

### 1. Add to Your Template

```php
<?php
$user = $app->user;
$merchantId = $_GET['merchant_id'] ?? null;
?>

<script>
  // Initialize both pollers
  window.neighborhubPoller = new NeighborhubPoller(
    '<?php echo $merchantId ? "merchant" : "customer"; ?>', 
    <?php echo $merchantId ?? $user->id; ?>
  );
  
  window.systemStatePoller = new SystemStatePoller(
    '<?php echo $merchantId ? "merchant" : "customer"; ?>', 
    <?php echo $merchantId ?? $user->id; ?>
  );
</script>
```

### 2. Add HTML Elements to Display Notifications

```html
<!-- Notification badge in header -->
<div data-notification-icon style="position: relative;">
  <i class="material-icons">notifications</i>
  <!-- Badge auto-created by poller -->
</div>

<!-- Notification list (optional) -->
<div data-notification-list>
  <!-- Items auto-populated by poller -->
</div>

<!-- System alerts (optional) -->
<div data-system-alerts></div>

<!-- Status indicators (optional) -->
<span data-merchant-status>
  <span class="status-dot"></span>
  <span class="status-mode">active</span>
</span>
```

### 3. Add CSS (Optional but Recommended)

```css
[data-notification-badge] {
  position: absolute;
  top: -5px;
  right: -5px;
  min-width: 20px;
  text-align: center;
  display: none; /* Hidden until there are notifications */
}

.notification-item {
  padding: 15px;
  border-bottom: 1px solid #eee;
}

.notification-item.unread {
  background-color: #e3f2fd;
  font-weight: 500;
}

.notification-item.read {
  opacity: 0.7;
}

.status-dot {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 50%;
  margin-right: 8px;
}

.status-dot.online {
  background-color: #4caf50;
}

.status-dot.offline {
  background-color: #f44336;
}
```

## Polling Intervals

- **Customer**: 8 seconds (system state)
- **Merchant**: 6 seconds (system state)
- **Courier**: 10 seconds (system state)

## API Endpoint

```
GET /?api=neighborhub&action=get_system_state?mode=customer&user_id=12
```

**Response Example:**
```json
{
  "success": true,
  "timestamp": "2026-12-14T07:20:00Z",
  "systemState": {
    "notifications": {
      "unreadCount": 3,
      "items": [
        {
          "id": 1,
          "title": "Order Scheduled",
          "message": "Your order has been scheduled",
          "is_read": false,
          "created_at": "2026-12-14T07:15:00Z"
        }
      ]
    },
    "alerts": { "count": 0, "items": [] },
    "userStatus": { "online": true },
    "merchantStatus": { "online": true, "mode": "active" }
  }
}
```

## Adding New Datasets

### Example: Add a "Messages" Dataset

**Step 1: Update API Handler**
```php
// In handle_get_system_state(), add:
$systemState['messages'] = [
  'unreadCount' => $unreadMessageCount,
  'items' => $recentMessages
];
```

**Step 2: Update Poller**
```javascript
// In SystemStatePoller.updateSystemState(), add:
if (systemState.messages) {
  this.updateMessages(systemState.messages);
}

// Add new method:
updateMessages(messageData) {
  const badge = document.querySelector('[data-message-badge]');
  if (badge) {
    badge.textContent = messageData.unreadCount > 99 ? '99+' : messageData.unreadCount;
  }
}
```

**Step 3: Use in HTML**
```html
<div data-message-icon>
  <i class="material-icons">mail</i>
  <span data-message-badge class="badge">3</span>
</div>
```

## Troubleshooting

### Notifications not showing?
1. Check browser console for errors
2. Verify `[data-notification-icon]` element exists
3. Check API response: `/?api=neighborhub&action=get_system_state?mode=customer&user_id=1`
4. Ensure database has notifications with correct `recipient_type`

### Badge not updating?
1. Verify `data-notification-badge` element is created by poller
2. Check notification count is correct in API response
3. Inspect console: `console.log(window.systemStatePoller.lastPolledState)`

### Polling not starting?
1. Check both `window.neighborhubPoller` and `window.systemStatePoller` are initialized
2. Verify `mb.ajax` function exists (should be from MediaBrain framework)
3. Check browser network tab for API requests
4. Check console for initialization logs

## Testing

Visit: `/apps/neighborhub/views/pages/system_state_test.php`

This page shows:
- Real-time poller status (running/stopped)
- Notification count and recent items
- System status indicators
- Debug console with timestamped events

## Performance Tips

1. ✅ Notifications are cached and only fetched once per poll
2. ✅ Only last 5 notifications are returned to reduce bandwidth
3. ✅ Polling stops when browser tab is hidden
4. ✅ Separate polling for orders and system state optimizes load
5. ✅ Failed updates don't break polling (resilient)

## Questions?

Refer to `SYSTEM_STATE_POLLER.md` for detailed architecture documentation.
