# Dual Notification System - Quick Reference

## The Problem ❌
Before this fix, the notification badge system had a critical architectural flaw:
- API accepted `mode` parameter: either 'merchant' OR 'customer'
- When user was logged in as merchant, only merchant notifications were fetched
- Customer notifications were never fetched in merchant mode
- Result: User notification badge never updated even when new messages arrived

## The Solution ✅
Redesigned the entire system to fetch and return BOTH notification types simultaneously:

## API Changes Summary

### Request: Before vs After

**BEFORE** (Old):
```
GET /?api=neighborhub&action=get_system_state?mode=merchant&merchant_id=456
```
Returns: Only merchant notifications

**AFTER** (New):
```
GET /?api=neighborhub&action=get_system_state?user_id=123&merchant_id=456
```
Returns: Both customer AND merchant notifications in single response

### Response: Before vs After

**BEFORE** (Old):
```json
{
  "success": true,
  "systemState": {
    "notifications": {
      "unreadCount": 3,
      "items": [...]
    }
  }
}
```

**AFTER** (New):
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

## Poller Changes Summary

### Before
```javascript
// Old: Mode-based routing
const params = {
  mode: this.mode,
  merchant_id: this.entityId   // OR user_id
};
// Only returns one type at a time
```

### After
```javascript
// New: Send both IDs, get both notification types
const params = {
  user_id: this.entityId,       // Always included
  merchant_id: this.merchantId  // Optional, if merchant
};
// Returns both customer AND merchant notifications
```

## Component Changes Summary

| Component | Before | After |
|-----------|--------|-------|
| **header_right.php** | Initialized customer-only poller | Initializes unified poller, stores merchantId |
| **merchant_trigger.php** | Overwrote customer poller | Reuses/initializes unified poller with merchantId |
| **merchant_menu.php** | Created separate merchant poller | Reuses unified poller with merchantId |

**Result**: Single shared poller instance with both user and merchant IDs

## Badge Selector Logic

### Customer Badge Selector
```javascript
// In header_right.php dropdown
[data-notification-badge]:not([data-merchant-id])
// This element has data-notification-badge but NOT data-merchant-id
```

### Merchant Badge Selector
```javascript
// In merchant_trigger.php and merchant_menu.php
[data-notification-badge][data-merchant-id]
// This element has BOTH attributes
```

## Notification Update Flow

```
API Response Received
    ↓
updateSystemState()
    ↓
updateNotifications(notificationData)
    ├─→ if (notificationData.customer)
    │       └─→ updateNotificationBadge(count, 'customer')
    │           └─→ Select: [data-notification-badge]:not([data-merchant-id])
    │               └─→ Update badge text
    │
    └─→ if (notificationData.merchant)
            └─→ updateNotificationBadge(count, 'merchant')
                └─→ Select: [data-notification-badge][data-merchant-id]
                    └─→ Update badge text
```

## Key Design Principles

1. **Single Poller Instance**: One `window.systemStatePoller` for all notifications
2. **Dual Response**: API returns both customer and merchant notifications together
3. **Independent Badges**: Each badge type uses distinct selector and updates independently
4. **Reusable Properties**: Poller stores both `entityId` (userId) and `merchantId`
5. **Transparent Updates**: Both badges update from same polling cycle without race conditions

## Polling Intervals

- **Unified Poller**: 6-8 second interval (from fastest component requirement)
- **Updates**: Both customer and merchant badges refresh every polling cycle
- **Performance**: No increase in network requests (single API call vs two)

## Files Modified

| File | Purpose |
|------|---------|
| `neighborhub.api.php` | API handler - return both notification types |
| `polling.js` | Poller - fetch and handle both notification types |
| `header_right.php` | Initialize unified poller with merchantId |
| `merchant_trigger.php` | Initialize/reuse unified poller with merchantId |
| `merchant_menu.php` | Reuse unified poller with merchantId |

## Benefits

✅ **Correct Behavior**: Both notification types update properly
✅ **Performance**: One API call instead of two (or none for missed data)
✅ **Efficiency**: Single polling cycle updates all badges
✅ **Simplicity**: Clearer code without mode-based branching
✅ **Extensibility**: Can add more notification types (courier, etc.) without changing architecture

## Migration Notes

- **Backward Compatible**: Code handles both old and new response formats
- **No Database Changes**: Schema remains unchanged
- **No Breaking Changes**: Existing notification queries still work
- **Gradual Rollout**: Can deploy without affecting other systems

## Testing Priority

1. ✅ Verify API returns both notification types in response
2. ✅ Verify customer badge updates independently
3. ✅ Verify merchant badge updates independently  
4. ✅ Verify both badges update from same polling cycle
5. ✅ Verify no race conditions or badge interference

## Common Questions

**Q: Why not keep mode parameter?**
A: Mode parameter forces API to choose one type. With both IDs, we don't need to choose - we return both.

**Q: What if user is not a merchant?**
A: `merchant_id` parameter is optional. If not provided, `notifications.merchant` will be empty.

**Q: Why separate DOM attributes for badge types?**
A: Clear semantic separation. Customer badge is in one component, merchant badges are in different components. Attributes make selectors precise.

**Q: Can I trigger a manual poll?**
A: Yes: `window.systemStatePoller.poll()`

**Q: How do I check the last state?**
A: `window.systemStatePoller.lastPolledState`

**Q: How do I stop polling?**
A: `window.systemStatePoller.stop()`

**Q: What if notifications keep disappearing?**
A: Check that `read_at` column is being updated correctly when marking notifications as read.
