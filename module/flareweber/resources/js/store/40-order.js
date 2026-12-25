/*
 * FlareWeber storefront: order details, and the thank-you page.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var POLL_EVERY = 2000;
  var POLL_TIMES = 10;

  var STATUS = {
    pending: ["Waiting for payment", ""],
    paid: ["Paid", "fw-good"],
    fulfilled: ["Shipped", "fw-good"],
    review: ["Received", ""],
    cancelled: ["Cancelled", "fw-bad"],
    expired: ["Expired", "fw-bad"],
    refunded: ["Refunded", "fw-bad"],
    partially_refunded: ["Partly refunded", ""]
  };

  /** Labels for an order: [[text, class]]. A partial refund does not hide the status. */
  FW.orderStatus = function (order) {
    if (order.payment_status === "refunded") return [STATUS.refunded];
    var labels = [STATUS[order.status] || [String(order.status || "").replace(/_/g, " "), ""]];
    if (order.payment_status === "partially_refunded") labels.push(STATUS.partially_refunded);
    return labels;
  };

  FW.orderPills = function (order) {
    return FW.orderStatus(order).map(function (label) {
      return '<span class="fw-pill ' + label[1] + '">' + FW.esc(label[0]) + "</span>";
    }).join(" ");
  };

  /** Rows under the items: [[label, cents, isTotal]]. */
  FW.orderTotals = function (order) {
    var rows = [];
    var subtotal = order.subtotal_cents;
    var shipping = Number(order.shipping_cents) || 0;
    var tax = Number(order.tax_cents) || 0;
    var discount = Number(order.discount_cents) || 0;
    var refunded = Number(order.refunded_cents) || 0;
    if (subtotal != null) {
      rows.push(["Subtotal", subtotal]);
      if (discount) rows.push(["Discount", -discount]);
      if (order.shipping_method || shipping) {
        rows.push(["Shipping" + (order.shipping_method ? " (" + order.shipping_method + ")" : ""), shipping]);
      }
      if (tax) rows.push([subtotal + shipping - discount === order.total_cents ? "Tax (included)" : "Tax", tax]);
    }
    rows.push(["Total", order.total_cents || 0, true]);
    if (refunded) rows.push(["Refunded", -refunded]);
    return rows;
  };

  function addressHtml(details) {
    var a = details && details.address;
    if (!a) return "";
    var lines = [details.name, a.line1, a.line2, [a.postal_code, a.city].filter(Boolean).join(" "), a.state, a.country && FW.countryName(a.country), details.phone].filter(Boolean);
    return '<address class="fw-address"><strong>Ships to</strong><br>' + lines.map(FW.esc).join("<br>") + "</address>";
  }

  function trackingHtml(order) {
    if (!order.tracking_number && !order.tracking_url) return "";
    var url = FW.safeUrl(order.tracking_url);
    var label = FW.esc(order.tracking_number || "Track your parcel");
    return '<p style="margin:16px 0 0"><strong>Tracking</strong><br>' +
      (url ? '<a href="' + FW.esc(url) + '" target="_blank" rel="noopener noreferrer">' + label + "</a>" : label) + "</p>";
  }

  FW.orderHtml = function (order) {
    return '<table class="fw-table"><caption class="fw-sr">Order ' + FW.esc(order.id) + "</caption><tbody>" +
      (order.items || []).map(function (item) {
        return '<tr><th scope="row">' + FW.esc(item.title || "Item") + ' <span class="fw-muted">&times; ' + FW.esc(item.quantity) + "</span></th><td>" +
          FW.esc(FW.money(item.unit_price_cents * item.quantity, order.currency)) + "</td></tr>";
      }).join("") + "</tbody><tfoot>" +
      FW.orderTotals(order).map(function (row) {
        return "<tr" + (row[2] ? ' class="fw-grand"' : "") + '><th scope="row">' + FW.esc(row[0]) + "</th><td>" +
          FW.esc(FW.money(row[1], order.currency)) + "</td></tr>";
      }).join("") + "</tfoot></table>" + trackingHtml(order) + addressHtml(order.shipping_address);
  };

  /* ---------- thank-you page ---------- */

  function statusLine(order, waiting) {
    var number = "Order #" + order.id;
    if (order.status === "pending") {
      return waiting ? number + ": confirming your payment..."
        : number + ": your payment is still being processed. Reload this page later to see the result.";
    }
    if (order.status === "expired" || order.status === "cancelled") return number + " was cancelled.";
    if (order.status === "review") return number + " was received. We are checking it and will be in touch.";
    return number + " is confirmed." + (order.email ? " We will write to " + order.email + " if we need to reach you." : "");
  }

  FW.initThankYou = function () {
    var target = document.getElementById("fw-order-summary");
    if (!target) return;
    var status = document.getElementById("fw-order-status") || target.parentNode.insertBefore(document.createElement("p"), target);
    status.setAttribute("role", "status");
    var id = FW.param("session_id");
    if (!id) {
      status.textContent = "We could not find your order. If you have paid, please contact us.";
      return;
    }

    var tries = 0;
    function again() { window.setTimeout(load, POLL_EVERY); }
    function load() {
      tries++;
      // Stripe can bring the buyer back before its webhook reaches the site.
      FW.api("/orders/by-session/" + encodeURIComponent(id)).then(function (order) {
        var waiting = order.status === "pending" && tries < POLL_TIMES;
        status.textContent = statusLine(order, waiting);
        target.innerHTML = '<div class="fw-ui fw-page"><div class="fw-card">' + FW.orderHtml(order) + "</div></div>";
        if (waiting) again();
        else if (order.status !== "pending") FW.refreshCart().catch(function () { /* the count is only a hint */ });
      }).catch(function (error) {
        if (tries < POLL_TIMES && (error.code === "network" || error.status >= 500)) {
          again();
          return;
        }
        status.textContent = error.status === 404 ? "We could not find this order. If you have paid, please contact us." : error.message;
      });
    }
    load();
  };
})();
