@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, plural = FW.plural;

  var PEN = '<svg viewBox="0 0 24 24"><path d="M4 20h4l10-10-4-4L4 16z"/><path d="m12 8 4 4"/></svg>';
  function typeLabel(t) { return { page: "Page", post: "Post", product: "Product" }[t] || "Content"; }
  function editHash(c) { return (c.type === "product" ? "#/shop/products/" : (c.type === "post" ? "#/posts/" : "#/builder/")) + c.id; }

  function deployCard(site, dash, changes) {
    var running = FW.deploy.current && String(FW.deploy.current.siteId) === String(site.id) ? FW.deploy.current.dep : null;
    var dep = dash.latest_deployment || site.latest_deployment;
    var prodFailed = dep && dep.status === "failed" && dep.environment !== "preview";
    var n = changes.length;
    var state, dot, head, sub;

    if (running) {
      state = running.environment === "preview" ? "Building preview" : "Deploying"; dot = "blue";
      head = "Build in progress";
      var step = (running.steps || []).filter(function (s) { return s.status === "running"; })[0];
      sub = step ? step.label || step.key : "Waiting for the build to start";
    } else if (prodFailed) {
      state = "Last deploy failed"; dot = "red";
      head = n ? n + (n === 1 ? " change" : " changes") + " waiting to publish" : "The last build did not finish";
      sub = "Open the build log to see what went wrong, then publish again.";
    } else if (site.published_at) {
      state = "Live on Cloudflare"; dot = "green";
      head = n ? n + (n === 1 ? " change" : " changes") + " since last publish" : "Everything is published";
      sub = n ? changes.slice(0, 3).map(function (c) { return c.title; }).join(", ") + (n > 3 ? " and " + (n - 3) + " more" : "") : "Published " + FW.ago(site.published_at) + (site.live_url ? " to " + FW.hostOf(site.live_url) : "");
    } else {
      state = "Never published"; dot = "grey";
      head = "Ready to go live";
      sub = site.cloudflare_connected ? "Publish to get a workers.dev address for this site." : "Connect Cloudflare in More, then publish.";
    }

    return '<div class="deploy-card"><div class="state"><span class="dot ' + dot + '"></span>' + esc(state) + '</div>' +
      '<div class="head">' + esc(head) + '</div><div class="sub">' + esc(sub) + '</div>' +
      '<div class="btn-row">' + (running
        ? '<a class="btn primary" href="#/publish/build/' + esc(running.id) + '">View progress</a>'
        : '<a class="btn primary" href="#/publish">Publish</a><button class="btn" data-act="preview" style="flex:0 0 auto">Preview</button>' +
          (prodFailed ? '<a class="btn" href="#/deploys" style="flex:0 0 auto">Log</a>' : "")) +
      '</div></div>';
  }

  function stats(site, dash) {
    var low = (dash.low_stock || []).length, unread = Number(dash.forms_unread) || 0, forms = site.settings && site.settings.forms;
    function tile(href, value, label, warn) { return '<a class="stat" href="' + href + '"><b' + (warn ? ' class="warn"' : "") + ">" + esc(value) + "</b><span>" + esc(label) + "</span></a>"; }
    var tiles = [];
    if (site.ecommerce) {
      tiles.push(tile("#/shop/orders", dash.sales_today_cents == null ? (site.published_at ? "Unknown" : "Not live") : FW.money(dash.sales_today_cents, dash.currency || FW.currencyOf(site)), "Sales today"));
      tiles.push(tile("#/shop/orders", dash.orders_open == null ? (site.published_at ? "Unknown" : 0) : dash.orders_open, "To fulfil"));
    }
    if (forms) tiles.push(tile("#/inbox", unread, unread === 1 ? "Unread message" : "Unread messages", unread > 0));
    if (site.ecommerce) tiles.push(tile("#/shop?low", low, "Low stock", low > 0));
    var fill = [tile("#/pages", dash.pages || 0, "Pages"), tile("#/pages/posts", dash.posts || 0, "Posts"), tile("#/media", dash.media || 0, "Media files"), site.ecommerce ? tile("#/shop", dash.products || 0, "Products") : ""].filter(Boolean);
    while (tiles.length < 4 && fill.length) tiles.push(fill.shift());
    return '<div class="stats">' + tiles.join("") + "</div>";
  }

  function jumpList(site, dash, orders) {
    var items = [], unread = Number(dash.forms_unread) || 0;
    if (unread) items.push({ icon: "blue", svg: '<svg viewBox="0 0 24 24"><rect x="4" y="6" width="16" height="12" rx="2"/><path d="m4 8 8 6 8-6"/></svg>', t: plural(unread, "unread message"), s: "From your contact forms", href: "#/inbox" });
    (dash.unpublished_changes || []).slice(0, 3).forEach(function (c) {
      if (c.type === "design") { items.push({ icon: "blue", svg: PEN, t: "Continue with the design", s: "Colors, fonts, header and footer · edited " + FW.ago(c.updated_at), href: "#/design" }); return; }
      items.push({ icon: "blue", svg: PEN,
        t: "Continue with " + (c.title || typeLabel(c.type).toLowerCase()), s: typeLabel(c.type) + " · edited " + FW.ago(c.updated_at), href: editHash(c) });
    });
    (dash.low_stock || []).slice(0, 2).forEach(function (p) {
      items.push({ icon: "orange", svg: '<svg viewBox="0 0 24 24"><path d="M12 4 3 20h18z"/><path d="M12 10v5M12 17.5v.5"/></svg>',
        t: (p.title || "A product") + (Number(p.qty) ? " is down to " + p.qty : " is sold out"), s: "Restock or hide it from the shop", href: "#/shop/products/" + p.id });
    });
    (orders || []).slice(0, 2).forEach(function (o) {
      items.push({ icon: "", svg: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="7"/></svg>',
        t: "Order #" + o.id + (o.status === "review" ? " needs review" : " needs packing"), s: (o.status === "review" ? "Payment does not match, " : "Paid ") + FW.ago(o.created_at) + " · " + FW.money(o.total_cents, o.currency), href: "#/shop/orders/" + o.id });
    });
    if (!items.length) {
      return '<div class="card"><div class="h2">You are all caught up</div><div class="sub">Edits show up here until they are published.</div>' +
        '<div class="btn-row mt12"><a class="btn soft" href="#/pages">Edit pages</a>' + (site.ecommerce ? '<a class="btn soft" href="#/shop">Open shop</a>' : "") + '</div></div>';
    }
    return '<div class="card list">' + items.map(function (i) {
      return '<a class="li tap" href="' + esc(i.href) + '"><div class="icon-box ' + i.icon + '">' + i.svg + '</div><div class="grow"><div class="t ellip">' + esc(i.t) + '</div><div class="s sans">' + esc(i.s) + '</div></div><span class="chev-right"></span></a>';
    }).join("") + '</div>';
  }

  /* The four things people come here for. */
  function doors(site) {
    function door(href, path, text) { return '<a class="door" href="' + href + '"><svg viewBox="0 0 24 24">' + path + "</svg>" + text + "</a>"; }
    return '<div class="doors">' + door("#/edit", '<path d="M4 20h4l10-10-4-4L4 16z"/><path d="m12 8 4 4"/>', "Edit site") + door("#/design", '<path d="M12 3a9 9 0 1 0 0 18c1.5 0 2-1 1.5-2-.6-1.4.4-3 2-3H18a3 3 0 0 0 3-3c0-5.5-4-10-9-10z"/><circle cx="8" cy="10" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16" cy="10" r="1"/>', "Design") +
      (site.ecommerce ? door("#/shop", '<path d="M5 8h14l-1 11H6zM9 8V6a3 3 0 0 1 6 0v2"/>', "Products") : door("#/menus", '<path d="M4 6h16M4 12h16M4 18h16"/>', "Menu")) + door("#/pages/posts", '<path d="M6 3h9l4 4v14H6z"/><path d="M9 12h7M9 16h5"/>', "Posts") + "</div>";
  }

  FW.route(/^#\/home$/, FW.requireSite(function (m, site) {
    FW.screen({ title: site.name, sub: site.domain || FW.hostOf(site.live_url) || (site.worker ? site.worker + " (not published)" : "not published yet"),
      avatar: true, switcher: true, tab: "home",
      right: site.live_url ? '<a class="btn icon" href="' + esc(FW.safeUrl(site.live_url)) + '" target="_blank" rel="noopener" aria-label="Open the live site" title="Open the live site"><svg viewBox="0 0 24 24"><path d="M14 5h5v5M19 5l-8 8M9 6H5v13h13v-4"/></svg></a>' : "" });
    var ordersReq = site.ecommerce && site.published_at
      ? api("/api/sites/" + site.id + "/orders?status=open&limit=2").catch(function () { return []; })
      : Promise.resolve([]);

    FW.load(Promise.all([api("/api/dashboard?site=" + site.id), ordersReq]), function (r) {
      var dash = r[0] || {}, orders = Array.isArray(r[1]) ? r[1] : (r[1] && r[1].orders) || [];
      var changes = dash.unpublished_changes || [];
      FW.setBadge(dash.forms_unread || 0);
      FW.view('<div class="cols two"><div class="stack">' + deployCard(site, dash, changes) + doors(site) + stats(site, dash) + '</div>' +
        '<div><div class="h3">Jump back in</div>' + jumpList(site, dash, orders) + '</div></div>', {
        preview: function (btn) { FW.startDeploy(site, "preview", btn); }
      });
    });
  }));

  // Re-render Home when a background deployment finishes so the state card is fresh.
  FW.deploy.onUpdate(function (dep, done) {
    if (done && location.hash === "#/home") FW.render();
  });
})(window.FW);
</script>
@endverbatim
