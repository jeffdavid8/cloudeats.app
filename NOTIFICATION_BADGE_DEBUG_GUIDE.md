# Notification Badge Update - Debug Guide

## Changes Made

### 1. Updated Merchant Sidenav Badge Attribute
**File**: `html/views/components/sidenav/merchant_menu.php`

Changed the badge selector attribute from:
```html
<span class="merchant-menu-badge" data-merchant-notification-count ...>
```

To:
```html
<span class="merchant-menu-badge" data-notification-badge data-merchant-id="..." ...>
```

**Why**: The poller looks for elements with `data-notification-badge` attribute. The sidenav badge was using `data-merchant-notification-count` which the poller couldn't find.

### 2. Enhanced updateNotificationBadge() to Update ALL Matching Badges
**File**: `html/apps/neighborhub/js/polling.js` (updateNotificationBadge method)

Changed from:
```javascript
let badge = document.querySelector('[data-notification-badge][data-merchant-id]');
// Update single badge
if (badge) { ... }
```

To:
```javascript
let badges = document.querySelectorAll('[data-notification-badge][data-merchant-id]');
// Update all matching badges
badges.forEach((badge) => { ... });
```

**Why**: There are TWO merchant notification badges:
1. `merchant_trigger.php` - Storefront icon badge
2. `merchant_menu.php` - Sidenav notifications menu item badge

Using `querySelectorAll` ensures both badges update when new merchant notifications arrive.

### 3. Added Detailed Console Logging
**File**: `html/apps/neighborhub/js/polling.js`

Added console logs at key points:
- When notifications are received
- How many customer/merchant badges were found
- When badges are shown/hidden
- Current counts being displayed

## Testing Checklist

### Step 1: Check Browser Console for Logs
1. Open DevTools (F12)
2. Go to Console tab
3. Watch for messages starting with `[Neighborhub]`

**You should see:**
```
[Neighborhub] Processing notifications: {...}
[Neighborhub] Customer notifications - Count: X, Items: Y
[Neighborhub] Updating customer badges: found Z
[Neighborhub] Showing badge with count: X
```

### Step 2: Verify Badge Elements Exist
In Console, run:
```javascript
// Check customer badges
document.querySelectorAll('[data-notification-badge]:not([data-merchant-id])');
// Should return 1 or more elements

// Check merchant badges
document.querySelectorAll('[data-notification-badge][data-merchant-id]');
// Should return 2 elements (merchant_trigger + merchant_menu)
```

### Step 3: Manually Trigger a Poll
In Console, run:
```javascript
window.systemStatePoller.poll();
```

Then watch the console output and check if badges update.

### Step 4: Test Customer Notifications
1. Create a new customer notification
2. Watch the console for `[Neighborhub] Customer notifications - Count:`
3. The customer badge in header_right should update
4. Check the browser DevTools Inspector to see the badge's display style

**Expected**: Badge shows number and `display: flex`

### Step 5: Test Merchant Notifications
1. Create a new merchant notification
2. Watch the console for `[Neighborhub] Merchant notifications - Count:`
3. BOTH merchant badges should update:
   - `merchant_trigger.php` storefront icon badge
   - `merchant_menu.php` sidenav badge
4. Both badges should show the same count

**Expected**: Both badges show same number and `display: flex`

### Step 6: Verify Badge Selectors Work
In Console, run:
```javascript
// Find all notification badges
const all = document.querySelectorAll('[data-notification-badge]');
console.log('All badges:', all.length);

// Find customer badges only (no merchant-id)
const customer = document.querySelectorAll('[data-notification-badge]:not([data-merchant-id])');
console.log('Customer badges:', customer.length, customer);

// Find merchant badges only (with merchant-id)
const merchant = document.querySelectorAll('[data-notification-badge][data-merchant-id]');
console.log('Merchant badges:', merchant.length, merchant);
```

**Expected output**:
```
All badges: 3
Customer badges: 1
Merchant badges: 2
```

## Troubleshooting

### Issue: Customer badge not updating
**Check**:
1. Console shows `Customer notifications - Count: 0` → Notifications not in database
2. Console shows `Updating customer badges: found 0` → Badge element not found
3. Badge element exists but `display` doesn't change → JavaScript error

**Solutions**:
1. Verify customer notification exists in database:
   ```sql
   SELECT * FROM neighborhub_notifications 
   WHERE recipient_id = YOUR_USER_ID AND recipient_type = 'customer'
   LIMIT 5;
   ```
2. Verify badge HTML has `data-notification-badge`:
   ```javascript
   document.querySelector('[data-notification-badge]:not([data-merchant-id])');
   ```
3. Check console for JavaScript errors (red messages)

