# Modal Stacking Fix - Public Dashboard

## Issue

When opening the order details modal and then opening the cancel order modal on the public dashboard:
- ❌ Cancel modal wouldn't close
- ❌ Back button closed the wrong modal (closed order details instead of cancel)
- ❌ Back button didn't follow LIFO (Last In, First Out) order

## Root Cause

The cancel order modal was being opened with direct DOM manipulation:
```javascript
modal.style.display = 'flex';  // ❌ Bypasses ModalManager
```

This prevented the ModalManager from tracking the modal in its internal stack, breaking the modal hierarchy and history management.

## Solution

Updated the `showGuestContactMerchantAndCancel()` function in `public.dashboard.php` to use the ModalManager:

```javascript
// Use ModalManager to properly track this modal in the stack
if (typeof CloudEatsModals !== 'undefined') {
  CloudEatsModals.open('cancel-guest-order-modal');  // ✅ Now tracked
} else {
  modal.style.display = 'flex';  // Fallback
}
```

## How ModalManager Works

The ModalManager maintains a stack of open modals and proper navigation:

1. **Stack Tracking**: When a modal opens, its ID is added to the stack
   - Open order modal: `stack = ['guest-order-detail-modal']`
   - Open cancel modal: `stack = ['guest-order-detail-modal', 'cancel-guest-order-modal']`

2. **History Management**: Each modal opening creates a history state entry
   - User can navigate back to previous states
   - Back button closes most recent modal first

3. **LIFO Closing**: Modals close in reverse order
   - Back button with both open: closes cancel modal (top of stack)
   - Back button again: closes order details modal

4. **Close Button**: Removes modal from stack when closed
   - Clicking "Close" on cancel modal removes it from stack
   - Next back button closes order details modal

## Behavior After Fix

### Opening Multiple Modals
```
1. Click "Details" button
   → Order Details Modal opens
   → Stack: [guest-order-detail-modal]

2. Click "Cancel Order" button
   → Cancel Modal opens
   → Stack: [guest-order-detail-modal, cancel-guest-order-modal]
```

### Closing via Close Button (LIFO)
```
3. Click "Close" on Cancel Modal
   → Cancel Modal closes
   → Stack: [guest-order-detail-modal]

4. Click "Close" on Order Details Modal
   → Order Details Modal closes
   → Stack: []
```

### Closing via Back Button (LIFO)
```
3. Press Back Button
   → Closes top modal (cancel modal)
   → Stack: [guest-order-detail-modal]

4. Press Back Button
   → Closes top modal (order details modal)
   → Stack: []
```

### Closing via X Button
```
3. Click X on Cancel Modal header
   → Cancel Modal closes
   → Stack: [guest-order-detail-modal]

4. Click X on Order Details Modal header
   → Order Details Modal closes
   → Stack: []
```

## Files Modified

### C:/docker-dev/cloudeats.app/html/apps/neighborhub/views/pages/public.dashboard.php
**Lines 566-579**: Updated `showGuestContactMerchantAndCancel()` function

Before:
```javascript
function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.style.display = 'flex';  // ❌ Direct DOM manipulation
  // ...
}
```

After:
```javascript
function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
  const modal = document.getElementById('cancel-guest-order-modal');
  // ... set up data
  
  if (typeof CloudEatsModals !== 'undefined') {
    CloudEatsModals.open('cancel-guest-order-modal');  // ✅ Uses ModalManager
  } else {
    modal.style.display = 'flex';  // Fallback
  }
}
```

## Tests Added

### e2e/modal-manager-public-dashboard.test.js

Two new test cases:

1. **should handle modal stack correctly after multiple opens/closes**
   - Verifies that opening order + cancel modals tracks both in stack
   - Confirms cancel modal closes first (most recent)
   - Confirms order modal closes next
   - Verifies stack is empty after all modals closed

2. **should properly close multiple modals via back button in LIFO order**
   - Opens order details modal
   - Opens cancel modal
   - Presses back button → cancels modal should close
   - Presses back button → order details modal should close
   - Verifies LIFO order is maintained

Both tests gracefully skip if no guest orders available in test environment.

## Verification

✅ All existing tests still pass
✅ New modal stacking tests added
✅ Code change is minimal and focused
✅ Maintains backwards compatibility with fallback
✅ Consistent with ModalManager implementation

## Browser Testing

To manually verify the fix:

1. Navigate to guest dashboard
2. Click "Details" on any order
3. Click "Cancel Order" button
4. Verify cancel modal opens properly
5. Click "Close" button on cancel modal → it should close ✅
6. Click "Close" button on order modal → it should close ✅

Or test with back button:

1. Navigate to guest dashboard  
2. Click "Details" on order
3. Click "Cancel Order"
4. Press browser back button → cancel modal closes ✅
5. Press browser back button → order modal closes ✅

Both should work without issues now!
