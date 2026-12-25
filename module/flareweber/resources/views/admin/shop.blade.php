@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;
  var SORTS = [{ value: "new", label: "Newest first" }, { value: "title", label: "Title A to Z" }, { value: "low", label: "Lowest stock" }, { value: "cheap", label: "Price, low to high" }, { value: "dear", label: "Price, high to low" }];
  var kept = { q: "", sort: "new", filter: "all", cat: "" }; // survives a visit to the editor

  /* The list has one number per product; low_variants is filled in from the low stock list of the server. */
  function isLow(p) { return p.has_variants ? !!p.low_variants : p.qty != null && Number(p.qty) <= FW.LOW_STOCK; }
  FW.currencyOf = function (site) { return (site && site.settings && site.settings.currency) || "USD"; };

  FW.shopTabs = function (on) {
    function t(id, href, label) { return '<a href="' + href + '"' + (on === id ? ' class="on" aria-current="page"' : "") + ">" + label + "</a>"; }
    return '<div class="tabs">' + t("products", "#/shop", "Products") + t("orders", "#/shop/orders", "Orders") + t("customers", "#/shop/customers", "Customers") + t("discounts", "#/shop/discounts", "Discounts") + t("categories", "#/shop/categories/product", "Categories") + "</div>";
  };
  /* Shop screens only exist while selling is switched on. */
  FW.requireShop = function (fn) {
    return FW.requireSite(function (m, site) { if (!site.ecommerce) { FW.go("#/home"); return; } fn(m, site); });
  };

  function row(p, cur) {
    var img = FW.safeUrl(p.image), id = esc(p.id), stock;
    if (p.has_variants) stock = '<span class="sub">variants</span>';
    else if (p.qty == null) stock = '<span class="sub">not tracked</span>';
    else stock = '<button type="button" data-act="dec" data-id="' + id + '" aria-label="Decrease stock of ' + esc(p.title) + '"' + (Number(p.qty) <= 0 ? " disabled" : "") + '>&minus;</button>' +
      '<b class="' + (isLow(p) ? "warn" : "") + '" id="qty-' + id + '">' + esc(p.qty) + '</b><button type="button" data-act="inc" data-id="' + id + '" aria-label="Increase stock of ' + esc(p.title) + '">+</button>';
    return '<div class="li">' + (img ? '<img class="thumb" src="' + esc(img) + '" alt="" loading="lazy">' : '<div class="thumb"></div>') +
      '<button type="button" class="grow plain-btn" data-act="open" data-id="' + id + '"><div class="t wrap2">' + esc(p.title || "(untitled)") + "</div>" +
        '<div class="s">' + esc(FW.price(p.price, p.currency || cur)) + (p.sku ? " · " + esc(p.sku) : "") + "</div>" +
        (p.is_active === false || isLow(p) ? '<div style="margin-top:3px">' + (p.is_active === false ? '<span class="pill grey">Hidden</span> ' : "") + (isLow(p) ? '<span class="pill orange">' + (p.has_variants ? FW.plural(p.low_variants, "variant") + " low" : (Number(p.qty) ? "Low stock" : "Sold out")) + "</span>" : "") + "</div>" : "") + "</button>" +
      '<div class="stepper">' + stock + "</div></div>";
  }

  FW.route(/^#\/shop(\?low)?$/, FW.requireShop(function (m, site) {
    if (m[1]) kept = { q: "", sort: "low", filter: "low", cat: "" };
    FW.screen({ title: "Shop", back: "#/home", tab: "shop", right: '<button type="button" class="btn icon" data-act="tools" aria-label="Shop actions"><span class="dots"><i></i><i></i><i></i></span></button><button type="button" class="btn navy small" data-act="add">Add</button>' });

    FW.load(Promise.all([api("/api/products"), FW.categories.load("product").catch(function () { return []; })]), function (r) {
      var list = Array.isArray(r[0]) ? r[0] : (r[0].products || r[0].data || []), cats = r[1], cur = FW.currencyOf(site), byId = {};
      list.forEach(function (p) { byId[String(p.id)] = p; });
      var canFilter = cats.length > 0 && list.some(function (p) { return Array.isArray(p.category_ids); });
      if (!canFilter) kept.cat = "";
      FW.setSub(FW.plural(list.length, "product"));

      function rows() {
        var q = kept.q.toLowerCase();
        var out = list.filter(function (p) {
          return (kept.filter === "low" ? isLow(p) : (kept.filter === "live" ? p.is_active !== false : (kept.filter === "draft" ? p.is_active === false : true))) &&
            (!q || ((p.title || "") + " " + (p.sku || "")).toLowerCase().indexOf(q) >= 0) && (!kept.cat || (p.category_ids || []).map(String).indexOf(kept.cat) >= 0);
        });
        var by = {
          "new": function (a, b) { return b.id - a.id; }, title: function (a, b) { return String(a.title).localeCompare(String(b.title)); },
          low: function (a, b) { return (a.qty == null ? 1e9 : a.qty) - (b.qty == null ? 1e9 : b.qty); }, cheap: function (a, b) { return a.price - b.price; }, dear: function (a, b) { return b.price - a.price; }
        };
        return out.sort(by[kept.sort]);
      }
      function draw() {
        var low = list.filter(isLow).length, found = rows();
        function chip(id, label, warn) { return '<button type="button" class="chip' + (kept.filter === id ? " on" : (warn ? " warn" : "")) + '" aria-pressed="' + (kept.filter === id) + '" data-act="filter" data-id="' + id + '">' + label + "</button>"; }
        document.getElementById("shop-chips").innerHTML = chip("all", "All " + list.length) + chip("low", "Low stock " + low, low > 0) + chip("live", "Visible") + chip("draft", "Hidden");
        document.getElementById("shop-list").innerHTML = found.length ? '<div class="card list">' + found.map(function (p) { return row(p, cur); }).join("") + "</div>"
          : (list.length ? FW.empty("Nothing matches", "Try another search or filter.") : FW.empty("No products yet", "Add your first product to start selling.", '<button type="button" class="btn soft" data-act="add">Add a product</button>'));
      }

      if (list.some(function (p) { return p.has_variants; })) {
        var here = FW.alive();
        api("/api/dashboard?site=" + site.id).then(function (d) {
          (d.low_stock || []).forEach(function (x) { var p = byId[String(x.id)]; if (p && p.has_variants) p.low_variants = (p.low_variants || 0) + 1; });
          if (here()) draw();
        }).catch(function () { /* only the hint for variants is missing then */ });
      }

      FW.view(FW.shopTabs("products") + '<div class="tools stacked"><input type="search" data-input="q" value="' + esc(kept.q) + '" placeholder="Search title or SKU" aria-label="Search products">' +
        '<select data-change="sort" aria-label="Sort">' + SORTS.map(function (s) { return '<option value="' + s.value + '"' + (s.value === kept.sort ? " selected" : "") + ">" + s.label + "</option>"; }).join("") + "</select>" +
        (canFilter ? '<select data-change="cat" aria-label="Category"><option value="">All categories</option>' + FW.categories.options(cats).map(function (c) { return '<option value="' + esc(c.value) + '"' + (String(c.value) === kept.cat ? " selected" : "") + ">" + esc(c.label) + "</option>"; }).join("") + "</select>" : "") +
        '</div><div class="chips" id="shop-chips" role="group" aria-label="Filter"></div><div id="shop-list"></div>', {
        q: function (el) { kept.q = el.value.trim(); draw(); },
        sort: function (el) { kept.sort = el.value; draw(); },
        cat: function (el) { kept.cat = el.value; draw(); },
        filter: function (el) { kept.filter = el.getAttribute("data-id"); draw(); },
        open: function (el) { FW.go("#/shop/products/" + el.getAttribute("data-id")); },
        inc: function (el) { step(byId[el.getAttribute("data-id")], 1); },
        dec: function (el) { step(byId[el.getAttribute("data-id")], -1); },
        add: function () { addProduct(cur); },
        tools: function () {
          FW.sheet('<h3>Shop</h3><div class="menu"><button type="button" data-act="pull">Pull live stock</button><a href="#/store-settings" data-follow>Shipping, tax and currency</a><a href="#/payments" data-follow>Payments</a><button type="button" data-act="classic">Products in the classic admin</button></div>' +
            '<div class="help">Pulling live stock copies what is left on the live shop into the numbers here.</div>', { pull: function () { FW.closeSheet(); pull(site); }, classic: function () { FW.closeSheet(); FW.leaveTo((FW.cfg.classic_admin_url || "/admin").replace(/\/$/, "") + "/shop/product"); } });
        }
      });
      draw();

      // Fast taps are collected into one request with the final number.
      function step(p, delta) {
        if (!p || p.qty == null) return;
        if (p._was === undefined) p._was = p.qty;
        p.qty = Math.max(0, Number(p.qty) + delta);
        var el = document.getElementById("qty-" + p.id);
        if (el) { el.textContent = p.qty; el.className = isLow(p) ? "warn" : ""; el.previousElementSibling.disabled = p.qty <= 0; }
        clearTimeout(p._t);
        p._t = setTimeout(function () {
          var was = p._was, sent = p.qty;
          delete p._was;
          if (was === sent) return;
          api("/api/products/" + p.id, { method: "PATCH", body: { qty: sent } }).then(function () { toast((p.title || "Product") + ": stock " + sent); })
            .catch(function (e) { if (p.qty === sent) p.qty = was; toast(e.message, true); if (document.getElementById("shop-list")) draw(); });
        }, 500);
      }
    });
  }));

  function pull(site) {
    if (!site.published_at) { toast("Publish the site first. There is no live stock yet.", true); return; }
    toast("Reading live stock");
    api("/api/sites/" + site.id + "/inventory/pull", { method: "POST" }).then(function (r) {
      var list = r.products || [];
      FW.render();
      FW.sheet("<h3>" + (r.updated ? "Stock updated for " + esc(FW.plural(r.updated, "product")) : "Stock is already up to date") + "</h3>" +
        (list.length ? '<div class="card" style="padding:4px 14px">' + list.map(function (p) { return '<div class="kv"><span>' + esc(p.title) + "</span><span>" + esc(p.qty == null ? "not tracked" : p.qty) + "</span></div>"; }).join("") + "</div>" : '<div class="sub">The numbers here match the live shop.</div>') +
        '<button type="button" class="btn block mt16" data-act="ok">Close</button>', { ok: FW.closeSheet });
    }).catch(function (e) { toast(FW.noDatabase(e) ? "There is no live stock yet. Publish the site with the shop switched on." : e.message, true); });
  }

  function addProduct(cur) {
    FW.prompt({ title: "New product", ok: "Create", fields: [{ name: "title", label: "Title", required: true, maxlength: 190, placeholder: "Fern Trio Set" }, { name: "price", label: "Price (" + cur + ")", inputmode: "decimal", placeholder: "34.00" }],
      check: function (v) { return isNaN(FW.parseCents(v.price)) && v.price.trim() ? "Enter the price as a number, for example 34.00" : ""; }
    }).then(function (v) {
      if (!v) return;
      var cents = FW.parseCents(v.price), body = { title: v.title.trim() };
      if (cents != null) body.price = cents / 100;
      api("/api/products", { method: "POST", body: body }).then(function (r) { toast("Product created"); if (r && r.id) FW.go("#/shop/products/" + r.id); else FW.render(); }).catch(function (e) { toast(e.message, true); });
    });
  }
})(window.FW);
</script>
@endverbatim
