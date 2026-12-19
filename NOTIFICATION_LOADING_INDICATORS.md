# Notification Card Loading Indicators

## Overview
Added visual loading indicators to notification cards on all notification pages (customer, merchant, courier) when AJAX buttons are clicked.

## Files Updated

### 1. Customer Notifications Page
**File:** `html/apps/neighborhub/views/pages/notifications_center.php`

**Changes:**
- Updated `markAsRead()`, `dismiss()`, and `delete()` AJAX handlers
- Added `showCardLoading()` utility function
- Added `hideCardLoading()` utility function
- Added CSS styling for `.notification-card-loader` and `.notification-loader-spinner`
- Added spinning animation

### 2. Merchant Notifications Page
**File:** `html/apps/neighborhub/views/pages/merchant/notifications_center.php`

**Changes:**
- Updated `markAsRead()`, `dismiss()`, and `delete()` AJAX handlers
- Added `showCardLoading()` utility function
- Added `hideCardLoading()` utility function
- Added CSS styling for `.notification-card-loader` and `.notification-loader-spinner`
- Added spinning animation

### 3. Courier Notifications Page
**File:** `html/apps/neighborhub/views/pages/courier/notifications_center.php`

**Changes:**
- Updated `markAsRead()`, `dismiss()`, and `delete()` AJAX handlers
- Added `showCardLoading()` utility function
- Added `hideCardLoading()` utility function
- Added CSS styling for `.notification-card-loader` and `.notification-loader-spinner`
- Added spinning animation

## Loading Indicator Behavior

### When a Button is Clicked:
1. **Show Loading State:**
   - Finds the notification card by `data-notification-id`
   - Disables all buttons on the card
   - Fades card opacity to 0.7
   - Displays a spinning hourglass icon overlay

2. **During AJAX Request:**
   - Card remains in loading state
   - Buttons are disabled (cursor not allowed)
   - Spinning icon provides visual feedback

3. **After Success/Error:**
   - Removes the loading overlay
   - Re-enables all buttons
   - Restores card opacity to 1
   - Page updates (either reloads or card is removed)

## CSS Features

```css
.notification-card-loader {
    position: absolute;      /* Overlays the entire card */
    top: 0; left: 0; right: 0; bottom: 0;
    display: flex;          /* Centered content */
    align-items: center;
    justify-content: center;
    background-color: rgba(255, 255, 255, 0.9);  /* Semi-transparent white */
    border-radius: 4px;     /* Matches card radius */
    z-index: 10;            /* Above card content */
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.notification-loader-spinner {
    animation: spin 1.5s linear infinite;  /* Continuous spinning */
    color: var(--primary-color);
}
```

## JavaScript Implementation

### showCardLoading(card)
```javascript
// 1. Find the card element
const card = document.querySelector(`[data-notification-id="${notificationId}"]`);

// 2. Disable all buttons and fade the card
card.querySelectorAll('button').forEach(btn => {
    btn.disabled = true;
    btn.style.opacity = '0.5';
});
card.style.opacity = '0.7';

// 3. Create and append loading overlay with spinner
const loader = document.createElement('div');
loader.className = 'notification-card-loader';
loader.innerHTML = `<div class="notification-loader-spinner">
    <i class="material-icons">hourglass_empty</i>
</div>`;
card.appendChild(loader);
```

### hideCardLoading(card)
```javascript
// 1. Remove the loading overlay
const loader = card.querySelector('.notification-card-loader');
if (loader) loader.remove();

// 2. Re-enable all buttons and restore opacity
card.querySelectorAll('button').forEach(btn => {
    btn.disabled = false;
    btn.style.opacity = '1';
});
card.style.opacity = '1';
```

## AJAX Handler Pattern

```javascript
markAsRead: function(notificationId) {
    const card = document.querySelector(`[data-notification-id="${notificationId}"]`);
    
    // Show loading state BEFORE AJAX call
    if (card) {
        this.showCardLoading(card);
    }

    mb.ajax({
        url: '/?api=neighborhub&action=mark_notification_read',
        type: 'POST',
        data: { notification_id: notificationId },
        
        // Success: page updates (automatically hides loading)
        success: (response) => {
            if (response.success) {
                this.loadNotifications();  // Reload notifications
            } else if (card) {
                this.hideCardLoading(card);  // Hide if manual reload needed
            }
        },
        
        // Error: hide loading and keep card visible
        error: () => {
            if (card) {
                this.hideCardLoading(card);
            }
        }
    });
}
```

## User Experience

**Before:**
- Click button on notification card
- Nothing visible for 1-2 seconds
- Card suddenly updates or disappears
- Unclear if action is processing

**After:**
- Click button on notification card
- Card immediately fades with spinning hourglass overlay
- Buttons are disabled (clear feedback)
- Action completes and card updates
- Spinner removes when done

## Browser Compatibility
- Uses Material Icons for the hourglass spinner
- Uses CSS animations (`@keyframes`)
- Uses flexbox for centering
- Works on all modern browsers (Chrome, Firefox, Safari, Edge)

## Performance
- Loading overlay is created/removed only during AJAX requests
- No continuous timers or intervals
- Minimal DOM manipulation
- CSS animation is GPU-accelerated
- Zero impact when no AJAX calls are in progress
