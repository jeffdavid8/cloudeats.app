<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Dynamic Header User Dropdown with Neighborhub Fluid Role Integration
 * 
 * Queries the database to determine if the authenticated user possesses
 * active merchant staff or courier badges, and dynamically renders role
 * switching links in the profile dropdown menu.
 */
$db = $this->db;

// Initialize role badges
$userMerchantBadges = array();
$userCourierBadge = false;
$currentView = get_var('view', 'customer');
$merchant_id = get_var('merchant_id', false);
$merchant = $this->get('merchant', false);
$customerOrders = $this->get('customer_orders', array());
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

    <!-- Courier Sidenav Trigger (if user has active courier registration) -->
    <?php if ($userCourierBadge): ?>
        <?php 
        try {
            // Get courier ID from database for the logged-in user
            $courierStmt = $db->prepare(
                "SELECT id FROM neighborhub_couriers
                WHERE user_id = ? AND status IN ('available', 'on_delivery', 'offline')
                LIMIT 1"
            );
            $courierStmt->execute([$userId]);
            $courierRecord = $courierStmt->fetch(PDO::FETCH_ASSOC);
            $courierId = $courierRecord['id'] ?? 0;
            
            // Get courier notification count
            $courierNotificationCount = 0;
            if ($courierId > 0) {
                $courierNotifStmt = $db->prepare(
                    "SELECT COUNT(*) as unread_count
                    FROM neighborhub_notifications
                    WHERE recipient_type = 'courier' AND recipient_id = ? AND status = 'unread'"
                );
                $courierNotifStmt->execute([$courierId]);
                $courierNotifResult = $courierNotifStmt->fetch(PDO::FETCH_ASSOC);
                $courierNotificationCount = $courierNotifResult['unread_count'] ?? 0;
            }
        } catch (Exception $e) {
            $courierId = 0;
            $courierNotificationCount = 0;
        }
        
        if ($courierId > 0):
        ?>
            <li style="position: relative;">
                <a href="#" 
                   data-target="courier-slide-out"
                   class="courier-sidenav-trigger waves-effect waves-light"
                   data-courier-id="<?= intval($courierId) ?>"
                   title="Courier Menu"
                   aria-label="Open Courier Menu"
                   aria-expanded="false"
                   style="position: relative; color: inherit;">
                    <i class="fas fa-box"></i>
                    <!-- Courier Notification Badge -->
                    <span class="badge red white-text"  id="courier-header-notification-badge" data-notification-badge data-courier-id="<?= intval($courierId) ?>" style="position: absolute; top: -4px; right: -4px; font-size: 11px; font-weight: 700; min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; <?= intval($courierNotificationCount) > 0 ? 'display: flex;' : 'display: none;' ?> align-items: center; justify-content: center; border: 2px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.2); z-index: 10;" data-count="<?= intval($courierNotificationCount) ?>">
                        <?= intval($courierNotificationCount) ?>
                    </span>
                </a>
            </li>
        <?php endif; ?>
    <?php endif; ?>

    <? if (($this->get('show_header_shopping_basket')) && ($merchant->status == 'online')) { ?>
        <li>
            <a href="#" data-target="nh-shopping-cart-sidenav" aria-label="Open basket" class="nh-header-cart <?= $this->get('header_shopping_basket_class_list', 'waves-effect waves-light shopping-cart-sidenav-trigger accent-4 shadow-lift round-header-action') ?>">
                <i class="fas fa-shopping-basket" aria-hidden="true"></i>
                <span class="nh-cart-subtotal-preview" aria-hidden="true" hidden></span>
                <span class="nh-cart-count-badge badge red white-text circle" aria-hidden="true" style="position: absolute; top: -4px; right: -3px; font-size: 11px; font-weight:700; min-width:20px; height:20px; line-height:20px; padding:0;">0</span>
            </a>
        </li>
    <? } ?>


    <?php if ($isUserLoggedIn): ?>
        <?php 
        try {
            // Get customer (user) notification count
            $customerNotificationCount = 0;
            if ($userId) {
                $customerNotifStmt = $db->prepare(
                    "SELECT COUNT(*) as unread_count
                    FROM neighborhub_notifications
                    WHERE recipient_type = 'customer' AND recipient_id = ? AND status = 'unread'"
                );
                $customerNotifStmt->execute([$userId]);
                $customerNotifResult = $customerNotifStmt->fetch(PDO::FETCH_ASSOC);
                $customerNotificationCount = $customerNotifResult['unread_count'] ?? 0;
            }
        } catch (Exception $e) {
            $customerNotificationCount = 0;
        }
        ?>
        <!-- User Profile Dropdown -->
        <li>
            <!-- Dropdown Trigger with Notification Badge -->
            <a class="dropdown-trigger user-badge" title="Logged in (<?= htmlspecialchars($username) ?>)" href="#!" data-target="user-dropdown" style="position: relative; color: inherit; min-width: auto;">
                <?php if (!empty($_SESSION['user']['profilePicture'])): ?>
                    <img src="<?= htmlspecialchars($_SESSION['user']['profilePicture']) ?>" alt="Profile Picture" class="circle responsive-img" style="width: 32px; height: 32px; margin-top: 9px;">
                <?php else: ?>
                    <i class="material-icons">account_circle</i>
                <?php endif; ?>
                <i class="material-icons right hide-on-small-only" style="margin-right: 0; margin-left: 0; position: absolute; right: 0px; top: 10px; font-size: 1.3rem;">arrow_drop_down</i>

                <!-- Notification Badge -->
                <span class="notification-count-badge badge" id="notification-count-badge" style="position: absolute; top: -4px; right: -4px; background-color: #ff5252; color: white; font-size: 11px; font-weight: 700;  min-width: 20px; height: 20px; line-height: 20px; padding: 0; border-radius: 50%; <?= intval($customerNotificationCount) > 0 ? 'display: flex;' : 'display: none;' ?> align-items: center; justify-content: center; border: 2px solid white; box-shadow: 0 2px 4px rgba(0,0,0,0.2); z-index: 10;"
                    data-count="<?= intval($customerNotificationCount) ?>">
                    <?= intval($customerNotificationCount) ?>
                </span>
            </a>

            <!-- Dropdown Structure -->
            <ul id="user-dropdown" class="dropdown-content" style="top: 60px !important;">
                <!-- User Merchant Selector (if user is has the owner relationship)  -->
                <?
                $merchants = Merchant::getAllUserMerchants($this->user->id);
                if ($merchants): 
                ?>
                <li >
                    <select id="user-merchant-select" class="browser-default">
                        <option value="">Select Merchant</option>
                        <? foreach ($merchants as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= (get_var('merchant_id') == $m['id']) ? 'selected' : '' ?>><?= $m['id'] . ' - ' . htmlspecialchars($m['business_name']) ?></option>
                        <? endforeach; ?>
                    </select>
                </li>

                <script>
                    $(document).ready(function() {
                        // MaterializeCss initialize #user-merchant-select
                        $('#user-merchant-select').formSelect();

                        $('#user-merchant-select').on('change', function() {
                            const url = new URL(window.location.href);
                            if (this.value == '') {
                                // set this.value (select) to current url merchant_id to match URL
                                this.value = url.searchParams.get('merchant_id');                                
                                return;
                            }
                            // return the current URL with only "&view&merchant_id&p" param
                            url.searchParams.set('merchant_id', this.value);
                            // Remove all other query params except "view", "merchant_id", and "p"
                            const allowedParams = ['app', 'view', 'merchant_id', 'p'];
                            for (const param of url.searchParams.keys()) {
                                if (!allowedParams.includes(param)) {
                                    url.searchParams.delete(param);
                                }
                            }
                            loading(5);
                            window.location.href = url.toString();
                        });

                     });
                </script>
                <? endif; ?>

                <!-- My CloudEats -->
                <li>
                    <a href="/?app=neighborhub&view=customer&p=dashboard" class="" style="color: var(--primary-color);">
                        <i class="fas fa-receipt"></i> My CloudEats.app
                    </a>
                </li>
                <!-- Customer Marketplace (Always Available) -->
                <li>
                    <a href="/"
                        title="Switch to Customer view"
                        style="">
                        <i class="material-icons" style="">shopping_cart</i>
                        Marketplace
                    </a>
                </li>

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
                    <?php /*
                    if (!empty($userMerchantBadges)): ?>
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
                    */ ?>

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

                <!-- ============================================================================
                     NOTIFICATIONS SECTION
                     ============================================================================ -->
                <li class="header" style="color: var(--gray-500); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.75rem 1rem;">
                    <span>🔔 Notifications</span>
                    <span style="float: right; cursor: pointer; font-size: 0.65rem; color: var(--primary-color);"
                        onclick="event.stopPropagation(); NotificationUI.markAllAsRead()">Mark all</span>
                </li>

                <!-- Notifications List Container -->
                <div id="notification-dropdown-list" style="max-height: 400px; overflow-y: auto; min-width: 320px;">
                    <!-- Loading State -->
                    <li style="padding: 1rem; text-align: center; color: var(--gray-500);">
                        <small><i>Loading notifications...</i></small>
                    </li>
                </div>

                <!-- View All Notifications Link -->
                <li class="divider" role="separator"></li>
                <li>
                    <a href="/?app=neighborhub&p=notifications_center"
                        style="text-align: center; color: var(--primary-color); font-weight: 600; padding: 0.5rem 1rem !important;">
                        <i class="material-icons" style="font-size: 1rem;">arrow_forward</i> View All Notifications
                    </a>
                </li>

                <!-- Divider before account options -->
                <li class="divider" role="separator"></li>

                <!-- Admin Link (if user is admin) -->
                <?php if (isset($_SESSION['user']['is_admin']) && $_SESSION['user']['is_admin']): ?>
                    <li><a href="?app=neighborhub&p=dashboard&view=admin" title="Admin Dashboard (<?= htmlspecialchars($username) ?>)"><i class="material-icons">settings</i>Admin</a></li>
                <?php endif; ?>

                <!-- Customer Settings Link -->
                <li><a href="?app=neighborhub&view=customer&p=settings"><i class="material-icons">settings</i>Settings</a></li>


                <!-- Logout Link -->
                <li><a href="/?app=auth&action=logout&redirect=<?= $_SERVER['REQUEST_URI'] ?>" class="logout-btn" title="Log out (<?= htmlspecialchars($username) ?>)"><i class="material-icons">exit_to_app</i>Logout</a></li>

            </ul>
        </li>

        <!-- Fullscreen Button -->
        <!--<li><a class="fullscreen-btn"><i class="fas fa-expand"></i></a></li>-->

    <?php else: ?>

        <!-- Login Link (Not Logged In) -->
        <li style="">
            <div class="small-links <?= (get_var('p') !== 'merchant_products') ? 'hide-on-med-and-up' : '' ?>">
                <a class="user-badge" href="?p=login&return=<?php echo urlencode($_SERVER['REQUEST_URI']); ?>" title="Login">
                    <i class="material-icons">account_circle</i>
                </a>
            </div>
            <div class="large-links <?= (get_var('p') !== 'merchant_products') ? 'hide-on-small-only' : 'hide' ?>" style="display: flex; align-items: center; justify-content: flex-end; gap: 1.1rem; margin-right: 1rem;">
                <button
                    type="button"
                    <? /* onclick="loading(4); window.location.href='/?p=login&return=<?= urlencode($_SERVER['REQUEST_URI']) ?>';" */ ?>
                    onclick="loading(4); window.location.href='/?p=login';"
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
        /* background-color: rgba(37, 99, 235, 0.05);*/
    }

    #user-dropdown a i.material-icons {
        font-size: 1.25rem;
        min-width: 24px;
    }

    #user-dropdown a[style*="border-left"] {
        padding-left: 1rem !important;
    }

    #notification-dropdown-list {
        list-style: none;
    }

    #notification-dropdown-list li {
        list-style: none;
    }

    .notification-dropdown-item {
        position: relative;
        display: flex;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        cursor: pointer;
        transition: background-color 150ms ease;
        border-bottom: 1px solid var(--gray-200);
    }

    .notification-dropdown-item:hover {
        background-color: var(--gray-50);
    }

    .notification-dropdown-item.unread {
        background-color: rgba(37, 99, 235, 0.03);
        border-left: 3px solid var(--primary-color);
        font-weight: 500;
    }

    .notification-dropdown-item-icon {
        min-width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background-color: var(--gray-100);
        font-size: 1rem;
        flex-shrink: 0;
    }

    .notification-dropdown-item-content {
        flex-grow: 1;
        min-width: 0;
    }

    .notification-dropdown-item-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.25rem;
        white-space: normal;
        word-wrap: break-word;
    }

    .notification-dropdown-item-message {
        font-size: 0.8rem;
        color: var(--gray-700);
        line-height: 1.4;
        white-space: normal;
        word-wrap: break-word;
        margin-bottom: 0.5rem;
    }

    .notification-dropdown-item-time {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .notification-dropdown-item-actions {
        display: flex;
        gap: 0.5rem;
        justify-content: flex-end;
    }

    .notification-dropdown-item-actions button {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        background: none;
        border: 1px solid var(--gray-300);
        border-radius: 3px;
        cursor: pointer;
        transition: all 150ms ease;
        color: var(--gray-700);
    }

    .notification-dropdown-item-actions button:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
    }

    #notification-dropdown-list .empty-state {
        padding: 2rem 1rem;
        text-align: center;
        color: var(--gray-500);
    }

    #notification-dropdown-list .empty-state i {
        font-size: 2rem;
        display: block;
        margin-bottom: 0.5rem;
        opacity: 0.5;
    }