### Issue: Merchant sidenav badge not updating but merchant_trigger badge works
**Check**:
1. Both badges should have `data-notification-badge` attribute
2. Both should have `data-merchant-id` attribute
3. Run: `document.querySelectorAll('[data-notification-badge][data-merchant-id]');`

**Solution**:
If querySelector shows 1 instead of 2, the merchant_menu.php badge doesn't have the right attributes. Verify the file has been updated with `data-notification-badge`.

### Issue: Console not showing notification logs
**Check**:
1. Is polling.js loaded? Check: `typeof SystemStatePoller !== 'undefined'`
2. Is poller initialized? Check: `window.systemStatePoller`
3. Is polling active? Check: `window.systemStatePoller.isPolling`

**Solutions**:
1. Reload page (Ctrl+R)
2. Check Network tab to see if `get_system_state` API requests are being sent
3. Check if polling.js file contains the console.log statements

### Issue: Both badges show, but they're the same count (should be different)
**Check**:
1. Are both customer and merchant notifications in the database?
2. Is API response returning both notification types?

**Solutions**:
1. Create separate notifications:
   ```sql
   -- Create customer notification
   INSERT INTO neighborhub_notifications ... (recipient_id=USER_ID, recipient_type='customer')
   
   -- Create merchant notification  
   INSERT INTO neighborhub_notifications ... (recipient_id=MERCHANT_ID, recipient_type='merchant')
   ```
2. Check API response in Network tab:
   - Look for `get_system_state` request
   - Response should have BOTH `notifications.customer` and `notifications.merchant` keys
   - Each should have different `unreadCount` values

## Console Commands Cheat Sheet

```javascript
// View poller state
console.log(window.systemStatePoller);

// Check if poller is running
console.log('Polling?', window.systemStatePoller.isPolling);

// View latest API response
console.log('Last state:', window.systemStatePoller.lastPolledState);

// Manually trigger poll
window.systemStatePoller.poll();

// Stop polling
window.systemStatePoller.stop();

// Start polling again
window.systemStatePoller.start();

// Check polling interval
console.log('Poll interval:', window.systemStatePoller.pollInterval, 'ms');

// Find all badges and their counts
document.querySelectorAll('[data-notification-badge]').forEach(badge => {
  console.log(badge.className, badge.textContent, badge.dataset);
});

// Get API request parameters
const params = {
  user_id: window.systemStatePoller.entityId,
  merchant_id: window.systemStatePoller.merchantId
};
console.log('API params:', params);
```

## Network Request Verification

### In DevTools Network Tab:
1. Filter by XHR/Fetch
2. Look for requests to `/?api=neighborhub&action=get_system_state`
3. Click the request
4. Go to "Response" tab
5. Verify structure:

```json
{
  "success": true,
  "systemState": {
    "notifications": {
      "customer": {
        "unreadCount": 5,
        "items": [...]
      },
      "merchant": {
        "unreadCount": 3,
        "items": [...]
      }
    }
  }
}
```

**Expected**:
- Both `customer` and `merchant` keys present
- Both have `unreadCount` and `items` keys
- Different `unreadCount` values if notifications differ

## Expected Behavior

### Customer Notification Badge (header_right)
1. Create a customer notification for the user
2. Within 8 seconds (polling interval), badge should:
   - Appear with correct count
   - Show: `display: flex` (via console.log message)
   - Display count number

### Merchant Trigger Badge (header merchant storefront)
1. Create a merchant notification for the merchant
2. Within 6 seconds (polling interval), badge should:
   - Update with correct count
   - Show: `display: flex` (via console.log message)
   - Display count number

### Merchant Sidenav Badge (merchant_menu.php)
1. Create a merchant notification for the merchant
2. Within 6 seconds (polling interval), badge should:
   - Update with SAME count as merchant_trigger badge
   - Show: `display: flex` (via console.log message)
   - Display count number

Both merchant badges should update together (from same polling cycle).

## Performance Check

In Console, monitor response times:
```javascript
// Before poll
console.time('API Request');
window.systemStatePoller.poll();

// In updateNotifications (auto-logged):
// Should complete within 500ms
console.timeEnd('API Request');
```

Expected time: < 500ms (usually 50-200ms)

## If Everything is Working

You should see in console:
```
[Neighborhub] Processing notifications: {customer: {...}, merchant: {...}}
[Neighborhub] Customer notifications - Count: 5, Items: 2
[Neighborhub] Updating customer badges: found 1
[Neighborhub] Showing badge with count: 5
[Neighborhub] Merchant notifications - Count: 3, Items: 1
[Neighborhub] Updating merchant badges: found 2
[Neighborhub] Showing badge with count: 3
```

And you should see:
- Customer badge with "5" in header_right dropdown
- Merchant trigger badge with "3" on storefront icon
- Merchant sidenav badge with "3" in notifications menu item
