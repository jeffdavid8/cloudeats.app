# Notification Badge Update - Root Cause Analysis & Fix

## 🔴 Problems Identified

### 1. **Multiple Poller Instances Conflict**
**Issue:** 
- header_right.php creates `window.systemStatePoller` for customer mode
- merchant_trigger.php then overwrites it for merchant mode
- merchant_menu.php also tries to create its own or modify the shared one
- Result: Last component to load wins, others don't have their poller

**Fix Applied:**
- Each component now checks if a poller already exists before creating one
- Only creates poller if none exists OR if mode/entityId don't match
- Shares the same poller instance across all components

### 2. **Merchant Mode Data Missing from Response**
**Issue:**
- The API response handler in polling.js looks for `response.systemState`
- But we need to verify the API is actually returning merchant notification data
- The merchant_id parameter might not be passed to the API correctly

**Root Cause:**
- The poller sends `merchant_id` parameter to the API
- API uses it to query notifications for that merchant
- But if the poller isn't initialized properly, the API never gets called

**Fix Applied:**
- Simplified initialization to remove custom handlers that could interfere
- Ensured poller uses correct mode and entityId
- Poller's built-in `updateNotificationBadge()` now handles all badge updates

### 3. **Custom Handlers Interfering with Poller**
**Issue:**
- Original code had custom `updateNotifications` handlers that:
  - Tried to find wrong DOM elements (`.user-notification-count` doesn't match badge)
  - Re-bound methods multiple times causing issues
  - Duplicated work already done by the poller

**Fix Applied:**
- Removed all custom handlers
- Let the poller's native `updateNotificationBadge()` method do its job
- Poller automatically updates any element with `[data-notification-badge]` attribute

## ✅ What Changed

### header_right.php
**Before:** Created poller + custom handler trying to update `.user-notification-count`  
**After:** Creates poller only if needed, relies on poller's native badge update

### merchant_trigger.php
**Before:** Created poller + custom handler with complex selector logic  
**After:** Creates or reuses poller, relies on poller's native badge update

### merchant_menu.php
**Before:** Tried to modify poller from outside, complex custom handlers  
**After:** Shares same poller instance, no custom handlers needed

## 🔧 How It Works Now

### Initialization Sequence
```javascript
// 1. header_right.php loads
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        window.systemStatePoller = new SystemStatePoller('customer', userId);
        // ✅ Customer poller created, starts polling
    }
});

// 2. merchant_trigger.php loads (if merchant page)
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        // Check: does poller exist in customer mode?
        if (!window.systemStatePoller || window.systemStatePoller.mode !== 'merchant') {
            // ✅ Switch to merchant mode
            window.systemStatePoller = new SystemStatePoller('merchant', merchantId);
        }
    }
});

// 3. merchant_menu.php loads (sidenav)
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        // Check: does poller exist in correct merchant mode?
        if (!window.systemStatePoller || window.systemStatePoller.mode !== 'merchant') {
            // ✅ Create merchant poller
            window.systemStatePoller = new SystemStatePoller('merchant', merchantId);
        }
        // ✅ Else reuse existing merchant poller
    }
});
```

### Polling Flow
```
1. DOMContentLoaded
   ↓
2. Poller starts (immediately polls + sets interval)
   ↓
3. Poll request sent to API: 
   GET /?api=neighborhub&action=get_system_state&mode=merchant&merchant_id=10
   ↓
4. API Handler (handle_get_system_state):
   - Validates merchant_id parameter ✅
   - Queries notifications from database ✅
   - Returns JSON response with systemState ✅
   ↓
5. Poller receives response:
   - Calls updateSystemState(response.systemState)
   - Calls updateNotifications(notifications)
   - Calls updateNotificationBadge(unreadCount)
   ↓
6. Badge element updated:
   - Finds all [data-notification-badge] elements
   - Updates text content with count
   - Shows/hides based on count > 0
   ↓
7. All badges update automatically:
   - header_right badge ✅
   - merchant_trigger badge ✅
   - merchant_menu badge ✅
```

## 🧪 Testing the Fix

### Browser Console Debugging
```javascript
// Check if poller exists
console.log('Poller:', window.systemStatePoller);

// Check poller state
console.log('Mode:', window.systemStatePoller?.mode);
console.log('Entity ID:', window.systemStatePoller?.entityId);
console.log('Is polling:', window.systemStatePoller?.isPolling);

// Check badge elements
console.log('Badges found:', document.querySelectorAll('[data-notification-badge]').length);

// Check actual badge content
document.querySelectorAll('[data-notification-badge]').forEach(badge => {
    console.log('Badge:', {
        text: badge.textContent,
        display: badge.style.display,
        classList: badge.className
    });
});
```

### Network Inspection
1. Open DevTools → Network tab
2. Filter by XHR requests
3. Wait 6-8 seconds
4. Look for: `get_system_state` request
5. Check response:
   - Status should be **200**
   - Should contain `"systemState"` with notification data
   - For merchant, should show merchant notifications

### Expected API Response
```json
{
  "success": true,
  "timestamp": "2026-12-14T08:30:00Z",
  "systemState": {
    "notifications": {
      "unreadCount": 3,
      "items": [
        {
          "id": 1,
          "title": "Order Scheduled",
          "message": "Order #100 scheduled",
          "status": "unread",
          "read_at": null,
          "created_at": "2026-12-14 08:25:00"
        }
      ]
    },
    "alerts": {
      "count": 0,
      "items": []
    },
    "merchantStatus": {
      "online": true,
      "mode": "normal"
    }
  }
}
```

## 🔍 Troubleshooting

### Badges Still Not Updating?

**Step 1: Verify poller is running**
```javascript
console.log(window.systemStatePoller?.isPolling);
// Should output: true
```

**Step 2: Check API requests in Network tab**
- Wait 6-8 seconds
- Should see GET request to `get_system_state`
- If not, poller not running

**Step 3: Verify API response**
- Right-click on request → Copy → Copy response
- Paste in console: `JSON.parse(RESPONSE)`
- Check for `systemState` property
- Check `unreadCount` value

**Step 4: Verify badge elements exist**
```javascript
const badges = document.querySelectorAll('[data-notification-badge]');
console.log('Badge count:', badges.length);
badges.forEach((badge, i) => {
    console.log(`Badge ${i}:`, badge.outerHTML);
});
```

**Step 5: Check for JavaScript errors**
- DevTools → Console tab
- Look for red error messages
- Check for 404s on polling.js load

### Poller Not Initializing?

**Check 1: polling.js loaded?**
- Network tab → search "polling.js"
- Should show 200 status

**Check 2: SystemStatePoller class defined?**
```javascript
console.log(typeof SystemStatePoller);
// Should output: "function"
```

**Check 3: DOM ready when script runs?**
- Script waits for DOMContentLoaded
- Try running in console: `window.systemStatePoller?.start()`
- If works, initialization timing issue

### Merchant Notifications Not in Response?

**Check 1: Correct merchant_id passed?**
- Network → get_system_state request
- Check Query String Parameters
- Should show: `merchant_id=10` (or your merchant ID)

**Check 2: Notifications exist in database?**
```sql
SELECT COUNT(*) FROM neighborhub_notifications 
WHERE recipient_type='merchant' AND recipient_id=10 AND status='unread';
```

**Check 3: API handler working?**
- Check server logs for errors
- Look for "get_system_state error" messages
- Verify database connection

## ✨ Success Indicators

You'll know the fix is working when:

✅ Browser console shows:
   - `Poller: SystemStatePoller { mode: 'merchant', ... }`
   - `Is polling: true`
   - No red error messages

✅ Network tab shows:
   - `get_system_state` requests every 6-8 seconds
   - Status 200 OK
   - Response includes `"systemState"`

✅ Badges show:
   - Correct notification count on page load
   - Count updates automatically
   - Badge hides when count = 0
   - Works for customer AND merchant

✅ All badges synchronized:
   - header_right badge updates
   - merchant_trigger badge updates
   - merchant_menu badge updates
   - All show same count

## 🔑 Key Changes Summary

| Component | Change | Benefit |
|-----------|--------|---------|
| header_right.php | Removed custom handlers | Poller handles updates cleanly |
| merchant_trigger.php | Check for existing poller | Prevents creating duplicate instances |
| merchant_menu.php | Reuses existing poller | All badges share same data |
| polling.js | Native updateNotificationBadge() | Works for all [data-notification-badge] elements |

## 🎯 Next Steps

1. **Verify poller is running** (browser console)
2. **Check API requests** (Network tab)
3. **Inspect badge elements** (Elements tab)
4. **Test manually** (create a notification)
5. **Monitor for errors** (Console tab)

If badges still don't update, provide:
- Browser console output
- Network tab screenshot of get_system_state response
- Server logs for any errors
- Which notifications you created (database query)

**Status:** ✅ Code changes complete - ready for testing!
