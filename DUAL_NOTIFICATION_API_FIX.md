# Dual Notification API Response Fix

## Problem
The notification badge system was not updating correctly for both customer and merchant users simultaneously. The issue was architectural:

- **Before**: The `get_system_state` API endpoint accepted a `mode` parameter ('customer' or 'merchant') and only returned notifications for that ONE type
- **Result**: When a user logged in as a merchant, the poller would only fetch merchant notifications, never customer notifications
- **Impact**: The user notification badge in the header dropdown would never update with new customer notifications

## Solution
Completely redesigned the API and poller to return **BOTH** notification types in a single response:

### API Changes (handle_get_system_state)
**File**: `html/apps/neighborhub/neighborhub.api.php` (Lines 5674-5760)

**Key Changes**:
1. **Removed mode-based routing** - No longer chooses merchant OR customer based on mode parameter
2. **Always fetch both notification types** - Queries both customer and merchant notifications in single API call
3. **Unified response structure** - Returns notifications under separate keys:
   ```php
   systemState.notifications = [
     'customer' => [
       'unreadCount' => 5,
       'items' => [...]
     ],
     'merchant' => [
       'unreadCount' => 3,
       'items' => [...]
     ]
   ]
   ```
4. **New parameters**:
   - `user_id` (required) - For customer notifications
   - `merchant_id` (optional) - For merchant notifications if user is also a merchant

### Poller Changes (SystemStatePoller class)
**File**: `html/apps/neighborhub/js/polling.js` (Lines 758-850)

**Method: getSystemState()**
- Changed to send **both user_id and merchant_id** in the same request
- Removed `mode` parameter entirely
- API now returns both customer and merchant notifications regardless of which IDs are provided

**Method: updateNotifications()**
- Rewritten to handle new response structure
- Processes both `notificationData.customer` and `notificationData.merchant` independently
- Calls `updateNotificationBadge()` separately for each notification type

**Method: updateNotificationBadge()**
- Added `type` parameter: 'customer' or 'merchant'
- Uses different selectors for each type:
  - Customer: `[data-notification-badge]:not([data-merchant-id])` (no merchant ID attribute)
  - Merchant: `[data-notification-badge][data-merchant-id]` (with merchant ID attribute)
- Allows both badges to update from single response

### Component Updates

#### header_right.php (Customer Notifications)
- Simplified to initialize single unified poller
- Stores merchantId on poller instance if available
- Badge selector: `[data-notification-badge]:not([data-merchant-id])`

#### merchant_trigger.php (Merchant Notifications)
- Changed to use unified poller
- Provides merchantId to poller during initialization
- Badge selector: `[data-notification-badge][data-merchant-id]`

#### merchant_menu.php (Merchant Sidenav)
- Updated to match merchant_trigger.php initialization
- Shares same poller instance
- Badge updates coordinated with merchant_trigger

## Technical Details

### Response Structure Evolution

**Old Structure (single mode)**:
```json
{
  "success": true,
  "systemState": {
    "notifications": {
      "unreadCount": 5,
      "items": [...]
    }
  }
}
```

**New Structure (dual notifications)**:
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
    },
    "alerts": {...},
    "userStatus": {...},
    "merchantStatus": {...}
  }
}
```

### Poller Instance Management
- **Unified Mode**: All components now initialize a single `window.systemStatePoller` instance
- **Parameter Passing**: `merchantId` is stored as a property on the poller, not part of initialization
- **Independent Badge Updates**: 
  - Customer badge updates when `notificationData.customer` is processed
  - Merchant badge updates when `notificationData.merchant` is processed
  - Both happen from same polling cycle

### Backward Compatibility
- Maintains legacy format support in `updateNotifications()` 
- If old single-structure response arrives, it's processed correctly
- Allows gradual transition if needed

## Testing Checklist

1. **Customer Notifications** ✓
   - Create new customer notification while logged in as merchant
   - Verify user notification badge updates in header_right dropdown
   - Badge should show unread count

2. **Merchant Notifications** ✓
   - Create new merchant notification while logged in
   - Verify merchant badge updates on merchant_trigger.php
   - Verify merchant badge updates on merchant_menu.php sidenav
   - Badges should stay synchronized

3. **Simultaneous Updates** ✓
   - Have multiple notifications (customer + merchant)
   - Both badges should update on same polling cycle
   - No race conditions or badge interference

4. **API Response** ✓
   - Single request returns both notification types
   - Response structure matches new format
   - Both unreadCount values present in response

5. **Badge Display** ✓
   - Badges show when unreadCount > 0
   - Badges hide when unreadCount = 0
   - Badge text shows count (capped at "99+")
   - Badge positioning correct for each component

## Files Modified
1. `html/apps/neighborhub/neighborhub.api.php` - API endpoint handler
2. `html/apps/neighborhub/js/polling.js` - Poller class and notification handling
3. `html/views/components/header/header_right.php` - Unified initialization
4. `html/views/components/header/merchant_trigger.php` - Unified initialization
5. `html/views/components/sidenav/merchant_menu.php` - Unified initialization

## Impact Summary
- ✅ **Fixed**: Customer and merchant notification badges now update from single API response
- ✅ **Simplified**: Removed mode-based routing complexity from API
- ✅ **Extensible**: Architecture supports adding more notification types (courier, etc.) without additional API calls
- ✅ **Performant**: Single polling cycle updates all badges instead of two separate polls
- ✅ **Maintainable**: Clear separation of customer and merchant notification handling in response structure
