<?php
if (!defined('MB_RUNNING')) exit;
/**
 * Neighborhub Customer Dashboard
 * 
 * Orders Ledger with search, status filtering, pagination, and instant reordering.
 */
$customer = $this->get('customer');
$customerId = $customer->id ?? 0;
$userName = isset($_SESSION['user']['username']) ? htmlspecialchars($_SESSION['user']['username']) : 'Customer';
$customerOrders = $this->get('customer_orders', array());
$checkoutOrderSaved = $this->get('checkout_order_saved', false);

if (isset($_SESSION[get_var('session_key')]) && get_var('action', false) == 'checkout_success') {
  $pendingOrder = $_SESSION[get_var('session_key')];
  $merchant_id = $pendingOrder['merchant_id'];
  $merchant = Merchant::getMerchantById($merchant_id);
  unset($_SESSION[get_var('session_key')]);
  if ($checkoutOrderSaved):
?>
    <script>
      $(document).ready(function() {
        if (!window.NHCart) {
          nh.merchant = <?= json_encode($merchant) ?>;
          window.NHCart = new ShoppingCart(nh.merchant);
        }
        NHCart.activeMerchantId = <?= ($merchant_id) ? $merchant_id : 'null' ?>;
        NHCart.clear();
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
  .nh-order-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.08);
  }

  .nh-order-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
  }

  .nh-order-card.active-order {
    border-left: 3px solid #81c784;
  }

  .filter-bar {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 8px;
    padding: 1rem 1.5rem;
    margin-bottom: 2rem;
  }

  .pagination-container {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 1rem;
    margin-top: 2rem;
  }

  @media only screen and (min-width: 993px) {
    .container {
      width: 87%;
    }
  }
</style>

<div class="nh-wrapper">
  <main class="nh-main">
    <div class="nh-container">

      <section class="nh-tracking-ledger">
        <div class="valign-wrapper" style="justify-content: space-between; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
          <h2 style="margin: 0;">Your Order History</h2>
          <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            <? /* 
            <a href="/?app=neighborhub&view=customer&p=scheduled_orders" class="btn waves-effect waves-light orange" title="View your scheduled orders">
              <i class="fas fa-clock left"></i> Scheduled Orders
            </a>
            */ ?>
            <a href="/?app=neighborhub&p=reports&view=customer" class="btn waves-effect waves-light">
              <i class="material-icons left">file_download</i> Reports & Exports
            </a>
          </div>
        </div>

        <!-- Filter & Search Bar -->
        <div class="filter-bar">
          <div class="row" style="margin-bottom: 0;">
            <div class="col s12 m6 l4 input-field" style="margin-top: 0;">
              <input type="text" id="order-search" placeholder="Search merchant or order #..." onkeyup="filterOrders()" style="color: #fff;">
            </div>
            <div class="col s12 m6 l4 input-field" style="margin-top: 0;">
              <select id="status-filter" onchange="filterOrders()" class="browser-default" style="background: #222; color: #fff; border: 1px solid #444; padding: 8px; border-radius: 4px;">
                <option value="ALL">All Order Statuses</option>
                <option value="ACTIVE">In Progress / Active</option>
                <option value="SCHEDULED_PENDING">Scheduled / Waiting</option>
                <option value="DELIVERED">Delivered / Completed</option>
                <option value="CANCELLED">Cancelled</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Orders Container -->
        <div class="orders-container">
          <div class="row" id="orders-list" style="overflow-x: hidden;">
            <!-- Rendered dynamically via JS or PHP initial load -->
          </div>

          <!-- Pagination Controls -->
          <div class="pagination-container" id="pagination-controls" style="display: none;">
            <button type="button" class="btn btn-small" id="prev-page-btn" onclick="changePage(-1)">
              <i class="fas fa-chevron-left left"></i> Prev
            </button>
            <span id="page-indicator" class="grey-text text-lighten-1" style="font-size: 0.9rem;">Page 1 of 1</span>
            <button type="button" class="btn btn-small" id="next-page-btn" onclick="changePage(1)">
              Next <i class="fas fa-chevron-right right"></i>
            </button>
          </div>
        </div>
      </section>

    </div>
  </main>
</div>

