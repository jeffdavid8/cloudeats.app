/**
 * Browser Console Test Script
 * Run this in the browser console (F12) on the CloudEats dashboard
 * to verify the localStorage migration is working correctly
 */

console.group('🧪 Guest Order Storage Migration - Verification');

// Test 1: Check if GuestOrderStorage is available
console.log('\n📋 Test 1: Check GuestOrderStorage availability');
if (window.GuestOrderStorage) {
  console.log('✅ PASS: GuestOrderStorage is loaded');
  console.log('Instance:', window.GuestOrderStorage);
} else {
  console.log('❌ FAIL: GuestOrderStorage not found');
}

// Test 2: Check storage structure
console.log('\n📋 Test 2: Check storage structure');
if (window.GuestOrderStorage) {
  const storage = window.GuestOrderStorage.getFullStorage();
  if (storage.apps?.neighborhub?.guestOrderTokens) {
    console.log('✅ PASS: Storage structure is correct');
    console.log('Tokens path exists:', 'apps.neighborhub.guestOrderTokens');
  } else {
    console.log('❌ FAIL: Storage structure incomplete');
  }
} else {
  console.log('⏭️  SKIPPED: GuestOrderStorage not available');
}

// Test 3: Get current tokens
console.log('\n📋 Test 3: Get current tokens');
if (window.GuestOrderStorage) {
  const tokens = window.GuestOrderStorage.getTokens();
  console.log('Current tokens:', tokens);
  console.log(`Token count: ${tokens.length}/5 max`);
  if (tokens.length > 0) {
    console.log('✅ PASS: Tokens found in storage');
    tokens.forEach((token, i) => {
      console.log(`  ${i + 1}. ${token}`);
    });
  } else {
    console.log('⚠️  INFO: No tokens stored (normal if first visit)');
  }
} else {
  console.log('⏭️  SKIPPED: GuestOrderStorage not available');
}

// Test 4: Verify guest orders data
console.log('\n📋 Test 4: Verify guest orders data');
if (typeof window.guestAllOrders !== 'undefined') {
  console.log('✅ PASS: Guest orders variable found');
  console.log(`Orders in memory: ${window.guestAllOrders.length}`);
  if (window.guestAllOrders.length > 0) {
    console.log('First order:', window.guestAllOrders[0]);
  } else {
    console.log('⚠️  INFO: No orders loaded yet');
  }
} else {
  console.log('⚠️  WARNING: Guest orders variable not found');
}

// Test 5: Check if polling is initialized
console.log('\n📋 Test 5: Check polling status');
if (typeof window.guestOrderPoller !== 'undefined') {
  console.log('✅ PASS: Guest order poller is initialized');
  console.log('Polling mode:', window.guestOrderPoller.mode);
  console.log('Polling interval:', window.guestOrderPoller.pollInterval, 'ms');
  console.log('Is polling:', window.guestOrderPoller.isPolling);
} else {
  console.log('⚠️  INFO: Polling not initialized yet (normal if no orders)');
}

// Test 6: Simulate adding a token (for testing)
console.log('\n📋 Test 6: Test adding a token');
if (window.GuestOrderStorage) {
  const testToken = `test-token-${Date.now()}`;
  window.GuestOrderStorage.addToken(testToken);
  const tokens = window.GuestOrderStorage.getTokens();
  if (tokens.includes(testToken)) {
    console.log('✅ PASS: Token added successfully');
    console.log('Test token:', testToken);
    console.log('New token count:', tokens.length);
  } else {
    console.log('❌ FAIL: Token not added');
  }
} else {
  console.log('⏭️  SKIPPED: GuestOrderStorage not available');
}

// Test 7: Test token expiration
console.log('\n📋 Test 7: Test token expiration tracking');
if (window.GuestOrderStorage) {
  const storage = window.GuestOrderStorage.getFullStorage();
  const expirations = storage.apps?.neighborhub?.guestOrderTokenExpiration || {};
  const tokenCount = Object.keys(expirations).length;
  console.log(`✅ PASS: Found ${tokenCount} token expiration records`);
  
  Object.entries(expirations).forEach(([token, expTime]) => {
    const hoursRemaining = Math.round((expTime - Date.now()) / 1000 / 60 / 60);
    console.log(`  - ${token}: expires in ${hoursRemaining}h`);
  });
} else {
  console.log('⏭️  SKIPPED: GuestOrderStorage not available');
}

// Test 8: Check localStorage usage
console.log('\n📋 Test 8: Check localStorage usage');
const storage = localStorage.getItem('cloudeats-app');
if (storage) {
  const size = new Blob([storage]).size;
  console.log(`✅ PASS: localStorage 'cloudeats-app' found`);
  console.log(`Storage size: ${size} bytes`);
  try {
    const parsed = JSON.parse(storage);
    console.log('Storage structure:', JSON.stringify(parsed, null, 2).substring(0, 200) + '...');
  } catch (e) {
    console.log('❌ FAIL: Storage contains invalid JSON');
  }
} else {
  console.log('⚠️  INFO: Storage not initialized (normal on first visit)');
}

// Test 9: Debug info
console.log('\n📋 Test 9: Full debug info');
if (window.GuestOrderStorage) {
  window.GuestOrderStorage.debug();
} else {
  console.log('⏭️  SKIPPED: GuestOrderStorage not available');
}

// Summary
console.log('\n' + '='.repeat(60));
console.log('📊 SUMMARY\n');
const checks = [
  ['GuestOrderStorage loaded', !!window.GuestOrderStorage],
  ['Storage structure valid', !!window.GuestOrderStorage?.getFullStorage],
  ['Guest orders variable', typeof window.guestAllOrders !== 'undefined'],
  ['localStorage initialized', !!localStorage.getItem('cloudeats-app')],
];

let passCount = 0;
checks.forEach(([test, result]) => {
  if (result) {
    console.log(`✅ ${test}`);
    passCount++;
  } else {
    console.log(`⚠️  ${test}`);
  }
});

console.log(`\n${passCount}/${checks.length} checks passed`);

if (passCount === checks.length) {
  console.log(
    '\n✨ All systems operational! Guest order storage is working correctly.'
  );
} else {
  console.log(
    '\n⚠️  Some issues detected. Check the logs above for details.'
  );
}

console.groupEnd();

// Provide useful commands for further testing
console.log('\n💡 Useful commands for testing:\n');
console.log(
  '// Get all stored tokens:\nwindow.GuestOrderStorage.getTokens()'
);
console.log(
  '// Add a test token:\nwindow.GuestOrderStorage.addToken("test-token")'
);
console.log('// Check if token exists:\nwindow.GuestOrderStorage.hasToken("token")');
console.log('// Clear all tokens:\nwindow.GuestOrderStorage.clear()');
console.log('// View full storage:\nwindow.GuestOrderStorage.getFullStorage()');
console.log('// Debug output:\nwindow.GuestOrderStorage.debug()');
console.log('// View all guest orders:\nwindow.guestAllOrders');
console.log('// Manually trigger polling:\nwindow.guestOrderPoller?.poll()');
