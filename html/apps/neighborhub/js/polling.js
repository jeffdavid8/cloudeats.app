/**
 * Neighborhub Real-Time Polling System
 *
 * Provides automatic polling for customer, merchant, and courier dashboards.
 * Updates UI in real-time as order states change.
 *
 * Usage:
 *   - Customer: new NeighborhubPoller('customer', customerId);
 *              new SystemStatePoller('customer', customerId);
 *   - Merchant: new NeighborhubPoller('merchant', merchantId);
 *              new SystemStatePoller('merchant', merchantId);
 *   - Courier: new NeighborhubPoller('courier', courierId);
 *             new SystemStatePoller('courier', courierId);
 */

class NeighborhubPoller {
  constructor(mode, entityId) {
    this.mode = mode; // 'customer', 'merchant', or 'courier'
    this.entityId = entityId;
    this.pollInterval = this.getPollInterval();
    this.pollTimer = null;
    this.isPolling = false;
    this.lastPolledData = null;

    this.init();
  }

  /**
   * Get polling interval based on mode
   * Customer: aggressive (2-5 sec) - users want real-time tracking
   * Merchant: moderate (3-5 sec)
   * Courier: relaxed (5-10 sec)
   * Guest: moderate (4 sec) - similar to merchant, anonymous checkout tracking
   */
  getPollInterval() {
    switch (this.mode) {
      case "customer":
        return 3000; // 3 seconds
      case "merchant":
        return 4000; // 4 seconds
      case "courier":
        return 5000; // 5 seconds
      case "guest":
        return 4000; // 4 seconds
      default:
        return 5000;
    }
  }

  /**
   * Initialize polling on DOM ready
   */
  init() {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", () => this.start());
    } else {
      this.start();
    }

