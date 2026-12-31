<?php
if (!defined('MB_RUNNING')) exit;

$dashboardUrl = '/?app=neighborhub&view=customer&p=dashboard';
$checkoutOrderSaved = $this->get('checkout_order_saved', false);

// Get tracking token from checkout success (passed by PHP)
$trackingTokenFromCheckout = $this->get('guest_checkout_tracking_token', null);

// Fetch guest orders using tokens from localStorage (handled by JS + API)
$guestOrders = [];

if (isset($_SESSION[get_var('session_key')]) && get_var('action', false) == 'checkout_success') {
  $trackingToken = get_var('session_key');
  $pendingOrder = $_SESSION[$trackingToken];
  $merchantId = $pendingOrder['merchant_id'];
  $merchant = Merchant::getMerchantById($merchantId);

  unset($_SESSION[$trackingToken]);

  if ($checkoutOrderSaved):
?>
    <script>
      $(document).ready(function() {
        if (!window.NHCart) {
          nh.merchant = <?= json_encode($merchant) ?>;
          window.NHCart = new ShoppingCart(nh.merchant);
        }
        NHCart.activeMerchantId = <?= ($merchantId) ? $merchantId : 'null' ?>;
        NHCart.clear();

        // Add tracking token to localStorage after successful checkout
        const trackingToken = <?= json_encode($trackingTokenFromCheckout) ?>;
        if (trackingToken && window.GuestOrderStorage) {
          window.GuestOrderStorage.addToken(trackingToken);
          console.log('[Checkout Success] Added tracking token to localStorage');
        }

        const url = new URL(window.location.href);
        url.searchParams.delete('action');
        url.searchParams.delete('session_key');
        window.history.replaceState(window.history.state, '', url.href);
        fireConfettiCannon();
      });
    </script>
<?php
  endif;
}

?>

<style>
  .guest-dashboard {
    padding-top: 3rem;
    padding-bottom: 4rem;
  }

  .preloader-wrapper {
    margin: auto;
  }

  #guest-orders-list {
    /* display: flex;
    flex-wrap: wrap; */
    width: 100%;
    gap: 1rem;
  }

  #guest-orders-list.row {
    margin-left: -0.75rem;
    margin-right: -0.75rem;
    overflow-y: visible;
    display: grid;
  }

  #guest-orders-list .col {
    display: flex;
    flex-direction: column;
    min-height: 1px;
    padding: 0;
    margin: 0;
    flex: 1 1 auto;
    margin: 0;
    text-align: center;
  }

  @media only screen and (min-width: 992px) {
    #guest-orders-list {
      grid-template-columns: repeat(3, 1fr);
      gap: 1.5rem;
      padding: 0 0.75rem;
    }
  }

#guest-orders-list.row .col.s12 {
  width: auto;
}

#guest-orders-list.row .col.m4 {
  width: auto;
}

#guest-orders-list.row .col.l3 {
  width: auto;
}

  .nh-order-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.08);
    height: 100%;
    display: flex;
    flex-direction: column;
    max-width: 300px;
    text-align: left;
    margin: 0 auto;
  }

  .nh-order-card .card-content {
    display: flex;
    flex-direction: column;
    flex-grow: 1;
  }

  .nh-order-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
  }

  .nh-order-card.active-order {
    border-left: 3px solid #81c784;
  }

  .guest-dashboard-intro {
    max-width: 700px;
    margin: 0 auto 2.5rem;
  }

  .guest-dashboard-actions {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    margin: 1.5rem 0;
  }

  .guest-dashboard .card-panel {
    height: 100%;
    border-radius: 8px;
  }

  .guest-dashboard .card-panel h2 {
    font-size: 1.3rem;
    margin-top: 1rem;
  }

  .guest-dashboard .card-panel i {
    font-size: 2rem;
  }

  .guest-dashboard-features {
    display: flex;
    flex-wrap: wrap;
  }

  .guest-dashboard-features .col {
    margin-bottom: 1rem;
  }

  .guest-orders-pagination {
    display: flex;
    justify-content: center;
    gap: 1rem;
    margin-top: 2rem;
  }

  @media only screen and (min-width: 993px) {
    .container {
      width: 87%;
    }
  }
</style>

