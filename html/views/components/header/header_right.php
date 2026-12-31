<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Dynamic Header User Dropdown with Neighborhub Fluid Role Integration
 * 
 * Queries the database to determine if the authenticated user possesses
 * active merchant staff or courier badges, and dynamically renders role
 * switching links in the profile dropdown menu.
 */
$nh = App::getInstance('neighborhub');
// Initialize role badges
$userMerchantBadges = array();
$userCourierBadge = false;
$currentView = $nh->get('view');
$merchant = $nh->get('merchant', false);
if (!$merchant) {
    $nh->includeModel('merchant');
    $merchant = Merchant::getMerchantById(1);
}
$merchant_id = $merchant->id;

// Verify user session exists
$isUserLoggedIn = isset($_SESSION['user']);
$username = '';

if ($isUserLoggedIn) {
    $username = $this->user->username;
    $userId = $this->user->id;

    // Query database for merchant and courier badges if user is logged in
    if ($userId && isset($db)) {
        try {

            // Query 1: Check for active merchant staff relationships
            $merchantStmt = $db->prepare(
                "SELECT DISTINCT 
                    nm.id, nm.business_name, nmu.staff_role
                FROM neighborhub_merchants nm
                JOIN neighborhub_merchant_users nmu ON nm.id = nmu.merchant_id
                WHERE nmu.user_id = ? AND nmu.status = 'active' AND nm.status != 'disabled'
                  AND nmu.id = (
                    SELECT mu.id FROM neighborhub_merchant_users mu
                    WHERE mu.merchant_id = nm.id AND mu.user_id = nmu.user_id AND mu.status = 'active'
                    ORDER BY CASE mu.staff_role WHEN 'owner' THEN 0 WHEN 'staff' THEN 1 WHEN 'delivery' THEN 2 ELSE 3 END
                    LIMIT 1
                  )
                ORDER BY nm.business_name ASC"
            );
            $merchantStmt->execute([$userId]);
            $userMerchantBadges = $merchantStmt->fetchAll(PDO::FETCH_ASSOC);

            // Query 2: Check for active courier registration
            $courierStmt = $db->prepare(
                "SELECT id, business_name, status
                FROM neighborhub_couriers
                WHERE user_id = ? AND status IN ('available', 'on_delivery', 'offline')"
            );
            $courierStmt->execute([$userId]);
            $courierResult = $courierStmt->fetch(PDO::FETCH_ASSOC);
            $userCourierBadge = !empty($courierResult);
        } catch (Exception $e) {
            error_log("Header role query error: " . $e->getMessage());
            // Silently fail - don't break the header
            $userMerchantBadges = array();
            $userCourierBadge = false;
        }
    }
}
?>

