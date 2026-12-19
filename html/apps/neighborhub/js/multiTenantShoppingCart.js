class ShoppingCart {
  constructor(merchant = null) {
    if (!merchant) {
      console.warn(
        "ShoppingCart initialized without a merchant context. Please provide a merchant object.",
      );
    }
    this.storageKey = "mb_neighborhub_cart";
    this.cart = this.load();
    this.merchant = merchant;
    this.activeMerchantId = merchant ? merchant.id : null;
    this.distanceIneligibleMerchants = [];
    this.deliveryDisabled = merchant.delivery_assignment_mode === "disabled";
  }

  load() {
    const data = localStorage.getItem(this.storageKey);
    // We now just keep a flat dictionary of items. No global merchant_id lock!
    return data ? JSON.parse(data) : { items: {} };
  }

  save() {
    localStorage.setItem(this.storageKey, JSON.stringify(this.cart));
    if ($("#nh-shopping-cart-sidenav").length) {
      this.updateUI();
    }
  }

  trackUsage(operation, productId, merchantId) {
    const token =
      (window.mb && window.mb.csrf_token) ||
      document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) {
      console.warn("NeighborHub cart analytics skipped: CSRF token unavailable.");
      return;
    }

    fetch("/?api=neighborhub&action=track_usage_event", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Authorization: `Bearer ${token}`,
        "X-CSRF-TOKEN": token,
      },
      body: JSON.stringify({
        operation,
        product_id: Number(productId),
        merchant_id: Number(merchantId),
        item_count: Object.keys(this.cart.items).length,
      }),
    }).catch((error) => {
      console.warn("NeighborHub cart analytics request failed.", error);
    });
  }

  // Pass the merchantId directly into the item compilation logic
  // Add an explicit quantity parameter that defaults to 1 if missing
  addItem(
    merchantId,
    productData,
    customizationReceipt = null,
    quantity = 1,
    operation = "add",
  ) {
    const parsedQty = parseInt(quantity || 1);
    const choicesString = customizationReceipt
      ? JSON.stringify(customizationReceipt.choices)
      : "";
    const itemKey =
      `prod_${productData.id}_` +
      btoa(unescape(encodeURIComponent(choicesString)));

    if (this.cart.items[itemKey]) {
      console.log("Increasing quantity");
      // Increment by the chosen layout quantity block amount
      this.cart.items[itemKey].quantity += parsedQty;
    } else {
      this.cart.items[itemKey] = {
        product_id: parseInt(productData.id),
        merchant_id: merchantId,
        merchant_image: productData.merchantImage,
        merchant_name: productData.merchantName,
        merchant_address: productData.merchantAddress,
        merchant_lat: productData.merchantLat,
        merchant_lon: productData.merchantLon,
        name: productData.name,
        base_price: parseFloat(productData.price),
        unit_price: customizationReceipt
          ? parseFloat(customizationReceipt.final_price)
          : parseFloat(productData.price),
        quantity: parsedQty, // Assign parsed quantity selection directly
        customizable: productData.customizable || false,
        customizations: customizationReceipt
          ? customizationReceipt.choices
          : null,
        customer_notes: productData.customer_notes, // Assign parsed quantity selection directly
      };
      console.log("Adding new object", this.cart.items[itemKey]);
    }

    this.save();
    this.trackUsage(operation, productData.id, merchantId);
    return true;
  }

  /**
   * Retrieves a specific cart line item by its unique item key.
   * @param {string} itemKey
   * @returns {Object|null}
   */
  getItem(itemKey) {
    return this.cart.items[itemKey] || null;
  }

  /**
   * Updates an existing cart item. Since modifying customizations changes
   * the item key hash, this removes the old entry and adds the updated one.
   * @param {string} oldItemKey
   * @param {Object} productData
   * @param {Object} customizationReceipt
   * @param {number} quantity
   */
  updateItem(oldItemKey, productData, customizationReceipt, quantity) {
    if (this.cart.items[oldItemKey]) {
      // Preserve existing quantity if none is explicitly passed
      const qty =
        quantity !== undefined
          ? quantity
          : this.cart.items[oldItemKey].quantity;
      delete this.cart.items[oldItemKey];
      this.addItem(this.merchant.id, productData, customizationReceipt, qty, "quantity");
    }
  }
  /**
   * Updates an existing cart item's customization choices, unit price, and notes.
   * Handles re-keying if the customization choices changed.
   * @param {string} oldKey - The original cart item key
   * @param {Object} customizationReceipt - The compiled object from CustomOrderBuilder
   * @param {string} [customerNotes] - Optional notes
   */
  updateItemCustomization(oldKey, customizationReceipt, customerNotes = null) {
    const existingItem = this.cart.items[oldKey];
    if (!existingItem) return false;

    const newChoicesString = customizationReceipt
      ? JSON.stringify(customizationReceipt.choices)
      : "";
    const newKey =
      `prod_${existingItem.product_id}_` +
      btoa(unescape(encodeURIComponent(newChoicesString)));

    // Extract current quantity and product info
    const currentQty = existingItem.quantity;
    const newPrice = customizationReceipt
      ? parseFloat(customizationReceipt.final_price)
      : existingItem.base_price;

    // Delete the old cart entry
    delete this.cart.items[oldKey];

    // If a line item with the new customization already exists, merge quantities
    if (this.cart.items[newKey]) {
      this.cart.items[newKey].quantity += currentQty;
      this.cart.items[newKey].unit_price = newPrice;
      if (customerNotes !== null)
        this.cart.items[newKey].customer_notes = customerNotes;
    } else {
      // Create updated entry under new key
      this.cart.items[newKey] = {
        ...existingItem,
        unit_price: newPrice,
        customizations: customizationReceipt
          ? customizationReceipt.choices
          : null,
        customer_notes:
          customerNotes !== null ? customerNotes : existingItem.customer_notes,
      };
    }

    this.save();
    return newKey;
  }

  /**
   * Directly removes an item line from the cart by its key.
   * @param {string} itemKey - The item key to remove
   */
  removeItem(itemKey) {
    if (this.cart.items[itemKey]) {
      const item = this.cart.items[itemKey];
      delete this.cart.items[itemKey];
      this.save();
      this.trackUsage("remove", item.product_id, item.merchant_id);
    }
  }

  changeQuantity(itemKey, amount) {
    if (!this.cart.items[itemKey]) return;
    const item = this.cart.items[itemKey];
    this.cart.items[itemKey].quantity += amount;

    if (this.cart.items[itemKey].quantity <= 0) {
      delete this.cart.items[itemKey];
    }
    this.save();
    this.trackUsage(amount < 0 ? "remove" : "quantity", item.product_id, item.merchant_id);
  }

  // Helper to group items by merchant on the checkout screen
  getItemsByMerchant() {
    const groups = {};
    for (const key in this.cart.items) {
      const item = this.cart.items[key];
      if (!groups[item.merchant_id]) {
        groups[item.merchant_id] = [];
      }
      groups[item.merchant_id].push(item);
    }
    return groups;
  }

  // Helper to group items by merchant on the checkout screen
  getActiveMerchantItems() {
    const items = [];
    for (const key in this.cart.items) {
      const item = this.cart.items[key];
      if (item.merchant_id === this.merchant.id) {
        items.push(item); // Fix: Creates a valid, sequential array
      }
    }
    return items;
  }

  getDeliveryLocationStatus() {
    const coordinate = (value, limit) => {
      if ((typeof value !== "string" && typeof value !== "number") || String(value).trim() === "") return null;
      const number = Number(value);
      return Number.isFinite(number) && Math.abs(number) <= limit ? number : null;
    };
    const address = ($("#nh-cart-address-string").val() || "").trim();
    const lat = coordinate($("#nh-cart-lat").val(), 90);
    const lon = coordinate($("#nh-cart-lon").val(), 180);
    if (!address || lat === null || lon === null) return { state: "missing" };

    let merchantLat = coordinate(this.merchant.latitude, 90);
    let merchantLon = coordinate(this.merchant.longitude, 180);
    if (merchantLat === null || merchantLon === null) {
      const item = Object.values(this.cart.items).find((entry) =>
        entry.merchant_id == this.merchant.id &&
        coordinate(entry.merchant_lat, 90) !== null &&
        coordinate(entry.merchant_lon, 180) !== null
      );
      merchantLat = item ? coordinate(item.merchant_lat, 90) : null;
      merchantLon = item ? coordinate(item.merchant_lon, 180) : null;
    }

    const maxValue = this.merchant.delivery_max_distance;
    const maxDistance = maxValue === null || maxValue === undefined || String(maxValue).trim() === ""
      ? NaN : Number(maxValue);
    if (merchantLat === null || merchantLon === null || !Number.isFinite(maxDistance) || maxDistance < 0) {
      return { state: "unavailable" };
    }

    const distance = this.calculateDistance(merchantLat, merchantLon, lat, lon);
    return {
      state: distance > maxDistance ? "out_of_range" : "eligible",
      distance, maxDistance, merchantLat, merchantLon, lat, lon,
    };
  }

  getTotals() {
    let subtotal = 0;
    let count = 0;
    let uniqueMerchants = new Set();

    let distanceMi = 0;
    let deliveryFee = 0;
    let deliveryFeeCalc = null;

    // 1. Calculate Subtotal from cart items
    for (const key in this.cart.items) {
      const item = this.cart.items[key];
      if (item.merchant_id == this.merchant.id) {
        subtotal += item.unit_price * item.quantity;
        count += item.quantity;
      }
      uniqueMerchants.add(item.merchant_id);
    }

    // 2. Delivery Fee Calculation
    if (
      !this.deliveryDisabled &&
      $("#nh-cart-delivery-toggle").is(":checked") &&
      count > 0
    ) {
      const location = this.getDeliveryLocationStatus();
      if (location.state === "eligible" || location.state === "out_of_range") {
        deliveryFeeCalc = this.calculateClientDeliveryFee(
          location.merchantLat,
          location.merchantLon,
          location.lat,
          location.lon,
        );
        deliveryFee = deliveryFeeCalc.fee;
        distanceMi = location.distance;
      }
    }

    // 3. Sales Tax (8.25%)
    let taxAmount = Math.round(subtotal * 0.0825 * 100) / 100;

    // 4. Tips
    let tips = parseFloat($("#nh-cart-tips-display").val()) || 0;

    // 5. Pre-processing Total (Platform fee removed from customer side)
    let totalBeforeProcessing = subtotal + deliveryFee + taxAmount + tips;

    // 6. Stripe Processing Fee Calculation
    let stripeFlat = parseFloat(this.merchant.stripe_flat_fee) || 0.3;
    let stripePercent =
      (parseFloat(this.merchant.stripe_percent_fee) || 2.9) / 100;

    let processingFee = 0;
    if (stripePercent < 1) {
      processingFee =
        (stripeFlat + totalBeforeProcessing * stripePercent) /
        (1 - stripePercent);
      processingFee = Math.round(processingFee * 100) / 100;
    }

    // 7. Grand Total paid by customer
    let grandTotal =
      Math.round((totalBeforeProcessing + processingFee) * 100) / 100;

    return {
      subtotal: subtotal.toFixed(2),
      deliveryFee: deliveryFee.toFixed(2),
      taxAmount: taxAmount.toFixed(2),
      tips: tips.toFixed(2),
      processingFee: processingFee.toFixed(2),
      grandTotal: grandTotal.toFixed(2),
      count,
      merchantCount: uniqueMerchants.size,
      distanceMi: distanceMi.toFixed(2),
    };
  }

  clear() {
    if (this.activeMerchantId) {
      //this.cart = { items: {} };
      for (const key in this.cart.items) {
        const item = this.cart.items[key];
        if (item.merchant_id == this.activeMerchantId) {
          delete this.cart.items[key];
        }
      }

      this.save();
    }
  }

  updateUI() {
    let totals = this.getTotals();
    let basePrice = totals.subtotal;
    $(".nh-cart-count-badge").text(totals.count);
    $(".nh-cart-subtotal-preview")
      .text("$" + totals.subtotal)
      .prop("hidden", totals.count === 0);
    $(".nh-header-cart")
      .toggleClass("has-items", totals.count > 0)
      .attr("aria-label", totals.count > 0
        ? `Open basket, ${totals.count} ${totals.count === 1 ? "item" : "items"}, subtotal $${totals.subtotal}`
        : "Open basket, empty");

    if (totals.count > 0) {
      $(".nh-cart-count-badge").show();
      $(".nh-cart-register").show();
      $('[id="nh-cart-delivery-container"]').css("display", "flex");

      if ($('[id="nh-cart-delivery-toggle"]').is(":checked")) {
        $('[id="nh-cart-delivery-fee-display"]').css("display", "flex");
      } else {
        $('[id="nh-cart-delivery-fee-display"]').css("display", "none");
      }

      $('[id="nh-checkout-stripe-btn"]').removeClass("disabled");
    } else {
      $(".nh-cart-count-badge").hide();
      $(".nh-cart-register").hide();
      $('[id="nh-cart-delivery-container"]').css("display", "none");
      $('[id="nh-checkout-stripe-btn"]').addClass("disabled");
    }

    if (this.deliveryDisabled) {
      $('[id="nh-cart-delivery-container"]').hide();
      $('[id="nh-cart-delivery-fields"]').css("display", "none");
    }

    $(".nh-cart-delivery-fee").text("$" + totals.deliveryFee);

    if ($('[id="nh-cart-delivery-toggle"]').is(":checked")) {
      $('[id="nh-cart-delivery-fields"]').css("display", "block");
    } else {
      $('[id="nh-cart-delivery-fields"]').css("display", "none");
    }

    const address = $('[id="nh-cart-address-string"]').val() || "";
    const location = this.getDeliveryLocationStatus();
    const $summary = $('[id="nh-cart-delivery-summary-box"]');
    if (location.state === "missing") {
      $summary.stop(true, true).hide();
      $(".nh-cart-delivery-distance-mi").text("Select an address");
      $(".nh-cart-delivery-fee").hide();
    } else {
      $('[id="nh-summary-address-text"]').text(address);
      $('[id="nh-summary-coords-text"]').text(
        `GPS Coordinate Markers: ${$('[id="nh-cart-lat"]').val()}, ${$('[id="nh-cart-lon"]').val()}`,
      );
      const warning = location.state === "unavailable"
        ? "Unable to validate delivery distance for this merchant."
        : location.state === "out_of_range"
          ? `This address is outside the ${location.maxDistance} mile delivery range. Please select another address.`
          : "";
      $('[id="nh-summary-distance-message"]').text(warning).toggle(!!warning);
      $(".nh-cart-delivery-distance-mi").text(
        location.distance === undefined ? "" : `(${location.distance.toFixed(2)} mi)`,
      );
      $(".nh-cart-delivery-fee").toggle(location.state === "eligible");
      $summary.stop(true, true).show();

      if (location.state === "eligible" && !$("#nh-cart-location-select").length) {
        $('[id="nh-cart-verify-location-btn"]').html(
          '<i class="fas fa-check-circle left"></i> Change Address / Pin Location',
        );
      }
    }

    $(".nh-cart-subtotal-display").text("$" + totals.subtotal);

    $('[id="nh-cart-processing-fee-display"]').text("$" + totals.processingFee);

    $('[id="nh-cart-fee-display"]').text("$" + totals.platformFee);

    // 2. Format it to 2 decimals ONLY when displaying it
    $('[id="nh-cart-tax-display"]').text("$" + totals.taxAmount);

    $('[id="nh-cart-total-display"]').text("$" + totals.grandTotal);

    this.flagDistanceIneligableMerchants();

    window.dispatchEvent(
      new CustomEvent("nhCartUpdated", { detail: this.cart }),
    );
  }

  calculateClientDeliveryFee(lat1, lon1, lat2, lon2) {
    const R = 3958.8; // Miles
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
      Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) *
        Math.sin(dLon / 2);

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    const distanceMi = R * c;

    // Mirror backend rules precisely
    const baseFee = 3.5;
    const baseMiles = 2.0;
    const perMile = 1.25;

    let fee =
      distanceMi <= baseMiles
        ? baseFee
        : baseFee + (distanceMi - baseMiles) * perMile;
    if (distanceMi > 10) fee += 3.0;

    return {
      fee: fee,
      distanceMi: distanceMi,
      //distanceMi: distanceMi.toFixed(1),
    };
  }

  /**
   * Calculates the straight-line distance between two sets of GPS coordinates using the Haversine formula.
   * @param {number} lat1 - Latitude of point 1
   * @param {number} lon1 - Longitude of point 1
   * @param {number} lat2 - Latitude of point 2
   * @param {number} lon2 - Longitude of point 2
   * @returns {number} Distance in miles
   */
  calculateDistance(lat1, lon1, lat2, lon2) {
    const R = 3958.8; // Earth's radius in miles
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;

    const a =
      Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) *
        Math.sin(dLon / 2);

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c; // Distance in miles
  }

  /**
   * Scans items in the cart and crosses coordinates with active merchants to flag distance violations.
   * @param {number} deliveryLat - User's selected delivery latitude
   * @param {number} deliveryLng - User's selected delivery longitude
   * @param {Array} merchantListWithCoords - Array of active merchant records matching [{id, business_name, latitude, longitude}]
   * @param {number} maxRadiusMiles - Maximum boundary limit (Defaults to 15 miles)
   * @returns {Array} List of problematic merchants failing validation checks
   */
  getIneligibleDeliveryMerchants(deliveryLat, deliveryLng) {
    let merchantListWithCoords = [];
    for (const key in this.cart.items) {
      const item = this.cart.items[key];
      merchantListWithCoords[item.merchant_id] = {
        lat: item.merchant_lat,
        lon: item.merchant_lon,
      };
    }

    if (!deliveryLat || !deliveryLng || !merchantListWithCoords) return [];

    // Find all distinct merchant IDs present in the current basket
    const activeMerchantIdsInCart = new Set();
    for (const key in this.cart.items) {
      activeMerchantIdsInCart.add(this.cart.items[key]);
    }

    const ineligibleMerchants = [];

    activeMerchantIdsInCart.forEach((merchant) => {
      // Find the corresponding coordinates metadata payload for this merchant
      const merchantData = merchantListWithCoords[merchant.merchant_id];

      if (merchantData && merchantData.lat && merchantData.lon) {
        const distance = this.calculateDistance(
          parseFloat(deliveryLat),
          parseFloat(deliveryLng),
          parseFloat(merchantData.lat),
          parseFloat(merchantData.lon),
        );

        if (distance > this.merchant.delivery_max_distance) {
          ineligibleMerchants.push({
            id: merchant.merchant_id,
            name:
              merchantData.business_name || `Merchant #${merchant.merchant_id}`,
            distance: distance.toFixed(1),
          });
        }
      }
    });

    return ineligibleMerchants;
  }

  flagDistanceIneligableMerchants() {
    const location = this.getDeliveryLocationStatus();
    this.distanceIneligibleMerchants = location.state === "out_of_range"
      ? [{ id: this.merchant.id, name: this.merchant.business_name || `Merchant #${this.merchant.id}`, distance: location.distance.toFixed(1) }]
      : [];
  }
}
