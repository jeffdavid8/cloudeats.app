# SystemStatePoller Header Integration - Changes Reference

## Overview of Changes

This document provides a quick reference for all changes made to integrate SystemStatePoller into header components.

---

## File 1: header_right.php

**Location:** `html/views/components/header/header_right.php`

**What Changed:**
- Added notification badge to user profile dropdown trigger
- Added "Notifications" menu item in dropdown
- Added SystemStatePoller initialization script

### Key Code Additions

**1. Notification Badge HTML (before closing `</ul>`)**
```html
<!-- Notification Badge (Badge positioning and styling) -->
<span class="user-notification-badge badge red white-text" data-notification-badge 
  style="position: absolute; right: -8px; top: -5px; font-size: 11px; font-weight: 700; 
  min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; 
  display: flex; align-items: center; justify-content: center; display: none;">
  0
</span>
```

**2. Notifications Menu Item (in user dropdown list)**
```html
<li>
  <a href="/?app=neighborhub&view=public&p=notifications_center" 
    class="user-notification-link">
    <i class="material-icons">notifications</i>
    <span>Notifications</span>
  </a>
</li>
```

**3. SystemStatePoller Initialization Script (after `</ul>`)**
```javascript
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        const userId = <?php echo $this->user->id; ?>;
        window.systemStatePoller = new SystemStatePoller('customer', userId);
        
        const originalUpdate = SystemStatePoller.prototype.updateNotifications.bind(window.systemStatePoller);
        window.systemStatePoller.updateNotifications = function(data) {
            originalUpdate(data);
            
            const userNotifCount = document.querySelector('.user-notification-count');
            if (userNotifCount && data.unreadCount) {
                userNotifCount.textContent = data.unreadCount > 99 ? '99+' : data.unreadCount;
                userNotifCount.style.display = data.unreadCount > 0 ? 'inline-block' : 'none';
            }
        };
    }
});
</script>
```

---

## File 2: merchant_trigger.php

**Location:** `html/views/components/header/merchant_trigger.php`

**What Changed:**
- Removed inline conditional badge rendering
- Replaced with always-rendered badge element using data attributes
- Updated badge styling for flexbox
- Added SystemStatePoller initialization script
- Kept server-side query for initial page load state

### Key Code Changes

**1. Badge Element (in merchant brand span, after status dot)**
```html
<!-- Merchant Notification Badge (Updated by SystemStatePoller) -->
<span class="merchant-notification-badge badge red white-text" 
  data-notification-badge data-merchant-id="<?= (int)$merchant->id ?>" 
  style="position: absolute; top: -4px; right: -3px; font-size: 11px; font-weight: 700; 
  min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; 
  display: flex; align-items: center; justify-content: center; display: none;">
  <?= min($merchantNotificationCount, 99) ?>
</span>
```

**2. Removed Conditional Rendering**
```php
// OLD (removed):
<?php if ($merchantNotificationCount > 0): ?>
  <span class="merchant-notification-badge badge red white-text">
    <?= min($merchantNotificationCount, 99) ?>
  </span>
<?php endif; ?>

// NEW (always rendered):
<span class="merchant-notification-badge badge red white-text" 
  data-notification-badge data-merchant-id="...">
  <?= min($merchantNotificationCount, 99) ?>
</span>
```

**3. SystemStatePoller Initialization Script (after component)**
```javascript
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        const merchantId = <?php echo (int)$merchant->id; ?>;
        const userId = <?php echo isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 0; ?>;
        
        if (merchantId && userId) {
            window.systemStatePoller = new SystemStatePoller('merchant', merchantId);
            
            const originalUpdate = SystemStatePoller.prototype.updateNotifications.bind(window.systemStatePoller);
            window.systemStatePoller.updateNotifications = function(data) {
                originalUpdate(data);
                
                const badge = document.querySelector('[data-notification-badge][data-merchant-id="' + merchantId + '"]');
                if (badge && data.unreadCount) {
                    badge.textContent = data.unreadCount > 99 ? '99+' : data.unreadCount;
                    badge.style.display = data.unreadCount > 0 ? 'flex' : 'none';
                } else if (badge) {
                    badge.style.display = 'none';
                }
            };
        }
    }
});
</script>
```

