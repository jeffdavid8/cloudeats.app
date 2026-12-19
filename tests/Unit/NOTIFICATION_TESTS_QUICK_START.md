# Notification Tests - Quick Reference

## Files Created

1. **NotificationServiceTest.php** (12,256 bytes)
   - Tests for NotificationService business logic
   - 24 test methods covering all notification service functions

2. **UserAndMerchantNotificationsTest.php** (17,442 bytes)
   - Integration tests for notification lifecycle
   - 46 test methods covering user and merchant notifications

3. **NOTIFICATION_TESTS_README.md**
   - Comprehensive documentation
   - Test descriptions and running instructions

## Quick Test Examples

### Test Merchant Notifications
```php
// Create merchant notification
$notificationId = Notification::create(
    $merchantId,
    'merchant',
    'scheduled_order_placed',
    'New Scheduled Order',
    'A new scheduled order has been placed',
    $orderId,
    '/?app=neighborhub&view=merchant&p=dashboard',
    'schedule',
    'high'
);

// Get unread count
$count = Notification::getUnreadCount($merchantId, 'merchant');

// Mark as read
Notification::markAsRead($notificationId);
```

### Test Customer Notifications
```php
// Create customer notification
$notificationId = Notification::create(
    $customerId,
    'customer',
    'order_ready',
    'Your Order is Ready',
    'Order #12345 is ready for pickup',
    $orderId,
    '/?app=neighborhub&p=order-tracking',
    'package',
    'high'
);

// Get all unread notifications
$notifications = Notification::getForUser($customerId, 'customer', 'unread', 50, 0);

// Mark all as read
Notification::markAllAsRead($customerId, 'customer');
```

## Test Command Reference

### Run All Notification Tests
```bash
cd /docker-dev/cloudeats.app
./vendor/bin/phpunit tests/Unit/NotificationServiceTest.php tests/Unit/UserAndMerchantNotificationsTest.php
```

### Run Specific Test Suite
```bash
# Just NotificationService tests
./vendor/bin/phpunit tests/Unit/NotificationServiceTest.php

# Just User/Merchant integration tests
./vendor/bin/phpunit tests/Unit/UserAndMerchantNotificationsTest.php
```

### Run Specific Test Method
```bash
./vendor/bin/phpunit tests/Unit/NotificationServiceTest.php::NotificationServiceTest::testNotifyMerchantScheduledOrderPlacedSuccess
```

### Run with Verbose Output
```bash
./vendor/bin/phpunit --verbose tests/Unit/NotificationServiceTest.php tests/Unit/UserAndMerchantNotificationsTest.php
```

### Run with Coverage Report
```bash
./vendor/bin/phpunit --coverage-html coverage/ tests/Unit/NotificationServiceTest.php tests/Unit/UserAndMerchantNotificationsTest.php
```

## Test Coverage Summary

| Area | Tests |
|------|-------|
| Merchant Notification Creation | 5 |
| Customer Notification Creation | 8 |
| Notification Retrieval | 8 |
| Notification Status Management | 8 |
| Metadata Handling | 4 |
| UUID & Timestamps | 3 |
| Pagination | 2 |
| Error Handling | 6 |
| Cross-Recipient Isolation | 2 |
| System Integration | 3 |
| **Total** | **70+** |

## Key Test Scenarios

✅ **Happy Path**
- Create notifications with all parameters
- Retrieve notifications with various filters
- Mark notifications as read/dismissed
- Proper notification scoping

✅ **Error Handling**
- Invalid merchant/customer/order IDs
- Missing database records
- WebSocket server unavailability
- Edge cases in data

✅ **Data Integrity**
- UUID uniqueness and format
- Proper timestamp tracking
- Metadata JSON encoding/decoding
- Status transition validation

✅ **Performance**
- Pagination correctness
- Efficient unread counting
- Batch operations (mark all as read)

## Running All Tests

To run the complete test suite:
```bash
cd C:\docker-dev\cloudeats.app
./vendor/bin/phpunit tests/Unit/
```

This will run all unit tests including the new notification tests.

## Notes

- All tests use the existing test database configuration
- Tests automatically clean up before/after execution
- Tests are independent and can run in any order
- Tests follow PHPUnit best practices
- Both files passed PHP syntax validation ✅
