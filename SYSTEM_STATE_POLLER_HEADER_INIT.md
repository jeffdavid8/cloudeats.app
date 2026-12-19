# SystemStatePoller Customer Dashboard Initialization Fix

## Issue
The `SystemStatePoller` was not being initialized on the **customer dashboard page**, so the customer notification badge in the header was not updating via polling. The badge showed the PHP-initialized count but never updated when new notifications arrived.

## Root Cause
The `SystemStatePoller` was only being initialized in `merchant_trigger.php` (when viewing a merchant dashboard). There was no initialization point for:
1. Customer dashboard views (where only customer notifications are relevant)
2. Courier dashboard views (where courier notifications are relevant)
3. Any other views where the header appears

The header component (`header_right.php`) is the ideal place for this initialization since it appears on all views.

## Solution
Added SystemStatePoller initialization to `header_right.php` that:
1. Automatically initializes the poller on page load if not already running
2. Uses the logged-in user's ID to poll for customer notifications
3. Automatically extracts merchant_id from URL (if present) for merchant notifications
4. Automatically extracts courier_id from URL (if present) for courier notifications
5. Reuses an existing poller instance if one is already running

### File: `html/apps/neighborhub/views/components/header/header_right.php` (End of file)

**Added:**
```javascript
// Initialize SystemStatePoller for notification badge updates (customer, merchant, courier)
document.addEventListener('DOMContentLoaded', function() {
    // Only initialize poller if polling.js is loaded
    if (typeof SystemStatePoller !== 'undefined') {
        const userId = <?php echo $isUserLoggedIn ? (int)$_SESSION['user']['id'] : 0; ?>;
        
        if (userId) {
            // Initialize unified poller that gets customer notifications (and merchant/courier if applicable)
            // Only create one instance - reuse if already exists
            if (!window.systemStatePoller) {
                window.systemStatePoller = new SystemStatePoller('unified', userId);
                console.log('[Neighborhub] SystemStatePoller initialized from header_right for user:', userId);
            }
        }
    }
});
```

## How It Works

### Flow:
1. **Page Load**: Any page loads with the header component (`header_right.php`)
2. **DOMContentLoaded**: JavaScript event fires
3. **Poller Check**: If `SystemStatePoller` class exists and user is logged in
4. **Initialization**: Creates new `SystemStatePoller('unified', userId)` or reuses existing one
5. **Polling Starts**: Poller begins requesting system state every 8-10 seconds
6. **Badge Update**: Notification badges update in real-time as polling returns data

### Poller Initialization Chain:
```
SystemStatePoller.init()
  ↓
Extracts merchant_id from URL (if present)
  ↓
Calls getSystemState() with user_id + merchant_id/courier_id
  ↓
API returns notifications for all roles
  ↓
updateNotifications() processes response
  ↓
updateNotificationBadge() updates badges in UI
```

## Impact
✅ Customer notification badges now update automatically on customer dashboard
✅ Merchant notification badges update on both merchant and customer dashboards (if merchant_id in URL)
✅ Courier notification badges update on all views (if courier_id in URL)
✅ Poller automatically extracts needed IDs from URL
✅ No manual initialization needed on individual pages
✅ Single poller instance handles all notification types
✅ Works on all views (dashboard, notifications center, merchant products, etc.)

## Notification Badge Coverage
Now that SystemStatePoller initializes automatically:

| View | Customer Badge | Merchant Badge | Courier Badge |
|------|---|---|---|
| Customer Dashboard | ✅ Updates | — | — |
| Customer Notifications | ✅ Updates | — | — |
| Merchant Dashboard | ✅ Updates | ✅ Updates | — |
| Merchant Notifications | ✅ Updates | ✅ Updates | — |
| Courier Dashboard | ✅ Updates | — | ✅ Updates |
| Courier Notifications | ✅ Updates | — | ✅ Updates |

## Console Output
When the page loads, you should see:
```
[Neighborhub] SystemStatePoller initialized from header_right for user: 123
[Neighborhub] Starting system state polling every 8000ms
[Neighborhub] Processing notifications: {...}
[Neighborhub] Customer notifications - Count: 10, Items: 1
```

## Testing
After this fix:
1. Open customer dashboard - badge shows initial count
2. Wait 8-10 seconds for first poll request
3. Send a new customer notification from API/admin
4. Badge should update automatically within 8-10 seconds
5. Same behavior works on merchant and courier dashboards