---

## File 3: merchant_menu.php

**Location:** `html/views/components/sidenav/merchant_menu.php`

**What Changed:**
- Removed inline conditional badge rendering
- Changed to always-rendered badge using data attributes
- Coordinated with merchant_trigger poller instance
- Added SystemStatePoller initialization script

### Key Code Changes

**1. Badge Element (in Notifications menu item)**
```html
<span class="merchant-menu-badge" 
  data-merchant-notification-count data-merchant-id="<?php echo (int)$merchantId; ?>" 
  style="font-size: 0.65rem; padding: 0.2rem 0.5rem; min-width: 20px; height: auto; 
  line-height: 1.4; text-align: center; border-radius: 10px; background-color: #d32f2f; 
  color: white; font-weight: 700; display: <?php echo $merchantNotificationCount > 0 ? 'inline-block' : 'none'; ?>;">
  <?php echo min($merchantNotificationCount, 99); ?>
</span>
```

**2. Removed Conditional Rendering**
```php
// OLD (removed):
<?php if ($merchantNotificationCount > 0): ?>
  <span class="badge red white-text">
    <?php echo $merchantNotificationCount; ?>
  </span>
<?php endif; ?>

// NEW (always rendered):
<span class="merchant-menu-badge" data-merchant-notification-count data-merchant-id="...">
  <?php echo min($merchantNotificationCount, 99); ?>
</span>
```

**3. SystemStatePoller Initialization Script (after component)**
```javascript
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        const merchantId = <?php echo (int)$merchantId; ?>;
        const userId = <?php echo isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 0; ?>;
        
        if (merchantId && userId) {
            if (!window.systemStatePoller) {
                window.systemStatePoller = new SystemStatePoller('merchant', merchantId);
            }
            
            const originalUpdate = SystemStatePoller.prototype.updateNotifications.bind(window.systemStatePoller);
            window.systemStatePoller.updateNotifications = function(data) {
                originalUpdate(data);
                
                const badge = document.querySelector('[data-merchant-notification-count][data-merchant-id="' + merchantId + '"]');
                if (badge && data.unreadCount) {
                    badge.textContent = data.unreadCount > 99 ? '99+' : data.unreadCount;
                    badge.style.display = 'inline-block';
                } else if (badge) {
                    badge.style.display = 'none';
                }
            };
        }
    }
});
</script>
```

---

## Summary of Patterns

### 1. Badge Element Pattern
All badges follow this structure:
```html
<span class="[class-name]" data-[attribute-name] data-[optional-id-attr]="[id]" 
  style="[positioning-and-styling]">
  [initial-count-value]
</span>
```

### 2. Poller Initialization Pattern
All initializations follow this pattern:
```javascript
document.addEventListener('DOMContentLoaded', function() {
    if (typeof SystemStatePoller !== 'undefined') {
        // Create or reuse poller
        const poller = new SystemStatePoller(mode, entityId);
        window.systemStatePoller = poller;
        
        // Bind update handler
        const originalUpdate = SystemStatePoller.prototype.updateNotifications.bind(poller);
        poller.updateNotifications = function(data) {
            originalUpdate(data);
            // Update badge
        };
    }
});
```

### 3. Badge Update Pattern
All badge updates follow this pattern:
```javascript
const badge = document.querySelector('[data-selector]');
if (badge && data.unreadCount) {
    badge.textContent = data.unreadCount > 99 ? '99+' : data.unreadCount;
    badge.style.display = 'flex'|'inline-block'; // show
} else if (badge) {
    badge.style.display = 'none'; // hide
}
```

---

## Data Attributes Used

| Attribute | Element | Purpose | Updated By |
|-----------|---------|---------|------------|
| `data-notification-badge` | Customer & Merchant badges | Marks elements for poller to update | SystemStatePoller |
| `data-merchant-id="[id]"` | Merchant badges | Identifies which merchant | Used for targeting |
| `data-merchant-notification-count` | Sidenav badge | Marks sidenav badge for updates | SystemStatePoller |