    // Stop polling on page unload
    window.addEventListener("beforeunload", () => this.stop());
  }

  /**
   * Start polling timer
   */
  start() {
    if (this.isPolling) return;

    this.isPolling = true;
    console.log(
      `[Neighborhub] Starting ${this.mode} polling every ${this.pollInterval}ms`,
    );

    // Poll immediately on start
    this.poll();

    // Then set interval for subsequent polls
    this.pollTimer = setInterval(() => this.poll(), this.pollInterval);
  }

  /**
   * Stop polling timer
   */
  stop() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
    this.isPolling = false;
    console.log(`[Neighborhub] Stopped ${this.mode} polling`);
  }

  /**
   * Main polling function - routes to appropriate handler based on mode
   */
  poll() {
    switch (this.mode) {
      case "customer":
        this.pollCustomerOrders();
        break;
      case "merchant":
        this.pollMerchantOrders();
        break;
      case "courier":
        this.pollAvailableJobs();
        break;
      case "guest":
        this.pollGuestOrders();
        break;
    }
  }

  /**
   * Customer Mode: Poll list_customer_orders
   * Updates: order status badges, courier assignment, ETA, location
   */
  pollCustomerOrders() {
    mb.ajax({
      url: "/?api=neighborhub&action=list_customer_orders",
      type: "GET",
      data: {
        customer_id: this.entityId,
        limit: 10,
      },
      success: (response) => {
        if (response.success && response.orders) {
          this.updateCustomerUI(response.orders);
        }
      },
      error: (xhr, status, error) => {
        console.error("[Neighborhub] Customer polling error:", error);
      },
    });
  }

  /**
   * Merchant Mode: Poll get_pending_orders
   * Updates: pending orders list, state transitions
   */
  pollMerchantOrders() {
    mb.ajax({
      url: "/?api=neighborhub&action=get_pending_orders",
      type: "GET",
      data: {
        merchant_id: this.entityId,
      },
      success: (response) => {
        if (response.success && response.orders) {
          this.updateMerchantUI(response.orders);
        }
      },
      error: (xhr, status, error) => {
        console.error("[Neighborhub] Merchant polling error:", error);
      },
    });
  }

  /**
   * Courier Mode: Poll get_available_jobs
   * Updates: available jobs list, removes accepted orders
   */
  pollAvailableJobs() {
    mb.ajax({
      url: "/?api=neighborhub&action=get_available_jobs",
      type: "GET",
      success: (response) => {
        if (response.success && response.jobs) {
          this.updateCourierUI(response.jobs);
        }
      },
      error: (xhr, status, error) => {
        console.error("[Neighborhub] Courier polling error:", error);
      },
    });
  }

  /**
   * Guest Mode: Poll guest orders from localStorage tokens
   * Updates: guest order status badges and card display
   * Guest orders are tracked via tracking tokens in browser localStorage
   */
  pollGuestOrders() {
    // Get tokens from localStorage
    const tokens = window.GuestOrderStorage ? window.GuestOrderStorage.getTokens() : [];
    
    // No tokens means no orders to fetch
    if (!tokens || tokens.length === 0) {
      this.updateGuestUI([]);
      return;
    }

    // Fetch orders using tokens from localStorage
    mb.ajax({
      url: "/?api=neighborhub&action=get_guest_orders",
      type: "POST",
      contentType: "application/json",
      data: JSON.stringify({ tokens: tokens }),
      success: (response) => {
        if (response.success && response.orders) {
          this.updateGuestUI(response.orders);
        }
      },
      error: (xhr, status, error) => {
        console.error("[Neighborhub] Guest order polling error:", error);
      },
    });
  }

  /**
   * Update status badge color and text
   */
  updateStatusBadge(badge, state, arrivedAt) {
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
        colorClass = "teal";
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

    // Update class
    badge.className = `chip ${colorClass} white-text`;
    badge.textContent = stateLabel;
  }

  /**
   * Show a one-time toast when a courier reaches the delivery address
   */
  announceCourierArrival(order) {
    if (order.state !== "IN_TRANSIT" || !order.arrived_at) return;

    const key = `nh-courier-arrived-${order.id}-${order.arrived_at}`;
    if (sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, "1");

    M.toast({
      html: "Your courier has arrived!",
      classes: "green",
      displayLength: 10000,
    });
  }

  /**
   * Update status badge in modal with inline styles (used for order detail modals)
   */
  updateModalStatusBadge(badge, state) {
    let bgColor = "#757575";
    let stateLabel = state;

    switch (state) {
      case "PENDING":
        bgColor = "#ff9800";
        stateLabel = "Pending";
        break;
      case "PENDING_CONFIRMATION":
        bgColor = "#ff9800";
        stateLabel = "Pending Confirmation";
        break;
      case "SCHEDULED_PENDING":
        bgColor = "#1e88e5";
        stateLabel = "Scheduled Pending";
        break;
      case "CONFIRMED":
        bgColor = "#1e88e5";
        stateLabel = "Confirmed";
        break;
      case "PREPARING":
        bgColor = "#ff6f00";
        stateLabel = "Preparing";
        break;
      case "READY_FOR_PICKUP":
        bgColor = "#4caf50";
        stateLabel = "Ready for Pickup";
        break;
      case "IN_TRANSIT":
        bgColor = "#9c27b0";
        stateLabel = "On the Way";
        break;
      case "DELIVERED":
        bgColor = "#009688";
        stateLabel = "Delivered";
        break;
      case "CANCELLED":
        bgColor = "#757575";
        stateLabel = "Cancelled";
        break;
      case "FAILED":
        bgColor = "#f44336";
        stateLabel = "Failed";
        break;
    }

    badge.style.backgroundColor = bgColor;
    badge.textContent = stateLabel.replace(/_/g, " ");
  }

  /**
   * Update guest dashboard UI with fresh order data from polling
   * Refreshes guest order cards with latest status and details
   * Also refreshes the modal if it's open and status has changed (to hide cancel button, etc.)
   */
  updateGuestUI(orders) {
    window.NhLiveDelivery?.sync(orders);

    if (!orders || orders.length === 0) {
      // No guest orders - display empty state
      const ordersList = document.getElementById("guest-orders-list");
      if (ordersList) {
        ordersList.innerHTML =
          '<div class="col s12 center-align grey-text" style="padding: 3rem;">No orders yet</div>';
        const paginationControls = document.getElementById(
          "guest-pagination-controls",
        );
        if (paginationControls) paginationControls.style.display = "none";
      }
      return;
    }

    orders.forEach((order) => {
      const orderId = order.id;
      const state = order.state;
      this.announceCourierArrival(order);

      // Find order card/section in DOM
      const orderCard = document.querySelector(`[data-order-id="${orderId}"]`);
      if (!orderCard) return;

      // Update status badge
      const statusBadge = orderCard.querySelector("[data-status-badge]");
      if (statusBadge) {
        this.updateStatusBadge(statusBadge, state, order.arrived_at);
      }

      // Update courier info if IN_TRANSIT
      if (state === "IN_TRANSIT") {
        this.updateCourierDisplay(orderCard, order);
      }

      // Update delivery info if DELIVERED
      if (state === "DELIVERED") {
        this.updateDeliveryComplete(orderCard, order);
      }
    });

    // Update global guest order data with fresh polling data
    // Note: guestAllOrders and guestFilteredOrders are initialized in public.dashboard.php
    if (typeof window.guestAllOrders !== "undefined") {
      // Update the global data array
      window.guestAllOrders = orders;
      window.guestFilteredOrders = [...orders];

      // Reset pagination to page 1 when new data arrives
      window.guestCurrentPage = 1;

      // Re-render the guest orders display
      if (typeof renderGuestOrders === "function") {
        renderGuestOrders();
      }

      // Refresh the full modal if it's open and status has changed
      const modal = document.getElementById("guest-order-detail-modal");
      if (
        modal &&
        window.guestCurrentDetailOrderId
      ) {
        const matchingOrder = orders.find(
          (o) => o.id == window.guestCurrentDetailOrderId,
        );
        if (matchingOrder && typeof displayGuestOrderDetail === "function") {
          // Fetch full order details to refresh the modal with complete data
          mb.ajax({
            type: "POST",
            url: "/?api=neighborhub&action=get_order",
            data: JSON.stringify({
              order_id: matchingOrder.id,
              tracking_token: matchingOrder.tracking_token,
            }),
            contentType: "application/json",
            dataType: "json",
            success: function (response) {
              if (response.success && response.order) {
                displayGuestOrderDetail(response);
              }
            },
          });
        }
      }
    }
  }

  /**
   * Update customer dashboard UI with fresh order data
   */
  updateCustomerUI(orders) {
    window.NhLiveDelivery?.sync(orders);

    if (!orders || orders.length === 0) return;

    orders.forEach((order) => {
      const orderId = order.id;
      const state = order.state;
      this.announceCourierArrival(order);

      // Find order card/section in DOM
      const orderCard = document.querySelector(`[data-order-id="${orderId}"]`);
      if (!orderCard) return;

      // Update status badge
      const statusBadge = orderCard.querySelector("[data-status-badge]");
      if (statusBadge) {
        this.updateStatusBadge(statusBadge, state, order.arrived_at);
      }

      // Update courier info if IN_TRANSIT
      if (state === "IN_TRANSIT") {
        this.updateCourierDisplay(orderCard, order);
      }

      // Update delivery info if DELIVERED
      if (state === "DELIVERED") {
        this.updateDeliveryComplete(orderCard, order);
      }

      // Refresh the full modal if it's open and the status has changed (especially for pending orders)
      const modal = document.getElementById("order-detail-modal");
      if (
        modal &&
        window.currentDetailOrderId === orderId
      ) {
        // If order was pending and is no longer pending, or if any status change occurred, refresh the full modal
        // This ensures the Cancel button is hidden when order is confirmed, and content is up-to-date
        if (typeof displayOrderDetail === "function") {
          mb.ajax({
            type: "GET",
            url: "/?api=neighborhub",
            data: {
              action: "get_order",
              order_id: orderId,
            },
            dataType: "json",
            success: function (response) {
              if (response.success && response.order) {
                displayOrderDetail(response);
              }
            },
          });
        }
      }
    });
  }

  /**
   * Update merchant dashboard UI with fresh order data
   */
  updateMerchantUI(orders) {
    if (!orders) return;

    // Detect if we are on the passive lobby (TV) board
    const isLobbyMode = !!document.querySelector(".nh-lobby-board");

    // Separate orders by state
    const pendingConfirm = orders.pending
      ? orders.pending.filter((o) => o.state === "PENDING_CONFIRMATION")
      : [];
    const scheduled = orders.scheduled
      ? orders.scheduled.filter((o) => o.state === "SCHEDULED_PENDING")
      : [];
    const confirmed = orders.confirmed
      ? orders.confirmed.filter((o) => o.state === "CONFIRMED")
      : [];
    const ready = orders.ready
      ? orders.ready.filter((o) => o.state === "READY_FOR_PICKUP")
      : [];

    // Save active tracking array (now includes scheduled orders)
    this.allActiveOrderIds = [
      ...pendingConfirm.map((o) => o.id),
      ...scheduled.map((o) => o.id),
      ...confirmed.map((o) => o.id),
      ...ready.map((o) => o.id),
    ];

    // Trigger New Order alerts (only for new pending or scheduled orders)
    const allPendingOrders = [...pendingConfirm, ...scheduled];
    var currentPendingOrderCount = allPendingOrders.length;
    if (
      typeof lastPendingOrderCount !== "undefined" &&
      currentPendingOrderCount > lastPendingOrderCount
    ) {
      $("section.nh-pending-queue .nh-alert").addClass("hide");
      $("section.nh-pending-queue .nh-content").removeClass("hide");

      const modal = document.getElementById("new-order-alert-modal");
      if (modal) modal.style.display = "block";

      //mp3("alert24");
      this.playNewOrderChime();
    }
    if (typeof lastPendingOrderCount !== "undefined") {
      lastPendingOrderCount = currentPendingOrderCount;
    }

    // --- LAYOUT ROUTING ---
    if (isLobbyMode) {
      // Lobby mode maps directly to your explicit layout dataset values
      this.updateOrderSection("pending", allPendingOrders, true);
      this.updateOrderSection("confirmed", confirmed, true);
      this.updateOrderSection("ready-for-pickup", ready, true);
    } else {
      // Standard 3-column Expo KDS Mode (Kitchen view keys)
      this.updateOrderSection("pending", allPendingOrders, false);
      this.updateOrderSection("confirmed", confirmed, false);
      this.updateOrderSection("ready", ready, false);
    }

    this.lastPolledData = orders;
  }

  /**
   * Update order section without breaking layout configurations
   */
  updateOrderSection(sectionName, orders, isLobbyMode = false) {
    const section = document.querySelector(
      `[data-orders-section="${sectionName}"]`,
    );
    if (!section) return;

    const container = section.querySelector("[data-orders-list]");
    if (!container) return;

    let sectionCount = section.querySelector(
      "[data-" + sectionName + "-count]",
    );
    if (sectionCount) sectionCount.innerHTML = orders.length;

    // 1. Handle complete removal
    container.querySelectorAll("[data-order-id]").forEach((card) => {
      const orderIdStr = String(card.dataset.orderId);

      if (!orders.find((o) => String(o.id) === orderIdStr)) {
        const isStillActiveInSystem = this.allActiveOrderIds
          .map(String)
          .includes(orderIdStr);

        if (!isStillActiveInSystem) {
          card.remove();
        }
      }
    });

    // 2. Handle additions & lane transitions smoothly
    orders.forEach((order, index) => {
      const targetOrderId = String(order.id);

      let existingCard = document.body.querySelector(
        `[data-order-id="${targetOrderId}"]`,
      );

      // Determine what markup to generate
      const targetMarkup = isLobbyMode
        ? `<div class="tv-tile" data-order-id="${order.id}">#${order.order_number || "—"}</div>`
        : order.html;

      if (!existingCard) {
        // Scenario A: Brand new entry
        let inserted = false;

        // Only run card animation transitions in KDS Expo layout
        if (
          !isLobbyMode &&
          targetMarkup &&
          typeof animateOrderStateTransition === "function"
        ) {
          try {
            animateOrderStateTransition(order.id, order.state, targetMarkup);
            if (
              document.body.querySelector(`[data-order-id="${targetOrderId}"]`)
            ) {
              inserted = true;
            }
          } catch (err) {
            console.error(
              "[Polling] Animation engine failed, falling back to direct insertion:",
              err,
            );
          }
        }

        // Fallback or Lobby board direct append
        if (!inserted && targetMarkup) {
          $(container).append($(targetMarkup));
          if (!isLobbyMode) {
            this.showNewOrderNotification(order);
          }
        }

        const newCard = container.querySelector(
          `[data-order-id="${targetOrderId}"]`,
        );
        if (newCard && newCard.parentElement === container) {
          const nextCard = orders
            .slice(index + 1)
            .map((nextOrder) =>
              container.querySelector(`[data-order-id="${nextOrder.id}"]`),
            )
            .find((card) => card && card.parentElement === container);
          if (nextCard) container.insertBefore(newCard, nextCard);
        }

        if (typeof refreshBumpBarSlots === "function") {
          refreshBumpBarSlots();
        }
        if (typeof assignKb9000BumpIndexes === "function") {
          assignKb9000BumpIndexes();
        }
      } else {
        // Scenario B: Entry exists. Check if it transitioned lanes
        const currentLane = existingCard.closest("[data-orders-section]")
          ?.dataset.ordersSection;

        if (currentLane && currentLane !== sectionName) {
          let moved = false;

          if (
            !isLobbyMode &&
            targetMarkup &&
            typeof animateOrderStateTransition === "function"
          ) {
            try {
              animateOrderStateTransition(order.id, order.state, targetMarkup);
              moved = true;
            } catch (err) {
              console.error("[Polling] Transition engine failed:", err);
            }
          }

          if (!moved && targetMarkup) {
            existingCard.remove();
            $(container).append($(targetMarkup));
          }

          if (typeof assignKb9000BumpIndexes === "function") {
            assignKb9000BumpIndexes();
          }
        }
      }
    });
  }

  /**
   * Update courier dashboard UI with available jobs
   */
  updateCourierUI(jobs) {
    const jobsList = document.querySelector("[data-available-jobs]");
    if (jobsList && (!jobs || jobs.length === 0)) {
      this.clearAvailableJobsList();
      jobsList.className = "nh-grid";
      return;
    }

    // Update available jobs list
    if (!jobsList) return;

    jobsList.className = "nh-grid nh-grid-2";
    jobsList.innerHTML = "";

    // Recalculate distances and update
    jobs.forEach((job) => {
      let jobCard = document.querySelector(`[data-order-id="${job.id}"]`);

      if (!jobCard) {
        // New job - add to list
        jobCard = $(job.html)[0];
        jobsList.appendChild(jobCard);
      } else {
        // Update existing job card if needed
        this.updateJobCard(jobCard, job);
      }
    });

    // Remove jobs that are no longer available
    jobsList.querySelectorAll("[data-job-id]").forEach((card) => {
      const jobId = card.dataset.jobId;
      if (!orders.find((o) => o.id == jobId)) {
        card.remove();
      }
    });
  }

  updateCourierDisplay(orderCard, order) {
    const courierSection = orderCard.querySelector("[data-courier-info]");
    if (!courierSection) return;

    // Fetch courier profile if courier_id exists
    if (order.courier_id) {
      mb.ajax({
        url: "/?api=neighborhub&action=get_courier_profile",
        type: "GET",
        data: { courier_id: order.courier_id },
        success: (response) => {
          if (response.success && response.courier) {
            const courier = response.courier;
            courierSection.innerHTML = `
              <p><strong>${courier.business_name || "Courier"}</strong></p>
              <p>${courier.vehicle_type || "vehicle"}</p>
              <p><i class="fas fa-star"></i> ${courier.rating || "N/A"}</p>
            `;
          }
        },
      });
    }
  }

  /**
   * Update delivery complete section
   */
  updateDeliveryComplete(orderCard, order) {
    const deliveredSection = orderCard.querySelector(
      "[data-delivery-complete]",
    );
    if (!deliveredSection) return;

    const deliveredTime = order.delivered_at
      ? new Date(order.delivered_at).toLocaleString()
      : "Just now";
    deliveredSection.innerHTML = `
      <p><strong>Delivered</strong></p>
      <p>${deliveredTime}</p>
      <p>${order.delivery_address}</p>
    `;
  }

  /**
   * Create order card for merchant dashboard
   */
  createOrderCard(order, section) {
    const card = document.createElement("div");
    card.className = "card";
    card.dataset.orderId = order.id;

    const timeAgo = this.getTimeAgo(new Date(order.created_at));

    card.innerHTML = `
      <div class="card-content">
        <span class="card-title">#${order.order_number}</span>
        <p><strong>Total:</strong> $${parseFloat(order.total_amount).toFixed(2)}</p>
        <p><strong>Time:</strong> ${timeAgo}</p>
      </div>
      <div class="card-action">
        ${
          section === "pending"
            ? `
          <button class="btn btn-small blue" data-action="confirm-order" data-order-id="${order.id}">
            <i class="fas fa-check"></i> Confirm
          </button>
        `
            : ""
        }
        ${
          section === "confirmed"
            ? `
          <button class="btn btn-small green" data-action="mark-ready" data-order-id="${order.id}">
            <i class="fas fa-box"></i> Mark Ready
          </button>
        `
            : ""
        }
      </div>
    `;

    return card;
  }

  /**
   * Create job card for courier dashboard
   */
  createJobCard(order) {
    const card = document.createElement("div");
    card.className = "card";
    card.dataset.jobId = order.id;

    card.innerHTML = `
      <div class="card-content">
        <span class="card-title">Order #${order.order_number}</span>
        <p><strong>Payout:</strong> $${parseFloat(order.total_amount * 0.15).toFixed(2)}</p>
        <p><strong>Pickup:</strong> ${order.pickup_address}</p>
        <p><strong>Delivery:</strong> ${order.delivery_address}</p>
      </div>
      <div class="card-action">
        <button class="btn btn-small green" data-action="accept-job" data-order-id="${order.id}">
          <i class="fas fa-handshake"></i> Accept Job
        </button>
      </div>
    `;

    return card;
  }

  /**
   * Update existing job card
   */
  updateJobCard(card, order) {
    // Update payout and info if changed
    const payoutEl = card.querySelector("p strong:first-of-type");
    if (payoutEl) {
      payoutEl.nextSibling.textContent = `$${parseFloat(order.total_amount * 0.15).toFixed(2)}`;
    }
  }

  /**
   * Show new order notification
   */
  showNewOrderNotification(order) {
    M.toast({
      html: `<i class="fas fa-bell"></i> New Order #${order.order_number} received!`,
      displayLength: 4000,
    });
  }

  /**
   * Clear available jobs list (no orders)
   */
  clearAvailableJobsList() {
    const jobsList = document.querySelector("[data-available-jobs]");
    if (jobsList) {
      jobsList.innerHTML = `<div class="nh-alert nh-alert-info" style="width: 100%">
                                <div class="nh-alert-icon">ℹ</div>
                                <div class="nh-alert-content">
                                    <p class="nh-alert-message">No available delivery jobs at the moment. Check back soon!</p>
                                </div>
                            </div>`;
    }
  }

  /**
   * Get human-readable time ago string
   */
  getTimeAgo(date) {
    const seconds = Math.floor((new Date() - date) / 1000);

    if (seconds < 60) return "just now";
    if (seconds < 3600) return Math.floor(seconds / 60) + "m ago";
    if (seconds < 86400) return Math.floor(seconds / 3600) + "h ago";
    return Math.floor(seconds / 86400) + "d ago";
  }

  playNewOrderChime() {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const notes = [523.25, 659.25, 783.99, 1046.5]; // C5, E5, G5, C6

    notes.forEach((freq, i) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();

      osc.type = "triangle"; // Cuts through noise better than 'sine', softer than 'square'
      osc.frequency.setValueAtTime(freq, ctx.currentTime + i * 0.12);

      gain.gain.setValueAtTime(0.3, ctx.currentTime + i * 0.12);
      gain.gain.exponentialRampToValueAtTime(
        0.001,
        ctx.currentTime + i * 0.12 + 0.5,
      );

      osc.connect(gain);
      gain.connect(ctx.destination);

      osc.start(ctx.currentTime + i * 0.12);
      osc.stop(ctx.currentTime + i * 0.12 + 0.5);
    });
  }

  /**
   * Pause/resume polling (useful for page visibility)
   */
  resume() {
    if (!this.isPolling) {
      this.start();
    }
  }
}

