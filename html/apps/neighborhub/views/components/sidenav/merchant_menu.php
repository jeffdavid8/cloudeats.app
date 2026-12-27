<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Neighborhub Merchant Nav Menu
 * 
 * @var object $merchant  - Active merchant profile
 * 
 */
$merchant = $this->get('merchant');
$rawStatus = strtolower(trim($merchant->status ?? ''));
$isShopOnline = ($rawStatus === 'active' || $rawStatus === 'online' || $rawStatus === '1' || $merchant->status === 1);

// Get merchant notification count
$merchantNotificationCount = Notification::getUnreadCount($merchant->id, 'merchant');

if ($this->user->is_admin):
    $merchants = Merchant::getAllMerchants();
?>
    <li style="padding: 0.5rem 1rem;">
        <select id="merchant-select" class="browser-default" onchange="window.location.href = updateQueryStringParameter('merchant_id', this.value); loading(5);">
            <option value="">Select Merchant</option>
            <? foreach ($merchants as $m): ?>
                <option value="<?= $m->id ?>" <?= (get_var('merchant_id') == $m->id) ? 'selected' : '' ?>><?= $m->id . ' - ' . htmlspecialchars($m->business_name) ?></option>
            <? endforeach; ?>
        </select>
    </li>

    <script>
        function updateQueryStringParameter(key, value) {
            // return the current URL with only "&view&merchant_id&p" param
            const url = new URL(window.location.href);
            url.searchParams.set(key, value);
            // Remove all other query params except "view", "merchant_id", and "p"
            const allowedParams = ['app', 'view', 'merchant_id', 'p'];
            for (const param of url.searchParams.keys()) {
                if (!allowedParams.includes(param)) {
                    url.searchParams.delete(param);
                }
            }
            return url.toString();
        }
    </script>
<?php
endif;
?>
<!-- Notifications Section Wrapper -->
<li class="no-padding">
    <ul class="collapsible collapsible-accordion">
        <li>
            <a class="collapsible-header" style="position: relative;">
                <i class="fas fa-bell" style="width: 1.5rem; display: flex; align-items: center; justify-content: center;"></i> Notifications<i class="material-icons right">arrow_drop_down</i>
                <span class="badge red white-text" style="font-size: 0.65rem; padding: 0.2rem 0.5rem; min-width: 20px; text-align: center; border-radius: 10px; float: none; display: inline-flex; align-items: center; justify-content: center;    height: auto; line-height: normal; margin: 0px; position: absolute; top: 0px; right: 0px; transform: translate(-25%, 25%);" data-notification-badge data-merchant-id="<?= $merchant->id ?>">
                </span>
            </a>
            <div class="collapsible-body">
                <ul>
                    <!-- Notifications Preview Section -->
                    <li style="color: var(--gray-500); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.75rem 1rem; display: flex; justify-content: space-between; align-items: center;">
                        <span>🔔 Recent Notifications</span>
                        <span style="cursor: pointer; font-size: 0.65rem; color: var(--primary-color);"
                            onclick="event.stopPropagation(); if (window.MerchantNotificationCenter) MerchantNotificationCenter.markAllAsRead()">
                            Mark all
                        </span>
                    </li>

                    <!-- Notifications List Container -->
                    <li style="max-height: 300px; overflow-y: auto; padding: 0;">
                        <ul id="merchant-sidenav-notifications-list" style="padding: 0; margin: 0; list-style: none;">
                            <!-- Notifications will be loaded here -->
                            <li style="padding: 1rem; text-align: center; color: var(--gray-500); font-size: 0.9rem;">
                                <i class="material-icons" style="font-size: 1.5rem; opacity: 0.5; display: block; margin-bottom: 0.5rem;">notifications_none</i>
                                <span>No notifications</span>
                            </li>
                        </ul>
                    </li>
                    <li><a href="/?app=neighborhub&view=merchant&merchant_id=<?= $merchant->id ?>&p=notifications_center" style="position: relative;">
                            <span style="display: flex; align-items: center; gap: 0.5rem;">
                                <i class="fas fa-bell" style="width: 1.5rem; display: flex; align-items: center; justify-content: center;"></i> View All
                            </span>
                        </a>
                    </li>

                    <li class="divider" tabindex="-1"></li>


                </ul>
            </div>
        </li>
    </ul>
