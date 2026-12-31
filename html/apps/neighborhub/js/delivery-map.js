/**
 * Delivery maps (Leaflet + OpenStreetMap).
 *
 *   NhDeliveryMap.create(element).update({ courier, destination, pickup, arrivalRadius })
 *   NhLiveDelivery.sync(orders)  - customer/guest panels for orders in transit
 *
 * Points are { lat, lng }; missing or invalid points are left off the map.
 */
(function () {
  const MARKERS = {
    pickup: { label: "Pickup", color: "#f59e0b", direction: "left" },
    destination: { label: "Delivery destination", color: "#dc2626", direction: "top" },
    courier: { label: "Courier", color: "#2563eb", direction: "bottom" },
  };

  function toLatLng(point) {
    const lat = parseFloat(point && point.lat);
    const lng = parseFloat(point && point.lng);
    return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : null;
  }

  function create(element) {
    const map = L.map(element, { scrollWheelZoom: false }).setView([39.8, -86.15], 6);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
      maxZoom: 19,
      attribution: "&copy; OpenStreetMap contributors",
    }).addTo(map);

    const markers = {};
    let zone = null;
    let framed = "";

    return {
      update(points) {
        Object.entries(MARKERS).forEach(([name, style]) => {
          const latLng = toLatLng(points[name]);
          if (!latLng) {
            if (markers[name]) {
              markers[name].remove();
              delete markers[name];
            }
          } else if (markers[name]) {
            markers[name].setLatLng(latLng);
          } else {
            markers[name] = L.circleMarker(latLng, {
              radius: 9,
              color: "#fff",
              weight: 3,
              fillColor: style.color,
              fillOpacity: 1,
            })
              .bindTooltip(style.label, { permanent: true, direction: style.direction })
              .addTo(map);
          }
        });

        const destination = toLatLng(points.destination);
        if (!zone && destination && points.arrivalRadius) {
          zone = L.circle(destination, {
            radius: points.arrivalRadius,
            color: MARKERS.destination.color,
            weight: 1,
            fillOpacity: 0.1,
          }).addTo(map);
        }

        const names = Object.keys(markers);
        if (!names.length) return;

        // Re-frame only when needed, so the viewer's own pan and zoom are kept
        const courierLeftView =
          markers.courier && !map.getBounds().contains(markers.courier.getLatLng());
        if (names.join() !== framed || courierLeftView) {
          framed = names.join();
          map.fitBounds(
            names.map((name) => markers[name].getLatLng()),
            { padding: [50, 50], maxZoom: 17, animate: false },
          );
        }
      },

      resize() {
        map.invalidateSize();
      },

      remove() {
        map.remove();
      },
    };
  }

  function createElement(element) {
    element.style.cssText =
      "height: 320px; width: 100%; border-radius: 8px; position: relative; z-index: 0; isolation: isolate;";
    return create(element);
  }

  window.NhDeliveryMap = { create: createElement };

  const panels = new Map();
  let refreshTimer = null;

  function describe(response) {
    if (!response.courier) {
      return "Waiting for your courier’s location…";
    }
    const age = response.courier.age_seconds;
    const ago = age < 60 ? `${age}s ago` : `${Math.floor(age / 60)} min ago`;
    let text = `${response.arrived ? "Your courier has arrived. " : ""}Courier location updated ${ago}`;
    if (age >= 60) text += " — it may be out of date";
    if (!response.destination) text += ". The destination can’t be shown on the map";
    return text + ".";
  }

  function refresh(panel) {
    mb.ajax({
      url: "/?api=neighborhub&action=get_courier_location",
      type: "POST",
      contentType: "application/json",
      data: JSON.stringify({ order_id: panel.orderId, tracking_token: panel.token }),
      success: (response) => {
        if (!panels.has(panel.orderId) || !response.success) return;
        if (!response.available) {
          removePanel(panel.orderId);
          return;
        }
        panel.map.update({ courier: response.courier, destination: response.destination });
        panel.status.textContent = describe(response);
      },
      error: () => {
        panel.status.textContent = "Live location is temporarily unavailable.";
      },
    });
  }

  function addPanel(order, list) {
    let container = document.getElementById("nh-live-deliveries");
    if (!container) {
      container = document.createElement("div");
      container.id = "nh-live-deliveries";
      list.parentNode.insertBefore(container, list);
    }

    const section = document.createElement("section");
    section.style.marginBottom = "1.5rem";
    const heading = document.createElement("h5");
    heading.textContent = `Live delivery — order #${order.order_number}`;
    const mapElement = document.createElement("div");
    const status = document.createElement("p");
    status.setAttribute("role", "status");
    section.append(heading, mapElement, status);
    container.appendChild(section);

    const panel = {
      orderId: order.id,
      token: order.tracking_token || null,
      section,
      status,
      map: createElement(mapElement),
    };
    panels.set(order.id, panel);
    setTimeout(() => panels.has(order.id) && panel.map.resize(), 300);
    refresh(panel);
  }

  function removePanel(orderId) {
    const panel = panels.get(orderId);
    if (!panel) return;
    panel.map.remove();
    panel.section.remove();
    panels.delete(orderId);
  }

  window.NhLiveDelivery = {
    sync(orders) {
      const list =
        document.getElementById("guest-orders-list") || document.getElementById("orders-list");
      if (!list || !window.L) return;

      const active = (orders || []).filter((order) => order.state === "IN_TRANSIT");
      const activeIds = new Set(active.map((order) => order.id));
      [...panels.keys()].filter((id) => !activeIds.has(id)).forEach(removePanel);
      active.filter((order) => !panels.has(order.id)).forEach((order) => addPanel(order, list));

      if (panels.size && !refreshTimer) {
        refreshTimer = setInterval(() => {
          if (document.visibilityState === "visible") panels.forEach(refresh);
        }, 10000);
      } else if (!panels.size && refreshTimer) {
        clearInterval(refreshTimer);
        refreshTimer = null;
      }
    },
  };
})();