<ul class="header-right" data-component="header-right">

    <?php if (!empty($headerMerchant->id)): ?>
        <? render('components/header/merchant_trigger.php', array('merchant' => $headerMerchant, 'operationalStatus' => $operationalStatus, 'canOpenMerchantMenu' => $canOpenMerchantMenu)); ?>
    <?php endif; ?>

    <? if (($nh->get('view') == 'customer') && ($merchant) && ($merchant->status == 'online')) { ?>
        <li><a href="#" data-target="nh-shopping-cart-sidenav" aria-label="Open basket" class="nh-header-cart waves-effect waves-light shopping-cart-sidenav-trigger accent-4 shadow-lift round-header-action">
                <i class="fas fa-shopping-basket" aria-hidden="true"></i>
                <span class="nh-cart-subtotal-preview" aria-hidden="true" hidden></span>
                <span class="nh-cart-count-badge badge red white-text circle" aria-hidden="true" style="position: absolute; top: -4px; right: -3px; font-size: 11px; font-weight:700; display:none; min-width:20px; height:20px; line-height:20px; padding:0;">0</span>
            </a></li>
    <? } ?>

    <?php if ($isUserLoggedIn): ?>
        <!-- User Profile Dropdown with Notifications Badge -->
        <li>
            <!-- Dropdown Trigger -->
            <a class="dropdown-trigger user-badge" title="Logged in (<?= htmlspecialchars($username) ?>)" href="#!" data-target="user-dropdown" style="color: inherit; min-width: auto; position: relative;">
                <?php if (!empty($_SESSION['user']['profilePicture'])): ?>
                    <img src="<?= htmlspecialchars($_SESSION['user']['profilePicture']) ?>" alt="Profile Picture" class="circle responsive-img" style="width: 32px; height: 32px; margin-top: 9px;">
                    <!-- User Notification Badge -->
                    <span class="user-notification-badge badge red white-text" data-notification-badge style="display: none; position: absolute; top: -5px; right: -8px; font-size: 11px; font-weight: 700; min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; text-align: center;">0</span>
                    <i class="material-icons right hide-on-small-only" style="margin-right: 0; margin-left: 0; position: relative; right: 10px; top: 13px;">arrow_drop_down</i>
                <?php else: ?>
                    <i class="material-icons" data-notification-icon style="position: relative;">account_circle</i>
                    <!-- User Notification Badge -->
                    <span class="user-notification-badge badge red white-text" data-notification-badge style="display: none; position: absolute; top: -8px; right: -8px; font-size: 11px; font-weight: 700; min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; text-align: center;">0</span>
                    <i class="material-icons right hide-on-small-only" style="margin-right: 0; margin-left: 0; position: absolute; right: 0px; top: 10px; font-size: 1.3rem;">arrow_drop_down</i>
                <?php endif; ?>
            </a>

            <!-- Dropdown Structure -->
            <ul id="user-dropdown" class="dropdown-content" style="top: 60px !important;">

                <!-- Notifications Link (New) -->
                <li>
                    <a href="/?app=neighborhub&p=notifications_center&view=customer" 
                       class="user-menu-notifications" 
                       title="View all notifications"
                       style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;">
                        <span style="display: flex; align-items: center; gap: 0.75rem;">
                            <i class="material-icons" style="font-size: 1.25rem;">notifications</i>
                            <span>Notifications</span>
                        </span>
                        <span class="user-notification-count" style="font-size: 0.65rem; padding: 0.2rem 0.5rem; min-width: 20px; height: auto; line-height: 1.4; text-align: center; border-radius: 10px; color: var(--gray-700);">0</span>
                    </a>
                </li>

                <!-- Divider -->
                <li class="divider" role="separator"></li>

                <!-- ============================================================================
                     NEIGHBORHUB DYNAMIC ROLE SWITCHING MATRIX
                     ============================================================================ -->

                <?php if ($userMerchantBadges || $userCourierBadge): ?>

                    <? /*
                    <!-- Section Header: Marketplace Roles -->
                    <li class="header" style="color: var(--gray-500); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.75rem 1rem;">
                        Marketplace Roles
                    </li>
                    */ ?>

                    <!-- Merchant Terminal (If has merchant badge) -->
                    <?php if (!empty($userMerchantBadges)): ?>
                        <?php foreach ($userMerchantBadges as $merchant): ?>
                            <li>
                                <a href="/?app=neighborhub&p=dashboard&view=merchant&merchant_id=<?php echo intval($merchant['id']); ?>"
                                    title="Switch to Merchant: <?php echo htmlspecialchars($merchant['business_name']); ?>"
                                    style="<?php echo ($currentView === 'merchant') ? 'background-color: var(--gray-100); border-left: 3px solid var(--primary-color); font-weight: 600;' : ''; ?>">
                                    <i class="fas fa-store" style="color: #4ECDC4;"></i>
                                    <span style="display: inline-block;">🏪 <?php echo htmlspecialchars($merchant['business_name']); ?></span>
                                    <span style="font-size: 0.65rem; color: var(--gray-500); margin-left: 0.5rem;">
                                        (<?php echo htmlspecialchars($merchant['staff_role']); ?>)
                                    </span>
                                    <?php if ($currentView === 'merchant'): ?>
                                        <span style="float: right; color: var(--primary-color); font-weight: 700;">●</span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <!-- Customer Marketplace (Always Available) -->
                    <li>
                        <a href="/?app=neighborhub&p=dashboard&view=customer"
                            title="Switch to Customer view"
                            style="<?php echo ($currentView === 'customer') ? 'background-color: var(--gray-100); border-left: 3px solid var(--primary-color); font-weight: 600;' : ''; ?>">
                            <i class="material-icons" style="color: #FF6B6B;">shopping_cart</i>
                            Customer Marketplace
                            <?php if ($currentView === 'customer'): ?>
                                <span style="float: right; color: var(--primary-color); font-weight: 700;">●</span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Courier Board (If has courier badge) -->
                    <?php if ($userCourierBadge): ?>
                        <li>
                            <a href="/?app=neighborhub&p=dashboard&view=courier"
                                title="Switch to Courier view"
                                style="<?php echo ($currentView === 'courier') ? 'background-color: var(--gray-100); border-left: 3px solid var(--primary-color); font-weight: 600;' : ''; ?>">
                                <span class="emoji-icon">🚴</span> Courier Board
                                <?php if ($currentView === 'courier'): ?>
                                    <span style="float: right; color: var(--primary-color); font-weight: 700;">●</span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endif; ?>

                    <!-- Wonder City Dispatch (Admin/System view) -->
                    <?php if (isset($_SESSION['user']['is_admin']) && $_SESSION['user']['is_admin']): ?>
                        <li>
                            <a href="/?app=neighborhub&p=dashboard&view=wondercity"
                                title="System Dispatch Feed"
                                style="<?php echo ($currentView === 'wondercity') ? 'background-color: var(--gray-100); border-left: 3px solid var(--primary-color); font-weight: 600;' : ''; ?>">
                                <span class="emoji-icon">📡</span> Wonder City Dispatch
                                <?php if ($currentView === 'wondercity'): ?>
                                    <span style="float: right; color: var(--primary-color); font-weight: 700;">●</span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endif; ?>

                    <!-- Divider -->
                    <li class="divider" role="separator"></li>
                <?php endif; ?>
                <!-- Dashboard Link -->
                <li><a href="?p=dashboard" title="Dashboard (<?= htmlspecialchars($username) ?>)"><i class="material-icons">dashboard</i>Dashboard</a></li>

                <!-- Admin Link (if user is admin) -->
                <?php if (isset($_SESSION['user']['is_admin']) && $_SESSION['user']['is_admin']): ?>
                    <li><a href="?app=neighborhub&p=dashboard&view=admin" title="Admin Dashboard (<?= htmlspecialchars($username) ?>)"><i class="material-icons">settings</i>Admin</a></li>
                <?php endif; ?>


                <!-- Logout Link -->
                <li><a href="/?app=auth&action=logout&redirect=<?= $_SERVER['REQUEST_URI'] ?>" class="logout-btn" title="Log out (<?= htmlspecialchars($username) ?>)"><i class="material-icons">exit_to_app</i>Logout</a></li>

            </ul>
        </li>

        <!-- Fullscreen Button -->
        <!--<li><a class="fullscreen-btn"><i class="fas fa-expand"></i></a></li>-->

    <?php else: ?>

        <!-- Login Link (Not Logged In) -->
        <li style="">
            <div class="hide-on-med-and-up">
                <a class="user-badge" href="?p=login&return=<?php echo urlencode($_SERVER['REQUEST_URI']); ?>" title="Login">
                    <i class="material-icons">account_circle</i>
                </a>
            </div>
            <div class="hide-on-small-only" style="display: flex; align-items: center; justify-content: flex-end; gap: 1.1rem; margin-right: 1rem;">
                <button
                    type="button"
                    onclick="loading(4); window.location.href='/?p=login&return=<?= urlencode($_SERVER['REQUEST_URI']) ?>';"
                    id="btn-header-signin"
                    class="btn btn-text text-sm font-medium text-slate-700 hover:text-slate-900 dark:text-slate-200 dark:hover:text-white px-3 py-2 rounded-lg transition-colors"
                    data-action="open-signin-modal">
                    Sign In
                </button>

                <!-- Sign Up Button (Primary Action CTA) -->
                <button
                    type="button"
                    id="btn-header-signup"
                    class="btn btn-signup btn-primary bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold px-4 py-2 rounded-lg shadow-sm hover:shadow transition-all"
                    data-action="open-signup-modal">
                    Sign Up
                </button>
            </div>
        </li>
    <?php endif; ?>

    <li class="hide-on-small-only">
        <a class="page_link waves-effect waves-light" href="<?= $this->config['base_url'] . $_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'] ?>"><i class="material-icons">share</i></a>
    </li>

    <li class="hide-on-small-only"><a href="javascript: void(0);" onclick="mb.toggleNightMode();"><i class="fas fa-lightbulb"></i></a></li>

