<?php
// Debug script to check notifications for merchant 12

include 'html/includes/app.php';
global $db;

try {
    echo "=== Merchant 12 Notifications Debug ===\n\n";
    
    // Test 1: Get ALL notifications for merchant 12 (any status)
    echo "Test 1: ALL notifications for merchant 12 (any status):\n";
    $query1 = "SELECT id, recipient_id, recipient_type, notification_type, status, created_at 
               FROM neighborhub_notifications 
               WHERE recipient_id = 12 AND recipient_type = 'merchant'
               ORDER BY created_at DESC";
    $stmt1 = $db->prepare($query1);
    $stmt1->execute();
    $allNotifs = $stmt1->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($allNotifs)) {
        echo "  No notifications found for merchant 12\n";
    } else {
        echo "  Found " . count($allNotifs) . " notifications:\n";
        foreach ($allNotifs as $notif) {
            echo "    - ID: {$notif['id']}, Type: {$notif['notification_type']}, Status: {$notif['status']}, Created: {$notif['created_at']}\n";
        }
    }
    
    // Test 2: Count UNREAD notifications for merchant 12
    echo "\nTest 2: UNREAD notifications for merchant 12:\n";
    $query2 = "SELECT COUNT(*) as unread_count FROM neighborhub_notifications 
               WHERE recipient_id = 12 AND recipient_type = 'merchant' AND status = 'unread'";
    $stmt2 = $db->prepare($query2);
    $stmt2->execute();
    $unreadResult = $stmt2->fetch(PDO::FETCH_ASSOC);
    echo "  Unread count: " . ($unreadResult['unread_count'] ?? 0) . "\n";
    
    // Test 3: Break down by status
    echo "\nTest 3: Status breakdown for merchant 12:\n";
    $query3 = "SELECT status, COUNT(*) as count FROM neighborhub_notifications 
               WHERE recipient_id = 12 AND recipient_type = 'merchant'
               GROUP BY status";
    $stmt3 = $db->prepare($query3);
    $stmt3->execute();
    $statusBreakdown = $stmt3->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($statusBreakdown)) {
        echo "  No notifications found\n";
    } else {
        foreach ($statusBreakdown as $row) {
            echo "  - Status '{$row['status']}': {$row['count']} notifications\n";
        }
    }
    
    // Test 4: Total notifications in database
    echo "\nTest 4: Total notifications in entire database:\n";
    $query4 = "SELECT COUNT(*) as total FROM neighborhub_notifications";
    $stmt4 = $db->prepare($query4);
    $stmt4->execute();
    $totalResult = $stmt4->fetch(PDO::FETCH_ASSOC);
    echo "  Total notifications: " . ($totalResult['total'] ?? 0) . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
?>
