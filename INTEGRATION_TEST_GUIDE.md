# SystemStatePoller Header Integration - Test Guide

## Quick Start Testing

### 1. Create Test Notifications

Connect to your test database and insert notifications:

```sql
-- Test customer notification
INSERT INTO neighborhub_notifications (
  recipient_type, recipient_id, event_type, event_data, 
  title, message, status, created_at, updated_at
) VALUES (
  'customer', 1, 'order_scheduled', 
  JSON_OBJECT('order_id', 101, 'merchant_id', 10),
  'Order Scheduled', 'Your order has been scheduled',
  'unread', NOW(), NOW()
);

-- Test merchant notification
INSERT INTO neighborhub_notifications (
  recipient_type, recipient_id, event_type, event_data,
  title, message, status, created_at, updated_at
) VALUES (
  'merchant', 10, 'order_pending_acceptance',
  JSON_OBJECT('order_id', 101, 'customer_id', 1),
  'Order Pending Acceptance', 'A new order is waiting',
  'unread', NOW(), NOW()
);
```

### 2. Manual Browser Testing

#### Test Customer Notifications Badge
1. Log in as customer (ID = 1)
2. Navigate to any page in the app
3. Look at top-right header - should see user profile dropdown
4. If notifications were created, should see red badge with count
5. Wait 8 seconds - poller should update badge if more notifications arrive
6. Click badge or "Notifications" menu item - should navigate to notifications center

#### Test Merchant Notifications Badge
1. Log in as merchant (ID = 10)
2. Look at merchant storefront icon in header (usually showing store icon)
3. Should see red badge if merchant notifications exist
4. Check the merchant sidenav (menu on right side when clicked)
5. "Notifications" menu item should have matching badge count
6. Wait 6 seconds - poller should update both badges simultaneously

#### Test Badge Updates in Real-Time
1. Open browser DevTools → Network tab
2. Create a new notification via database (use INSERT statement above)
3. Wait for next poll interval (6-8 seconds)
4. Network tab should show GET request to `get_system_state` API
5. Badge should automatically update with new count
6. No page refresh needed!

### 3. Browser Console Debugging

Open browser DevTools (F12) → Console and run:

```javascript
// Check if poller is running
console.log('Poller instance:', window.systemStatePoller);
console.log('Poller mode:', window.systemStatePoller?.mode);
console.log('Poller entity ID:', window.systemStatePoller?.entityId);
console.log('Is polling:', window.systemStatePoller?.isPolling);

// Check badge element
console.log('Badge element:', document.querySelector('[data-notification-badge]'));

// Manually trigger an update (for testing)
window.systemStatePoller?.updateNotifications({
  unreadCount: 5,
  notifications: []
});
```

### 4. Network Tab Inspection

1. Open DevTools → Network tab
2. Filter by XHR requests
3. Should see periodic requests to:
   - `/?api=neighborhub&action=get_system_state`
   - Request interval: 6 seconds (merchant) or 8 seconds (customer)
4. Response should include JSON with `unreadCount` and `notifications`
5. Example response:
```json
{
  "success": true,
  "data": {
    "notifications": {
      "unreadCount": 3,
      "items": [
        {
          "id": 1,
          "title": "Order Scheduled",
          "message": "Your order has been scheduled",
          "created_at": "2024-01-15 10:30:00"
        }
      ]
    }
  }
}
```

### 5. Mobile Testing

Test on mobile devices or use DevTools device emulation:

**Customer View:**
- Badge should appear in top-right corner
- Should be visible in hamburger/mobile menu
- Badge color should be red with white text
- Should not overlap with other UI elements

**Merchant View:**
- Storefront icon should have badge overlay
- Sidenav should slide out properly
- Notifications item should show badge count
- Badge alignment should work on small screens

### 6. Edge Case Testing

#### No Notifications
1. Clear all notifications from database
2. Badge should disappear automatically
3. Next poll should not show any badge
4. Verify: `SELECT COUNT(*) FROM neighborhub_notifications WHERE recipient_type='customer' AND recipient_id=1 AND status='unread';`

#### High Notification Count (100+)
1. Insert 100+ notifications for a user
2. Badge should show "99+"
3. Add more notifications
4. Badge should stay at "99+"
5. Test if merchant accepts 1000+ unread count

#### Poller Pause on Tab Hide
1. Open multiple browser tabs
2. Put app tab in background
3. Watch Network tab - polling requests should pause
4. Bring app tab back to foreground
5. Polling should resume automatically
6. No manual refresh needed

#### Missing Data Attributes
1. Open DevTools → Elements tab
2. Find badge element (search for `data-notification-badge`)
3. Verify data attributes are present:
   - `data-notification-badge` (empty attribute)
   - `data-merchant-id` (if merchant mode)
4. Check if element classes include `badge red white-text`

### 7. Performance Testing

#### Polling Overhead
1. Open DevTools → Performance tab
2. Start recording
3. Wait 10 seconds (allowing 1-2 poll intervals)
4. Stop recording
5. Check metrics:
   - Scripting time should be minimal (< 50ms)
   - No layout thrashing
   - No memory leaks over time

