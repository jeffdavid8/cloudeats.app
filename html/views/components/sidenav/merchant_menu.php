<?php
if (!defined('MB_RUNNING')) exit;

/**
 * Merchant Sidenav Menu with Notifications
 * 
 * Renders merchant-specific menu items in the right-aligned sidenav.
 * Notifications badge is updated by SystemStatePoller in real-time.
 */

$nh = App::getInstance('neighborhub');
$merchant = $nh->get('merchant');
$currentView = $nh->get('view');
$merchantId = !empty($merchant->id) ? (int)$merchant->id : 0;

$merchantNotificationCount = 0;

// Get initial notification count (will be replaced by SystemStatePoller updates)
if ($merchantId && isset($db)) {
    try {
        // Query for unread merchant notifications
        $notificationStmt = $db->prepare(
            "SELECT COUNT(*) as unread_count
            FROM neighborhub_notifications
            WHERE recipient_type = 'merchant' AND recipient_id = ? AND status = 'unread'"
        );
        $notificationStmt->execute([$merchantId]);
        $result = $notificationStmt->fetch(PDO::FETCH_ASSOC);
        $merchantNotificationCount = $result['unread_count'] ?? 0;
    } catch (Exception $e) {
        error_log("Merchant notification count query error: " . $e->getMessage());
        $merchantNotificationCount = 0;
    }
}
?>

<li class="merchant-menu-section">
    <ul class="merchant-menu-list">
        <!-- Notifications Item with Badge (Updated by SystemStatePoller) -->
        <li>
            <a href="/?app=neighborhub&view=public&p=notifications-center" 
               class="merchant-menu-item" 
               title="Merchant Notifications"
               style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;">
                <span style="display: flex; align-items: center; gap: 0.75rem;">
                    <i class="material-icons" style="font-size: 1.25rem;">notifications</i>
                    <span>Notifications</span>
                </span>
                <span class="merchant-menu-badge" data-notification-badge data-merchant-id="<?php echo (int)$merchantId; ?>" style="font-size: 0.65rem; padding: 0.2rem 0.5rem; min-width: 20px; height: auto; line-height: 1.4; text-align: center; border-radius: 10px; background-color: #d32f2f; color: white; font-weight: 700; display: <?php echo $merchantNotificationCount > 0 ? 'inline-block' : 'none'; ?>;">
                    <?php echo min($merchantNotificationCount, 99); ?>
                </span>
            </a>
        </li>

        <!-- Scheduled Orders -->
        <li>
            <a href="/?app=neighborhub&view=customer&p=scheduled_orders" 
               class="merchant-menu-item" 
               title="Scheduled Orders"
               style="<?php echo ($currentView === 'merchant') ? 'font-weight: 600;' : ''; ?>">
                <i class="material-icons">schedule</i>
                <span>Scheduled Orders</span>
            </a>
        </li>

        <!-- Active Orders (Queue) -->
        <li>
            <a href="/?app=neighborhub&view=merchant&p=dashboard&merchant_id=<?php echo (int)$merchantId; ?>" 
               class="merchant-menu-item" 
               title="Active Orders Queue"
               style="<?php echo ($currentView === 'merchant') ? 'font-weight: 600;' : ''; ?>">
                <i class="material-icons">local_shipping</i>
                <span>Active Orders</span>
            </a>
        </li>

        <!-- Menu Management -->
        <li>
            <a href="/?app=neighborhub&view=merchant&p=merchant_menus&merchant_id=<?php echo (int)$merchantId; ?>" 
               class="merchant-menu-item" 
               title="Manage Menu"
               style="<?php echo ($currentView === 'merchant') ? 'font-weight: 600;' : ''; ?>">
                <i class="material-icons">restaurant_menu</i>
                <span>Menu</span>
            </a>
        </li>

        <!-- Merchant Settings -->
        <li>
            <a href="/?app=neighborhub&view=merchant&p=merchant_management&merchant_id=<?php echo (int)$merchantId; ?>" 
               class="merchant-menu-item" 
               title="Merchant Settings"
               style="<?php echo ($currentView === 'merchant') ? 'font-weight: 600;' : ''; ?>">
                <i class="material-icons">settings</i>
                <span>Settings</span>
            </a>
        </li>

        <!-- Divider -->
        <li class="divider" role="separator" style="margin: 0.75rem 0;"></li>

        <!-- Return to Customer View -->
        <li>
            <a href="/?app=neighborhub&view=customer" 
               class="merchant-menu-item" 
               title="Switch to Customer View"
               style="color: #FF6B6B; display: flex; align-items: center; gap: 0.75rem;">
                <i class="material-icons">shopping_cart</i>
                <span>Customer Marketplace</span>
            </a>
        </li>
    </ul>
</li>

<!-- Update Merchant Sidenav Badge with SystemStatePoller -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Only initialize poller if polling.js is loaded
    if (typeof SystemStatePoller !== 'undefined') {
        const merchantId = <?php echo (int)$merchantId; ?>;
        const userId = <?php echo isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : 0; ?>;
        
        if (merchantId && userId) {
            // Initialize unified poller that gets BOTH customer and merchant notifications
            // Only create one instance - reuse if already exists
            if (!window.systemStatePoller) {
                window.systemStatePoller = new SystemStatePoller('unified', userId);
                // Store merchant ID for the poller to use in API requests
                window.systemStatePoller.merchantId = merchantId;
            } else if (!window.systemStatePoller.merchantId) {
                // Update existing poller with merchant ID if not already set
                window.systemStatePoller.merchantId = merchantId;
            }
        }
    }
});
</script>

<style>
    .merchant-menu-section {
        padding: 0.5rem 0;
    }

    .merchant-menu-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .merchant-menu-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 1rem 1.5rem;
        color: inherit;
        transition: all 150ms ease-in-out;
        text-decoration: none;
    }

    .merchant-menu-item:hover {
        background-color: rgba(37, 99, 235, 0.05);
    }

    .merchant-menu-item i.material-icons {
        font-size: 1.25rem;
        min-width: 24px;
    }

    .merchant-menu-list .divider {
        list-style: none;
        margin: 0;
        padding: 0;
        border: none;
        border-top: 1px solid rgba(0, 0, 0, 0.12);
    }

    .merchant-menu-badge {
        display: inline-block;
    }
</style>