---

## Classes & Styling

### Badge Styling Classes
- `badge` - Base badge styling
- `red` - Red background (Material Design color)
- `white-text` - White text color
- `merchant-menu-badge` - Additional sidenav styling

### Positioning Styles

**Customer Badge (header_right):**
```css
position: absolute; 
right: -8px; 
top: -5px; 
font-size: 11px; 
font-weight: 700;
min-width: 20px; 
height: 20px; 
line-height: 20px; 
padding: 0; 
border-radius: 50%;
display: flex;
align-items: center;
justify-content: center;
```

**Merchant Header Badge (merchant_trigger):**
```css
position: absolute; 
top: -4px; 
right: -3px; 
font-size: 11px; 
font-weight: 700;
min-width: 20px; 
height: 20px; 
line-height: 20px; 
padding: 0; 
border-radius: 50%;
display: flex;
align-items: center;
justify-content: center;
```

**Merchant Sidenav Badge (merchant_menu):**
```css
font-size: 0.65rem; 
padding: 0.2rem 0.5rem; 
min-width: 20px; 
height: auto; 
line-height: 1.4; 
text-align: center; 
border-radius: 10px;
background-color: #d32f2f; 
color: white; 
font-weight: 700;
```

---

## JavaScript Dependencies

### Classes Used
- `SystemStatePoller` - Polling class from `/apps/neighborhub/js/polling.js`

### Methods Used
- `SystemStatePoller.prototype.updateNotifications()` - Handles notification data
- `document.addEventListener('DOMContentLoaded', ...)` - Wait for DOM ready
- `document.querySelector()` - Find badge elements
- `element.setAttribute()` - Set element attributes

### Assumptions
- Polling.js is loaded before initialization
- DOM is ready before script runs
- User/merchant ID is available in context

---

## Database Queries

### Initial Page Load (Server-side)
```php
$notificationStmt = $db->prepare(
    "SELECT COUNT(*) as unread_count
    FROM neighborhub_notifications
    WHERE recipient_type = 'customer'|'merchant' 
    AND recipient_id = ? 
    AND status = 'unread'"
);
$notificationStmt->execute([(int)$userId|$merchantId]);
```

### Real-time Updates (API)
```php
// In /apps/neighborhub/neighborhub.api.php
// handle_get_system_state() function
```

**API Response:**
```json
{
  "success": true,
  "data": {
    "notifications": {
      "unreadCount": 3,
      "items": [/* up to 5 recent notifications */]
    }
  }
}
```

---

## Testing Quick Links

For comprehensive testing procedures, see:
- `INTEGRATION_TEST_GUIDE.md` - Detailed testing procedures
- `SYSTEM_STATE_POLLER_INTEGRATION.md` - Architecture documentation

For manual testing, verify:
1. Badges appear on page load with correct count
2. Badges update automatically when notifications arrive
3. Badges hide when count = 0
4. Poller pauses when tab is hidden
5. No console errors

---

## Verification Commands

### PHP Syntax Check
```bash
php -l html/views/components/header/header_right.php
php -l html/views/components/header/merchant_trigger.php
php -l html/views/components/sidenav/merchant_menu.php
```

### Database Query Test
```sql
-- Check customer notifications
SELECT COUNT(*) FROM neighborhub_notifications 
WHERE recipient_type='customer' AND recipient_id=1 AND status='unread';

-- Check merchant notifications
SELECT COUNT(*) FROM neighborhub_notifications 
WHERE recipient_type='merchant' AND recipient_id=10 AND status='unread';
```

### API Endpoint Test
```bash
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=customer&entity_id=1"
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=merchant&entity_id=10"
```

---

## Related Files

- `/html/apps/neighborhub/js/polling.js` - SystemStatePoller implementation
- `/html/apps/neighborhub/neighborhub.api.php` - API endpoint (handle_get_system_state)
- `/sql/schema.sql` - Database schema (neighborhub_notifications table)
- `/html/apps/neighborhub/neighborhub.app.php` - App config (polling.js included in components)
