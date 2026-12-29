# Migration: Guest Order Storage from PHP Cookies to Browser Storage

## Current Implementation Analysis

### Data Flow Diagram
```
Checkout Complete
    ↓
neighborhub.app.php:207-235
    ├─ setcookie('guest_checkout_orders')  [PHP side]
    ├─ $_COOKIE['guest_checkout_orders'] = JSON  [PHP array of tracking tokens]
    └─ $app->set('guest_checkout_order_tokens', $guestTokens)
        ↓
public.dashboard.php:7-14
    ├─ Read from $_COOKIE
    └─ Pass to JS: const guestOrdersData = <?= json_encode($guestOrders) ?>
        ↓
Window.guestAllOrders [JS in-memory]
    ├─ Polling updates order list every 4 seconds
    ├─ guestOrderPoller fetches via API
    └─ No persistence between page reloads
        
API Polling
    ├─ polling.js:pollGuestOrders()
    └─ neighborhub.api.php:handle_get_guest_orders()
        └─ Reads tracking tokens from $_COOKIE
        └─ Fetches orders from DB
```

### Current Issues

1. **PHP Cookies (httponly: false)** 
   - Accessible from JS but requires server round-trip
   - 7-day expiration set server-side
   - Not easily manageable from client

2. **Server Dependency**
   - Server must maintain guest checkout orders list
   - API endpoint still needs server-side state

3. **Initial Load Performance**
   - PHP must read cookie and fetch orders from DB
   - Sends full order objects to JS

4. **No Client-Side Persistence Beyond Cookie**
   - In-memory array `window.guestAllOrders` lost on reload
   - Must rely on server cookie to restore

## Migration Options

### Option 1: Pure localStorage (Recommended)
**Keep tracking tokens in localStorage, fetch orders from API**

Pros:
- ✅ Cleaner separation: client stores tokens, server fetches orders
- ✅ Faster initial load (no DB query on page load)
- ✅ Better cache control (no server cookie management)
- ✅ Explicit expiration logic (JS controls lifespan)
- ✅ No PHP changes needed to core logic
- ✅ Better privacy (no cookies sent with every request)

Cons:
- ⚠️ Requires JS to work (SSR not possible)
- ⚠️ Small browser storage limit (5-10MB per domain)

### Option 2: localStorage + Session Storage Fallback
**Primary: localStorage; Fallback: sessionStorage for temp storage**

Pros:
- ✅ Persistent across browser sessions
- ✅ Automatic cleanup on browser close (sessionStorage)
- ✅ Flexible retention periods

Cons:
- ⚠️ More complex client logic
- ⚠️ Users may expect persistence across all sessions

### Option 3: IndexedDB (Advanced)
**Use IndexedDB for structured order data**

Pros:
- ✅ Much larger storage (50MB+)
- ✅ Queryable database
- ✅ Can store full order objects, not just tokens

Cons:
- ⚠️ Complex setup and maintenance
- ⚠️ Overkill for current use case
- ⚠️ Browser compatibility considerations

### Option 4: Hybrid Approach
**localStorage for tokens + API for fresh data + optional localStorage cache for orders**

Pros:
- ✅ Best user experience (instant load + fresh data)
- ✅ Fallback to API if cache stale
- ✅ Flexible expiration

Cons:
- ⚠️ Most complex implementation
- ⚠️ Requires cache invalidation logic

---

## Recommended Approach: **Option 1 (Pure localStorage)**

### Why?
1. **Simplicity** - Single source of truth (tokens)
2. **Performance** - No server-side cookie maintenance
3. **Privacy** - No automatic cookie transmission
4. **Consistency** - Tokens stored locally, orders fetched fresh
5. **Minimal PHP changes** - API endpoint stays the same

### Implementation Strategy

#### Phase 1: Add localStorage Manager (New JS Module)
Create `html/apps/neighborhub/js/guest-storage.js`:

