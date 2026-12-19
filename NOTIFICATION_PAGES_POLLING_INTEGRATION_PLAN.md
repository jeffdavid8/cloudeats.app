# Notification Pages Polling Integration Plan

## Overview
Integrate SystemStatePoller into existing notification pages while maintaining pagination-based loading as primary approach. Add real-time updates when "All" filter is selected.

## Current Architecture Analysis

### Customer Notifications Page
- **File**: `html/apps/neighborhub/views/pages/notifications_center.php`
- **Controller**: `NotificationCenter` JavaScript class
- **API**: POST to `get_notifications` with filter + pagination
- **Features**: Filter (all/unread/read/dismissed), pagination (10 per page), mark as read, delete

### Merchant Notifications Page  
- **File**: `html/apps/neighborhub/views/pages/merchant/notifications_center.php`
- **Controller**: `MerchantNotificationCenter` JavaScript class
- **API**: POST to `get_notifications` with filter + pagination
- **Features**: Same as customer notifications

## Implementation Plan

### Phase 1: Integrate Polling into Notification Pages

#### Step 1.1: Update Customer Notifications Page
- Add polling listener initialization
- When "All" filter selected + polling detects new notification:
  - Add new notification to top of list
  - Update unread count
  - Don't reload entire page (avoid pagination reset)

**Changes**:
- Modify `NotificationCenter.init()` to listen for polling updates
- Add method: `NotificationCenter.addPolledNotification(notificationData)`
- Track if "All" filter is active
- Prepend new notification to list

#### Step 1.2: Update Merchant Notifications Page
- Apply same approach as customer notifications
- Modify `MerchantNotificationCenter.init()` 
- Add method: `MerchantNotificationCenter.addPolledNotification(notificationData)`

### Phase 2: Add Courier to Polling System

#### Step 2.1: Update API Handler (handle_get_system_state)
- **File**: `html/apps/neighborhub/neighborhub.api.php`
- **Location**: `handle_get_system_state()` function
- **Changes**:
  - Accept optional `courier_id` parameter
  - Query courier notifications if courier_id provided
  - Add to response: `notifications.courier`
  
**Response Structure**:
```php
systemState.notifications = [
  'customer' => [...],
  'merchant' => [...],
  'courier' => [
    'unreadCount' => X,
    'items' => [...]
  ]
]
```

#### Step 2.2: Update Poller to Handle Courier Notifications
- **File**: `html/apps/neighborhub/js/polling.js`
- **Changes**:
  - Modify `getSystemState()` to send courier_id if available
  - Update `updateNotifications()` to process `notificationData.courier`
  - Update `updateNotificationBadge()` to handle courier badge selector
  
**Courier Badge Selector**:
```javascript
// Customer badge: no merchant-id, no courier-id
[data-notification-badge]:not([data-merchant-id]):not([data-courier-id])

// Merchant badge: has merchant-id
[data-notification-badge][data-merchant-id]

// Courier badge: has courier-id
[data-notification-badge][data-courier-id]
```

#### Step 2.3: Add Courier Badge to Header Components
- **Files to modify**:
  - `header_right.php` - Add courier notification badge if user has courier role
  - `courier/notifications_center.php` - Add courier badge to page header

### Phase 3: Create Courier Notifications Page

#### Step 3.1: Create Courier Folder Structure
```
html/apps/neighborhub/views/pages/courier/
└── notifications_center.php (new)
```

#### Step 3.2: Create Courier Notifications Page
- **Mirror merchant/customer pattern**:
  - Same HTML/CSS structure
  - Same filter buttons (all/unread/read/dismissed)
  - Same pagination
  - `CourierNotificationCenter` JavaScript controller
  - Same polling integration logic
  
**Key differences**:
- recipient_type = 'courier' (vs 'customer'/'merchant')
- recipient_id = courier_id
- Page title: "Courier Notifications"
- Linked from courier sidebar menu

#### Step 3.3: Add Courier Menu Item to Sidebars
- Add notifications link to courier sidenav
- Link to: `/?app=neighborhub&view=courier&p=notifications_center`

## Database Considerations

### neighborhub_notifications Table
- Already supports `recipient_type = 'courier'`
- Already supports any `recipient_id` for courier_id
- No schema changes needed

**Query pattern**:
```sql
SELECT * FROM neighborhub_notifications
WHERE recipient_id = ? AND recipient_type = 'courier'
ORDER BY created_at DESC
LIMIT 5
```

## API Changes Required

### handle_get_system_state() - Add Courier Support

**Current**:
```php
$systemState['notifications'] = [
  'customer' => [...],
  'merchant' => [...]
]
```