</ul>

<!-- Initialize SystemStatePoller for Customer Notifications -->
<?php if ($isUserLoggedIn): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Only initialize poller if polling.js is loaded
    if (typeof SystemStatePoller !== 'undefined') {
        const userId = <?php echo (int)$this->user->id; ?>;
        const merchantId = <?php echo isset($merchant) && !empty($merchant->id) ? (int)$merchant->id : 0; ?>;
        
        // Initialize unified poller that gets BOTH customer and merchant notifications
        // Poller will automatically pass merchant_id if available
        if (!window.systemStatePoller) {
            window.systemStatePoller = new SystemStatePoller('unified', userId);
            // Store merchant ID for the poller to use in API requests
            window.systemStatePoller.merchantId = merchantId;
        }
    }
});
</script>
<?php endif; ?>

<!-- Inline Styles for Dropdown Enhancement -->
<style>
    /*
    #user-dropdown {
        width: 280px !important;
    }
    */

    #user-dropdown li.header {
        display: list-item;
        cursor: default;
        padding: 0.75rem 1rem !important;
    }

    #user-dropdown li.divider {
        margin: 0.5rem 0;
    }

    #user-dropdown a {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        transition: all 150ms ease-in-out;
    }

    #user-dropdown a:hover {
        /* background-color: rgba(37, 99, 235, 0.05);* /
    }

    #user-dropdown a i.material-icons {
        font-size: 1.25rem;
        min-width: 24px;
    }

    #user-dropdown a[style*="border-left"] {
        padding-left: 1rem !important;
    }
</style>