```javascript
class GuestOrderStorage {
  constructor() {
    this.storageKey = 'cloudeats_guest_orders';
    this.expiryKey = 'cloudeats_guest_orders_expiry';
    this.maxOrders = 5;  // Keep last 5 orders
    this.expiryDays = 7;  // 7-day retention
  }

  /**
   * Add a tracking token (called after successful checkout)
   */
  addToken(token) {
    const tokens = this.getTokens();
    if (!tokens.includes(token)) {
      tokens.push(token);
    }
    // Keep only last 5
    const limited = tokens.slice(-this.maxOrders);
    this.setTokens(limited);
  }

  /**
   * Get all stored tracking tokens
   */
  getTokens() {
    if (!this.isValid()) {
      this.clearAll();
      return [];
    }
    const data = localStorage.getItem(this.storageKey);
    return data ? JSON.parse(data) : [];
  }

  /**
   * Check if stored data has expired
   */
  isValid() {
    const expiry = localStorage.getItem(this.expiryKey);
    if (!expiry) return false;
    return Date.now() < parseInt(expiry);
  }

  /**
   * Store tokens and set expiry
   */
  setTokens(tokens) {
    localStorage.setItem(this.storageKey, JSON.stringify(tokens));
    const expiryTime = Date.now() + (this.expiryDays * 24 * 60 * 60 * 1000);
    localStorage.setItem(this.expiryKey, expiryTime.toString());
  }

  /**
   * Clear all stored guest data
   */
  clearAll() {
    localStorage.removeItem(this.storageKey);
    localStorage.removeItem(this.expiryKey);
  }

  /**
   * Remove a specific token
   */
  removeToken(token) {
    const tokens = this.getTokens();
    const filtered = tokens.filter(t => t !== token);
    this.setTokens(filtered);
  }
}

window.GuestOrderStorage = new GuestOrderStorage();
```

#### Phase 2: Update Checkout Flow
In `neighborhub.app.php` (after checkout success):

```php
// After order is saved, return tracking token to client
// JS will use GuestOrderStorage.addToken() to persist it
$response = [
  'success' => true,
  'order' => $order,
  'tracking_token' => $trackingToken,  // ← Send this
  'message' => 'Order placed successfully!'
];
```

#### Phase 3: Update Public Dashboard
In `public.dashboard.php`:

```php
<?php
// No longer read from $_COOKIE on server
// Instead, let client fetch via API

$guestOrders = [];  // Start empty

// Only fetch if we're in checkout success flow
if (isset($_SESSION[get_var('session_key')])) {
  $trackingToken = get_var('session_key');
  $pendingOrder = $_SESSION[$trackingToken];
  // ... handle checkout success ...
  unset($_SESSION[$trackingToken]);
}
?>

<script>
  // Get tokens from localStorage
  const guestTokens = window.GuestOrderStorage?.getTokens() || [];
  
  // Fetch orders from API if we have tokens
  if (guestTokens.length > 0) {
    fetchGuestOrders(guestTokens);
  }
  
  async function fetchGuestOrders(tokens) {
    try {
      const response = await fetch('/?api=neighborhub&action=get_guest_orders', {
        method: 'GET'
        // No need to send tokens - API reads from localStorage via AJAX
      });
      const data = await response.json();
      if (data.success && data.orders) {
        window.guestAllOrders = data.orders;
        renderGuestOrders();
      }
    } catch (error) {
      console.error('Failed to fetch guest orders:', error);
    }
  }
</script>
```

#### Phase 4: Update API Endpoint
In `neighborhub.api.php:handle_get_guest_orders()`:

```php
function handle_get_guest_orders($request) {
  $app = App::getInstance('neighborhub');
  $app->includeModel('order');

  // Option A: Client sends tokens
  $tokens = isset($request['tokens']) 
    ? (array)json_decode($request['tokens'], true) 
    : [];
  
  // Option B: Server still uses cookie as fallback
  if (empty($tokens) && isset($_COOKIE['guest_checkout_orders'])) {
    $tokens = json_decode($_COOKIE['guest_checkout_orders'], true);
  }

  $orders = Order::getOrdersByTrackingTokens($tokens);

  exit(json_encode([
    'success' => true,
    'orders' => $orders
  ]));
}
```

