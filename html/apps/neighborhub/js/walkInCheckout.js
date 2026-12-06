$(function () {
  const root = document.getElementById("walk-in-checkout");
  if (!root) return;

  const merchantId = Number(root.dataset.merchantId);
  const storageKey = `nh-walk-in-${root.dataset.userId}-${merchantId}`;
  const status = document.getElementById("walk-in-status");
  const cash = document.getElementById("walk-in-cash");
  const card = document.getElementById("walk-in-card");
  const confirmButton = document.getElementById("walk-in-confirm");
  const discard = document.getElementById("walk-in-discard");
  let busy = false;
  let pending;
  try {
    pending = JSON.parse(localStorage.getItem(storageKey) || "null");
    if (pending && (!pending.request || typeof pending.request.quote_id !== "string" ||
        (pending.quote && !Array.isArray(pending.quote.items)))) {
      throw new Error("Invalid saved checkout");
    }
  } catch (error) {
    status.textContent = "Cannot read the saved checkout. Do not collect another payment; contact support.";
    cash.disabled = true;
    card.disabled = true;
    return;
  }

  function save() {
    localStorage.setItem(storageKey, JSON.stringify(pending));
  }

  function money(cents) {
    return "$" + (cents / 100).toFixed(2);
  }

  function refresh() {
    cash.disabled = busy || !!pending;
    card.disabled = busy || !!pending;
    confirmButton.hidden = !pending || !pending.quote;
    confirmButton.style.display = confirmButton.hidden ? "none" : "";
    confirmButton.disabled = busy;
    discard.hidden = !pending || pending.paid;
    discard.style.display = discard.hidden ? "none" : "";
    discard.disabled = busy;
    if (!pending) {
      status.textContent = "No walk-in payment is in progress.";
    } else if (pending.paid) {
      status.textContent = (pending.quote && pending.quote.sandbox_mode
        ? "The simulated order may not be recorded. No payment was collected; retry recording."
        : "Payment was confirmed but the order may not be recorded. Retry recording; do not collect payment again.") +
        ` Reference: ${pending.request.quote_id}.`;
      confirmButton.textContent = "Retry recording order";
    } else if (pending.quote) {
      const quote = pending.quote;
      const label = quote.payment_method === "CASH" ? "Cash" : "External card terminal";
      const sandbox = quote.sandbox_mode ? "SANDBOX: no payment will be collected. " : "";
      const items = quote.items.map((item) => `${item.quantity} x ${item.name}`).join(", ");
      status.textContent = `${sandbox}${label}: subtotal ${money(quote.subtotal_cents)}, tax ${money(quote.tax_cents)}, tip ${money(quote.tips_cents)}, total ${money(quote.total_cents)}. ` +
        `Quoted items: ${items}. Changing the basket does not change this quote. Reference: ${pending.request.quote_id}.`;
      confirmButton.textContent = quote.sandbox_mode ? "Record simulated order" : "Confirm payment and record order";
    } else {
      status.textContent = "The quote could not be retrieved. Retry preparing it or discard it before collecting payment.";
      confirmButton.hidden = true;
      confirmButton.style.display = "none";
      cash.disabled = busy;
      card.disabled = true;
      cash.textContent = "Retry quote";
    }
    if (!pending || pending.quote) cash.textContent = "Prepare cash";
  }

  function request(action, data, success, failure) {
    mb.ajax({
      url: `/?api=neighborhub&action=${action}`,
      method: "POST",
      data: JSON.stringify(data),
      success: function (response) {
        if (response && response.success) success(response);
        else failure(response && response.error ? response.error : "The request failed.");
      },
      error: function (xhr) {
        failure(xhr && xhr.responseJSON && xhr.responseJSON.error
          ? xhr.responseJSON.error
          : "Network error. The result is unknown; retry the same checkout.");
      },
    });
  }

  function itemSnapshot() {
    return NHCart.getActiveMerchantItems().map((item) => ({
      product_id: Number(item.product_id),
      quantity: Number(item.quantity),
      customizations: item.customizations || null,
      customer_notes: item.customer_notes || "",
    }));
  }

  function prepare(method) {
    if (busy) return;
    if (!pending) {
      const items = itemSnapshot();
      if (!items.length) {
        status.textContent = "Add at least one product before preparing a payment.";
        return;
      }
      if (!window.crypto || !window.crypto.getRandomValues) {
        status.textContent = "Secure checkout identification is unavailable in this browser.";
        return;
      }
      const bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      const id = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
      pending = {
        request: {
          merchant_id: merchantId,
          quote_id: id,
          payment_method: method,
          items,
          tips: String($("#nh-cart-tips-display").val() || "0"),
        },
        paid: false,
      };
      try {
        save();
      } catch (error) {
        pending = null;
        status.textContent = "Cannot save checkout recovery information. No payment should be collected.";
        return;
      }
    }
    busy = true;
    refresh();
    request("quote_pos_order", pending.request, function (response) {
      const quote = response.quote;
      const amounts = quote && [quote.subtotal_cents, quote.tax_cents, quote.tips_cents, quote.total_cents];
      if (!quote || quote.quote_id !== pending.request.quote_id || quote.merchant_id !== merchantId ||
          quote.payment_method !== pending.request.payment_method || typeof quote.sandbox_mode !== "boolean" ||
          !Array.isArray(quote.items) || !quote.items.length ||
          !quote.items.every((item) => item && typeof item.name === "string" && Number.isInteger(item.quantity) && item.quantity > 0) ||
          !amounts.every((amount) => Number.isSafeInteger(amount) && amount >= 0) ||
          quote.total_cents !== quote.subtotal_cents + quote.tax_cents + quote.tips_cents) {
        busy = false;
        refresh();
        status.textContent = "The quote could not be verified. No payment should be collected.";
        return;
      }
      pending.quote = quote;
      try {
        save();
      } catch (error) {
        status.textContent = "Cannot save the quote for recovery. Do not collect payment.";
        busy = false;
        confirmButton.disabled = true;
        return;
      }
      busy = false;
      refresh();
    }, function (message) {
      busy = false;
      refresh();
      status.textContent = message + " No payment should be collected.";
    });
  }

  function complete() {
    if (busy || !pending || !pending.quote) return;
    try {
      const saved = JSON.parse(localStorage.getItem(storageKey) || "null");
      if (!saved || saved.request.quote_id !== pending.request.quote_id) {
        status.textContent = "This checkout changed in another tab. Reload and verify the payment before continuing.";
        return;
      }
      if (saved.paid && !pending.paid) {
        pending = saved;
        refresh();
        return;
      }
    } catch (error) {
      status.textContent = "Cannot verify checkout recovery information. Do not collect another payment; contact support.";
      return;
    }
    if (!pending.paid) {
      const quote = pending.quote;
      const prompt = quote.sandbox_mode
        ? `Record a simulated ${money(quote.total_cents)} order? No payment will be collected.`
        : quote.payment_method === "CASH"
          ? `Confirm that ${money(quote.total_cents)} cash was received. The order will be sent to the kitchen.`
          : `Confirm that the separate card terminal approved ${money(quote.total_cents)}. This app does not charge the card.`;
      if (!window.confirm(prompt)) return;
      pending.paid = true;
      try {
        save();
      } catch (error) {
        cash.disabled = true;
        card.disabled = true;
        confirmButton.disabled = true;
        discard.disabled = true;
        status.textContent = `Cannot save payment recovery information. Payment may already have been collected; do not reload or collect it again. Contact support with reference ${pending.request.quote_id}.`;
        return;
      }
    }
    busy = true;
    refresh();
    request("create_pos_order", {
      merchant_id: merchantId,
      quote_id: pending.request.quote_id,
      payment_confirmed: true,
    }, function (response) {
      const order = response.order;
      if (!order || !Number.isInteger(order.order_id) || order.order_id < 1 ||
          order.quote_id !== pending.request.quote_id ||
          order.total_cents !== pending.quote.total_cents ||
          order.payment_method !== pending.quote.payment_method ||
          order.sandbox_mode !== pending.quote.sandbox_mode) {
        busy = false;
        refresh();
        status.textContent = `The recorded order could not be verified. Do not collect payment again; contact support with reference ${pending.request.quote_id}.`;
        return;
      }
      try {
        const saved = JSON.parse(localStorage.getItem(storageKey) || "null");
        if (!saved || !saved.request || saved.request.quote_id !== pending.request.quote_id) {
          throw new Error("Checkout changed");
        }
      } catch (error) {
        busy = false;
        cash.disabled = true;
        card.disabled = true;
        confirmButton.disabled = true;
        discard.disabled = true;
        status.textContent = `Order #${order.order_id} was recorded, but checkout recovery information changed or is unavailable. Reload and verify the other checkout; do not collect payment again.`;
        return;
      }
      const sameCart = Number(NHCart.activeMerchantId) === merchantId &&
        JSON.stringify(itemSnapshot()) === JSON.stringify(pending.request.items);
      const orderId = order.order_id;
      const label = pending.quote.payment_method === "CASH" ? "Cash" : "External card";
      const receipt = `${label}, ${money(pending.quote.total_cents)}. ` +
        (pending.quote.sandbox_mode ? "SANDBOX: no payment was collected. " : "");
      try {
        localStorage.removeItem(storageKey);
      } catch (error) {
        busy = false;
        confirmButton.disabled = true;
        discard.disabled = true;
        status.textContent = `Order #${orderId} was recorded, but checkout recovery information could not be cleared. Do not collect payment again; contact support with reference ${pending.request.quote_id}.`;
        return;
      }
      if (sameCart) NHCart.clear();
      pending = null;
      busy = false;
      refresh();
      status.textContent = `Order #${orderId} recorded and sent to the kitchen. ${receipt}` +
        (sameCart ? "" : " The basket changed during checkout and was not cleared.");
    }, function (message) {
      busy = false;
      refresh();
      status.textContent = message + (pending.quote.sandbox_mode
        ? " No payment was collected. Retry recording this simulated checkout."
        : " Do not collect payment again. Retry recording this checkout.") +
        ` Reference: ${pending.request.quote_id}.`;
    });
  }

  cash.addEventListener("click", () => prepare("CASH"));
  card.addEventListener("click", () => prepare("EXTERNAL_CARD"));
  confirmButton.addEventListener("click", complete);
  discard.addEventListener("click", function () {
    if (busy || !pending || pending.paid) return;
    if (!window.confirm("Discard this quote? Confirm that no cash or external-terminal payment has been collected.")) return;
    localStorage.removeItem(storageKey);
    pending = null;
    refresh();
  });
  refresh();
});