/**
 * Neighborhub System State Poller
 *
 * Lightweight polling for system-level updates including:
 * - Notifications (count and recent items)
 * - System alerts/banners
 * - User/merchant online status
 * - And other extensible system state datasets
 *
 * Polls separately from order data at a slower interval (5-10 sec)
 * to reduce server load while maintaining real-time responsiveness.
 */
class SystemStatePoller {
  constructor(mode, entityId) {
    this.mode = mode; // 'customer', 'merchant', or 'courier'
    this.entityId = entityId;
    this.merchantId = null; // For merchant notifications
    this.courierId = null; // For courier notifications
    this.pollInterval = this.getPollInterval();
    this.pollTimer = null;
    this.isPolling = false;
    this.lastPolledState = null;

    // Track notification IDs to detect new notifications
    this.lastCustomerNotificationIds = [];
    this.lastMerchantNotificationIds = [];
    this.lastCourierNotificationIds = [];

    this.init();
  }

  /**
   * Get polling interval based on mode
   * Slower than order polling since state changes less frequently
   */
  getPollInterval() {
    switch (this.mode) {
      case "customer":
        return 8000; // 8 seconds
      case "merchant":
        return 6000; // 6 seconds
      case "courier":
        return 10000; // 10 seconds
      default:
        return 10000;
    }
  }

