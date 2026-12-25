@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;
  var STATUS = {
    pending: ["orange", "Waiting for payment"], paid: ["green", "Paid"], review: ["orange", "Needs review"], fulfilled: ["blue", "Fulfilled"],
    cancelled: ["grey", "Cancelled"], expired: ["grey", "Expired"], refunded: ["grey", "Refunded"]
  };
  var FILTERS = [["open", "To fulfil"], ["pending", "Waiting"], ["fulfilled", "Fulfilled"], ["refunded", "Refunded"], ["cancelled", "Cancelled"], ["all", "All"]];

  function pill(o) {
    var s = STATUS[o.status] || ["grey", o.status || "Unknown"];
    return '<span class="pill ' + s[0] + '">' + esc(s[1]) + "</span>" + (o.payment_status === "partially_refunded" ? ' <span class="pill grey">Partly refunded</span>' : "") +
      (o.payment_status === "failed" ? ' <span class="pill red">Payment failed</span>' : "");
  }
  FW.orderPill = pill;
  FW.orderCard = function (o) {
    var n = (o.items || []).reduce(function (sum, i) { return sum + (Number(i.quantity) || 1); }, 0);
    return '<a class="li tap" href="#/shop/orders/' + esc(o.id) + '"><div class="grow"><div class="t">#' + esc(o.id) + " " + pill(o) + '</div><div class="s sans">' + esc(o.customer_name || o.email || "No name") + " · " + esc(FW.plural(n, "item")) +
      (o.shipping_method ? " · " + esc(o.shipping_method) : "") + " · " + esc(FW.ago(o.created_at)) + '</div></div><div class="t">' + esc(FW.money(o.total_cents, o.currency)) + '</div><span class="chev-right"></span></a>';
  };

  FW.route(/^#\/shop\/orders(\?q=(.*))?$/, FW.requireShop(function (m, site) {
    var q = "", status = "open", seq = 0, orders = [], next = null, counts = {};
    try { q = m[2] ? decodeURIComponent(m[2]) : ""; } catch (e) { /* malformed address */ }
    if (q) status = "all";
    FW.screen({ title: "Orders", back: "#/shop", tab: "shop", right: '<button type="button" class="btn small" data-act="csv">Export CSV</button>' });
    var gate = FW.unpublished(site, "Orders");
    if (gate) { FW.view(FW.shopTabs("orders") + gate, { csv: function () { toast("There are no orders yet", true); } }); return; }

    var here = FW.alive(), base = "/api/sites/" + site.id + "/orders";
    FW.view(FW.shopTabs("orders") + '<div class="tools"><input type="search" data-input="q" value="' + esc(q) + '" placeholder="Order number, name or email" aria-label="Search orders"></div>' +
      '<div class="chips" id="order-chips" role="group" aria-label="Filter by status"></div><div id="order-list" aria-live="polite"><div class="empty"><span class="spin-dark"></span></div></div>', {
      q: function (el) { q = el.value.trim(); search(); },
      filter: function (el) { status = el.getAttribute("data-id"); chips(); fetchPage(); },
      more: function (el) { FW.busy(el, "Loading"); fetchPage(next); },
      again: function () { fetchPage(); },
      csv: function () { FW.download("/api/sites/" + site.id + "/orders.csv", "orders.csv"); }
    });
    var search = FW.debounce(function () { if (here()) fetchPage(); }, 300);

    function chips() {
      document.getElementById("order-chips").innerHTML = FILTERS.map(function (f) {
        var n = counts[f[0]];
        return '<button type="button" class="chip' + (status === f[0] ? " on" : "") + '" aria-pressed="' + (status === f[0]) + '" data-act="filter" data-id="' + f[0] + '">' + f[1] + (n != null ? " " + esc(n) : "") + "</button>";
      }).join("");
    }
    function fetchPage(before) {
      var mine = ++seq;
      api(base + "?status=" + status + (q ? "&q=" + encodeURIComponent(q) : "") + (before ? "&before=" + encodeURIComponent(before) : "") + "&limit=50").then(function (r) {
        if (!here() || mine !== seq) return;
        orders = before ? orders.concat(r.orders || []) : (r.orders || []);
        next = r.next_before; counts = r.counts || counts;
        FW.setSub((counts.open != null ? counts.open + " open · " : "") + FW.money(r.sales_today_cents, r.currency || FW.currencyOf(site)) + " today");
        chips(); draw();
      }).catch(function (e) {
        if (!here() || mine !== seq) return;
        document.getElementById("order-list").innerHTML = FW.noDatabase(e) ? FW.noDatabaseView("Orders") : FW.empty("Orders did not load", e.message, '<button type="button" class="btn soft" data-act="again">Try again</button>');
      });
    }
    function draw() {
      var none = { open: ["Nothing to pack", "Paid orders that still have to be sent show up here."], pending: ["No open checkouts", "Orders wait here until Stripe confirms the payment."] }[status] || ["No orders here", "Try another filter."];
      var review = orders.some(function (o) { return o.status === "review"; });
      document.getElementById("order-list").innerHTML = (review ? '<div class="mb10">' + FW.note("warn", "Some orders need review", "The paid amount did not match the order. Open the order to compare it with Stripe before sending anything.") + "</div>" : "") +
        (orders.length ? '<div class="card list">' + orders.map(FW.orderCard).join("") + "</div>" + (next ? '<button type="button" class="btn block mt12" data-act="more">Load more</button>' : "")
          : (q ? FW.empty("Nothing matches", "No order for \"" + q + "\" with this filter.") : FW.empty(none[0], none[1])));
    }
    chips(); fetchPage();
  }));
})(window.FW);
</script>
@endverbatim
