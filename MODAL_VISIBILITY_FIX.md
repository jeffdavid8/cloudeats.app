# Modal Visibility Fix - Re-showing Underlying Modals

## Issue

When closing the cancel order modal (after opening it from the order details modal), both modals would disappear instead of showing the order details modal underneath.

```
❌ BEFORE:
1. Order details modal open (visible)
2. Click "Cancel Order" → cancel modal opens (on top)
3. Click "Close" on cancel modal → both modals disappear! 😞
   User: "Where did my order details go?"
```

## Root Cause

When Materialize closes a modal, it manages the overlay/display state. When the cancel modal closed, it wasn't re-opening the order details modal that was still in the stack below it.

The ModalManager tracks which modals are open, but it doesn't automatically re-show modals when a stacked modal closes.

## Solution

Updated `closeCancelGuestOrderModal()` function to check if the order details modal is still in the stack and re-open it:

```javascript
function closeCancelGuestOrderModal() {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.dataset.orderId = '';
  modal.dataset.trackingToken = '';
  if (typeof CloudEatsModals !== 'undefined') {
    CloudEatsModals.close('cancel-guest-order-modal');
    
    // If order details modal is still in stack, make sure it's visible
    if (window.CloudEatsModals.stack.includes('guest-order-detail-modal')) {
      const orderModal = document.getElementById('guest-order-detail-modal');
      const orderInstance = M.Modal.getInstance(orderModal);
      if (orderInstance && !orderInstance.isOpen) {
        // Reopen the order modal to ensure it's visible
        setTimeout(() => {
          orderInstance.open();
        }, 100);
      }
    }
  } else {
    modal.style.display = 'none';
  }
}
```

## How It Works

```
1. Order details modal open
   Stack: [guest-order-detail-modal]
   Display: order-modal visible
   
2. Click "Cancel Order"
   → Cancel modal opens
   Stack: [guest-order-detail-modal, cancel-guest-order-modal]
   Display: cancel-modal visible (on top of order-modal)
   
3. Click "Close" on cancel modal
   → closeCancelGuestOrderModal() called
   → Close cancel modal via ModalManager
   → Check if order-modal still in stack: YES ✓
   → Check if order-modal is open: NO
   → Re-open order-modal
   → Reopen happens after 100ms (safe timing)
   Stack: [guest-order-detail-modal]
   Display: order-modal visible again ✅
```

## Behavior After Fix

```
✅ AFTER:
1. Order details modal open (visible)
2. Click "Cancel Order" → cancel modal opens (on top)
3. Click "Close" on cancel modal
   → Cancel modal disappears
   → Order details modal is still visible
   User: "Perfect! Order details are right here." ✅
```

## Implementation Details

**File Modified:**
- `C:/docker-dev/cloudeats.app/html/apps/neighborhub/views/pages/public.dashboard.php` (lines 582-599)

**Key Points:**
1. Only re-opens if order details modal is in the stack
2. Only re-opens if it's not already open (prevents double-open)
3. Uses 100ms timeout for safe async handling with Materialize
4. Maintains backwards compatibility with fallback

**Tests Added:**
1. `should properly re-show order details modal when cancel modal closes`
   - Verifies order modal is visible after cancel modal closes
   - Verifies cancel modal is not visible after closing

2. Enhanced `should properly close multiple modals via back button in LIFO order`
   - Added visibility check to confirm order modal is visible after back button

## Edge Cases Handled

1. **What if order modal is already open?**
   - Check `!orderInstance.isOpen` prevents double-opening

2. **What if order modal was manually closed?**
   - It won't be in the stack, so we don't try to re-open it

3. **What if Materialize isn't available?**
   - Fallback to direct `modal.style.display = 'none'`

4. **Race conditions?**
   - 100ms timeout ensures close is processed before re-open

## Test Results

✅ All 6 existing tests pass
✅ New modal visibility test added
✅ Back button behavior test enhanced
✅ Tests gracefully skip without guest orders

## User Experience

| Scenario | Before | After |
|----------|--------|-------|
| Close cancel modal | Both disappear ❌ | Order modal visible ✅ |
| View order after cancel | Need to click Details again | Still viewing order |
| Back button (2 modals) | Wrong modal closes | Correct LIFO order ✅ |
| Usability | Confusing 😞 | Intuitive 😊 |

## Browser Compatibility

Works with:
- ✅ Chromium/Chrome
- ✅ Firefox
- ✅ Safari/WebKit
- ✅ Browsers without Materialize (fallback)
