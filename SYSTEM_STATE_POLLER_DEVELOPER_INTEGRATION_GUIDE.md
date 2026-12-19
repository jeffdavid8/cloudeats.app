# System State Poller - Developer Integration Guide

## 🎯 Goal

Add real-time notification badges, status indicators, and other system-level updates to your merchant dashboard and customer interfaces.

## ⚡ 5-Minute Quick Start

### Step 1: Add the Script Include

```php
<!-- At the bottom of your template, before closing </body> -->
<script src="/apps/neighborhub/js/polling.js"></script>
```

### Step 2: Initialize the Pollers

```php
<?php
$merchantId = $_GET['merchant_id'] ?? null;
$user = $app->user;
$mode = $merchantId ? 'merchant' : 'customer';
$entityId = $merchantId ?? $user->id;
?>

<script>
  window.systemStatePoller = new SystemStatePoller('<?php echo $mode; ?>', <?php echo $entityId; ?>);
</script>
```

### Step 3: Add Notification Badge HTML

```html
<!-- In your header -->
<button id="notification-bell" class="btn-icon">
  <i class="material-icons" data-notification-icon>notifications</i>
  <!-- Badge auto-created here: <span data-notification-badge class="badge">3</span> -->
</button>
```

### Step 4: Optional - Add Notification Dropdown

```html
<div id="notification-dropdown" style="display: none; position: absolute; width: 300px; background: white; border-radius: 4px; box-shadow: 0 2px 8px rgba(0,0,0,0.15);">
  <div data-notification-list>
    <!-- Items auto-populated by poller -->
  </div>
</div>

<script>
  // Toggle dropdown
  document.getElementById('notification-bell').addEventListener('click', () => {
    const dropdown = document.getElementById('notification-dropdown');
    dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
  });

  // Close when clicking outside
  document.addEventListener('click', (e) => {
    if (!e.target.closest('#notification-bell')) {
      document.getElementById('notification-dropdown').style.display = 'none';
    }
  });
</script>
```

**Done!** The poller will automatically:
- Fetch notifications every 6-10 seconds
- Update the badge count
- Populate the notification list with recent items
- Update when tab becomes visible/hidden

---

## 📌 Key HTML Attributes

The SystemStatePoller looks for these `data-*` attributes:

| Attribute | Purpose | Auto-Created? |
|-----------|---------|---|
| `data-notification-icon` | Container for badge | No, you create it |
| `data-notification-badge` | The badge element | Yes, by poller |
| `data-notification-list` | Container for notification items | No, you create it |
| `data-notification-id="X"` | Individual notification items | Yes, by poller |
| `data-system-alerts` | Container for system alerts | No, you create it |
| `data-user-status` | User online status | No, you create it |
| `data-merchant-status` | Merchant online status | No, you create it |

---

## 🎨 CSS Examples

### Notification Badge

```css
[data-notification-badge] {
  position: absolute;
  top: -5px;
  right: -5px;
  display: none; /* Only shown when count > 0 */
  min-width: 20px;
  padding: 0 6px;
  background-color: #f44336;
  color: white;
  border-radius: 10px;
  font-size: 12px;
  font-weight: bold;
  text-align: center;
  line-height: 20px;
}

[data-notification-badge].show {
  display: block;
}
```

### Notification Items

```css
.notification-item {
  padding: 12px 15px;
  border-bottom: 1px solid #f0f0f0;
  cursor: pointer;
}

.notification-item.unread {
  background-color: #e3f2fd;
  font-weight: 500;
}

.notification-item.read {
  opacity: 0.75;
}

.notification-title {
  font-weight: 600;
  margin: 0 0 4px 0;
  font-size: 14px;
}

.notification-message {
  margin: 0;
  color: #666;
  font-size: 13px;
  line-height: 1.4;
}

.notification-time {
  display: block;
  margin-top: 4px;
  color: #999;
  font-size: 12px;
}
```

### Status Indicators