  /**
   * Initialize polling on DOM ready
   */
  init() {
    // Extract merchant_id from URL if present
    const params = new URLSearchParams(window.location.search);
    const merchantIdFromUrl = params.get("merchant_id");
    if (merchantIdFromUrl) {
      this.merchantId = parseInt(merchantIdFromUrl, 10);
    }

    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", () => this.start());
    } else {
      this.start();
    }

    // Stop polling on page unload
    window.addEventListener("beforeunload", () => this.stop());
  }

  /**
   * Start polling timer
   */
  start() {
    if (this.isPolling) return;

    this.isPolling = true;
    //console.log(`[Neighborhub] Starting system state polling every ${this.pollInterval}ms`);

    // Poll immediately on start
    this.poll();

    // Then set interval for subsequent polls
    this.pollTimer = setInterval(() => this.poll(), this.pollInterval);
  }

  /**
   * Stop polling timer
   */
  stop() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
    this.isPolling = false;
    //console.log(`[Neighborhub] Stopped system state polling`);
  }

  /**
   * Main polling function - fetches system state
   */
  poll() {
    this.getSystemState();
  }

  /**
   * Fetch unified system state
   * Returns BOTH customer and merchant notifications in single response
   */
  getSystemState() {
    const params = {
      // Always include user_id for customer notifications
      user_id: this.entityId,
    };

    // Also include merchant_id if available to get merchant notifications in same response
    if (this.merchantId) {
      params.merchant_id = this.merchantId;
    }

    // Also include courier_id if available to get courier notifications in same response
    if (this.courierId) {
      params.courier_id = this.courierId;
    }

    mb.ajax({
      url: "/?api=neighborhub&action=get_system_state",
      type: "GET",
      data: params,
      success: (response) => {
        if (response.success && response.systemState) {
          this.updateSystemState(response.systemState);
          this.lastPolledState = response.systemState;
        }
      },
      error: (xhr, status, error) => {
        console.error("[Neighborhub] System state polling error:", error);
      },
    });
  }

  /**
   * Process system state updates and trigger UI updates
   */
  updateSystemState(systemState) {
    // Handle notifications
    if (systemState.notifications) {
      this.updateNotifications(systemState.notifications);
    }

    // Handle alerts
    if (systemState.alerts) {
      this.updateAlerts(systemState.alerts);
    }

    // Handle user/merchant status
    if (systemState.userStatus) {
      this.updateUserStatus(systemState.userStatus);
    }

    if (systemState.merchantStatus) {
      this.updateMerchantStatus(systemState.merchantStatus);
    }

    // Additional state updates can be added here as needed
  }

  /**
   * Update notification badge and dropdown
   * Now handles customer, merchant, and courier notifications from unified response
   */
  updateNotifications(notificationData) {
    if (!notificationData) {
      console.log("[Neighborhub] No notification data received");
      return;
    }

    //console.log('[Neighborhub] Processing notifications:', notificationData);

    // Handle customer notifications
    if (notificationData.customer) {
      const customerCount = notificationData.customer.unreadCount || 0;
      const customerItems = notificationData.customer.items || [];

      //console.log(`[Neighborhub] Customer notifications - Count: ${customerCount}, Items: ${customerItems.length}`);

      // Update customer badge (for user dropdown)
      this.updateNotificationBadge(customerCount, "customer");

      // Check for new customer notifications and notify the notification center
      if (customerItems.length > 0) {
        this.checkForNewCustomerNotifications(customerItems);
      }
    }

    // Handle merchant notifications
    if (notificationData.merchant) {
      const merchantCount = notificationData.merchant.unreadCount || 0;
      const merchantItems = notificationData.merchant.items || [];

      //console.log(`[Neighborhub] Merchant notifications - Count: ${merchantCount}, Items: ${merchantItems.length}`);

      // Update merchant badge (for merchant trigger and sidenav)
      this.updateNotificationBadge(merchantCount, "merchant");

      // Check for new merchant notifications and notify the merchant notification center
      if (merchantItems.length > 0) {
        this.checkForNewMerchantNotifications(merchantItems);
      }
    }

    // Handle courier notifications
    if (notificationData.courier) {
      const courierCount = notificationData.courier.unreadCount || 0;
      const courierItems = notificationData.courier.items || [];

      //console.log(`[Neighborhub] Courier notifications - Count: ${courierCount}, Items: ${courierItems.length}`);

      // Update courier badge (for courier dropdown)
      this.updateNotificationBadge(courierCount, "courier");

      // Check for new courier notifications and notify the courier notification center
      if (courierItems.length > 0) {
        this.checkForNewCourierNotifications(courierItems);
      }
    }

    // Legacy support: if notifications come in old format (single unreadCount)
    if (
      notificationData.unreadCount !== undefined &&
      !notificationData.customer &&
      !notificationData.merchant &&
      !notificationData.courier
    ) {
      const unreadCount = notificationData.unreadCount || 0;
      const items = notificationData.items || [];

      //console.log(`[Neighborhub] Legacy notification format - Count: ${unreadCount}`);

      this.updateNotificationBadge(unreadCount, this.mode);

      if (items.length > 0) {
        this.updateNotificationList(items);
      }
    }
  }

  /**
   * Update notification count badge in header
   * @param {number} count - Notification count
   * @param {string} type - 'customer', 'merchant', or 'courier'
   */
  updateNotificationBadge(count, type = null) {
    let badges = [];

    // Determine which badge(s) to update based on type
    if (type === "merchant") {
      // Update merchant badges (header merchant trigger and sidenav)
      badges = document.querySelectorAll(
        "[data-notification-badge][data-merchant-id]",
      );
      //console.log(`[Neighborhub] Updating merchant badges: found ${badges.length}`);
    } else if (type === "courier") {
      // Update courier badges (header courier trigger and sidenav)
      badges = document.querySelectorAll(
        "[data-notification-badge][data-courier-id]",
      );
      //console.log(`[Neighborhub] Updating courier badges: found ${badges.length}`);
    } else if (type === "customer") {
      // Update customer badge (user dropdown) - no merchant-id or courier-id
      badges = document.querySelectorAll(
        "[data-notification-badge]:not([data-merchant-id]):not([data-courier-id])",
      );
      //console.log(`[Neighborhub] Updating customer badges: found ${badges.length}`);
    } else {
      // Default: find any badge
      badges = document.querySelectorAll("[data-notification-badge]");
      //console.log(`[Neighborhub] Updating all badges: found ${badges.length}`);
    }

    // Update all matching badges
    badges.forEach((badge) => {
      if (count > 0) {
        badge.textContent = count > 99 ? "99+" : count;
        badge.style.display = "flex"; // Use flex for flexbox elements
        //console.log(`[Neighborhub] Showing badge with count: ${count}`);
      } else {
        badge.style.display = "none";
        //console.log(`[Neighborhub] Hiding badge (count: 0)`);
      }
    });
  }

  /**
   * Update notification list in dropdown/center
   */
  updateNotificationList(items) {
    const notificationList = document.querySelector("[data-notification-list]");
    if (!notificationList) return;

    // Store current scroll position
    const scrollTop = notificationList.scrollTop;

    items.forEach((notification) => {
      let notificationItem = document.querySelector(
        `[data-notification-id="${notification.id}"]`,
      );

      if (!notificationItem) {
        // Create new notification item
        notificationItem = this.createNotificationItem(notification);
        notificationList.prepend(notificationItem);
      } else {
        // Update existing item (e.g., read status)
        this.updateNotificationItem(notificationItem, notification);
      }
    });

    // Restore scroll position
    notificationList.scrollTop = scrollTop;
  }

  /**
   * Create notification item HTML element
   */
  createNotificationItem(notification) {
    const item = document.createElement("div");
    item.className = `notification-item ${notification.is_read ? "read" : "unread"}`;
    item.setAttribute("data-notification-id", notification.id);

    const timeAgo = this.getTimeAgo(new Date(notification.created_at));

    item.innerHTML = `
      <div class="notification-content">
        <p class="notification-title">${notification.title}</p>
        <p class="notification-message">${notification.message}</p>
        <small class="notification-time">${timeAgo}</small>
      </div>
    `;

    return item;
  }

  /**
   * Update existing notification item
   */
  updateNotificationItem(item, notification) {
    if (notification.is_read) {
      item.classList.add("read");
      item.classList.remove("unread");
    } else {
      item.classList.add("unread");
      item.classList.remove("read");
    }
  }

  /**
   * Update alerts/banners
   */
  updateAlerts(alertData) {
    if (!alertData) return;

    const alertsContainer = document.querySelector("[data-system-alerts]");
    if (!alertsContainer) return;

    const items = alertData.items || [];

    // Clear existing alerts
    alertsContainer.innerHTML = "";

    items.forEach((alert) => {
      const alertElement = document.createElement("div");
      alertElement.className = `alert alert-${alert.type}`;
      alertElement.setAttribute("data-alert-id", alert.id);
      alertElement.innerHTML = `
        <span class="alert-message">${alert.message}</span>
        ${alert.dismissible ? '<button class="alert-close" aria-label="close">&times;</button>' : ""}
      `;

      if (alert.dismissible) {
        alertElement
          .querySelector(".alert-close")
          .addEventListener("click", () => {
            alertElement.remove();
          });
      }

      alertsContainer.appendChild(alertElement);
    });
  }

  /**
   * Update user status indicator
   */
  updateUserStatus(statusData) {
    if (!statusData) return;

    const statusIndicator = document.querySelector("[data-user-status]");
    if (!statusIndicator) return;

    statusIndicator.setAttribute(
      "data-status",
      statusData.online ? "online" : "offline",
    );

    const statusDot = statusIndicator.querySelector(".status-dot");
    if (statusDot) {
      statusDot.className = statusData.online
        ? "status-dot online"
        : "status-dot offline";
    }
  }

  /**
   * Update merchant status indicator
   */
  updateMerchantStatus(statusData) {
    if (!statusData) return;

    const statusIndicator = document.querySelector("[data-merchant-status]");
    if (!statusIndicator) return;

    statusIndicator.setAttribute(
      "data-status",
      statusData.online ? "online" : "offline",
    );
    statusIndicator.setAttribute("data-mode", statusData.mode || "idle");

    const statusDot = statusIndicator.querySelector(".status-dot");
    if (statusDot) {
      statusDot.className = statusData.online
        ? "status-dot online"
        : "status-dot offline";
    }

    const modeText = statusIndicator.querySelector(".status-mode");
    if (modeText && statusData.mode) {
      modeText.textContent = statusData.mode;
    }
  }

  /**
   * Check for new customer notifications and notify the notification center
   */
  checkForNewCustomerNotifications(customerItems) {
    if (!customerItems || customerItems.length === 0) return;

    // Get IDs from current items
    const currentIds = customerItems.map((item) => item.id);

    // Find new notifications (IDs not in last check)
    const newNotifications = customerItems.filter(
      (item) => !this.lastCustomerNotificationIds.includes(item.id),
    );

    // Update tracked IDs for next check
    this.lastCustomerNotificationIds = currentIds.slice(0, 5); // Track top 5

    // Notify notification center if there are new notifications
    if (newNotifications.length > 0 && window.NotificationCenter) {
      //console.log(`[Neighborhub] Found ${newNotifications.length} new customer notification(s)`);
      newNotifications.forEach((notification) => {
        window.NotificationCenter.onPolledNotification(notification);
      });
    }
  }

  /**
   * Check for new merchant notifications and notify the merchant notification center
   */
  checkForNewMerchantNotifications(merchantItems) {
    if (!merchantItems || merchantItems.length === 0) return;

    // Get IDs from current items
    const currentIds = merchantItems.map((item) => item.id);

    // Find new notifications (IDs not in last check)
    const newNotifications = merchantItems.filter(
      (item) => !this.lastMerchantNotificationIds.includes(item.id),
    );

    // Update tracked IDs for next check
    this.lastMerchantNotificationIds = currentIds.slice(0, 5); // Track top 5

    // Notify merchant notification center if there are new notifications
    if (newNotifications.length > 0 && window.MerchantNotificationCenter) {
      //console.log(`[Neighborhub] Found ${newNotifications.length} new merchant notification(s)`);
      newNotifications.forEach((notification) => {
        window.MerchantNotificationCenter.onPolledNotification(notification);
      });
    }
  }

  /**
   * Check for new courier notifications and notify the courier notification center
   */
  checkForNewCourierNotifications(courierItems) {
    if (!courierItems || courierItems.length === 0) return;

    // Get IDs from current items
    const currentIds = courierItems.map((item) => item.id);

    // Find new notifications (IDs not in last check)
    const newNotifications = courierItems.filter(
      (item) => !this.lastCourierNotificationIds.includes(item.id),
    );

    // Update tracked IDs for next check
    this.lastCourierNotificationIds = currentIds.slice(0, 5); // Track top 5

    // Notify courier notification center if there are new notifications
    if (newNotifications.length > 0 && window.CourierNotificationCenter) {
      //console.log(`[Neighborhub] Found ${newNotifications.length} new courier notification(s)`);
      newNotifications.forEach((notification) => {
        window.CourierNotificationCenter.onPolledNotification(notification);
      });
    }
  }

  /**
   * Get human-readable time ago string
   */
  getTimeAgo(date) {
    const seconds = Math.floor((new Date() - date) / 1000);

    if (seconds < 60) return "just now";
    if (seconds < 3600) return Math.floor(seconds / 60) + "m ago";
    if (seconds < 86400) return Math.floor(seconds / 3600) + "h ago";
    return Math.floor(seconds / 86400) + "d ago";
  }

  /**
   * Pause/resume polling (useful for page visibility)
   */
  pause() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.isPolling = false;
    }
  }

  resume() {
    if (!this.isPolling) {
      this.start();
    }
  }
}

/**
 * Page visibility API - pause both order and system state polling when tab is not visible
 */
document.addEventListener("visibilitychange", function () {
  if (typeof window.neighborhubPoller !== "undefined") {
    if (document.hidden) {
      window.neighborhubPoller.stop();
    } else {
      window.neighborhubPoller.resume();
    }
  }

  if (typeof window.systemStatePoller !== "undefined") {
    if (document.hidden) {
      window.systemStatePoller.pause();
    } else {
      window.systemStatePoller.resume();
    }
  }
});
