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
                WHERE nm.user_id = ? AND nmu.status = 'active' AND nm.status != 'disabled'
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

    <? if (($this->get('show_header_shopping_basket')) && ($merchant->status == 'online')) { ?>
        <li>
            <a href="#" data-target="nh-shopping-cart-sidenav" aria-label="Open basket" class="nh-header-cart <?= $this->get('header_shopping_basket_class_list', 'waves-effect waves-light shopping-cart-sidenav-trigger accent-4 shadow-lift round-header-action') ?>">
                <i class="fas fa-shopping-basket" aria-hidden="true"></i>
                <span class="nh-cart-subtotal-preview" aria-hidden="true" hidden></span>
                <span class="nh-cart-count-badge badge red white-text circle" aria-hidden="true" style="position: absolute; top: -4px; right: -3px; font-size: 11px; font-weight:700; display:none; min-width:20px; height:20px; line-height:20px; padding:0;">0</span>
            </a></li>
    <? } ?>


    <?php if ($isUserLoggedIn): ?>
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
                <span class="notification-count-badge badge" id="notification-count-badge"
                    style="
                        position: absolute;
                        top: -8px;
                        right: -8px;
                        background-color: #ff5252;
                        color: white;
                        font-size: 11px;
                        font-weight: 700;
                        min-width: 20px;
                        height: 20px;
                        line-height: 20px;
                        padding: 0;
                        border-radius: 50%;
                        display: none;
                        align-items: center;
                        justify-content: center;
                        border: 2px solid white;
                        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
                        z-index: 10;
                    "
                    data-count="0">
                    0
                </span>
            </a>

            <!-- Dropdown Structure -->
            <ul id="user-dropdown" class="dropdown-content" style="top: 60px !important;">
                <?
                if (($currentView == 'customer') && (!empty($customerOrders))): ?>
                    <li>
                        <a href="/?app=neighborhub&view=customer&p=dashboard" class="" style="color: var(--primary-color);">
                            <i class="fas fa-receipt"></i> My CloudEats
                        </a>
                    </li>
                <? endif; ?>
                <!-- Customer Marketplace (Always Available) -->
                <li>
                    <a href="/"
                        title="Switch to Customer view"
                        style="">
                        <i class="material-icons" style="">shopping_cart</i>
                        Customer Marketplace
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

            // Setup WebSocket listener
            if (typeof WebSocketManager !== 'undefined') {
                WebSocketManager.connect();
                WebSocketManager.on('notification', (data) => {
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