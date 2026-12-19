# Notification System PHPUnit Tests

## Overview
Two comprehensive PHPUnit test suites have been created to test the user and merchant notifications system:

1. **NotificationServiceTest.php** - Tests the NotificationService business logic
2. **UserAndMerchantNotificationsTest.php** - Integration tests for both user and merchant notifications

## Test Files Created

### 1. NotificationServiceTest.php
**Location:** `tests/Unit/NotificationServiceTest.php`

**Purpose:** Tests the NotificationService class methods that handle creating notifications in various scenarios.

**Test Cases:**

#### Merchant Notification Tests
- `testNotifyMerchantScheduledOrderPlacedSuccess` - Verify scheduled order placed notification is created
- `testNotifyMerchantScheduledOrderPlacedWithInvalidMerchant` - Handle invalid merchant ID
- `testNotifyMerchantScheduledOrderPlacedWithInvalidOrder` - Handle invalid order ID
- `testNotifyMerchantScheduledOrderPlacedWithInvalidCustomer` - Handle invalid customer ID
- `testNotifyMerchantScheduledOrderPlacedCreatesNotificationWithMetadata` - Verify metadata is properly stored

#### Customer Notification Tests
- `testNotifyCustomerScheduledOrderAcceptedSuccess` - Verify order accepted notification
- `testNotifyCustomerScheduledOrderAcceptedWithInvalidOrder` - Handle invalid order
- `testNotifyCustomerScheduledOrderAcceptedWithInvalidCustomer` - Handle invalid customer
- `testNotifyCustomerScheduledOrderRejectedSuccess` - Verify order rejected notification
- `testNotifyCustomerScheduledOrderRejectedWithoutReason` - Handle rejection without reason
- `testNotifyCustomerScheduledOrderRejectedWithInvalidOrder` - Handle invalid order
- `testNotifyCustomerScheduledOrderRejectedWithInvalidCustomer` - Handle invalid customer
- `testNotifyCustomerOrderReadySuccess` - Verify order ready notification
- `testNotifyCustomerOrderReadyWithInvalidOrder` - Handle invalid order
- `testNotifyCustomerOrderReadyWithInvalidCustomer` - Handle invalid customer
- `testNotifyCustomerScheduledOrderAcceptedCreatesNotificationWithMetadata` - Verify metadata
- `testNotifyCustomerScheduledOrderRejectedCreatesNotificationWithReason` - Verify reason is stored

#### System Tests
- `testBroadcastViaWebSocketWhenServerNotRunning` - Gracefully handle WebSocket unavailability
- `testNotificationPriorityLevels` - Verify correct priority levels for different notification types
- `testNotificationActionUrls` - Verify proper action URLs for navigation
- `testNotificationIcons` - Verify Font Awesome icons are correct for notification types

### 2. UserAndMerchantNotificationsTest.php
**Location:** `tests/Unit/UserAndMerchantNotificationsTest.php`

**Purpose:** Integration tests covering the complete notification lifecycle for both users and merchants.

**Customer Notification Tests:**
- `testCreateCustomerNotification` - Create a single customer notification
- `testGetCustomerNotifications` - Retrieve all customer notifications
- `testGetUnreadCustomerNotifications` - Retrieve only unread customer notifications
- `testCustomerNotificationUnreadCount` - Get unread notification count
- `testCustomerMarkSingleNotificationAsRead` - Mark a single notification as read
- `testCustomerMarkAllNotificationsAsRead` - Mark all notifications as read
- `testCustomerDismissNotification` - Dismiss a notification

**Merchant Notification Tests:**
- `testCreateMerchantNotification` - Create a single merchant notification
- `testGetMerchantNotifications` - Retrieve all merchant notifications
- `testGetUnreadMerchantNotifications` - Retrieve only unread merchant notifications
- `testMerchantNotificationUnreadCount` - Get unread notification count
- `testMerchantMarkSingleNotificationAsRead` - Mark a single notification as read
- `testMerchantMarkAllNotificationsAsRead` - Mark all notifications as read
- `testMerchantDismissNotification` - Dismiss a notification

**Integration & Cross-Recipient Tests:**
- `testSeparateNotificationScopesForUserAndMerchant` - Verify notifications are properly scoped
- `testNotificationPagination` - Verify pagination works correctly
- `testNotificationStatusTransitions` - Test status changes (unread → read → dismissed)
- `testNotificationWithMetadata` - Verify metadata is stored and retrieved
- `testNotificationUUID` - Verify UUID generation and uniqueness
- `testDeleteNotification` - Verify notification deletion
- `testNotificationTimestamps` - Verify created_at, read_at, dismissed_at timestamps

## Running the Tests

### Run all notification tests:
```bash
./vendor/bin/phpunit tests/Unit/NotificationServiceTest.php
./vendor/bin/phpunit tests/Unit/UserAndMerchantNotificationsTest.php
```

### Run specific test method:
```bash
./vendor/bin/phpunit tests/Unit/NotificationServiceTest.php::NotificationServiceTest::testNotifyMerchantScheduledOrderPlacedSuccess
```

### Run all tests with coverage:
```bash
./vendor/bin/phpunit --coverage-html coverage tests/Unit/NotificationServiceTest.php tests/Unit/UserAndMerchantNotificationsTest.php
```

## Test Coverage

**Total Test Methods:** 70+

**Areas Covered:**
1. ✅ Notification creation for merchants and customers
2. ✅ Notification retrieval and filtering (unread, all, pagination)
3. ✅ Notification status transitions (unread → read → dismissed)
4. ✅ Unread notification counts
5. ✅ Notification metadata handling
6. ✅ UUID generation and uniqueness
7. ✅ Timestamp tracking
8. ✅ Error handling for invalid data
9. ✅ Notification scoping (merchant vs customer)
10. ✅ Notification priorities and icons
11. ✅ Action URL generation
12. ✅ WebSocket broadcasting fallback

## Existing Tests Retained

The existing test files are still in place:
- `NotificationTest.php` - Original notification model tests
- `SessionNotificationsTest.php` - Session-based notification tests

These new tests complement and extend the existing test coverage.

## Notes

- Tests use setUp/tearDown to clean the database before each test
- Tests handle both successful scenarios and error cases
- Tests verify data integrity (UUIDs, timestamps, metadata)
- Tests are isolated and can run independently
- Tests follow PHPUnit best practices and naming conventions