```css
[data-user-status],
[data-merchant-status] {
  display: flex;
  align-items: center;
  gap: 8px;
}

.status-dot {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 50%;
  animation: pulse 2s infinite;
}

.status-dot.online {
  background-color: #4caf50;
}

.status-dot.offline {
  background-color: #f44336;
}

@keyframes pulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.5; }
}
```

---

## 🔌 API Response Structure

When the poller fetches data, here's what it gets:

```json
{
  "success": true,
  "timestamp": "2026-12-14T07:20:00Z",
  "systemState": {
    "notifications": {
      "unreadCount": 3,
      "items": [
        {
          "id": 42,
          "title": "Order #1234 Scheduled",
          "message": "Your order has been scheduled for tomorrow at 2:00 PM",
          "is_read": false,
          "created_at": "2026-12-14T07:15:00Z"
        },
        {
          "id": 41,
          "title": "New Order",
          "message": "Order #1233 from John Smith",
          "is_read": true,
          "created_at": "2026-12-14T07:00:00Z"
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

---

## 🎮 JavaScript API

### Starting/Stopping

```javascript
// Start polling
window.systemStatePoller.start();

// Stop polling
window.systemStatePoller.stop();

// Pause (useful during page transitions)
window.systemStatePoller.pause();

// Resume
window.systemStatePoller.resume();
```

### Accessing Last Polled State

```javascript
// Get the most recent data
const lastState = window.systemStatePoller.lastPolledState;

console.log(lastState.notifications.unreadCount); // 3
console.log(lastState.notifications.items);        // [...]
```

### Manual Polling

```javascript
// Force an immediate poll (without waiting for interval)
window.systemStatePoller.poll();
```

### Checking Status

```javascript
// Is the poller currently running?
if (window.systemStatePoller.isPolling) {
  console.log('Polling is active');
}

// What's the polling interval?
console.log(window.systemStatePoller.pollInterval); // e.g., 6000ms
```

---

## 🔧 Customization Examples

### Example 1: Custom Notification Badge Style

```javascript
// After poller is initialized
const updateBadgeStyle = () => {
  const badge = document.querySelector('[data-notification-badge]');
  if (badge) {
    badge.style.backgroundColor = '#ff6b6b';
    badge.style.borderRadius = '0'; // Square badge
  }
};

setInterval(updateBadgeStyle, 1000);
```

### Example 2: Play Sound on New Notification

```javascript
// Extend the updateNotifications method
const originalUpdate = window.systemStatePoller.updateNotifications.bind(window.systemStatePoller);

window.systemStatePoller.updateNotifications = function(data) {
  originalUpdate(data);
  
  // Play sound if there are unread notifications
  if (data.unreadCount > 0) {
    const audio = new Audio('/sound/notification.mp3');
    audio.play().catch(e => console.log('Audio play failed:', e));
  }
};
```

### Example 3: Show Toast on New Notifications

```javascript
// After poller starts, monitor for changes
let previousCount = 0;