</li>
<!-- Merchant Sidenav Notifications Manager -->
<script>
    /**
     * Load recent notifications into the merchant sidenav
     */
    function loadMerchantSidenavNotifications() {
        const listContainer = document.getElementById('merchant-sidenav-notifications-list');
        if (!listContainer) return;

        mb.ajax({
            url: '/?api=neighborhub&action=get_notifications',
            type: 'POST',
            data: JSON.stringify({
                user_type: 'merchant',
                merchant_id: <?= $merchant->id ?>,
                status: 'all',
                limit: 5,
                offset: 0
            }),
            success: (response) => {
                if (response.success && response.data && response.data.length > 0) {
                    let html = '';
                    response.data.slice(0, 5).forEach((notif) => {
                        const icon = getNotificationIcon(notif.notification_type || 'info');
                        const time = formatNotificationTime(notif.created_at);
                        // if we are on the merchant dashboard and the notif.notification_type is scheduled_order_placed, scroll to it and highlight the card on the dashboard when clicked
                        // get order_id from action_url (eg. "/?app=neighborhub&view=merchant&p=dashboard&scheduled-order=169")
                        const actionUrl = notif.action_url;
                        const orderId = actionUrl.split('scheduled-order=')[1];
                        const isScheduled = notif.notification_type === 'scheduled_order_placed';
                        const isDashboard = window.location.href.includes('p=dashboard');
                        const scrollToCard = isScheduled && isDashboard;
                        let onclickHtml = `window.location.href = '${notif.action_url}'`;
                        if (scrollToCard) onclickHtml = `scrollToScheduledOrder(${orderId})`;

                        html += `
                            <li style="border-bottom: 1px solid var(--gray-300); padding: 0.75rem 1rem; cursor: pointer; transition: all 150ms ease;"
                                onmouseover="this.style.backgroundColor='rgba(37, 99, 235, 0.05)'"
                                onmouseout="this.style.backgroundColor='transparent'"
                                onclick="${onclickHtml}">
                                <div style="font-size: 0.85rem; font-weight: 500; color: var(--gray-900); margin-bottom: 0.25rem;">
                                    ${notif.title}
                                </div>
                                <div style="font-size: 0.8rem; line-height: 1.2rem; color: var(--gray-600); margin-bottom: 0.5rem;">
                                    ${notif.message}
                                </div>
                                <div style="font-size: 0.7rem; color: var(--gray-500);">
                                    ${time}
                                </div>
                            </li>
                        `;
                    });
                    listContainer.innerHTML = html;
                } else {
                    listContainer.innerHTML = `
                        <li style="padding: 1rem; text-align: center; color: var(--gray-500); font-size: 0.9rem;">
                            <i class="material-icons" style="font-size: 1.5rem; opacity: 0.5; display: block; margin-bottom: 0.5rem;">notifications_none</i>
                            <span>No notifications</span>
                        </li>
                    `;
                }
            },
            error: () => {
                console.log('Could not load notifications for sidenav');
            }
        });
    }

    function scrollToScheduledOrder(orderId) {
        const instance = M.Sidenav.getInstance($("#merchant-slide-out"));
        var $sidenavOverlay = $(".sidenav-overlay");
        if (instance.isOpen) {
            instance.close();
            $sidenavOverlay.css("opacity", "0");
        }
        const el = document.querySelector('[data-order-id="' + orderId + '"]');
        el?.scrollIntoView();
        el?.classList.add('kds-focused');
    }

    /**
     * Get icon for notification type
     */
    function getNotificationIcon(type) {
        const iconMap = {
            'order': 'shopping_cart',
            'scheduled_order': 'schedule',
            'alert': 'warning',
            'info': 'info',
            'success': 'check_circle',
            'default': 'notifications'
        };
        return iconMap[type] || iconMap['default'];
    }

    /**
     * Format notification time
     */
    function formatNotificationTime(timestamp) {
        const date = new Date(timestamp);
        const now = new Date();
        const diff = now - date;
        const minutes = Math.floor(diff / 60000);
        const hours = Math.floor(diff / 3600000);
        const days = Math.floor(diff / 86400000);

        if (minutes < 1) return 'just now';
        if (minutes < 60) return minutes + 'm ago';
        if (hours < 24) return hours + 'h ago';
        if (days < 7) return days + 'd ago';

        return date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric'
        });
    }

    // Load notifications on page load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadMerchantSidenavNotifications);
    } else {
        loadMerchantSidenavNotifications();
    }

    // Reload notifications when sidenav opens
    const merchantSlideout = document.getElementById('merchant-slide-out');
    if (merchantSlideout) {
        merchantSlideout.addEventListener('click', loadMerchantSidenavNotifications);
    }
</script>
<?
// Get the current URL path and query string to match against hrefs
$current_url = $_SERVER['REQUEST_URI'];