#### API Response Time
1. Open DevTools → Network tab
2. Find `get_system_state` request
3. Check "Response time":
   - Should be < 100ms for small notification count
   - Should be < 500ms even with 1000+ unread count
4. If slow, check database query performance:
   ```sql
   EXPLAIN SELECT COUNT(*) FROM neighborhub_notifications 
   WHERE recipient_type = 'customer' AND recipient_id = 1 AND status = 'unread';
   ```

### 8. Cross-Browser Testing

Test on multiple browsers:

**Chrome/Edge:**
- Badge updates should work smoothly
- Network requests visible in DevTools
- No console errors

**Firefox:**
- Same behavior as Chrome
- Use different DevTools shortcuts

**Safari:**
- Verify badge rendering
- Check data attributes in Elements inspector
- Note: Some CSS features may need prefixes

**Mobile Browsers:**
- iOS Safari: Test on actual device if possible
- Chrome Mobile: Use DevTools emulation
- Badge alignment on small screens

### 9. Database Connection Testing

Verify API can connect to database:

```sql
-- Check if stored notifications are readable
SELECT COUNT(*) as unread_count 
FROM neighborhub_notifications 
WHERE recipient_type = 'customer' AND recipient_id = 1 AND status = 'unread';

-- Check if merchant notifications work
SELECT COUNT(*) as unread_count 
FROM neighborhub_notifications 
WHERE recipient_type = 'merchant' AND recipient_id = 10 AND status = 'unread';

-- Verify table indexes for performance
SHOW INDEX FROM neighborhub_notifications;
```

### 10. API Endpoint Testing

Test API directly with curl:

```bash
# Customer notifications
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=customer&entity_id=1&csrf_token=YOUR_TOKEN"

# Merchant notifications  
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=merchant&entity_id=10&csrf_token=YOUR_TOKEN"
```

Expected response:
```json
{
  "success": true,
  "data": {
    "notifications": {
      "unreadCount": 3,
      "items": [...]
    }
  }
}
```

## Troubleshooting Guide

### Problem: Badge Not Appearing

**Checklist:**
1. ✓ Verify notification exists in database
   ```sql
   SELECT * FROM neighborhub_notifications WHERE recipient_type='customer' LIMIT 5;
   ```

2. ✓ Check polling.js is loaded
   - Open DevTools → Network tab
   - Search for `polling.js`
   - Should show 200 status

3. ✓ Check badge element in DOM
   - DevTools → Elements tab
   - Search for `data-notification-badge`
   - Should exist in page

4. ✓ Check browser console for errors
   - DevTools → Console tab
   - Should be no red error messages

5. ✓ Verify user is logged in
   - Check session user ID
   - Notification recipient_id must match

6. ✓ Check CSS display
   - Badge element might be hidden by CSS
   - Inspect computed styles
   - Should have `display: flex` or `inline-block` when count > 0

### Problem: Poller Not Starting

**Checklist:**
1. ✓ Verify `SystemStatePoller` class exists
   ```javascript
   console.log(typeof SystemStatePoller); // should be 'function'
   ```

2. ✓ Check polling.js syntax
   ```bash
   php -l /path/to/js/polling.js
   ```

3. ✓ Verify polling.js is included
   - Check neighborhub.app.php
   - Look for `'apps/neighborhub/js/polling.js'` in components array

4. ✓ Check DOM ready
   - Initialization should happen after DOM loads
   - Look for `DOMContentLoaded` event listener

### Problem: Badges Not Updating

**Checklist:**
1. ✓ Verify API endpoint is working
   - Test with curl command above
   - Should return valid JSON

2. ✓ Check for AJAX errors
   - DevTools → Network tab
   - Look at failed requests
   - Check response status codes

3. ✓ Verify CSRF token
   - Check meta tag: `<meta name="csrf-token" content="...">`
   - API request should include token

4. ✓ Check server logs
   - Look for PHP errors in app logs
   - Check database connection errors

## Success Indicators

✅ You'll know the integration is working when:

1. Badge appears on page load with correct count
2. Badge automatically updates when you add notifications
3. No page refresh needed for updates
4. Badge disappears when count reaches 0
5. Badges stay synchronized across components
6. Network requests show polling at regular intervals
7. Poller pauses when tab is hidden
8. No console errors
9. Mobile view looks correct
10. Works on multiple browsers

## Support

If integration tests fail:

1. Check the SYSTEM_STATE_POLLER_INTEGRATION.md for detailed architecture
2. Review the polling.js implementation comments
3. Check the get_system_state API handler in neighborhub.api.php
4. Run the NotificationTest.php unit tests to verify database setup
5. Check application logs for detailed error messages

## Related Files

- `/html/views/components/header/header_right.php` - Customer dropdown
- `/html/views/components/header/merchant_trigger.php` - Merchant header badge
- `/html/views/components/sidenav/merchant_menu.php` - Merchant sidenav
- `/html/apps/neighborhub/js/polling.js` - Polling implementation
- `/html/apps/neighborhub/neighborhub.api.php` - API endpoint (search for handle_get_system_state)
