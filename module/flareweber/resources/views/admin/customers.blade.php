@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  FW.route(/^#\/shop\/customers$/, FW.requireShop(function (m, site) {
    FW.screen({ title: "Customers", back: "#/shop", tab: "shop", right: '<button type="button" class="btn small" data-act="csv">Export CSV</button>' });
    var gate = FW.unpublished(site, "Customers");
    if (gate) { FW.view(FW.shopTabs("customers") + gate, { csv: function () { toast("There are no customers yet", true); } }); return; }

    var here = FW.alive(), list = [], q = "", seq = 0, shown = 100;
    FW.view(FW.shopTabs("customers") + '<div class="tools"><input type="search" data-input="q" placeholder="Name or email" aria-label="Search customers"></div><div id="cust-list" aria-live="polite"><div class="empty"><span class="spin-dark"></span></div></div>', {
      q: function (el) { q = el.value.trim(); search(); },
      more: function () { shown += 100; draw(); },
      again: function () { fetchList(); },
      csv: function () { FW.download("/api/sites/" + site.id + "/customers.csv", "customers.csv"); },
      open: function (el) {
        var c = list[Number(el.getAttribute("data-id"))], mail = FW.mailto(c.email);
        FW.sheet("<h3>" + esc(c.name || c.email) + '</h3><div class="card" style="padding:4px 14px"><div class="kv"><span>Email</span><span>' + esc(c.email) + '</span></div><div class="kv"><span>Orders</span><span>' + esc(c.orders) + '</span></div><div class="kv"><span>Spent</span><span>' + esc(FW.money(c.spent_cents, c.currency)) + "</span></div>" +
          (c.last_order_at ? '<div class="kv"><span>Last order</span><span>' + esc(FW.when(c.last_order_at)) + "</span></div>" : "") + '<div class="kv"><span>Account</span><span>' + (c.has_account ? "Registered" : "Guest") + '</span></div></div><div class="btn-row wrap mt16">' +
          '<a class="btn" href="#/shop/orders?q=' + esc(encodeURIComponent(c.email)) + '" data-follow>Orders</a><button type="button" class="btn" data-act="copy">Copy email</button>' + (mail ? '<a class="btn primary" href="' + esc(mail) + '" data-follow>Write email</a>' : "") + "</div>", { copy: function () { FW.copy(c.email, "Email copied"); } });
      }
    });
    var search = FW.debounce(function () { if (here()) fetchList(); }, 300);

    function fetchList() {
      var mine = ++seq;
      api("/api/sites/" + site.id + "/customers" + (q ? "?q=" + encodeURIComponent(q) : "")).then(function (r) {
        if (!here() || mine !== seq) return;
        list = Array.isArray(r) ? r : (r.customers || r.data || []); shown = 100;
        FW.setSub(FW.plural(list.length, "customer")); draw();
      }).catch(function (e) {
        if (here() && mine === seq) document.getElementById("cust-list").innerHTML = FW.noDatabase(e) ? FW.noDatabaseView("Customers") : FW.empty("Customers did not load", e.message, '<button type="button" class="btn soft" data-act="again">Try again</button>');
      });
    }
    function draw() {
      document.getElementById("cust-list").innerHTML = list.length ? '<div class="card list">' + list.slice(0, shown).map(function (c, i) {
        return '<button type="button" class="li tap" data-act="open" data-id="' + i + '"><div class="grow"><div class="t ellip">' + esc(c.name || c.email) + (c.has_account ? ' <span class="pill blue">Account</span>' : "") + '</div><div class="s sans ellip">' + (c.name ? esc(c.email) + " · " : "") + esc(FW.plural(c.orders, "order")) + '</div></div><div class="t">' + esc(FW.money(c.spent_cents, c.currency)) + '</div><span class="chev-right"></span></button>';
      }).join("") + "</div>" + (list.length > shown ? '<button type="button" class="btn block mt12" data-act="more">Show more</button>' : "") : (q ? FW.empty("Nothing matches", "Try another name or email.") : FW.empty("No customers yet", "Everybody who orders or registers on the live shop is listed here."));
    }
    fetchList();
  }));
})(window.FW);
</script>
@endverbatim