$menu_items = [
    /*
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=notifications_center',
        'icon' => 'fas fa-bell',
        'title' => 'Notifications',
        'badge' => $merchantNotificationCount > 0 ? $merchantNotificationCount : null,
        'badge_attr' => 'data-notification-badge data-merchant-id=' . $merchant->id,
    ],
    */
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=dashboard',
        'icon' => 'fas fa-store',
        'title' => 'Dashboard'
    ],
    [
        'href' => '/?app=neighborhub&p=pos&view=merchant&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-store',
        'title' => 'POS'
    ],
    [
        'href' => '/?app=neighborhub&view=customer&p=merchant_products&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-store',
        'title' => 'Storefront'
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&p=storefront_editor&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-edit',
        'title' => 'Storefront Editor'
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=screen&screen=expo',
        'icon' => 'fas fa-stream',
        'title' => 'Expo',
        'style' => 'text-transform: capitalize;'
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=screen&screen=lobby',
        'icon' => 'fas fa-chair',
        'title' => 'Lobby',
        'style' => 'text-transform: capitalize;'
    ],
    [
        'type' => 'divider' // Structural element
    ],
    [
        'href' => '#data-export-modal',
        'icon' => 'fas fa-file-download left',
        'title' => 'Export Data',
        'class' => 'modal-trigger',
        'url_conditions' => [
            'view' => 'merchant',
            'merchant_id' => $merchant->id,
            'p' => 'merchant_management'
        ],
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=products',
        'icon' => 'fas fa-box-open',
        'title' => 'Products'
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&merchant_id=' . $merchant->id . '&p=menus',
        'icon' => 'fas fa-concierge-bell',
        'title' => 'Menus'
    ],
    [
        'href' => '/?app=neighborhub&view=merchant&p=merchant_management&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-cog',
        'title' => 'Store Settings & Staff'
    ],
    [
        'href' => '/?app=neighborhub&view=admin&p=edit_merchant&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-user-edit',
        'title' => 'Edit Merchant Profile',
        'admin_only' => true
    ],
    [
        'href' => '/?app=neighborhub&view=admin&merchant_id=' . $merchant->id,
        'icon' => 'fas fa-user-shield',
        'title' => 'Neighborhub Admin',
        'style' => 'text-transform: capitalize;',
        'admin_only' => true
    ]
];

foreach ($menu_items as $item):

    // Skip rendering if the item is admin-only and the user is not an admin
    if (!empty($item['admin_only']) && !$this->user->is_admin) {
        continue;
    }

    if (!empty($item['url_conditions'])) {
        $conditions_met = true;
        foreach ($item['url_conditions'] as $key => $value) {
            if (get_var($key) != $value) {
                $conditions_met = false;
                break;
            }
        }
        if (!$conditions_met) {
            continue; // Skip this item if conditions are not met
        }
    }

    // Render divider item
    if (isset($item['type']) && $item['type'] === 'divider') {
        echo '<li class="divider" tabindex="-1"></li>';
        continue;
    }

    // Determine if this item matches the current page URL
    $isActive = ($current_url === $item['href']) ? 'class="active"' : '';

    // Fallback classes and inline styles
    $anchorClass = isset($item['class']) ? 'class="' . $item['class'] . '"' : '';
    $inlineStyle = isset($item['style']) ? 'style="' . $item['style'] . '"' : '';
?>

    <li <?= $isActive ?>>
        <a href="<?= htmlspecialchars($item['href']) ?>" <?= $anchorClass ?> <?= $inlineStyle ?> style="display: flex; align-items: center; <?= !empty($item['badge']) ? 'justify-content: space-between;' : '' ?> position: relative;">
            <span style="display: flex; align-items: center; gap: 0.5rem;">
                <i class="<?= htmlspecialchars($item['icon']) ?>" style="width: 1.5rem; display: flex; align-items: center; justify-content: center;"></i> <?= htmlspecialchars($item['title']) ?>
            </span>
            <?php if (!empty($item['badge'])): ?>
                <span class="badge red white-text" style="font-size: 0.65rem;
    padding: 0.2rem 0.5rem; min-width: 20px; text-align: center; border-radius: 10px; float: none; display: inline-flex; align-items: center; justify-content: center;    height: auto; line-height: normal; margin: 0px; position: absolute; top: 0px; right: 0px; transform: translate(-25%, 25%);" <?= $item['badge_attr'] ?? '' ?>>
                    <?= $item['badge'] ?>
                </span>
            <?php endif; ?>
        </a>
    </li>
<?php endforeach; ?>
<? /* 
<li>
  <a href="#!" class="store-status-option" data-status="<?= $isShopOnline ? 'offline' : 'online' ?>">
    <span class="status-dot-indicator <?= $isShopOnline ? 'online' : 'offline' ?>"></span>
    <?= $isShopOnline ? 'Go Offline' : 'Go Online'; ?>
  </a>
</li>
*/ ?>

<li class="divider" tabindex="-1"></li>