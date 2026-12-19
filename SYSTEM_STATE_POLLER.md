# System State Poller - Architecture Documentation

## Overview

The **System State Poller** is a unified, extensible polling mechanism for real-time system-level updates independent of order-specific data. It provides a single API endpoint and lightweight JavaScript poller that handles multiple datasets.

## Architecture

### Design Principles

1. **Separation of Concerns** - Order polling and system state polling are independent
2. **Extensibility** - Easy to add new datasets (alerts, status, messages, etc.)
3. **Lightweight** - Slower interval than order polling (6-10 seconds vs 3-5 seconds)
4. **Unified Response** - Single API endpoint returns all system-level data
5. **Mode-aware** - Different behavior for customer, merchant, and courier modes

### Current Datasets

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
          "message": "Your order has been scheduled for tomorrow",
          "is_read": false,
          "created_at": "2026-12-14T07:15:00Z"
        }
      ]
    },
    "alerts": {
      "count": 0,
      "items": []
    },
    "merchantStatus": {
      "online": true,
      "mode": "active"
    }
  }
}
```

## Implementation

### JavaScript Classes

#### 1. NeighborhubPoller (Existing)
- Handles order-specific polling
- Interval: 3-5 seconds (customer/merchant/courier)
- Routes: `list_customer_orders`, `get_pending_orders`, `get_available_jobs`

#### 2. SystemStatePoller (New)
- Handles system-level updates
- Interval: 6-10 seconds (slower than orders)
- Route: `get_system_state`
- Methods:
  - `poll()` - Fetch system state
  - `updateSystemState()` - Process updates
  - `updateNotifications()` - Handle notification badge and list
  - `updateAlerts()` - Display system alerts
  - `updateUserStatus()` - Update user online status
  - `updateMerchantStatus()` - Update merchant online status

### API Endpoint

**Route:** `/?api=neighborhub&action=get_system_state`

**Parameters:**
- `mode` (string, required) - 'customer', 'merchant', or 'courier'
- `user_id` or `merchant_id` (integer, required) - Entity identifier based on mode

**Response:**
```php
[
  'success' => true,
  'timestamp' => '2026-12-14T07:20:00Z',
  'systemState' => [
    'notifications' => [...],
    'alerts' => [...],
    'userStatus' => [...],
    'merchantStatus' => [...]
  ]
]
```

**Handler:** `handle_get_system_state()` in `neighborhub.api.php`

### Polling Intervals

| Mode | Order Polling | System State Polling |
|------|---|---|
| Customer | 3 seconds | 8 seconds |
| Merchant | 4 seconds | 6 seconds |
| Courier | 5 seconds | 10 seconds |

## Usage

### Initialize in Template

```php
<?php
$user = $app->user;
$merchantId = $_GET['merchant_id'] ?? null;
$mode = $merchantId ? 'merchant' : 'customer';
$entityId = $merchantId ?? $user->id;
?>

<script>
  // Initialize order poller
  window.neighborhubPoller = new NeighborhubPoller('<?php echo $mode; ?>', <?php echo $entityId; ?>);
  
  // Initialize system state poller
  window.systemStatePoller = new SystemStatePoller('<?php echo $mode; ?>', <?php echo $entityId; ?>);
</script>
```

### HTML Elements Expected

The SystemStatePoller updates these DOM elements:

```html
<!-- Notification badge (header) -->
<span data-notification-icon>
  <!-- Badge auto-created by poller -->
  <span data-notification-badge class="badge red white-text">3</span>
</span>

<!-- Notification list (dropdown or center) -->
<div data-notification-list>
  <div data-notification-id="1" class="notification-item unread">
    <p class="notification-title">Order Ready</p>
    <p class="notification-message">Your order is ready for pickup</p>
    <small class="notification-time">2m ago</small>
  </div>
</div>

<!-- System alerts -->
<div data-system-alerts>
  <!-- Alerts auto-created by poller -->
</div>

<!-- User status indicator -->
<span data-user-status>
  <span class="status-dot"></span>
  Online
</span>

<!-- Merchant status indicator -->
<span data-merchant-status>
  <span class="status-dot"></span>
  <span class="status-mode">active</span>
</span>
```

## Extending the System

### Adding a New Dataset

1. **Update API Response** in `handle_get_system_state()`:
   ```php
   $systemState['newDataset'] = [
     'count' => 0,
     'items' => [/* data */]
   ];
   ```

2. **Update Poller Handler** in `SystemStatePoller.updateSystemState()`:
   ```javascript
   if (systemState.newDataset) {
     this.updateNewDataset(systemState.newDataset);
   }
   ```

3. **Implement Update Method**:
   ```javascript
   updateNewDataset(data) {
     // Handle dataset updates
   }
   ```

### Example: Adding a "Promotions" Dataset

```php
// In handle_get_system_state()
$systemState['promotions'] = [
  'count' => count($activePromotions),
  'items' => array_slice($activePromotions, 0, 3)
];
```

```javascript
// In SystemStatePoller.updateSystemState()
if (systemState.promotions) {
  this.updatePromotions(systemState.promotions);
}

// New method
updatePromotions(promotionData) {
  const container = document.querySelector('[data-promotions-banner]');
  if (!container || promotionData.count === 0) return;
  
  container.innerHTML = promotionData.items
    .map(promo => `<div>${promo.title}</div>`)
    .join('');
}
```

## Page Visibility Optimization

Both pollers are paused when the tab is hidden and resume when visible:

```javascript
document.addEventListener("visibilitychange", function () {
  if (document.hidden) {
    window.neighborhubPoller.pause();
    window.systemStatePoller.pause();
  } else {
    window.neighborhubPoller.resume();
    window.systemStatePoller.resume();
  }
});
```

## Testing

A test page is available at: `apps/neighborhub/views/pages/system_state_test.php`

Features:
- Real-time poller status display
- Notification count and list
- System status indicators
- Debug console with timestamped output

## Performance Considerations

1. **Separate Polling** - System state changes less frequently than orders
2. **Limited Notifications** - Only fetches last 5 recent notifications per poll
3. **Soft Deletes** - Notifications use soft delete, reducing database churn
4. **Page Visibility** - Polling stops when tab is hidden
5. **Error Resilience** - Polling continues even if individual updates fail

## Future Enhancements

- [ ] WebSocket integration for real-time updates
- [ ] Notification sound/desktop notifications
- [ ] System-wide banner alerts
- [ ] Merchant messaging system
- [ ] Real-time inventory status
- [ ] Service/connectivity status
- [ ] User presence tracking
