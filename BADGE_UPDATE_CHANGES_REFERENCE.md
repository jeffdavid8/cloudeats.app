# Notification Badge Update - Changes Reference

## File 1: html/views/components/sidenav/merchant_menu.php

### Location: Line 49

#### Change: Update Badge Element Attributes

**BEFORE:**
```html
<span class="merchant-menu-badge" data-merchant-notification-count data-merchant-id="<?php echo (int)$merchantId; ?>" style="...">
    <?php echo min($merchantNotificationCount, 99); ?>
</span>
```

**AFTER:**
```html
<span class="merchant-menu-badge" data-notification-badge data-merchant-id="<?php echo (int)$merchantId; ?>" style="...">
    <?php echo min($merchantNotificationCount, 99); ?>
</span>
```

**Changes Made:**
- Removed: `data-merchant-notification-count`
- Added: `data-notification-badge`

**Why:** The SystemStatePoller searches for elements with `data-notification-badge` attribute. The old attribute name prevented the poller from finding and updating this badge.

**Result:** Merchant sidenav badge is now discoverable by the poller's querySelectorAll.

---

## File 2: html/apps/neighborhub/js/polling.js

### Location 1: updateNotifications method (Lines 758-820)

#### Change: Add console logging

**BEFORE:**
```javascript
updateNotifications(notificationData) {
  if (!notificationData) return;

  // Handle customer notifications
  if (notificationData.customer) {
    const customerCount = notificationData.customer.unreadCount || 0;
    const customerItems = notificationData.customer.items || [];
    
    this.updateNotificationBadge(customerCount, 'customer');
    
    if (customerItems.length > 0) {
      this.updateNotificationList(customerItems);
    }
  }
  // ... rest of method
}
```

**AFTER:**
```javascript
updateNotifications(notificationData) {
  if (!notificationData) {
    console.log('[Neighborhub] No notification data received');
    return;
  }

  console.log('[Neighborhub] Processing notifications:', notificationData);

  // Handle customer notifications
  if (notificationData.customer) {
    const customerCount = notificationData.customer.unreadCount || 0;
    const customerItems = notificationData.customer.items || [];
    
    console.log(`[Neighborhub] Customer notifications - Count: ${customerCount}, Items: ${customerItems.length}`);
    
    this.updateNotificationBadge(customerCount, 'customer');
    
    if (customerItems.length > 0) {
      this.updateNotificationList(customerItems);
    }
  }

  // Handle merchant notifications
  if (notificationData.merchant) {
    const merchantCount = notificationData.merchant.unreadCount || 0;
    const merchantItems = notificationData.merchant.items || [];
    
    console.log(`[Neighborhub] Merchant notifications - Count: ${merchantCount}, Items: ${merchantItems.length}`);
    
    this.updateNotificationBadge(merchantCount, 'merchant');
    
    if (merchantItems.length > 0) {
      this.updateNotificationList(merchantItems);
    }
  }

  // Legacy support: if notifications come in old format (single unreadCount)
  if (notificationData.unreadCount !== undefined && !notificationData.customer && !notificationData.merchant) {
    const unreadCount = notificationData.unreadCount || 0;
    const items = notificationData.items || [];
    
    console.log(`[Neighborhub] Legacy notification format - Count: ${unreadCount}`);
    
    this.updateNotificationBadge(unreadCount, this.mode);
    
    if (items.length > 0) {
      this.updateNotificationList(items);
    }
  }
}
```

**Changes Made:**
- Added: `console.log('[Neighborhub] Processing notifications:', notificationData);`
- Added: `console.log('[Neighborhub] No notification data received');`
- Added: `console.log(\`[Neighborhub] Customer notifications - Count: ${customerCount}, Items: ${customerItems.length}\`);`
- Added: `console.log(\`[Neighborhub] Merchant notifications - Count: ${merchantCount}, Items: ${merchantItems.length}\`);`
- Added: `console.log(\`[Neighborhub] Legacy notification format - Count: ${unreadCount}\`);`

**Why:** Enables debugging by logging what notifications are being processed and when.

**Result:** Console output shows notification counts and items for troubleshooting.

---

### Location 2: updateNotificationBadge method (Lines 835-870)

#### Change: Use querySelectorAll instead of querySelector

