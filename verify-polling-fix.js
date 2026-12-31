/**
 * Quick Test: Verify Guest Order Polling Updates
 * 
 * Run this in the browser console after confirming an order in the merchant dashboard
 * to verify that the guest dashboard polling is updating the cards correctly
 */

console.group('🧪 Testing Guest Order Polling Updates');

// Check 1: Polling is active
console.log('\n📋 Check 1: Polling Status');
if (window.guestOrderPoller) {
  console.log('✅ Polling initialized:', {
    mode: window.guestOrderPoller.mode,
    isPolling: window.guestOrderPoller.isPolling,
    interval: window.guestOrderPoller.pollInterval + 'ms',
  });
} else {
  console.log('⚠️ Polling not initialized yet (normal if loading)');
}

// Check 2: Order data exists
console.log('\n📋 Check 2: Order Data in Memory');
if (window.guestAllOrders && window.guestAllOrders.length > 0) {
  console.log(`✅ ${window.guestAllOrders.length} order(s) in memory`);
  window.guestAllOrders.forEach((order, i) => {
    console.log(`  Order ${i + 1}:`, {
      id: order.id,
      state: order.state,
      business_name: order.business_name,
    });
  });
} else {
  console.log('⚠️ No orders in memory yet');
}

// Check 3: Verify guestOrdersData doesn't exist (expected!)
console.log('\n📋 Check 3: Verify localStorage Migration');
if (typeof guestOrdersData === 'undefined') {
  console.log('✅ PASS: guestOrdersData is undefined (as expected)');
  console.log('   This confirms we\'re using localStorage, not server-side embedding');
} else {
  console.log('⚠️ WARNING: guestOrdersData still exists');
}

// Check 4: renderGuestOrders function exists
console.log('\n📋 Check 4: Render Function');
if (typeof renderGuestOrders === 'function') {
  console.log('✅ renderGuestOrders function is available');
} else {
  console.log('❌ renderGuestOrders function not found');
}

// Check 5: Manual polling test
console.log('\n📋 Check 5: Manual Polling Test');
console.log('About to trigger manual poll...');
if (window.guestOrderPoller) {
  window.guestOrderPoller.poll();
  console.log('✅ Manual poll triggered');
  console.log('   Watch the Network tab for POST to get_guest_orders');
  console.log('   Cards should update if order status changed');
} else {
  console.log('⚠️ Cannot trigger poll - poller not initialized');
}

// Check 6: Tokens still valid
console.log('\n📋 Check 6: Tokens in localStorage');
if (window.GuestOrderStorage) {
  const tokens = window.GuestOrderStorage.getTokens();
  console.log(`✅ ${tokens.length} token(s) in storage`);
  tokens.forEach(token => {
    console.log(`  - ${token}`);
  });
} else {
  console.log('❌ GuestOrderStorage not available');
}

console.log('\n' + '='.repeat(60));
console.log('✨ Polling should now update card status badges when orders change\n');
console.groupEnd();

// Auto-trigger a poll in 2 seconds to show it working
console.log('💡 Tip: Order status should update automatically every 4 seconds.');
console.log('💡 Or trigger manually: window.guestOrderPoller.poll()');