<main class="container guest-dashboard">
  <section class="guest-dashboard-current-orders">
    <div class="row" id="guest-orders-list" style="width: 100%;">
      <!-- Rendered dynamically via JS -->

    </div>

    <!-- Pagination Controls -->
    <div class="guest-orders-pagination" id="guest-pagination-controls" style="display: none;">
      <button type="button" class="btn btn-small" id="guest-prev-page-btn" onclick="guestChangePage(-1)">
        <i class="fas fa-chevron-left left"></i> Prev
      </button>
      <span id="guest-page-indicator" class="grey-text text-lighten-1" style="font-size: 0.9rem;">Page 1 of 1</span>
      <button type="button" class="btn btn-small" id="guest-next-page-btn" onclick="guestChangePage(1)">
        Next <i class="fas fa-chevron-right right"></i>
      </button>
    </div>
  </section>
  <section class="guest-dashboard-intro center-align" aria-labelledby="guest-dashboard-heading">
    <h1 id="guest-dashboard-heading">Your Cloud Eats dashboard</h1>
    <p class="flow-text">Make ordering from your favorite local places even easier.</p>
    <?php if (empty($_SESSION['user'])): ?>
      <p>Sign in, or create an account and sign in, to save delivery locations and keep track of your orders.</p>
      <div class="guest-dashboard-actions">
        <a class="btn waves-effect waves-light teal darken-2 white-text" href="/?p=login&amp;return=<?= rawurlencode($dashboardUrl) ?>">Sign in</a>
        <button type="button" class="btn waves-effect waves-light teal darken-2 white-text btn-signup">Create account</button>
      </div>
    <?php else: ?>
      <p>Visit your dashboard to see your orders and manage your account.</p>
      <div class="guest-dashboard-actions">
        <a class="btn waves-effect waves-light teal darken-2 white-text" href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>">Go to my dashboard</a>
      </div>
    <?php endif; ?>
  </section>

  <section aria-label="Account benefits">
    <div class="row guest-dashboard-features">
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-map-marker-alt teal-text" aria-hidden="true"></i>
          <h2>Save delivery locations</h2>
          <p>Keep your delivery addresses handy for future checkouts.</p>
        </div>
      </div>
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-receipt teal-text" aria-hidden="true"></i>
          <h2>See your orders</h2>
          <p>Find orders placed while signed in and check their details and status.</p>
        </div>
      </div>
      <div class="col s12 m4">
        <div class="card-panel white">
          <i class="fas fa-redo teal-text" aria-hidden="true"></i>
          <h2>Order again</h2>
          <p>Reorder from your order history when you're ready for another favorite.</p>
        </div>
      </div>
    </div>
  </section>

  <div class="center-align">
    <p>You can still browse and order as a guest.</p>
    <a href="/?app=neighborhub&amp;view=customer&amp;p=onboarding">Explore local places</a>
  </div>
</main>

<!-- Guest Order Detail Modal -->
<div id="guest-order-detail-modal" class="modal mb-modal-fixed" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;  z-index: 1000; justify-content: center; align-items: center;">
  <div class="modal-header" style="padding: 1.5rem; border-radius: 8px 8px 0 0; display: flex; justify-content: space-between; align-items: center; width: 90%; max-width: 600px;">
    <h3 style="margin: 0;">Order Details</h3>
    <button type="button" onclick="closeGuestOrderDetailModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: white; padding: 0; margin: 0;">✕</button>
  </div>
  <div class="modal-content" style="padding: 2rem; border-radius: 0 0 8px 8px; max-width: 600px; width: 90%; max-height: 80vh; overflow-y: auto;">
    <div id="guest-order-detail-content"></div>
  </div>
  <div class="modal-footer" style="padding: 1rem; border-radius: 0 0 8px 8px; display: flex; gap: 0.5rem; justify-content: flex-end; width: 90%; max-width: 600px;">
    <button class="btn" onclick="closeGuestOrderDetailModal()" style="margin: 0;">Close</button>
  </div>
</div>