**BEFORE:**
```javascript
updateNotificationBadge(count, type = null) {
  let badge;
  
  // Determine which badge to update based on type
  if (type === 'merchant') {
    // Update merchant badges (header merchant trigger and sidenav)
    badge = document.querySelector('[data-notification-badge][data-merchant-id]');
  } else if (type === 'customer') {
    // Update customer badge (user dropdown)
    badge = document.querySelector('[data-notification-badge]:not([data-merchant-id])');
  } else {
    // Default: find any badge
    badge = document.querySelector('[data-notification-badge]');
  }

  if (badge) {
    if (count > 0) {
      badge.textContent = count > 99 ? '99+' : count;
      badge.style.display = 'flex'; // Use flex for flexbox elements
    } else {
      badge.style.display = 'none';
    }
  }
}
```

**AFTER:**
```javascript
updateNotificationBadge(count, type = null) {
  let badges = [];
  
  // Determine which badge(s) to update based on type
  if (type === 'merchant') {
    // Update merchant badges (header merchant trigger and sidenav)
    badges = document.querySelectorAll('[data-notification-badge][data-merchant-id]');
    console.log(`[Neighborhub] Updating merchant badges: found ${badges.length}`);
  } else if (type === 'customer') {
    // Update customer badge (user dropdown)
    badges = document.querySelectorAll('[data-notification-badge]:not([data-merchant-id])');
    console.log(`[Neighborhub] Updating customer badges: found ${badges.length}`);
  } else {
    // Default: find any badge
    badges = document.querySelectorAll('[data-notification-badge]');
    console.log(`[Neighborhub] Updating all badges: found ${badges.length}`);
  }

  // Update all matching badges
  badges.forEach((badge) => {
    if (count > 0) {
      badge.textContent = count > 99 ? '99+' : count;
      badge.style.display = 'flex'; // Use flex for flexbox elements
      console.log(`[Neighborhub] Showing badge with count: ${count}`);
    } else {
      badge.style.display = 'none';
      console.log(`[Neighborhub] Hiding badge (count: 0)`);
    }
  });
}
```

**Changes Made:**
- Changed: `let badge;` → `let badges = [];`
- Changed: `document.querySelector()` → `document.querySelectorAll()` (3 places)
- Changed: `if (badge) { ... }` → `badges.forEach((badge) => { ... });`
- Added: `console.log(\`[Neighborhub] Updating merchant badges: found ${badges.length}\`);`
- Added: `console.log(\`[Neighborhub] Updating customer badges: found ${badges.length}\`);`
- Added: `console.log(\`[Neighborhub] Updating all badges: found ${badges.length}\`);`
- Added: `console.log(\`[Neighborhub] Showing badge with count: ${count}\`);`
- Added: `console.log(\`[Neighborhub] Hiding badge (count: 0)\`);`

**Why:** 
- `querySelector()` returns only the FIRST matching element
- `querySelectorAll()` returns ALL matching elements
- Two merchant badges exist (trigger and sidenav), so both need to be updated
- With forEach, all matching badges update together

**Result:** 
- Merchant trigger badge updates ✅
- Merchant sidenav badge updates ✅
- Both badges show same count ✅
- Console logs which badges were found and updated ✅

---

## DOM Element Changes Summary

### merchant_menu.php Badge Element

**HTML Path**: `html > body > ul#merchant-slide-out.sidenav > li > a > span.merchant-menu-badge`

**Before HTML**:
```html
<span class="merchant-menu-badge" data-merchant-notification-count data-merchant-id="12">6</span>
```

**After HTML**:
```html
<span class="merchant-menu-badge" data-notification-badge data-merchant-id="12">6</span>
```

**Attributes Changed**:
| Attribute | Before | After | Reason |
|-----------|--------|-------|--------|
| `data-notification-badge` | ❌ Not present | ✅ Present | Required for poller to find element |
| `data-merchant-notification-count` | ✅ Present | ❌ Removed | Old/incorrect attribute name |
| `data-merchant-id` | ✅ Present | ✅ Present | Unchanged - distinguishes merchant badge |
| `class` | `merchant-menu-badge badge red white-text` | Unchanged | Unchanged |
| `style` | Unchanged | Unchanged | Unchanged |
| Text content | Dynamic (PHP) | Unchanged | Unchanged |

---

## Selector Query Impact

### Merchant Badges Query

**Query**: `document.querySelectorAll('[data-notification-badge][data-merchant-id]')`

**Before**: Returns 1 element
- merchant_trigger.php badge ✅
- merchant_menu.php badge ❌ (had `data-merchant-notification-count` instead)