<!-- Modal for order detail view -->
<div id="order-detail-modal" class="modal mb-modal-fixed">
  <div class="modal-header" style="width: 90%; max-width: 600px;">
    <h3 style="margin: 0;">Order Details</h3>
    <button type="button" onclick="closeOrderDetail()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; position: absolute; right: 1rem; margin: 0; padding: 0;">✕</button>
  </div>
  <div class="modal-content" style="max-width: 600px; width: 90%; max-height: 80vh; overflow-y: auto;">
    <div id="order-detail-content"></div>
  </div>
  <div class="modal-footer" style="width: 90%; max-width: 600px;">
    <button class="btn red" onclick="closeOrderDetail()">Close</button>
  </div>
</div>

<!-- Cancel customer order modal -->
<div id="cancel-order-modal" class="modal mb-modal-fixed" style="display: none;">
  <div class="modal-header" style="padding: 1.5rem; border-radius: 8px 8px 0 0; display: flex; justify-content: space-between; align-items: center; width: 90%; max-width: 600px;">
    <h3 style="margin: 0;">Cancel Order</h3>
    <button type="button" onclick="closeCancelOrderModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: white; padding: 0; margin: 0;">✕</button>
  </div>
  <div class="modal-content" style="width: 90%; max-width: 600px">
    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Order Number</p>
    <p id="cancel-order-number" style="margin: 0; font-family: monospace; font-weight: 600;"></p>
    <p id="cancel-order-message"></p>
    <div class="cancellation-choice" style="">
      <p><i style="color: orange; margin-right: 0.5rem;" class="fas fa-exclamation fa-2x"></i> Sometimes merchants may not be able to accept your order immediately. You can call the merchant directly to confirm if they can fulfill your order.</p>
      <div style="margin-top: 1rem;">
        <a id="cancel-call-merchant-link" class="btn call-merchant-link green" href="tel:" style="margin: 0.5rem; border-radius: 4px; text-decoration: none;">
          <i class="fas fa-phone fa-2x"></i> Call Merchant
        </a>
        <button type="button" class="btn red" onclick="confirmCancelOrder()" style="margin: 0.5rem;">
          Confirm Cancellation
        </button>
      </div>
    </div>
  </div>
  <div class="modal-footer" style="padding: 1rem; border-radius: 0 0 8px 8px; display: flex; gap: 0.5rem; justify-content: flex-end; width: 90%; max-width: 600px;">
    <button class="btn" onclick="closeCancelOrderModal()" style="margin: 0;">Close</button>
  </div>
</div>