<!-- Cancel guest order modal -->
<div id="cancel-guest-order-modal" class="modal mb-modal-fixed" style="display: none;">
  <div class="modal-header" style="padding: 1.5rem; border-radius: 8px 8px 0 0; display: flex; justify-content: space-between; align-items: center; width: 90%; max-width: 600px;">
    <h3 style="margin: 0;">Cancel Order</h3>
    <button type="button" onclick="closeCancelGuestOrderModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: white; padding: 0; margin: 0;">✕</button>
  </div>
  <div class="modal-content" style="width: 90%; max-width: 600px">
    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Order Number</p>
    <p id="cancel-order-number" style="margin: 0; font-family: monospace; font-weight: 600;"></p>
    <p>No payment was collected for this sandbox order.</p>
    <div class="guest-cancellation-choice" style="">
      <p><i style="color: orange; margin-right: 0.5rem;" class="fas fa-exclamation fa-2x"></i> Sometimes merchants may not be able to accept your order immediately. You can call the merchant directly to confirm if they can fulfill your order.</p>
      <div style="margin-top: 1rem;">
        <a class="btn call-merchant-link green" href="tel:${escapeHtml(merchant ? merchant.phone : '')}" style="margin: 0.5rem; border-radius: 4px; text-decoration: none;">
          <i class="fas fa-phone fa-2x"></i> Call Merchant
        </a>
        <button type="button" class="btn red" onclick="cancelGuestOrder()">
          Confirm Cancellation
        </button>
      </div>
    </div>
  </div>
  <div class="modal-footer" style="padding: 1rem; border-radius: 0 0 8px 8px; display: flex; gap: 0.5rem; justify-content: flex-end; width: 90%; max-width: 600px;">
    <button class="btn" onclick="closeCancelGuestOrderModal()" style="margin: 0;">Close</button>
  </div>

</div>

