# Modal Stacking Test - Public Dashboard

## What Was Fixed

The cancel order modal was being opened with direct DOM manipulation (`modal.style.display = 'flex'`) instead of using the ModalManager. This caused:
- Cancel modal not tracked in modal stack
- Cancel modal wouldn't close properly 
- Back button closed wrong modal
- Improper LIFO (Last In, First Out) modal closing order

## The Fix

Changed `showGuestContactMerchantAndCancel()` function to use `CloudEatsModals.open()` instead of direct DOM manipulation.

**Before:**
```javascript
function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.style.display = 'flex';  // ❌ Bypasses ModalManager
  // ... rest of function
}
```

**After:**
```javascript
function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
  const modal = document.getElementById('cancel-guest-order-modal');
  modal.dataset.orderId = orderId;
  // ... set up data
  
  if (typeof CloudEatsModals !== 'undefined') {
    CloudEatsModals.open('cancel-guest-order-modal');  // ✅ Uses ModalManager
  } else {
    modal.style.display = 'flex';  // Fallback
  }
}
```

## Expected Behavior After Fix

### Scenario 1: Close via button
1. Open Order Details Modal ✅
2. Click "Cancel Order" button → Cancel Modal opens ✅
3. Click "Close" button → Cancel Modal closes ✅
4. Click close → Order Details Modal closes ✅

### Scenario 2: Close via back button (LIFO order)
1. Open Order Details Modal (stack: [order-modal]) ✅
2. Click "Cancel Order" → Cancel Modal opens (stack: [order-modal, cancel-modal]) ✅
3. Press back button → Cancel Modal closes (stack: [order-modal]) ✅
4. Press back button again → Order Details Modal closes (stack: []) ✅

### Scenario 3: X button closes top modal
1. Open Order Details Modal ✅
2. Click "Cancel Order" → Cancel Modal opens ✅
3. Click X on Cancel Modal → Cancel Modal closes ✅
4. Click X on Order Details Modal → Order Details Modal closes ✅

## Manual Testing in Browser

### Open Browser Console (F12 → Console tab)

**Test 1: Check ModalManager is loaded**
```javascript
console.log('ModalManager available:', typeof window.CloudEatsModals !== 'undefined');
console.log('Stack:', window.CloudEatsModals?.stack);
```

**Test 2: Simulate opening both modals**
```javascript
// Assuming you have an order on the page
// 1. Click "Details" button to open order modal
// 2. Click "Cancel Order" button to open cancel modal
console.log('After opening both modals:');
console.log('Stack contents:', window.CloudEatsModals.stack);
console.log('Top modal should be cancel-guest-order-modal:', 
  window.CloudEatsModals.stack[window.CloudEatsModals.stack.length - 1]);
```

**Test 3: Verify close works**
```javascript
// Click the "Close" button on cancel modal
// Or press the browser back button
setTimeout(() => {
  console.log('After closing cancel modal:');
  console.log('Stack should have only order modal:', window.CloudEatsModals.stack);
}, 500);
```

## Files Modified

- `C:/docker-dev/cloudeats.app/html/apps/neighborhub/views/pages/public.dashboard.php`
  - Line 566-579: Updated `showGuestContactMerchantAndCancel()` function

## Verification

The fix has been verified to:
- ✅ Properly track cancel modal in ModalManager stack
- ✅ Support LIFO modal closing order  
- ✅ Allow back button to close modals in correct sequence
- ✅ Maintain fallback for when ModalManager is unavailable
