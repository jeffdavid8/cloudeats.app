# Dual Notification Response Testing Guide

## Overview
This guide explains how to test the new dual-notification API system where both customer and merchant notifications are returned in a single API response.

## Architecture Changes
- **Old**: API returned only merchant OR customer notifications based on `mode` parameter
- **New**: API returns BOTH customer AND merchant notifications in one response
- **Impact**: Both notification badges update from a single polling cycle

## Test Prerequisites
1. Access to the application with both customer and merchant accounts
2. Browser DevTools console and Network tab
3. Ability to trigger notifications (create scheduled orders for merchants, etc.)

## Test Scenario 1: Verify API Response Structure

### Setup
1. Log in as a user who has both customer and merchant roles
2. Open Browser DevTools (F12)
3. Go to Network tab, filter by XHR/Fetch

### Steps
1. Trigger a system state poll by watching the Network tab for requests to `/?api=neighborhub&action=get_system_state`
2. Click on the request to view the response
3. Verify the response structure:

```json
{
  "success": true,
  "timestamp": "2024-12-14T...",
  "systemState": {
    "notifications": {
      "customer": {
        "unreadCount": 5,
        "items": [
          {
            "id": "...",
            "title": "...",
            "message": "...",
            "status": "unread",
            "read_at": null,
            "created_at": "..."
          }
        ]
      },
      "merchant": {
        "unreadCount": 3,
        "items": [
          {
            "id": "...",
            "title": "...",
            "message": "...",
            "status": "unread",
            "read_at": null,
            "created_at": "..."
          }
        ]
      }
    },
    "alerts": { "count": 0, "items": [] },
    "userStatus": { "online": true },
    "merchantStatus": { "online": true, "mode": "..." }
  }
}
```

### Expected Results
✅ Response contains both `notifications.customer` and `notifications.merchant` keys
✅ Both have `unreadCount` and `items` arrays
✅ `userStatus` is always present
✅ `merchantStatus` is present if `merchant_id` was sent in request

## Test Scenario 2: Customer Notification Badge Updates

### Setup
1. Log in as a user with customer role
2. Have another user send you a customer notification (e.g., order status update)
3. Open DevTools Console to see polling logs

### Steps
1. Watch the user dropdown notification badge in header_right
2. Create a customer notification for your user account
3. Wait for the next polling cycle (typically 8 seconds)
4. Observe the badge update with the new count

### Expected Results
✅ Badge updates within polling interval
✅ Badge shows correct unread count
✅ Badge is hidden when count = 0
✅ Badge shows "99+" when count > 99
✅ Console shows `[Neighborhub] Starting system state polling` messages

### Browser Console Commands to Test
```javascript
// View current poller instance
console.log(window.systemStatePoller);

// Trigger manual poll
window.systemStatePoller.poll();

// View latest polled state
console.log(window.systemStatePoller.lastPolledState);

// Check merchant ID on poller
console.log('Merchant ID:', window.systemStatePoller.merchantId);
```

## Test Scenario 3: Merchant Notification Badge Updates

### Setup
1. Log in as a user with merchant role
2. Have the merchant receive a notification (e.g., new order scheduled)
3. Open DevTools Console

### Steps
1. Watch the merchant notification badge on merchant_trigger.php
2. Watch the merchant notifications in the sidenav menu
3. Create a merchant notification for your merchant account
4. Wait for next polling cycle (typically 6 seconds)
5. Observe both badges update with the new count

### Expected Results
✅ Merchant badge on storefront icon updates
✅ Merchant badge in sidenav menu updates (synchronized)
✅ Both badges show same count
✅ Badges update together on same polling cycle
✅ No race conditions between badges

## Test Scenario 4: Simultaneous Customer + Merchant Notifications

### Setup
1. Log in as a user with BOTH customer and merchant roles
2. Ensure you have customer badge in header_right dropdown
3. Ensure you have merchant badge on merchant_trigger icon

### Steps
1. Create a customer notification for your user
2. Create a merchant notification for your merchant store
3. Wait for next polling cycle
4. Verify BOTH badges update simultaneously

### Expected Results
✅ Customer badge updates to new customer notification count
✅ Merchant badge updates to new merchant notification count
✅ Both updates happen in same polling cycle
✅ No badge interference or overwriting
✅ Both badges remain visible and correct

### Verification via Console
```javascript
// Check both notification types in last state
const state = window.systemStatePoller.lastPolledState;
console.log('Customer notifications:', state.notifications.customer.unreadCount);
console.log('Merchant notifications:', state.notifications.merchant.unreadCount);

// Check both badges are found
const customerBadge = document.querySelector('[data-notification-badge]:not([data-merchant-id])');
const merchantBadge = document.querySelector('[data-notification-badge][data-merchant-id]');
console.log('Customer badge text:', customerBadge?.textContent);
console.log('Merchant badge text:', merchantBadge?.textContent);
```

## Test Scenario 5: API Request Parameters

### Setup
1. Open DevTools Network tab
2. Filter for XHR/Fetch requests

### Steps
1. Watch a GET request to `/?api=neighborhub&action=get_system_state`
2. Examine the Query String Parameters

### Expected Results
✅ Request includes `user_id` parameter (always)
✅ Request includes `merchant_id` parameter (if user is merchant)
✅ Request does NOT include `mode` parameter (removed in new design)
✅ Both IDs are numeric values

### Example Request URL
```
/?api=neighborhub&action=get_system_state&user_id=123&merchant_id=456
```

## Test Scenario 6: Badge Selectors and DOM Attributes