<script>
  // Guest Orders Display Configuration - Use window scope for polling.js access
  // Start empty - we'll fetch orders from API based on localStorage tokens
  window.guestAllOrders = [];
  window.guestFilteredOrders = [];
  window.guestCurrentPage = 1;
  const guestItemsPerPage = 6;
  window.guestCurrentDetailOrderId = null; // Track which order is shown in detail modal

  /**
   * Initialize modals with ModalManager for proper back-button and history stack support
   * ModalManager automatically:
   * - Tracks open/closed modals in a stack
   * - Syncs with browser history (popstate events)
   * - Handles back-button navigation on mobile
   * - Prevents duplicate modal initializations after AJAX updates
   */
  document.addEventListener('DOMContentLoaded', function() {
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.init('#guest-order-detail-modal');
      CloudEatsModals.init('#cancel-guest-order-modal');
    }
  });

  /**
   * Get color for order status badge
   */
  function getStatusColor(state) {
    switch (state) {
      case 'PENDING':
      case 'PENDING_CONFIRMATION':
      case 'PREPARING':
        return 'orange pulse';
      case 'READY_FOR_PICKUP':
        return 'green pulse';
      case 'IN_TRANSIT':
        return 'purple pulse';
      case 'DELIVERED':
        return 'green pulse';
      case 'CANCELLED':
        return 'gray';
      case 'FAILED':
        return 'red';
      default:
        return 'blue';
    }
  }

  function getOrderChip(state, arrivedAt) {
    let colorClass = "grey";
    let stateLabel = state;

    switch (state) {
      case "PENDING_CONFIRMATION":
        colorClass = "blue";
        stateLabel = "Pending Confirmation";
        break;
      case "SCHEDULED_PENDING":
        colorClass = "blue";
        stateLabel = "Scheduled Pending";
        break;
      case "CONFIRMED":
        colorClass = "orange pulse";
        stateLabel = "In Progress";
        break;
      case "READY_FOR_PICKUP":
        colorClass = "green pulse";
        stateLabel = "Ready for Pickup";
        break;
      case "IN_TRANSIT":
        colorClass = arrivedAt ? "green pulse" : "purple";
        stateLabel = arrivedAt ? "Courier Arrived" : "On the Way";
        break;
      case "DELIVERED":
        colorClass = "teal pulse";
        stateLabel = "Delivered";
        break;
      case "CANCELLED":
        colorClass = "disabled";
        stateLabel = "Cancelled";
        break;
      case "FAILED":
        colorClass = "red";
        stateLabel = "Failed";
        break;
    }

    return `<span class="chip ${colorClass} white-text" data-status-badge>${stateLabel}</span>`;
  }

  /**
   * Render guest orders as cards
   */
  function renderGuestOrders() {
    //const maxGuestOrders = 5;
    const ordersList = document.getElementById('guest-orders-list');
    const paginationControls = document.getElementById('guest-pagination-controls');

    if (!ordersList) return;

    if (window.guestFilteredOrders.length === 0) {
      paginationControls.style.display = 'none';
      return;
    }

    const totalPages = Math.ceil(window.guestFilteredOrders.length / guestItemsPerPage);
    const startIdx = (window.guestCurrentPage - 1) * guestItemsPerPage;
    const pageOrders = window.guestFilteredOrders.slice(startIdx, startIdx + guestItemsPerPage);

    let newHtml = '';
    pageOrders.forEach(function(order) {
      const isActive = ['PENDING_CONFIRMATION', 'SCHEDULED_PENDING', 'CONFIRMED', 'PREPARING', 'IN_TRANSIT', 'READY_FOR_PICKUP'].includes(order.state);
      const badgeBg = getStatusColor(order.state);
      const dateObj = new Date(order.created_at);
      const dateStr = dateObj.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric'
      });
      const timeStr = dateObj.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true
      });

      newHtml += `
      <div class="col s12 m4 l3" data-order-id="${order.id}">
        <div class="card nh-order-card ${isActive ? 'active-order' : ''}">
          <div class="card-content">
            <!-- Stacked Card Header -->
            <div class="order-header" style="display: flex; flex-direction: column; align-items: flex-start; gap: 6px; margin-bottom: 10px;">
              
              ${getOrderChip(order.state, order.arrived_at)}

              ${order.state === 'CANCELLED' && order.order_notes ? `<span style="color: #d32f2f; font-size: 0.75rem; font-weight: 600;">${escapeHtml(order.order_notes)}</span>` : ''}
              ${Number(order.sandbox_mode) === 1 ? '<span style="color: #ef6c00; font-weight: 700;">SANDBOX</span>' : ''}
              <span class="card-title truncate" style="font-weight: 600; font-size: 1.15rem; margin: 0; width: 100%;" title="${escapeHtml(order.business_name || 'Unknown')}">
                <a href="/?app=neighborhub&view=customer&p=merchant_products&merchant_id=${escapeHtml(order.merchant_id)}">
                ${escapeHtml(order.business_name || 'Unknown')}
                </a>
              </span>
            </div>

            <!-- Meta Details -->
            <p class="" style="font-size: 0.82rem; margin: 6px 0;">
              Order #${escapeHtml(order.order_number)}
            </p>
            <p class="" style="font-size: 0.82rem; margin: 0;">
              <i class="far fa-clock"></i> ${dateStr} at ${timeStr}
            </p>

            <div class="divider" style="margin: 12px 0; opacity: 0.2;"></div>

            <!-- Price Row -->
            <div style="margin-bottom: 12px; text-align: left;">
              <span style="font-size: 1.25rem; font-weight: bold; color: #81c784;">
                $${parseFloat(order.total_amount).toFixed(2)}
              </span>
            </div>

            <!-- 50/50 Split Action Buttons -->
            <div style="display: flex; gap: 8px; width: 100%;">
              <button type="button" 
                      class="btn btn-flat waves-effect waves-light" 
                      style="flex: 1; text-align: center; padding: 0 4px; border: 1px solid rgba(129, 199, 132, 0.3); border-radius: 4px; color: #81c784;" 
                      title="Reorder these items"
                      onclick="reorderGuestItems(${escapeHtml(order.id)})">
                <i class="fas fa-redo"></i> Order Again
              </button>
              <button type="button" 
                      class="btn btn-flat waves-effect waves-light" 
                      style="flex: 1; text-align: center; padding: 0 4px; border: 1px solid rgba(239, 83, 80, 0.3); border-radius: 4px; color: #ef5350;" 
                      onclick="viewGuestOrderDetail(${escapeHtml(order.id)})">
                Details <i class="fas fa-chevron-right"></i>
              </button>
            </div>
          </div>
        </div>
      </div>`;
    });

    // add a card to the end to tell the user to login to be able to track more than 5 orders
    /*
    if (pageOrders.length >= maxGuestOrders - 2) {
      newHtml += `<div class="col s12 m6 l4">
      <div class="card"><div class="card-content"><a href="?p=login">Login</a> to track more orders</div></div>
      </div>`;
    }
    */

    ordersList.innerHTML = newHtml;

    // Update pagination
    if (totalPages > 1) {
      paginationControls.style.display = 'flex';
      document.getElementById('guest-page-indicator').innerText = `Page ${window.guestCurrentPage} of ${totalPages}`;
      document.getElementById('guest-prev-page-btn').disabled = (window.guestCurrentPage === 1);
      document.getElementById('guest-next-page-btn').disabled = (window.guestCurrentPage === totalPages);
    } else {
      paginationControls.style.display = 'none';
    }
  }

  /**
   * Change page
   */
  function guestChangePage(direction) {
    const totalPages = Math.ceil(window.guestFilteredOrders.length / guestItemsPerPage);
    const newPage = window.guestCurrentPage + direction;
    if (newPage >= 1 && newPage <= totalPages) {
      window.guestCurrentPage = newPage;
      renderGuestOrders();
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    }
  }

  /**
   * View guest order details - Opens modal with full order information
   */
  function viewGuestOrderDetail(orderId) {
    // Track which order is being viewed for polling updates
    window.guestCurrentDetailOrderId = orderId;

    // Show loading state
    if (typeof loading === 'function') loading(1);

    mb.ajax({
      type: 'POST',
      url: '/?api=neighborhub&action=get_order',
      data: JSON.stringify({
        order_id: orderId,
        tracking_token: guestTrackingToken(orderId)
      }),
      contentType: 'application/json',
      dataType: 'json',
      success: function(response) {
        if (response.success && response.order) {
          displayGuestOrderDetail(response);
          if (typeof loading === 'function') loading(0);
          // Use ModalManager to open the modal (handles history stack automatically)
          if (typeof CloudEatsModals !== 'undefined') {
            CloudEatsModals.open('guest-order-detail-modal');
          } else {
            document.getElementById('guest-order-detail-modal').style.display = 'flex';
          }
        } else {
          alert('Failed to load order details');
        }
      },
      error: function(xhr, status, error) {
        console.error('Order detail error:', error);
        alert('Error loading order details');
      }
    });
  }

  // Tokens come from this browser's own order list; get_order never returns them
  function guestTrackingToken(orderId) {
    const order = (window.guestAllOrders || []).find(o => o.id == orderId);
    return order ? order.tracking_token : '';
  }

  /**
   * Display guest order detail in modal
   */
  function displayGuestOrderDetail(response) {
    var order = response.order;
    var merchant = response.merchant;
    var statusBadgeClass = 'badge-' + order.state.toLowerCase();

    var html = `
        <div style="margin-bottom: 2rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Order Number</p>
                    <p style="margin: 0; font-family: monospace; font-weight: 600;">${escapeHtml(order.order_number)}</p>
                </div>
                
                ${getOrderChip(order.state, order.arrived_at)}

            </div>
        </div>

        ${Number(order.sandbox_mode) === 1 ? '<div style="background: #fff3e0; border-radius: 4px; padding: 1rem; margin-bottom: 1rem; border-left: 4px solid #ff9800;"><p style="margin: 0; color: #e65100;"><strong>Sandbox order:</strong> No payment was collected. The processing fee shown in the checkout total was simulated.</p></div>' : ''}
        
        <div style="background: var(--gray-50); border-radius: 4px; padding: 1.5rem; margin-bottom: 2rem;">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem;">
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Total Amount</p>
                    <p style="margin: 0.5rem 0 0 0; font-size: 1.5rem; font-weight: 700;">$${parseFloat(order.total_amount).toFixed(2)}</p>
                </div>
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Placed</p>
                    <p style="margin: 0.5rem 0 0 0; font-weight: 600;">${new Date(order.created_at).toLocaleString()}</p>
                </div>
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Pickup Address</p>
                    <p style="margin: 0.5rem 0 0 0; font-weight: 600;">${escapeHtml(order.pickup_address || 'N/A')}</p>
                </div>
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Delivery Address</p>
                    <p style="margin: 0.5rem 0 0 0; font-weight: 600;">${escapeHtml(order.delivery_address || 'N/A')}</p>
                </div>
            </div>
        </div>
        
        <div style="margin-bottom: 2rem;">
            <h4 style="margin-bottom: 1rem;">Order Items</h4>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="border-bottom: 2px solid #ddd;">
                        <th style="text-align: left; padding: 0.75rem 0; font-weight: 600;">Product</th>
                        <th style="text-align: center; padding: 0.75rem 0; font-weight: 600;">Qty</th>
                        <th style="text-align: right; padding: 0.75rem 0; font-weight: 600;">Price</th>
                        <th style="text-align: right; padding: 0.75rem 0; font-weight: 600;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
    `;

    if (order.items && order.items.length > 0) {
      order.items.forEach(function(item) {
        html += `
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 0.75rem 0;">${escapeHtml(item.product_name)}</td>
                    <td style="text-align: center; padding: 0.75rem 0;">${item.quantity}</td>
                    <td style="text-align: right; padding: 0.75rem 0;">$${parseFloat(item.price_at_order).toFixed(2)}</td>
                    <td style="text-align: right; padding: 0.75rem 0; font-weight: 600;">$${parseFloat(item.subtotal).toFixed(2)}</td>
                </tr>
            `;
      });
    } else {
      html += '<tr><td colspan="4" style="text-align: center; color: var(--gray-500); padding: 1rem;">No items</td></tr>';
    }

    html += `</tbody></table></div>`;

    if (order.order_notes) {
      html += `
            <div style="background: var(--gray-50); border-radius: 4px; padding: 1rem; margin-bottom: 2rem;">
                <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Special Instructions</p>
                <p style="margin: 0.5rem 0 0 0;">${escapeHtml(order.order_notes)}</p>
            </div>
        `;
    }
    html += '<div style="display: flex; justify-content: space-between;">';
    // Add reorder button
    html += `
        <button type="button" class="btn teal" onclick="reorderGuestItems(${order.id})" style="width: 50%; margin-top: 1rem;">
            <i class="fas fa-redo"></i> Order These Items Again
        </button>
    `;

    // Add cancel button if order is in pending_confirmation, pending, or scheduled_pending state
    if (['PENDING', 'PENDING_CONFIRMATION', 'SCHEDULED_PENDING'].includes(order.state)) {
      html += `
        <button type="button" class="btn red" onclick="showGuestContactMerchantAndCancel(${order.id}, '${order.order_number}', '${guestTrackingToken(order.id)}')" style="margin-top: 1rem; width: 50%;">
            ${Number(order.sandbox_mode) === 1 ? 'Cancel Sandbox Order' : 'Cancel Order & Request Refund'}
        </button>
      `;
    }
    html += '</div>';

    document.getElementById('guest-order-detail-content').innerHTML = html;
  }

  function showGuestContactMerchantAndCancel(orderId, orderNumber, trackingToken) {
    // Show Guest order cancellation modal via ModalManager
    const modal = document.getElementById('cancel-guest-order-modal');
    // assign order id to modal for reference
    modal.dataset.orderId = orderId;
    $('#cancel-order-number', modal).text(orderNumber);
    modal.dataset.trackingToken = trackingToken;

    // Use ModalManager to properly track this modal in the stack
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.open('cancel-guest-order-modal');
    } else {
      modal.style.display = 'flex';
    }
  }

  function closeCancelGuestOrderModal() {
    const modal = document.getElementById('cancel-guest-order-modal');
    modal.dataset.orderId = '';
    modal.dataset.trackingToken = '';
    if (typeof CloudEatsModals !== 'undefined') {
      // ModalManager.close() will automatically re-open the next modal in stack
      CloudEatsModals.close('cancel-guest-order-modal');
    } else {
      modal.style.display = 'none';
    }
  }

  function cancelGuestOrder() {
    if (!confirm('Are you sure you want to cancel this order? Since it has not been accepted by the merchant yet, your payment authorization will be released.')) {
      return;
    }

    const orderId = document.getElementById('cancel-guest-order-modal').dataset.orderId;
    const trackingToken = document.getElementById('cancel-guest-order-modal').dataset.trackingToken;

    document.getElementById('guest-order-cancelation-container').innerHTML = `
      <div class="" style="margin-top: 15px; width: 100%; display: flex; justify-content: center; align-items: center;">
        <div class="quantum-spinner" style="height: 75px; margin: 0 auto;"></div>
      </div>
      <div class="center-align gold-text" style="margin-bottom: 15px;">
          [ Processing cancellation... ]
      </div>`;

    mb.ajax({
      type: 'POST',
      url: '/?api=neighborhub&action=cancel_order',
      data: JSON.stringify({
        order_id: orderId,
        tracking_token: trackingToken,
      }),
      contentType: 'application/json',
      dataType: 'json',
      success: function(response) {
        if (response.success) {
          notify('Your order has been canceled and your payment authorization was released.', 'success');
          closeGuestOrderDetailModal();

          // Immediately fetch fresh orders and re-render card grid
          if (typeof renderGuestOrders === 'function') {
            renderGuestOrders();
          }
        } else {
          alert('Unable to cancel order: ' + (response.error || 'Merchant may have already accepted it.'));
        }
      },
      error: function(xhr, status, error) {
        console.error('Cancellation error:', error);
        alert('Error processing cancellation request.');
      }
    });
  }

  /**
   * Close guest order detail modal
   */
  function closeGuestOrderDetailModal() {
    window.guestCurrentDetailOrderId = null;
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.close('guest-order-detail-modal');
    } else {
      document.getElementById('guest-order-detail-modal').style.display = 'none';
    }
  }

  /**
   * Reorder guest items - Loads previous order and routes to merchant catalog
   */
  function reorderGuestItems(orderId) {
    if (typeof loading === 'function') loading(1);

    mb.ajax({
      type: 'POST',
      url: '/?api=neighborhub&action=reorder_items',
      data: JSON.stringify({
        order_id: orderId,
        tracking_token: guestTrackingToken(orderId)
      }),
      contentType: 'application/json',
      dataType: 'json',
      success: function(response) {
        if (response.success && response.merchant_id) {
          // Redirect to merchant product storefront to complete/adjust the basket
          window.location.href = `?app=neighborhub&view=customer&p=merchant_products&merchant_id=${response.merchant_id}&reorder_from=${orderId}`;
        } else {
          alert('Unable to process reorder: ' + (response.error || 'Unknown error'));
          if (typeof loading === 'function') loading(0);
        }
      },
      error: function() {
        if (typeof loading === 'function') loading(0);
        alert('Failed to connect to reorder service.');
      }
    });
  }

  /**
   * Get color for order status badge
   */
  function getBadgeColor(state) {
    switch (state) {
      case 'DELIVERED':
        return '#2e7d32';
      case 'CANCELLED':
        return '#616161';
      case 'PENDING':
      case 'PENDING_CONFIRMATION':
      case 'PREPARING':
        return '#f57c00';
      default:
        return '#1e88e5';
    }
  }

  /**
   * Escape HTML for safe display
   */
  function escapeHtml(text) {
    if (text == null) return '';
    const str = String(text);
    const map = {
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    };
    return str.replace(/[&<>"']/g, m => map[m]);
  }

  /**
   * Initialize on page load
   */
  document.addEventListener('DOMContentLoaded', function() {

    // Fetch guest orders from API if we have stored tokens in localStorage
    if (window.GuestOrderStorage) {
      const ordersList = document.getElementById('guest-orders-list');
      const tokens = window.GuestOrderStorage.getTokens();
      if (tokens && tokens.length > 0) {

        ordersList.innerHTML = '<div class="preloader-wrapper active"><div class="spinner-layer spinner-red-only"><div class="circle-clipper left"><div class="circle"></div></div><div class="gap-patch"><div class="circle"></div></div><div class="circle-clipper right"><div class="circle"></div></div></div></div>';

        // Fetch orders from API
        mb.ajax({
          url: "/?api=neighborhub&action=get_guest_orders",
          type: "POST",
          contentType: "application/json",
          data: JSON.stringify({
            tokens: tokens
          }),
          success: (response) => {
            if (response.success && response.orders) {
              window.guestAllOrders = Array.isArray(response.orders) ? response.orders : [];
              window.guestFilteredOrders = [...window.guestAllOrders];
              renderGuestOrders();

              // Initialize guest order poller if we have orders
              if (window.guestAllOrders.length > 0) {
                window.guestOrderPoller = new NeighborhubPoller('guest', null);
              }
            }
          },
          error: (xhr, status, error) => {
            console.error("[Public Dashboard] Failed to fetch guest orders:", error);
          }
        });
      } else {
        ordersList.innerHTML = '<div class="chip" style="margin: 0 auto; background-color:#ccc;margin-bottom: 1rem;">No orders yet</div>';
      }
    }

    // Initial render (empty until orders load)
    renderGuestOrders();
  });
</script>