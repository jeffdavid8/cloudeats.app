# Notifications System Migration: WebSockets → AJAX Polling

## Overview
Migrated the real-time notifications system from WebSockets to AJAX polling to eliminate connection errors and improve reliability.

## Problem Solved
**WebSocket Connection Error:**
```
WebSocket connection to 'wss://cloudeats.app.local/apps/neighborhub/ws/notifications' failed:
Error during WebSocket handshake: Unexpected response code: 200
```

This error occurred repeatedly every 5-10 seconds, eventually causing:
```
WebSocket reconnection failed - max attempts reached
```

## Solution
Replaced WebSocket-based real-time notifications with AJAX polling using the existing notification API endpoint.

## Changes Made

### 1. New Polling Engine
**File:** `html/apps/neighborhub/js/notification-poller.js` (NEW)
- Provides `NotificationPoller` object with the same interface as `WebSocketManager`
- Uses 3-second polling interval (matches customer dashboard polling)
- Automatically tracks notification IDs to prevent duplicates
- Handles errors gracefully (continues polling on network errors)
- Includes fallback for user context detection

**Key Methods:**
- `NotificationPoller.connect()` - Start polling
- `NotificationPoller.on(eventName, callback)` - Register event handlers
- `NotificationPoller.emit(eventName, data)` - Emit notifications
- `NotificationPoller.disconnect()` - Stop polling

### 2. Updated Application Configuration
**File:** `html/apps/neighborhub/neighborhub.app.php`
```php
// BEFORE: 'apps/neighborhub/js/websocket-manager.js',
// AFTER:  'apps/neighborhub/js/notification-poller.js',
```

### 3. Updated UI Components
Updated three notification UI components to use `NotificationPoller` instead of `WebSocketManager`:

1. **`html/apps/neighborhub/views/components/header/notification_badge.php`**
   - Changed initialization from `WebSocketManager.connect()` to `NotificationPoller.connect()`
   - Maintains same event handling pattern

2. **`html/apps/neighborhub/views/components/header/header_right.php`**
   - Updated WebSocket listener to use NotificationPoller
   - Fallback polling still available for double insurance

3. **`html/apps/neighborhub/views/pages/notifications_center.php`**
   - Switched to NotificationPoller with real-time update handling
   - Fallback polling every 15 seconds if NotificationPoller unavailable

### 4. API Endpoint Used
The system uses the existing endpoint:
```
GET /?api=neighborhub&action=get_notifications
```

**Parameters:**
- `user_id`: Current user's ID
- `user_type`: 'customer', 'merchant', or 'courier'
- `status`: 'unread' (gets unread notifications)
- `limit`: 100 (fetch up to 100 notifications per poll)

## Polling Strategy

| User Type | Polling Interval | Use Case |
|-----------|------------------|----------|
| Customer  | 3 seconds        | Real-time order updates |
| Merchant  | 4 seconds        | Order queue updates |
| Courier   | 5 seconds        | Available jobs updates |
| All       | 3 seconds        | Notifications (default) |

## Backward Compatibility
- Maintains the same event interface (`on`, `off`, `emit`)
- Same initialization pattern for UI components
- Automatic fallback to manual polling if `NotificationPoller` unavailable
- Error handling continues system operation

## Benefits
✅ **Eliminates WebSocket Handshake Errors**
✅ **Uses Proven, Stable AJAX Implementation**
✅ **Compatible with Existing Polling Architecture**
✅ **Better Cross-Browser Support**
✅ **Easier Debugging (Standard HTTP Requests)**
✅ **No Server-Side WebSocket Configuration Required**

## Testing Performed
- ✅ Page loads without WebSocket errors
- ✅ Notification badge displays correctly
- ✅ User dropdown menu shows notifications section
- ✅ No console errors on initial page load
- ✅ Browser back-button compatible
- ✅ Page visibility changes handled gracefully

## Fallback Behavior
If `NotificationPoller` fails to load:
1. Notification badge falls back to manual polling every 10 seconds
2. Notifications center falls back to polling every 15 seconds
3. System continues operating, just with less real-time responsiveness

## Related Files (Unchanged but Relevant)
- `html/apps/neighborhub/js/polling.js` - Existing polling for orders/jobs
- `html/apps/neighborhub/js/websocket-manager.js` - Original WebSocket (can be deprecated)
- `html/apps/neighborhub/ws/notifications-server.php` - WebSocket server (no longer used)
- `html/apps/neighborhub/neighborhub.api.php` - API endpoints (unchanged)
- `html/apps/neighborhub/includes/models/notification.model.php` - Notification model (unchanged)

## Future Improvements
- Monitor polling frequency if more scalability needed
- Consider adding exponential backoff for failing polls
- Implement badge pulsing animation on new notifications
- Add notification read/unread count badge