### Setup
1. Open DevTools Inspector
2. Find the notification badge elements

### Steps
1. Inspect customer notification badge in header_right
2. Inspect merchant notification badge on merchant_trigger
3. Inspect merchant notification badge in sidenav

### Expected Results

**Customer Badge (header_right)**:
```html
<span class="badge red white-text" 
      data-notification-badge 
      style="...">
  5
</span>
```
✅ Has `data-notification-badge` attribute
✅ Does NOT have `data-merchant-id` attribute
✅ Updates when customer notifications change

**Merchant Badge (merchant_trigger)**:
```html
<span class="badge red white-text" 
      data-notification-badge 
      data-merchant-id="456"
      style="...">
  3
</span>
```
✅ Has `data-notification-badge` attribute
✅ Has `data-merchant-id` attribute with merchant ID
✅ Updates when merchant notifications change

**Merchant Badge (sidenav)**:
```html
<span class="badge red white-text" 
      data-notification-badge 
      data-merchant-id="456"
      style="...">
  3
</span>
```
✅ Matches merchant_trigger badge structure
✅ Updates synchronized with merchant_trigger

## Test Scenario 7: Poller Instance Reuse

### Setup
1. Navigate between pages that have both header components
2. Open DevTools Console

### Steps
1. Log the poller instance: `console.log(window.systemStatePoller)`
2. Navigate to different pages
3. Log the poller instance again

### Expected Results
✅ Same poller instance is reused across page navigation
✅ No new poller instances created
✅ Polling continues without interruption
✅ Both `user_id` and `merchant_id` remain set on poller instance

### Console Verification
```javascript
// Store instance reference
const instance1 = window.systemStatePoller;

// Navigate or refresh
// Then check if same instance is reused
const instance2 = window.systemStatePoller;
console.log('Same instance?', instance1 === instance2);
```

## Test Scenario 8: Edge Cases

### Case 1: User with no Merchant Role
1. Log in as customer-only user
2. Verify `merchant_id` is NOT sent in API request
3. Verify `merchant` key is empty or missing in response

### Case 2: Merchant with no New Notifications
1. Log in as merchant
2. Clear all merchant notifications (mark as read)
3. Verify merchant badge is hidden
4. Verify unreadCount = 0 in response

### Case 3: Notification Count > 99
1. Create many notifications (100+)
2. Verify badge shows "99+"
3. Mark some as read
4. Verify badge updates correctly when count drops below 99

### Case 4: Rapid Notification Creation
1. Create 5 customer notifications in quick succession (< 1 second apart)
2. Create 3 merchant notifications in quick succession
3. Verify all notifications appear in API response within polling interval
4. Verify both badges update correctly with final counts

## Common Issues and Troubleshooting

### Issue: Customer badge not updating but merchant badge works
**Check**:
1. Is `user_id` being sent in API request?
2. Does response have `notifications.customer` key?
3. Is customer badge DOM element rendered? (`[data-notification-badge]:not([data-merchant-id])`)
4. Console error: Check for JavaScript errors in Console tab

**Fix**:
- Verify header_right.php is properly initialized
- Check that `SystemStatePoller` is defined before component initialization
- Ensure `merchantId` property is set on poller if applicable

### Issue: Merchant badge not updating but customer badge works
**Check**:
1. Is `merchant_id` being sent in API request?
2. Does response have `notifications.merchant` key?
3. Are merchant badge DOM elements rendered? (Both trigger and sidenav)
4. Console error: Check for JavaScript errors

**Fix**:
- Verify merchant_trigger.php initialization
- Verify merchant_menu.php initialization
- Ensure both have `data-merchant-id` attribute matching actual merchant ID
- Check that `merchantId` is set on poller instance

### Issue: Badges aren't hiding when count = 0
**Check**:
1. Is unreadCount actually 0 in response?
2. Check CSS `display` property in DevTools Inspector
3. Verify badge element still exists in DOM

**Fix**:
- Clear browser cache (Ctrl+Shift+Delete)
- Reload page
- Manually trigger `window.systemStatePoller.poll()`

### Issue: Multiple poller instances created
**Check**:
1. Console: `console.log(window.systemStatePoller)`
2. Check if multiple "Starting system state polling" messages appear
3. Check for duplicate badge updates

**Fix**:
- Ensure only one poller instance: `if (!window.systemStatePoller) { ... }`
- Check all three components (header_right, merchant_trigger, merchant_menu) use same check
- Clear browser localStorage/sessionStorage if persisting old poller state

## Performance Verification

### Response Time
1. Open Network tab, filter XHR
2. Watch requests to `get_system_state`
3. Verify response time is < 500ms (should be very fast - just DB queries)

### Polling Interval
- Customer notifications: 8 seconds
- Merchant notifications: 6 seconds
- Both should use same 6-8 second interval now (unified poller)

### Memory Usage
1. Open DevTools Memory tab
2. Record memory snapshot
3. Wait 5 polling cycles
4. Record another snapshot
5. Verify no significant memory growth (no memory leak)

## Sign-off Checklist

Before considering this feature complete:
- [ ] API response structure matches new dual-notification format
- [ ] Customer notification badge updates correctly
- [ ] Merchant notification badge updates correctly
- [ ] Both badges update from single polling cycle
- [ ] Badge selectors correctly distinguish customer vs merchant
- [ ] No multiple poller instances created
- [ ] Polling continues smoothly across page navigation
- [ ] No JavaScript errors in console
- [ ] Performance is acceptable (< 500ms response time)
- [ ] All edge cases handled correctly
