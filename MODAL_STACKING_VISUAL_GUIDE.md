# Modal Stacking Bug Fix - Visual Guide

## The Problem

```
BEFORE FIX
==========

User Actions:                Modal Stack:              Back Button Behavior:
1. Click "Details"           [order-modal]             ✅ Closes order modal
   
2. Click "Cancel Order"      [order-modal]             ❌ WRONG!
                             cancel-modal NOT tracked
                                                       Closes order modal
                                                       (should close cancel)
                             
3. Click "Close" button      [order-modal]             ❌ Cancel modal
   on cancel modal           (never closed)            doesn't close!
                                                       stuck on page
```

## The Solution

```
AFTER FIX
=========

User Actions:                Modal Stack:              Back Button Behavior:
1. Click "Details"           [order-modal]             ✅ Closes order modal
   
2. Click "Cancel Order"      [order-modal,             ✅ CORRECT!
                              cancel-modal]            
                                                       Closes cancel modal
                                                       (most recent)
                             
3. Click "Close" button      [order-modal]             ✅ Closes order modal
   on cancel modal           (properly tracked         
                             & removed)               
```

## Stack Visualization

```
SCENARIO: Multiple Modals Open

Time →

Initial state:
  Stack: [ ]

After clicking "Details":
  Stack: [ guest-order-detail-modal ]
  
After clicking "Cancel Order":
  Stack: [ guest-order-detail-modal, cancel-guest-order-modal ]
           ↑ Bottom                   ↑ Top (Most Recent)

Pressing back button:
  Stack: [ guest-order-detail-modal ]
           ↑ Top now

Pressing back button again:
  Stack: [ ]

This is LIFO (Last In, First Out) order ✅
```

## Code Change

```diff
function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.dataset.orderId = orderId;
  $('#cancel-order-number', modal).text(orderNumber);
  modal.dataset.trackingToken = trackingToken;
  
- modal.style.display = 'flex';
+ // Use ModalManager to properly track this modal in the stack
+ if (typeof CloudEatsModals !== 'undefined') {
+   CloudEatsModals.open('cancel-guest-order-modal');
+ } else {
+   modal.style.display = 'flex';  // Fallback for older browsers
+ }
}
```

## Impact

| Aspect | Before | After |
|--------|--------|-------|
| Cancel modal tracking | ❌ Not tracked | ✅ Tracked in stack |
| Close button | ❌ Doesn't work | ✅ Works properly |
| Back button (single) | ✅ Works | ✅ Works |
| Back button (multiple) | ❌ Wrong order | ✅ LIFO order |
| X button | ❌ Doesn't work | ✅ Works properly |
| Modal stacking | ❌ Broken | ✅ Proper hierarchy |
| History management | ❌ Broken | ✅ Full support |

## User Experience

**Before Fix:**
- User opens order, clicks "Cancel Order"
- Cancel modal appears
- User clicks "Close" → nothing happens 😞
- User is frustrated

**After Fix:**
- User opens order, clicks "Cancel Order"
- Cancel modal appears  
- User clicks "Close" → modal closes 😊
- User can then close order modal
- Or use back button to close both in sequence