setInterval(() => {
  const currentCount = window.systemStatePoller.lastPolledState?.notifications?.unreadCount || 0;
  
  if (currentCount > previousCount) {
    const newCount = currentCount - previousCount;
    M.toast({
      html: `📬 You have ${newCount} new notification${newCount > 1 ? 's' : ''}`,
      displayLength: 4000
    });
    previousCount = currentCount;
  }
}, 1000);
```

### Example 4: Mark Notification as Read on Click

```javascript
// Add click handler to notification items
document.addEventListener('click', (e) => {
  const notifItem = e.target.closest('[data-notification-id]');
  if (!notifItem) return;
  
  const notificationId = notifItem.dataset.notificationId;
  
  // Send to API to mark as read
  mb.ajax({
    url: '/?api=neighborhub&action=mark_notification_read',
    type: 'POST',
    data: { notification_id: notificationId },
    success: (response) => {
      if (response.success) {
        notifItem.classList.remove('unread');
        notifItem.classList.add('read');
      }
    }
  });
});
```

---

## 🚀 Advanced: Adding Custom Datasets

### Step 1: Update API Handler

Edit `html/apps/neighborhub/neighborhub.api.php`, in function `handle_get_system_state()`:

```php
// Add your custom dataset
$systemState['customData'] = [
  'count' => $someCount,
  'items' => $someItems,
  'timestamp' => date('Y-m-d\TH:i:s\Z')
];
```

### Step 2: Handle in JavaScript

Add method to SystemStatePoller:

```javascript
// In your page script, extend the poller
window.systemStatePoller.updateCustomData = function(data) {
  const container = document.querySelector('[data-custom-data]');
  if (!container) return;
  
  container.innerHTML = data.items
    .map(item => `<div>${item.title}</div>`)
    .join('');
};
```

Then update the updateSystemState method:

```javascript
// Modify the updateSystemState method to call your handler
const originalUpdate = window.systemStatePoller.updateSystemState.bind(window.systemStatePoller);

window.systemStatePoller.updateSystemState = function(state) {
  originalUpdate(state);
  
  if (state.customData) {
    this.updateCustomData(state.customData);
  }
};
```

### Step 3: Use in HTML

```html
<div data-custom-data>
  <!-- Items will be inserted here -->
</div>
```

---

## 📊 Performance Tips

1. **Reduce Polling Frequency** - System state polls slower (6-10s) than orders (3-5s)
2. **Limited Items** - Only 5 recent notifications fetched per poll
3. **Page Visibility** - Polling automatically pauses when tab is hidden
4. **Soft Deletes** - Notifications use soft delete to avoid database churn
5. **Error Resilience** - Single dataset failure doesn't break entire poller

---

## 🐛 Debugging

### Enable Console Logging

```javascript
// In browser console
window.systemStatePoller.start(); // Shows logs like:
// [Neighborhub] Starting system state polling every 6000ms
// [Neighborhub] Stopped system state polling
```

### Check Current State

```javascript
// In browser console
console.log(window.systemStatePoller);
console.log(window.systemStatePoller.lastPolledState);
console.log(window.systemStatePoller.isPolling);
console.log(window.systemStatePoller.pollInterval);
```

### Monitor Network Requests

Open **DevTools > Network Tab** and filter for `get_system_state` to see requests

### Test API Directly

```bash
# Terminal
curl "http://localhost:3000/?api=neighborhub&action=get_system_state&mode=merchant&merchant_id=12"

# Should return JSON with systemState
```

---

## ✅ Implementation Checklist

- [ ] Script include added to template
- [ ] Pollers initialized with correct mode/entity ID
- [ ] `[data-notification-icon]` element exists
- [ ] Tested API endpoint works
- [ ] Badge appears with correct count
- [ ] Notification list populates correctly
- [ ] Dropdown toggle works
- [ ] Close-on-outside-click works
- [ ] Pollers pause on tab hide
- [ ] Pollers resume on tab show
- [ ] All PHP syntax valid
- [ ] All JavaScript syntax valid

---

## 📞 Need Help?

1. **Quick Reference:** `SYSTEM_STATE_POLLER_QUICKSTART.md`
2. **Architecture Deep Dive:** `SYSTEM_STATE_POLLER.md`
3. **Full Implementation Example:** `merchant_notification_example.html`
4. **Test & Debug:** `/apps/neighborhub/views/pages/system_state_test.php`
5. **This Guide:** `SYSTEM_STATE_POLLER_DEVELOPER_INTEGRATION_GUIDE.md`

---

## 🎓 Summary

The System State Poller provides:
- ✅ Automatic real-time notifications
- ✅ Flexible badge and list updates
- ✅ Extensible dataset architecture
- ✅ Resource-conscious polling (pauses when hidden)
- ✅ Clean, documented API
- ✅ Works with any UI framework

Happy coding! 🚀
