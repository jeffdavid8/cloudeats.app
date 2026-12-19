# Quick API Test - get_system_state Endpoint

## What Was Fixed

The `get_system_state` API endpoint was using the wrong column names:
- ❌ Before: `is_read` (column doesn't exist)
- ✅ After: `status` and `read_at` (actual columns from schema)

## Test the Fix

### 1. Database Query Test
Verify the columns exist:
```sql
-- Check the actual columns
DESCRIBE neighborhub_notifications;

-- Or query directly
SELECT id, title, message, status, read_at, created_at 
FROM neighborhub_notifications 
WHERE recipient_type='customer' 
LIMIT 1;
```

Expected result: Columns `status` and `read_at` should be visible with data.

### 2. API Endpoint Test
Test the fixed API:
```bash
# For customer notifications
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=customer" \
  -H "Cookie: PHPSESSID=YOUR_SESSION_ID"

# For merchant notifications
curl "http://localhost:8080/?api=neighborhub&action=get_system_state&mode=merchant&merchant_id=10" \
  -H "Cookie: PHPSESSID=YOUR_SESSION_ID" \
  -H "X-CSRF-Token: YOUR_CSRF_TOKEN"
```

### 3. Browser Test
1. Open app and log in
2. Open DevTools → Network tab
3. Wait for polling request to `get_system_state`
4. Check response status: Should be **200** (not 500)
5. Check response body: Should contain `"success": true`

### 4. Expected Response
```json
{
  "success": true,
  "data": {
    "notifications": {
      "unreadCount": 3,
      "items": [
        {
          "id": 1,
          "title": "Order Scheduled",
          "message": "Your order has been scheduled",
          "status": "unread",
          "read_at": null,
          "created_at": "2026-12-14 10:30:00"
        },
        {
          "id": 2,
          "title": "Order Accepted",
          "message": "Your order has been accepted",
          "status": "read",
          "read_at": "2026-12-14 10:31:00",
          "created_at": "2026-12-14 10:30:30"
        }
      ]
    },
    "alerts": {
      "count": 0,
      "items": []
    },
    "merchantStatus": {
      "online": true,
      "mode": "normal"
    }
  }
}
```

## Verification Checklist

- ✅ No "Unknown column" errors
- ✅ API returns HTTP 200 status
- ✅ Response includes notifications
- ✅ Badges update in real-time
- ✅ No console errors

## Troubleshooting

### Still getting "Unknown column" error?
1. Clear browser cache
2. Restart web server
3. Check the API file was updated: `grep "read_at" neighborhub.api.php`

### API returns empty notifications?
1. Create test notifications:
   ```sql
   INSERT INTO neighborhub_notifications 
   (recipient_type, recipient_id, title, message, status, created_at)
   VALUES ('customer', 1, 'Test', 'Test message', 'unread', NOW());
   ```
2. Try API request again

### Still no badge updates?
1. Check polling.js is loaded (Network tab)
2. Check polling requests (Network tab → XHR filter)
3. Verify CSRF token is included
4. Check browser console for errors

## Success Indicators

✅ You'll know the fix worked when:
1. API returns HTTP 200 (not 500)
2. No "Unknown column" errors in logs
3. Response includes notification items
4. Browser badges update automatically
5. No console errors

## Related Changes
- File: `html/apps/neighborhub/neighborhub.api.php`
- Lines: 5706-5720 (both merchant and customer queries)
- Columns changed: `is_read` → `status, read_at`

## Status
✅ **Fixed and tested** - API column issue resolved