#### Phase 5: Update Polling
In `polling.js:pollGuestOrders()`:

```javascript
pollGuestOrders() {
  const tokens = window.GuestOrderStorage?.getTokens() || [];
  
  if (tokens.length === 0) {
    console.log('[Neighborhub] No guest orders to poll');
    return;
  }

  mb.ajax({
    url: '/?api=neighborhub&action=get_guest_orders',
    type: 'GET',
    data: {
      tokens: JSON.stringify(tokens)
    },
    success: (response) => {
      if (response.success && response.orders) {
        this.updateGuestUI(response.orders);
      }
    },
    error: (xhr, status, error) => {
      console.error('[Neighborhub] Guest order polling error:', error);
    }
  });
}
```

### Migration Path (Non-Breaking)

#### Step 1: Add Dual Support (Transitional)
- Add localStorage logic alongside existing cookie logic
- Server reads BOTH localStorage values and cookies
- API works with both sources
- **Duration: 1-2 weeks (testing)**

#### Step 2: Default to localStorage
- Checkout flow stores tokens in localStorage first
- Still maintain cookie as fallback
- Dashboard tries localStorage first, then cookie
- **Duration: 1-2 weeks (rollout)**

#### Step 3: Deprecate Cookie Logic
- Remove cookie reading from dashboard
- Remove cookie operations from checkout flow
- API can still accept cookie tokens (deprecated warning in logs)
- **Duration: After 2-3 weeks, remove entirely**

#### Step 4: Clean Removal
- Remove all $_COOKIE references
- Final cleanup of deprecated code
- Document the change

---

## Implementation Checklist

### New Files
- [ ] `html/apps/neighborhub/js/guest-storage.js` - localStorage wrapper class
- [ ] `docs/developer/guides/guest-storage.md` - Usage documentation

### Modified Files
- [ ] `html/apps/neighborhub/neighborhub.app.php` - Return tracking token
- [ ] `html/apps/neighborhub/views/pages/public.dashboard.php` - Use localStorage
- [ ] `html/apps/neighborhub/js/polling.js` - Read from localStorage
- [ ] `html/apps/neighborhub/neighborhub.api.php` - Accept tokens in request

### Testing
- [ ] Checkout flow stores token
- [ ] Token persists across page reloads
- [ ] Token expires after 7 days
- [ ] Multiple orders stored correctly
- [ ] Old cookie tokens still work (backward compat)
- [ ] API fetches orders correctly
- [ ] Polling updates work

### Documentation
- [ ] Update API docs with token parameter
- [ ] Document storage format
- [ ] Add migration notes to CHANGELOG

---

## Security Considerations

1. **XSS Protection**
   - localStorage is vulnerable to XSS
   - Use Content Security Policy headers
   - Sanitize all data from API

2. **Data Privacy**
   - Tokens are non-sensitive (tracking only)
   - Orders fetched fresh from API (never cached client-side)
   - 7-day expiration sufficient

3. **Storage Quota**
   - 5 tokens × ~40 chars = ~200 bytes per token
   - Maximum 5 orders: ~1KB of storage
   - Well below browser limits

---

## Rollback Plan

If issues arise:
1. Keep cookie logic in place alongside localStorage
2. Add feature flag to switch back to cookie-only
3. Clear localStorage on affected users
4. Revert to previous deployment

```php
// Feature flag in config
define('USE_GUEST_LOCALSTORAGE', getenv('USE_GUEST_LOCALSTORAGE') ?? true);

if (USE_GUEST_LOCALSTORAGE) {
  // Use localStorage approach
} else {
  // Fall back to cookie approach
}
```