</style>

<script>
    /**
     * NotificationUI - Header Dropdown Notification Controller
     */
    const NotificationUI = {
        isLoading: false,

        /**
         * Initialize notification UI
         */
        init: function() {
            // Initial load on page load
            setTimeout(() => this.loadDropdownNotifications(), 500);
            this.updateNotificationBadge();

            // Setup Notification Polling listener
            if (typeof NotificationPoller !== 'undefined') {
                NotificationPoller.connect();
                NotificationPoller.on('notification', (data) => {
                    this.handleNewNotification(data);
                });
            } else {
                // Polling fallback - every 10 seconds
                setInterval(() => {
                    this.updateNotificationBadge();
                }, 10000);
            }

            // Listen for dropdown open
            const userDropdown = document.querySelector('.dropdown-trigger.user-badge');
            if (userDropdown) {
                userDropdown.addEventListener('click', () => {
                    setTimeout(() => this.loadDropdownNotifications(), 100);
                });
            }
        },

        /**
         * Load notifications for dropdown
         */
        loadDropdownNotifications: function() {
            if (this.isLoading) return;
            this.isLoading = true;

            const container = document.getElementById('notification-dropdown-list');
            if (!container) {
                this.isLoading = false;
                return;
            }

            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'POST',
                data: {
                    status: 'unread',
                    limit: 5
                },
                success: (response) => {
                    if (response.success && response.data && response.data.length > 0) {
                        this.renderDropdownNotifications(response.data, container);
                    } else {
                        container.innerHTML = this.getEmptyTemplate();
                    }
                    this.isLoading = false;
                },
                error: (error) => {
                    console.error('Failed to load dropdown notifications:', error);
                    container.innerHTML = '<li style="padding: 1rem; text-align: center; color: red;"><small>Error loading notifications</small></li>';
                    this.isLoading = false;
                }
            });
        },

        /**
         * Render dropdown notifications
         */
        renderDropdownNotifications: function(notifications, container) {
            let html = '';
            notifications.forEach((notif) => {
                const icon = this.getIconForType(notif.notification_type);
                const time = this.formatTime(notif.created_at);

                html += `
                <div class="notification-dropdown-item ${notif.status === 'unread' ? 'unread' : ''}" 
                     data-notification-id="${notif.id}"
                     onclick="NotificationUI.handleNotificationClick(${notif.id}, '${notif.action_url || ''}')">
                    
                    <div class="notification-dropdown-item-icon">
                        <i class="material-icons">${icon}</i>
                    </div>
                    
                    <div class="notification-dropdown-item-content">
                        <div class="notification-dropdown-item-title">${this.escapeHtml(notif.title)}</div>
                        <div class="notification-dropdown-item-message">${this.escapeHtml(notif.message)}</div>
                        <div class="notification-dropdown-item-time">${time}</div>
                    </div>
                    
                    <div class="notification-dropdown-item-actions" style="position: absolute; right: 1rem; top: 0.75rem;">
                        ${notif.status === 'unread' ? `
                            <button onclick="event.stopPropagation(); NotificationUI.markAsRead(${notif.id})" 
                                    title="Mark as read">✓</button>
                        ` : ''}
                        <button onclick="event.stopPropagation(); NotificationUI.dismiss(${notif.id})" 
                                title="Dismiss">✕</button>
                    </div>
                </div>
            `;
            });

            container.innerHTML = html;
        },

        /**
         * Handle notification click
         */
        handleNotificationClick: function(notificationId, actionUrl) {
            this.markAsRead(notificationId);
            if (actionUrl) {
                window.location.href = actionUrl;
            }
        },

        /**
         * Mark notification as read
         */
        markAsRead: function(notificationId) {
            mb.ajax({
                url: '/?api=neighborhub&action=mark_notification_read',
                type: 'POST',
                data: {
                    notification_id: notificationId
                },
                success: (response) => {
                    if (response.success) {
                        this.loadDropdownNotifications();
                        this.updateNotificationBadge();
                    }
                }
            });
        },

        /**
         * Mark all as read
         */
        markAllAsRead: function() {
            mb.ajax({
                url: '/?api=neighborhub&action=mark_all_notifications_read',
                type: 'POST',
                success: (response) => {
                    if (response.success) {
                        this.loadDropdownNotifications();
                        this.updateNotificationBadge();
                    }
                }
            });
        },

        /**
         * Dismiss notification
         */
        dismiss: function(notificationId) {
            mb.ajax({
                url: '/?api=neighborhub&action=dismiss_notification',
                type: 'POST',
                data: {
                    notification_id: notificationId
                },
                success: (response) => {
                    if (response.success) {
                        this.loadDropdownNotifications();
                        this.updateNotificationBadge();
                    }
                }
            });
        },

        /**
         * Update notification badge count
         */
        updateNotificationBadge: function() {
            if (mb.user) {
                mb.ajax({
                    url: '/?api=neighborhub&action=get_unread_notification_count',
                    type: 'POST',
                    success: (response) => {
                        if (response.success) {
                            const badge = document.getElementById('notification-count-badge');
                            if (badge) {
                                const count = response.unread_count || 0;
                                badge.textContent = Math.min(count, 99);
                                badge.style.display = count > 0 ? 'flex' : 'none';
                                badge.setAttribute('data-count', count);
                                badge.setAttribute('data-notification-badge', '');
                            }
                        }
                    }
                });
            }
        },

        /**
         * Handle new notification from WebSocket
         */
        handleNewNotification: function(data) {
            this.updateNotificationBadge();
            this.loadDropdownNotifications();

            // Show toast
            if (typeof M !== 'undefined' && M.toast) {
                M.toast({
                    html: `<span>${data.title}</span>`,
                    classes: 'notification-toast',
                    displayLength: 4000
                });
            }
        },

        /**
         * Get icon for notification type
         */
        getIconForType: function(type) {
            const iconMap = {
                'scheduled_order_placed': 'schedule',
                'scheduled_order_accepted': 'check_circle',
                'scheduled_order_rejected': 'cancel',
                'order_ready': 'package',
                'order_status_update': 'info',
                'merchant_online': 'store',
                'menu_item_unavailable': 'warning'
            };
            return iconMap[type] || 'notifications';
        },

        /**
         * Format time
         */
        formatTime: function(timestamp) {
            const now = new Date();
            const date = new Date(timestamp);
            const diff = now - date;

            const minutes = Math.floor(diff / 60000);
            const hours = Math.floor(diff / 3600000);
            const days = Math.floor(diff / 86400000);

            if (minutes < 1) return 'just now';
            if (minutes < 60) return `${minutes}m ago`;
            if (hours < 24) return `${hours}h ago`;
            if (days < 7) return `${days}d ago`;

            return date.toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric'
            });
        },

        /**
         * Escape HTML
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        /**
         * Empty state template
         */
        getEmptyTemplate: function() {
            return `
            <div class="empty-state">
                <i class="material-icons">notifications_none</i>
                <p style="margin: 0.5rem 0; font-size: 0.85rem;">No new notifications</p>
            </div>
        `;
        }
    };

    // Initialize on document ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => NotificationUI.init());
    } else {
        NotificationUI.init();
    }