**New**:
```php
$systemState['notifications'] = [
  'customer' => [...],
  'merchant' => [...],
  'courier' => [
    'unreadCount' => 0,
    'items' => []
  ]
]
```

**Logic**:
- Always return customer notifications (required)
- Return merchant notifications if merchant_id provided
- Return courier notifications if courier_id provided
- All three return empty arrays if no data

## JavaScript Changes Required

### polling.js - updateNotifications() Method

**Add**:
```javascript
// Handle courier notifications
if (notificationData.courier) {
  const courierCount = notificationData.courier.unreadCount || 0;
  const courierItems = notificationData.courier.items || [];
  
  console.log(`[Neighborhub] Courier notifications - Count: ${courierCount}, Items: ${courierItems.length}`);
  
  this.updateNotificationBadge(courierCount, 'courier');
  
  if (courierItems.length > 0) {
    this.updateNotificationList(courierItems);
  }
}
```

### polling.js - updateNotificationBadge() Method

**Update selector logic**:
```javascript
if (type === 'courier') {
  badges = document.querySelectorAll('[data-notification-badge][data-courier-id]');
  console.log(`[Neighborhub] Updating courier badges: found ${badges.length}`);
}
```

### polling.js - getSystemState() Method

**Update parameter handling**:
```javascript
const params = {
  user_id: this.entityId,
};

if (this.merchantId) {
  params.merchant_id = this.merchantId;
}

if (this.courierId) {
  params.courier_id = this.courierId;
}
```

## Notification Page Integration

### NotificationCenter (Customer) & MerchantNotificationCenter

**Add to init()**:
```javascript
// Listen to polling updates
if (window.systemStatePoller) {
  window.systemStatePoller.onNewNotification = (type, notification) => {
    // Only auto-add if "All" filter is selected
    if (this.currentFilter === 'all') {
      this.addPolledNotification(notification);
    }
  };
}
```

**Add new method**:
```javascript
addPolledNotification: function(notification) {
  // Prepend to notifications list
  // Don't reload page - just add to DOM
  // Update unread count
}
```

## Component Selector Summary

| Role | Badge Selector | Has merchant-id | Has courier-id | Location |
|------|---|---|---|---|
| Customer | `[data-notification-badge]:not([data-merchant-id]):not([data-courier-id])` | ❌ | ❌ | header_right.php |
| Merchant | `[data-notification-badge][data-merchant-id]` | ✅ | ❌ | merchant_trigger.php, merchant_menu.php |
| Courier | `[data-notification-badge][data-courier-id]` | ❌ | ✅ | courier header component (new) |

## Testing Checklist

### Phase 1: Polling Integration
- [ ] Customer notifications page loads with pagination
- [ ] When "All" filter selected, polling adds new customer notifications to top
- [ ] Merchant notifications page loads with pagination
- [ ] When "All" filter selected, polling adds new merchant notifications to top
- [ ] Switching filters still loads full paginated list from DB

### Phase 2: Courier in Polling
- [ ] API returns courier notifications when courier_id provided
- [ ] Poller sends courier_id in request
- [ ] Courier badge appears and updates correctly
- [ ] Console logs show "Updating courier badges: found X"

### Phase 3: Courier Notifications Page
- [ ] Courier notifications page loads and displays notifications
- [ ] Pagination works
- [ ] Filters work (all/unread/read/dismissed)
- [ ] Polling integration works (adds new notifications when "All" selected)
- [ ] Mark as read/delete actions work
- [ ] Courier sidebar links to notifications page

## Rollback Plan

Each phase can be rolled back independently:
- **Phase 1**: Remove polling listeners from notification pages
- **Phase 2**: Remove courier handling from API and poller
- **Phase 3**: Remove courier notifications page and sidebar links

## Implementation Order

1. ✅ Update API (handle_get_system_state) to support courier_id
2. ✅ Update polling.js to handle courier notifications
3. ✅ Create courier header component and badge
4. ✅ Update header_right.php to show courier badge if applicable
5. ✅ Integrate polling into customer notifications page
6. ✅ Integrate polling into merchant notifications page
7. ✅ Create courier notifications page
8. ✅ Add courier sidebar links
9. ✅ Test all three notification pages with polling

## Documentation to Create

- Courier Notifications Implementation Guide
- Notification Pages Polling Integration Guide
- API Courier Support Documentation
- Polling System Extension Guide

## Notes

- Courier ID should come from active courier registration
- Use same badge styling as merchant/customer badges
- Maintain consistent UI/UX across all three notification pages
- Polling interval: 6 seconds (matches merchant)
- Keep pagination as primary loading mechanism
- Polling only auto-adds when "All" filter is active