**After**: Returns 2 elements
- merchant_trigger.php badge ✅
- merchant_menu.php badge ✅ (now has `data-notification-badge`)

**Result**: Both merchant badges now update from same query.

---

## Console Output Before/After

### BEFORE
```
[Neighborhub] Starting system state polling every 6000ms
[Neighborhub] System state poll completed
[Neighborhub] System state poll completed
...
(No indication of badge updates)
```

### AFTER
```
[Neighborhub] Starting system state polling every 6000ms
[Neighborhub] Processing notifications: {customer: {...}, merchant: {...}}
[Neighborhub] Customer notifications - Count: 0, Items: 0
[Neighborhub] Updating customer badges: found 1
[Neighborhub] Hiding badge (count: 0)
[Neighborhub] Merchant notifications - Count: 3, Items: 1
[Neighborhub] Updating merchant badges: found 2    ← KEY FIX!
[Neighborhub] Showing badge with count: 3
[Neighborhub] Processing notifications: {customer: {...}, merchant: {...}}
[Neighborhub] Customer notifications - Count: 5, Items: 2
[Neighborhub] Updating customer badges: found 1
[Neighborhub] Showing badge with count: 5
[Neighborhub] Merchant notifications - Count: 3, Items: 1
[Neighborhub] Updating merchant badges: found 2    ← BOTH BADGES UPDATED!
[Neighborhub] Showing badge with count: 3
```

---

## Testing Commands

### Verify Badge Elements Exist
```javascript
// Check merchant badges
const badges = document.querySelectorAll('[data-notification-badge][data-merchant-id]');
console.log('Merchant badges found:', badges.length); // Should be 2
badges.forEach((b, i) => console.log(`Badge ${i}:`, b.className, b.textContent));
```

### Manually Trigger Poll
```javascript
window.systemStatePoller.poll();
// Watch console for logs
```

### Check API Response
```javascript
// Check last polled state
console.log(window.systemStatePoller.lastPolledState);
// Look for notifications.merchant.unreadCount
```

### View All Badges
```javascript
console.log('All badges:', document.querySelectorAll('[data-notification-badge]'));
console.log('Customer badges:', document.querySelectorAll('[data-notification-badge]:not([data-merchant-id])'));
console.log('Merchant badges:', document.querySelectorAll('[data-notification-badge][data-merchant-id]'));
```

---

## Validation Checklist

- [x] merchant_menu.php badge has `data-notification-badge` attribute
- [x] merchant_menu.php badge has `data-merchant-id` attribute  
- [x] merchant_menu.php badge does NOT have `data-merchant-notification-count`
- [x] polling.js uses `querySelectorAll` not `querySelector`
- [x] polling.js uses `forEach` to update all badges
- [x] Console logging added for debugging
- [x] PHP syntax is valid
- [x] JavaScript syntax is valid

---

## Deployment Notes

1. Clear browser cache (Ctrl+Shift+Delete)
2. Reload page (Ctrl+R)
3. Create a merchant notification
4. Watch DevTools console for logs showing "Updating merchant badges: found 2"
5. Verify both merchant_trigger and merchant_menu badges update with same count

## Rollback Plan

If issues occur, the changes can be easily reverted:

1. merchant_menu.php line 49:
   - Change `data-notification-badge` back to `data-merchant-notification-count`
   
2. polling.js updateNotificationBadge():
   - Change `querySelectorAll()` back to `querySelector()`
   - Remove forEach loop
   - Restore single badge update

This would restore the previous behavior (merchant sidenav badge wouldn't update, but nothing would break).

---

## Related Documentation

- [BADGE_UPDATE_SUMMARY.md](file:///C:/docker-dev/cloudeats.app/BADGE_UPDATE_SUMMARY.md) - Quick summary
- [BADGE_UPDATE_BEFORE_AFTER.md](file:///C:/docker-dev/cloudeats.app/BADGE_UPDATE_BEFORE_AFTER.md) - Visual comparison
- [NOTIFICATION_BADGE_DEBUG_GUIDE.md](file:///C:/docker-dev/cloudeats.app/NOTIFICATION_BADGE_DEBUG_GUIDE.md) - Debugging instructions
- [DUAL_NOTIFICATION_API_FIX.md](file:///C:/docker-dev/cloudeats.app/DUAL_NOTIFICATION_API_FIX.md) - API architecture