</script>

<script>
    /**
     * Courier Sidenav Controller
     */
    window.CourierSidenavController = {
        courierId: null,
        notificationsCache: [],

        /**
         * Initialize courier sidenav
         */
        init: function() {
            // Get courier ID from badge element
            const badge = document.getElementById('courier-header-notification-badge');
            if (!badge) return;

            this.courierId = badge.getAttribute('data-courier-id');
            if (!this.courierId) return;

            //console.log('[Neighborhub] Initializing CourierSidenavController with courier_id:', this.courierId);

            // Setup sidenav
            this.setupSidenav();

            // Setup event listeners
            this.setupEventListeners();

            // Load initial notifications
            this.loadNotificationPreviews();

            // Listen to polling system for real-time updates
            if (window.systemStatePoller) {
                //console.log('[Neighborhub] CourierSidenav: Listening to SystemStatePoller');
                window.systemStatePoller.courierSidenavController = this;
            }
        },

        /**
         * Setup sidenav initialization
         */
        setupSidenav: function() {
            const sidenavEl = document.getElementById('courier-slide-out');
            if (!sidenavEl) return;

            const instance = M.Sidenav.init(sidenavEl, {
                edge: 'right',
                outDuration: 200,
                draggable: false,
                autoOpen: false,
                onOpenStart: () => {
                    document.querySelector('.courier-sidenav-trigger').setAttribute('aria-expanded', 'true');
                },
                onCloseStart: () => {
                    document.querySelector('.courier-sidenav-trigger').setAttribute('aria-expanded', 'false');
                },
            });

            //console.log('[Neighborhub] Courier sidenav initialized');
        },

        /**
         * Setup event listeners
         */
        setupEventListeners: function() {
            const closeBtn = document.querySelector('.courier-sidenav-close');
            const trigger = document.querySelector('.courier-sidenav-trigger');
            const dashboardLink = document.getElementById('courier-dashboard-link');
            const viewAllLink = document.getElementById('courier-view-all-notifications');

            if (closeBtn) {
                closeBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const instance = M.Sidenav.getInstance(document.getElementById('courier-slide-out'));
                    if (instance) instance.close();
                });
            }

            if (trigger) {
                trigger.addEventListener('click', (e) => {
                    e.preventDefault();
                    const instance = M.Sidenav.getInstance(document.getElementById('courier-slide-out'));
                    if (instance) {
                        if (instance.isOpen) {
                            instance.close();
                        } else {
                            instance.open();
                            // Load notifications when opening
                            this.loadNotificationPreviews();
                        }
                    }
                });
            }

            if (dashboardLink) {
                dashboardLink.href = `/?app=neighborhub&view=courier&p=dashboard&courier_id=${this.courierId}`;
            }

            if (viewAllLink) {
                viewAllLink.href = `/?app=neighborhub&view=courier&p=notifications_center&courier_id=${this.courierId}`;
            }
        },

        /**
         * Load and display notification previews
         */
        loadNotificationPreviews: function() {
            mb.ajax({
                url: '/?api=neighborhub&action=get_notifications',
                type: 'POST',
                data: JSON.stringify({
                    user_type: 'courier',
                    courier_id: this.courierId,
                    status: 'all',
                    limit: 5,
                    offset: 0
                }),
                success: (response) => {
                    if (response.success && response.data) {
                        this.notificationsCache = response.data;
                        this.renderNotificationPreviews(response.data);
                    }
                },
                error: (error) => {
                    console.error('[Neighborhub] Failed to load courier notification previews:', error);
                }
            });
        },

        /**
         * Render notification previews
         */
        renderNotificationPreviews: function(notifications) {
            const container = document.getElementById('courier-notifications-preview');
            if (!container) return;

            if (!notifications || notifications.length === 0) {
                container.innerHTML = `
                    <li style="padding: 1rem; text-align: center; color: var(--gray-500);">
                        <i class="material-icons" style="font-size: 2rem; opacity: 0.5;">notifications_none</i>
                        <p style="font-size: 0.85rem; margin: 0.5rem 0 0 0;">No notifications</p>
                    </li>
                `;
                return;
            }

            container.innerHTML = notifications.map(notif => `
                <li style="border-bottom: 1px solid var(--gray-200); padding: 0;">
                    <a href="${notif.action_url || '#'}" 
                       style="display: block; padding: 0.75rem 1rem; color: inherit; text-decoration: none; transition: background-color 150ms ease;"
                       onmouseover="this.style.backgroundColor = 'var(--gray-100)'"
                       onmouseout="this.style.backgroundColor = 'transparent'">
                        <div style="display: flex; gap: 0.75rem;">
                            <div style="flex-shrink: 0;">
                                <i class="material-icons" style="font-size: 1.25rem; color: ${this.getPriorityColor(notif.priority)}; margin-top: 2px;">
                                    ${this.getIconForType(notif.notification_type)}
                                </i>
                            </div>
                            <div style="flex: 1; min-width: 0;">
                                <div style="font-weight: ${notif.status === 'unread' ? '600' : '500'}; font-size: 0.9rem; color: var(--gray-900); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    ${this.escapeHtml(notif.title)}
                                </div>
                                <div style="font-size: 0.8rem; color: var(--gray-600); margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                    ${this.escapeHtml(notif.message)}
                                </div>
                                <div style="font-size: 0.75rem; color: var(--gray-500); margin-top: 4px;">
                                    ${this.formatTime(notif.created_at)}
                                </div>
                            </div>
                            ${notif.status === 'unread' ? '<div style="width: 8px; height: 8px; border-radius: 50%; background-color: var(--primary-color); flex-shrink: 0; margin-top: 6px;"></div>' : ''}
                        </div>
                    </a>
                </li>
            `).join('');

            this.updateLastUpdateTime();
        },

        /**
         * Handle new notification from polling system
         */
        onPolledNotification: function(notification) {
            console.log('[Neighborhub] CourierSidenav: Received polled notification:', notification);
            // Reload notification previews
            this.loadNotificationPreviews();
        },

        /**
         * Update last update time
         */
        updateLastUpdateTime: function() {
            const timeEl = document.getElementById('courier-sidenav-last-update');
            if (timeEl) {
                timeEl.textContent = this.formatTime(new Date());
            }
        },

        /**
         * Get priority color
         */
        getPriorityColor: function(priority) {
            const colorMap = {
                'urgent': '#ff5252',
                'high': '#ff9800',
                'normal': '#2196F3',
                'low': '#4CAF50'
            };
            return colorMap[priority] || '#2196F3';
        },

        /**
         * Get icon for notification type
         */
        getIconForType: function(type) {
            const iconMap = {
                'delivery_assigned': 'local_shipping',
                'delivery_ready': 'package',
                'delivery_route': 'directions',
                'delivery_complete': 'check_circle',
                'delivery_issue': 'warning',
                'order_status_update': 'info',
                'courier_online': 'store'
            };
            return iconMap[type] || 'notifications';
        },

        /**
         * Format time
         */
        formatTime: function(timestamp) {
            const now = new Date();
            const date = new Date(timestamp);
            const diff = now - date;

            const minutes = Math.floor(diff / 60000);
            const hours = Math.floor(diff / 3600000);
            const days = Math.floor(diff / 86400000);

            if (minutes < 1) return 'just now';
            if (minutes < 60) return `${minutes}m ago`;
            if (hours < 24) return `${hours}h ago`;
            if (days < 7) return `${days}d ago`;

            return date.toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric'
            });
        },

        /**
         * Escape HTML
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    // Initialize on document ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.CourierSidenavController.init());
    } else {
        window.CourierSidenavController.init();
    }

    // Initialize SystemStatePoller for notification badge updates (customer, merchant, courier)
    document.addEventListener('DOMContentLoaded', function() {
        // Only initialize poller if polling.js is loaded
        if (typeof SystemStatePoller !== 'undefined') {
            const userId = <?php echo $isUserLoggedIn ? (int)$_SESSION['user']['id'] : 0; ?>;
            
            if (userId) {
                // Initialize unified poller that gets customer notifications (and merchant/courier if applicable)
                // Only create one instance - reuse if already exists
                if (!window.systemStatePoller) {
                    window.systemStatePoller = new SystemStatePoller('unified', userId);
                    //console.log('[Neighborhub] SystemStatePoller initialized from header_right for user:', userId);
                }
            }
        }
    });
</script>