<script>
  // Initial Server State
  var allOrders = <?= json_encode($customerOrders) ?>;
  var filteredOrders = [];
  var currentPage = 1;
  var itemsPerPage = 9;
  var pollingInterval = null;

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
      CloudEatsModals.init('#order-detail-modal');
      CloudEatsModals.init('#cancel-order-modal');
    }
  });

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

  // Filter & Search Logic
  function filterOrders() {
    var searchTerm = document.getElementById('order-search').value.toLowerCase().trim();
    var statusTerm = document.getElementById('status-filter').value;

    filteredOrders = allOrders.filter(function(order) {
      var matchesSearch = (order.business_name || '').toLowerCase().includes(searchTerm) ||
        (order.order_number || '').toLowerCase().includes(searchTerm);

      var isPending = ['PENDING', 'PENDING_CONFIRMATION', 'SCHEDULED_PENDING', 'PREPARING', 'IN_TRANSIT'].includes(order.state);
      var matchesStatus = true;

      if (statusTerm === 'ACTIVE') matchesStatus = isPending;
      else if (statusTerm === 'DELIVERED') matchesStatus = (order.state === 'DELIVERED');
      else if (statusTerm === 'CANCELLED') matchesStatus = (order.state === 'CANCELLED');

      return matchesSearch && matchesStatus;
    });

    currentPage = 1;
    renderOrders();
  }

  // Paginated Rendering
  function renderOrders() {
    var ordersList = document.getElementById('orders-list');
    var paginationControls = document.getElementById('pagination-controls');
    if (!ordersList) return;

    if (filteredOrders.length === 0) {
      ordersList.innerHTML = '<div class="col s12 center-align grey-text" style="padding: 3rem;">No matching orders found.</div>';
      paginationControls.style.display = 'none';
      return;
    }

    var totalPages = Math.ceil(filteredOrders.length / itemsPerPage);
    var startIdx = (currentPage - 1) * itemsPerPage;
    var pageOrders = filteredOrders.slice(startIdx, startIdx + itemsPerPage);

    var newHtml = '';
    pageOrders.forEach(function(order) {
      const isActive = ['PENDING_CONFIRMATION', 'SCHEDULED_PENDING', 'CONFIRMED', 'PREPARING', 'IN_TRANSIT', 'READY_FOR_PICKUP'].includes(order.state);
      var badgeBg = getBadgeColor(order.state);
      var dateObj = new Date(order.created_at);
      var dateStr = dateObj.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric'
      });
      var timeStr = dateObj.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true
      });

      newHtml += `
    <div class="col s12 m6 l4" data-order-id="${order.id}">
      <div class="card nh-order-card ${isActive ? 'active-order' : ''}">
        <div class="card-content">
          <!-- Stacked Card Header -->
          <div class="order-header" style="display: flex; flex-direction: column; align-items: flex-start; gap: 6px; margin-bottom: 10px;">
            
            ${getOrderChip(order.state, order.arrived_at)}

            ${order.state === 'CANCELLED' && order.order_notes ? `<span style="color: #d32f2f; font-size: 0.75rem; font-weight: 600;">${escapeHtml(order.order_notes)}</span>` : ''}
            ${Number(order.sandbox_mode) === 1 ? '<span style="color: #ef6c00; font-weight: 700;">SANDBOX — NO PAYMENT COLLECTED</span>' : ''}
            <span class="card-title truncate" style="font-weight: 600; font-size: 1.15rem; margin: 0; color: #fff; width: 100%;" title="${escapeHtml(order.business_name || 'Unknown')}">
              <a target="_blank" href="/?app=neighborhub&p=merchant_products&merchant_id=${escapeHtml(order.merchant_id || '')}" rel="noopener noreferrer">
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
                    style="flex: 1; text-align: center; padding: 0 4px; border: 1px solid rgba(129, 199, 132, 0.3); border-radius: 4px;" 
                    title="Reorder these items" 
                    onclick="reorderItems(${order.id})">
              <i class="fas fa-redo"></i> Reorder
            </button>
            <button type="button" 
                    class="btn btn-flat waves-effect waves-light" 
                    style="flex: 1; text-align: center; padding: 0 4px; border: 1px solid rgba(239, 83, 80, 0.3); border-radius: 4px;" 
                    onclick="viewOrderDetail(${order.id})">
              Details <i class="fas fa-chevron-right"></i>
            </button>
          </div>
        </div>
      </div>
    </div>`;
    });

    ordersList.innerHTML = newHtml;

    // Update pagination controls
    if (totalPages > 1) {
      paginationControls.style.display = 'flex';
      document.getElementById('page-indicator').innerText = `Page ${currentPage} of ${totalPages}`;
      document.getElementById('prev-page-btn').disabled = (currentPage === 1);
      document.getElementById('next-page-btn').disabled = (currentPage === totalPages);
    } else {
      paginationControls.style.display = 'none';
    }
  }

  function changePage(direction) {
    var totalPages = Math.ceil(filteredOrders.length / itemsPerPage);
    var newPage = currentPage + direction;
    if (newPage >= 1 && newPage <= totalPages) {
      currentPage = newPage;
      renderOrders();
    }
  }

  /**
   * Reorder Handler: Loads previous order items and routes to merchant catalog
   */
  function reorderItems(orderId) {
    loading(1);

    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub',
      data: {
        action: 'reorder_items',
        order_id: orderId
      },
      dataType: 'json',
      success: function(response) {
        if (response.success && response.merchant_id) {
          // Redirect directly to the merchant product storefront to complete/adjust the basket
          window.location.href = `?app=neighborhub&view=customer&p=merchant_products&merchant_id=${response.merchant_id}&reorder_from=${orderId}`;
        } else {
          alert('Unable to process reorder: ' + (response.error || 'Unknown error'));
        }
      },
      error: function() {
        if (typeof loading === 'function') loading(0);
        alert('Failed to connect to reorder service.');
      }
    });
  }

  /**
   * View detailed order information
   */
  function viewOrderDetail(orderId) {
    loading(1);

    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub',
      data: {
        action: 'get_order',
        order_id: orderId
      },
      dataType: 'json',
      success: function(response) {
        if (response.success && response.order) {
          console.log(response);
          // Track the currently displayed order ID for NeighborhubPoller to know when to refresh the modal
          window.currentDetailOrderId = orderId;
          displayOrderDetail(response);
          if (typeof loading === 'function') loading(0);
          // Use ModalManager to open the modal (handles history stack automatically)
          if (typeof CloudEatsModals !== 'undefined') {
            CloudEatsModals.open('order-detail-modal');
          } else {
            document.getElementById('order-detail-modal').style.display = 'flex';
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

  function displayOrderDetail(response) {
    var order = response.order;
    var merchant = response.merchant;
    var statusBadgeClass = 'badge-' + order.state.toLowerCase();

    // Store merchant phone globally for use in cancel modal
    window.currentOrderMerchantPhone = merchant ? merchant.phone : '';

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

        ${Number(order.sandbox_mode) === 1 ? '<div class="nh-alert nh-alert-info" style="margin-bottom: 1rem;"><p class="nh-alert-message"><strong>Sandbox order:</strong> No payment was collected. The processing fee shown in the checkout total was simulated.</p></div>' : ''}
        
        ${order.scheduled_for ? `<div style="background: #fff3e0; border-radius: var(--border-radius-base); padding: 1rem; margin-bottom: 1rem; border-left: 4px solid #ff9800;">
            <strong style="color: #e65100;">Scheduled for:</strong>
            <span style="color: #666; margin-left: 0.5rem;">${new Date(order.scheduled_for).toLocaleString()}</span>
        </div>` : (order.state === 'SCHEDULED_PENDING' ? `<div style="background: #fff3e0; border-radius: var(--border-radius-base); padding: 1rem; margin-bottom: 1rem; border-left: 4px solid #ff9800;">
            <strong style="color: #e65100;">⏱ Scheduled for:</strong>
            <span style="color: #666; margin-left: 0.5rem;">ASAP when merchant comes online</span>
        </div>` : '')}
        
        <div style="background: var(--gray-50); border-radius: var(--border-radius-base); padding: 1.5rem; margin-bottom: 2rem;">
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
                    <p style="margin: 0.5rem 0 0 0; font-weight: 600;">${escapeHtml(order.pickup_address)}</p>
                </div>
                <div>
                    <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Delivery Address</p>
                    <p style="margin: 0.5rem 0 0 0; font-weight: 600;">${escapeHtml(order.delivery_address)}</p>
                </div>
            </div>
        </div>
        
        <div style="margin-bottom: 2rem;">
            <h4 style="margin-bottom: 1rem;">Order Items</h4>
            <table class="nh-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
    `;

    if (order.items && order.items.length > 0) {
      order.items.forEach(function(item) {
        html += `
                <tr>
                    <td>${escapeHtml(item.product_name)}</td>
                    <td>${item.quantity}</td>
                    <td>$${parseFloat(item.price_at_order).toFixed(2)}</td>
                    <td>$${parseFloat(item.subtotal).toFixed(2)}</td>
                </tr>
            `;
      });
    } else {
      html += '<tr><td colspan="4" style="text-align: center; color: var(--gray-500);">No items</td></tr>';
    }

    html += `</tbody></table></div>`;

    if (order.order_notes) {
      html += `
            <div style="background: var(--gray-50); border-radius: var(--border-radius-base); padding: 1rem;">
                <p style="margin: 0; color: var(--gray-500); font-size: 0.875rem;">Special Instructions</p>
                <p style="margin: 0.5rem 0 0 0;">${escapeHtml(order.order_notes)}</p>
            </div>
        `;
    }
    html += '<div style="display: flex; justify-content: space-between;">';
    // Add reorder button
    html += `
        <button style="width: 50%;" type="button" class="btn teal" onclick="reorderGuestItems(${order.id})" style="width: 50%; margin-top: 1rem;">
            <i class="fas fa-redo"></i> Order These Items Again
        </button>
    `;

    if (['PENDING', 'PENDING_CONFIRMATION', 'SCHEDULED_PENDING'].includes(order.state)) {
      html += `
        <button style="width: 50%;" type="button" class="btn red" onclick="showCancelOrderModal(${order.id}, '${escapeHtml(order.order_number)}', ${Number(order.sandbox_mode)})" style="margin-top: 1rem; width: 100%;">
            ${Number(order.sandbox_mode) === 1 ? 'Cancel Sandbox Order' : 'Cancel Order & Request Refund'}
        </button>
      `;
    }
    html += '</div>';

    document.getElementById('order-detail-content').innerHTML = html;
  }


  function showCancelOrderModal(orderId, orderNumber, isSandbox) {
    // Set the order info in the modal
    document.getElementById('cancel-order-number').textContent = orderNumber;
    document.getElementById('cancel-order-modal').dataset.orderId = orderId;

    // Set the message based on sandbox mode
    const messageEl = document.getElementById('cancel-order-message');
    messageEl.textContent = isSandbox ? 'No payment was collected for this sandbox order.' : '';

    // Update the call merchant link with the stored merchant phone
    const callLink = document.getElementById('cancel-call-merchant-link');
    const merchantPhone = window.currentOrderMerchantPhone || '';
    callLink.href = `tel:${merchantPhone}`;

    // Use ModalManager to open the modal
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.open('cancel-order-modal');
    } else {
      document.getElementById('cancel-order-modal').style.display = 'flex';
    }
  }

  function closeCancelOrderModal() {
    document.getElementById('cancel-order-modal').dataset.orderId = '';
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.close('cancel-order-modal');
    } else {
      document.getElementById('cancel-order-modal').style.display = 'none';
    }
  }

  function confirmCancelOrder() {
    const orderId = document.getElementById('cancel-order-modal').dataset.orderId;

    if (!confirm('Are you sure you want to cancel this order? Since it has not been accepted by the merchant yet, your payment authorization will be released.')) {
      return;
    }

    // Show loading state in the modal
    const modalContent = document.querySelector('#cancel-order-modal .modal-content');
    const originalContent = modalContent.innerHTML;

    modalContent.innerHTML = `
      <div style="text-align: center; padding: 2rem;">
        <div class="quantum-spinner" style="height: 75px; margin: 0 auto;"></div>
        <div class="gold-text" style="margin-top: 1rem;">Processing cancellation...</div>
      </div>`;

    mb.ajax({
      type: 'POST',
      url: '/?api=neighborhub&action=cancel_order',
      data: JSON.stringify({
        order_id: orderId
      }),
      contentType: 'application/json',
      dataType: 'json',
      success: function(response) {
        if (response.success) {
          notify('Your order has been canceled and your payment authorization was released.', 'success');
          closeCancelOrderModal();
          closeOrderDetail();

          // Immediately fetch fresh orders and re-render card grid
          pollOrderUpdates();
        } else {
          modalContent.innerHTML = originalContent;
          alert('Unable to cancel order: ' + (response.error || 'Merchant may have already accepted it.'));
        }
      },
      error: function(xhr, status, error) {
        modalContent.innerHTML = originalContent;
        console.error('Cancellation error:', error);
        alert('Error processing cancellation request.');
      }
    });
  }

  /**
   * Direct UI updates applied via incoming WebRTC data channel events
   */
  function updateLocalLedgerRow(orderId, status) {
    // Find the row inside your existing orders-table
    const tableRow = document.querySelector(`#orders-list tr onclick*="viewOrderDetail(${orderId})"`) ||
      document.querySelector(`[data-order-id="${orderId}"]`);

    if (tableRow) {
      const badge = tableRow.querySelector('.nh-badge');
      if (badge) {
        badge.className = `nh-badge badge-${status.toLowerCase()}`;
        badge.textContent = status.replace('_', ' ');
      }
      if (typeof mp3 === 'function') mp3('computerbeep_44');
    }
  }

  /**
   * Close order detail modal
   */
  function closeOrderDetail() {
    window.currentDetailOrderId = null;
    if (typeof CloudEatsModals !== 'undefined') {
      CloudEatsModals.close('order-detail-modal');
    } else {
      document.getElementById('order-detail-modal').style.display = 'none';
    }
  }

  /**
   * Poll for order updates and refresh card grid cleanly without losing page position
   */
  function pollOrderUpdates() {
    let customerId = <?= $customerId ?>;

    mb.ajax({
      type: 'GET',
      url: '/?api=neighborhub',
      data: {
        action: 'list_customer_orders',
        customer_id: customerId,
      },
      dataType: 'json',
      success: function(response) {
        if (response.success && response.orders) {
          // 1. Remember the page the user is currently viewing
          var savedPage = currentPage;

          // 2. Update the master array
          allOrders = response.orders;

          // 3. Re-run filters (which normally resets currentPage = 1 inside filterOrders)
          var searchTerm = document.getElementById('order-search').value.toLowerCase().trim();
          var statusTerm = document.getElementById('status-filter').value;

          filteredOrders = allOrders.filter(function(order) {
            var matchesSearch = (order.business_name || '').toLowerCase().includes(searchTerm) ||
              (order.order_number || '').toLowerCase().includes(searchTerm);

            var isPending = ['PENDING', 'PENDING_CONFIRMATION', 'PREPARING', 'IN_TRANSIT'].includes(order.state);
            var matchesStatus = true;

            if (statusTerm === 'ACTIVE') matchesStatus = isPending;
            else if (statusTerm === 'DELIVERED') matchesStatus = (order.state === 'DELIVERED');
            else if (statusTerm === 'CANCELLED') matchesStatus = (order.state === 'CANCELLED');

            return matchesSearch && matchesStatus;
          });

          // 4. Restore the user's page (making sure it doesn't exceed total pages if orders were removed)
          var totalPages = Math.ceil(filteredOrders.length / itemsPerPage) || 1;
          currentPage = Math.min(savedPage, totalPages);

          // 5. Render without resetting the page
          renderOrders();
        }
      },
      error: function(xhr, status, error) {
        console.error('Polling error:', error);
      }
    });
  }

  // Start polling interval timer on load
  function startCustomerPolling() {
    if (pollingInterval) {
      clearInterval(pollingInterval);
    }
    pollingInterval = setInterval(pollOrderUpdates, 8000);
  }

  /**
   * Update orders table with latest data
   */
  function updateOrdersTable(orders) {
    var ordersList = document.getElementById('orders-list');
    if (!ordersList) return;

    var newHtml = '';

    if (orders.length === 0) {
      newHtml = '<tr><td colspan="6" style="text-align: center; color: var(--gray-500);">No orders</td></tr>';
    } else {
      orders.forEach(function(order) {
        var statusBadgeClass = 'badge-' + order.state.toLowerCase();
        // 1. Create the date object
        const dateObj = new Date(order.created_at);
        // 2. Format the date part (Jul 22, 2026)
        const dateStr = dateObj.toLocaleDateString('en-US', {
          month: 'short',
          day: 'numeric',
          year: 'numeric',
          // timeZone: 'America/New_York' // <-- Optional: Explicitly force your server/business timezone if needed
        });
        // 3. Format the time part (10:20 PM)
        const timeStr = dateObj.toLocaleTimeString('en-US', {
          hour: 'numeric',
          minute: '2-digit',
          hour12: true,
          // timeZone: 'America/New_York' // <-- Match the timezone chosen above
        });
        newHtml += `
                <tr>
                    <td>
                        <span style="font-family: monospace; font-size: 0.875rem; color: var(--gray-500);">
                            <a href="javascript: void(0);" onclick="viewOrderDetail(${order.id})">${escapeHtml(order.order_number)}</a>
                        </span>
                    </td>
                    <td>${order.business_name}</td>
                    <td>$${parseFloat(order.total_amount).toFixed(2)}</td>
                    <td>
                        <span class="nh-badge ${statusBadgeClass}">
                            ${escapeHtml(order.state.replace(/_/g, ' '))}
                        </span>
                        ${Number(order.sandbox_mode) === 1 ? '<span style="color: #ef6c00; font-weight: 700;">SANDBOX</span>' : ''}
                    </td>
                    <td>${dateStr} ${timeStr}</td>
                    <td>
                        <button type="button" class="nh-btn nh-btn-sm" onclick="viewOrderDetail(${order.id})">
                            View
                        </button>
                    </td>
                </tr>
            `;
      });

      $(ordersList).show();
    }

    ordersList.innerHTML = newHtml;
  }

  function escapeHtml(text) {
    if (text == null) return '';
    var str = String(text);
    var map = {
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    };
    return str.replace(/[&<>"']/g, function(m) {
      return map[m];
    });
  }

  document.addEventListener('DOMContentLoaded', function() {
    filterOrders();
    // Use NeighborhubPoller instead of custom polling for more responsive updates
    if (typeof NeighborhubPoller !== 'undefined') {
      window.neighborhubPoller = new NeighborhubPoller('customer', <?php echo intval($customerId); ?>);
    } else {
      startCustomerPolling();
    }
  });

  /**
   * Clean up polling when page unloads
   */
  window.addEventListener('unload', function() {
    if (pollingInterval) {
      clearInterval(pollingInterval);
    }
  });
</script>