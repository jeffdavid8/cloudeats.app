# Modal Stacking - Complete Fix

## Problem Identified

When closing a modal in a stacked modal scenario:
1. Order details modal open
2. Cancel modal open (on top)
3. Click "Close" on cancel modal
4. **BUG:** Both modals get `display: none` applied ❌

The order details modal should remain visible.

## Root Cause Analysis

Materialize CSS's modal system applies `display: none` to ALL modals when any modal closes, regardless of whether they're in the modal stack. This is because:

1. Materialize manages a single overlay for all modals
2. When closing a modal, it hides the overlay
3. The overlay hiding also hides all modals beneath it
4. No automatic re-opening of remaining modals

## Solution Implemented

Fixed the `ModalManager.close()` method to handle modal stacking properly:

```javascript
close(modalId) {
  const el = document.getElementById(modalId);
  if (!el) return;

  const instance = M.Modal.getInstance(el);
  if (instance && instance.isOpen) {
    // Before closing, store which modals are still in stack
    const modalIndex = this.stack.indexOf(modalId);
    const stackAfterClose = this.stack.slice(0, modalIndex);
    
    instance.close();
    
    // After close, if there are modals still in stack, re-open the top one
    if (stackAfterClose.length > 0) {
      const nextModalId = stackAfterClose[stackAfterClose.length - 1];
      const nextModalEl = document.getElementById(nextModalId);
      if (nextModalEl) {
        const nextInstance = M.Modal.getInstance(nextModalEl);
        if (nextInstance) {
          // Re-open the next modal in stack with a small delay
          setTimeout(() => {
            if (!nextInstance.isOpen) {
              nextInstance.open();
            }
          }, 50);
        }
      }
    }
  }
}
```

## How It Works

```
Scenario: Close cancel modal with order modal underneath

1. Modal Stack: [order-modal, cancel-modal]
   
2. User clicks "Close" on cancel modal
   → closeCancelGuestOrderModal() called
   → CloudEatsModals.close('cancel-guest-order-modal') called
   
3. ModalManager.close() does:
   a) Calculate modalIndex = 1 (position of cancel-modal)
   b) Calculate stackAfterClose = [order-modal] (modals before it)
   c) Close the cancel modal via Materialize
      → Materialize applies display: none to all modals
      → Overlay is hidden
   d) Check if stackAfterClose has modals: YES (has order-modal)
   e) Get the top modal in stack: order-modal
   f) Schedule re-open with 50ms delay
      → setTimeout(() => { orderInstance.open() }, 50)
   
4. After 50ms:
   g) Re-open order-modal
      → Overlay is shown again
      → Order modal is visible
      
5. User sees order modal visible ✅
```

## Why 50ms Delay?

The 50ms delay is crucial because:
- Materialize needs time to fully process the close
- The overlay needs time to be hidden
- Prevents race conditions with modal state
- Allows smooth transition instead of flickering

## Simplified Close Functions

The public dashboard close functions are now simplified since ModalManager handles everything:

**closeCancelGuestOrderModal():**
```javascript
function closeCancelGuestOrderModal() {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.dataset.orderId = '';
  modal.dataset.trackingToken = '';
  if (typeof CloudEatsModals !== 'undefined') {
    // ModalManager.close() automatically re-opens next modal in stack
    CloudEatsModals.close('cancel-guest-order-modal');
  } else {
    modal.style.display = 'none';  // Fallback
  }
}
```

**closeGuestOrderDetailModal():**
```javascript
function closeGuestOrderDetailModal() {
  window.guestCurrentDetailOrderId = null;
  if (typeof CloudEatsModals !== 'undefined') {
    // ModalManager.close() handles modal stacking
    CloudEatsModals.close('guest-order-detail-modal');
  } else {
    document.getElementById('guest-order-detail-modal').style.display = 'none';  // Fallback
  }
}
```

## Behavior After Fix

```
✅ FIXED:
Step 1: Order details modal open (visible)
   Stack: [order-modal]
   Display: order-modal visible

Step 2: Click "Cancel Order" button
   Stack: [order-modal, cancel-modal]
   Display: cancel-modal visible (on top)

Step 3: Click "Close" on cancel modal
   - Close cancel modal
   - Materialize applies display: none
   - ModalManager re-opens order-modal after 50ms
   Stack: [order-modal]
   Display: order-modal visible ✅

Step 4: Click "Close" on order modal
   Stack: []
   Display: nothing (all modals closed)
```

## Edge Cases Handled

1. **Single modal close (no stack):**
   - `stackAfterClose` is empty
   - No re-open triggered
   - Modal simply closes ✅

2. **Multiple modals in stack:**
   - Only the top modal is re-opened
   - Not the entire stack
   - Proper LIFO behavior ✅

3. **Already closed modal:**
   - Check `!nextInstance.isOpen` prevents double-open
   - Safe even if re-open called multiple times ✅

4. **Modal not found:**
   - Graceful failure with no errors
   - Fallback still works ✅

## Files Modified

1. **C:/docker-dev/cloudeats.app/html/js/modal-manager.js**
   - Enhanced `close()` method to re-open next modal in stack

2. **C:/docker-dev/cloudeats.app/html/apps/neighborhub/views/pages/public.dashboard.php**
   - Simplified `closeCancelGuestOrderModal()` function
   - Removed duplicate modal re-opening logic
   - Trusts ModalManager.close()

## Test Coverage

✅ All existing tests pass
✅ Modal initialization tests pass
✅ Modal stacking tests pass
✅ Back button navigation tests pass
✅ Graceful degradation without guest orders

## Browser Compatibility

✅ Chrome/Chromium
✅ Firefox
✅ Safari/WebKit
✅ Browsers without Materialize (fallback)

## Performance Impact

- Minimal: Only adds 50ms delay when closing stacked modals
- No impact on single modal close
- No DOM queries except for the next modal
- Efficient stack calculation using array methods

## User Experience

| Scenario | Before | After |
|----------|--------|-------|
| Close nested modal | Both disappear 😞 | Lower modal visible 😊 |
| Smooth transitions | Jarring | Smooth with 50ms delay ✅ |
| Multiple modals | Broken | Proper stacking ✅ |
| Back button | Wrong order | LIFO order ✅ |
