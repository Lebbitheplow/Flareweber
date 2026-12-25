@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function row(href, title, sub, extra) {
    return '<a class="li tap" href="' + esc(href) + '"><div class="grow"><div class="t">' + esc(title) + "</div>" + (sub ? '<div class="s sans">' + esc(sub) + "</div>" : "") + "</div>" + (extra || "") + '<span class="chev-right"></span></a>';
  }
  function group(title, rows) { return '<div><div class="eyebrow-mono">' + title + '</div><div class="card list">' + rows.filter(Boolean).join("") + "</div></div>"; }
  function mark(ok, yes, no) { return '<span class="pill ' + (ok ? "green" : "orange") + '"><span class="dot"></span>' + (ok ? yes : no) + "</span>"; }

  FW.route(/^#\/more$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "More", sub: site.name, back: "#/home", tab: "more" });
    var cf = FW.state.cf || {}, st = site.settings || {}, mail = site.email || {}, res = site.resources || {}, here = FW.alive();
    var feats = [site.ecommerce ? "Shop" : "", st.forms ? "Forms" : "", st.search !== false ? "Search" : "", site.ecommerce && st.accounts !== false ? "Accounts" : ""].filter(Boolean).join(", ") || "Static pages only";
    var zones = (st.commerce && st.commerce.shipping && st.commerce.shipping.enabled && st.commerce.shipping.zones) || [];
    var redirects = (st.redirects || []).length;

    function unreadPill(n) { return n ? '<span class="pill navy">' + esc(n) + " new</span>" : ""; }
    FW.view('<div class="cols two"><div class="stack">' +
      group("Look", [
        row("#/design", "Design", "Colors, fonts, header and footer"),
        row("#/templates", "Starter sites", "Ready-made sites to start over from")
      ]) +
      group("Site", [
        st.forms ? row("#/inbox", "Inbox", "Messages from contact forms", '<span id="more-unread">' + unreadPill(FW.state.unread) + "</span>") : "",
        row("#/site-settings", "Site settings", feats),
        row("#/menus", "Menus", "Navigation of the site"),
        row("#/redirects", "Redirects", redirects ? FW.plural(redirects, "redirect") : "Send old addresses to new ones"),
        row("#/email", "Email", mail.ready ? "From " + (mail.from || "your address") : "Order confirmations and notices", mark(mail.ready, "Ready", "Not set up"))
      ]) +
      (site.ecommerce ? group("Shop", [
        row("#/payments", "Payments", site.stripe_connected ? "Stripe" + (site.stripe_method === "key" ? ", API key" : "") : "Needed for checkout", mark(site.stripe_connected, "Connected", "Not connected")),
        row("#/store-settings", "Store settings", FW.currencyOf(site) + " · " + (zones.length ? FW.plural(zones.length, "shipping zone") : "no shipping") + " · tax " + (st.commerce && st.commerce.tax && st.commerce.tax.automatic ? "automatic" : "off")),
        row("#/shop/discounts", "Discounts", "Promo codes")
      ]) : "") +
      '</div><div class="stack">' +
      group("Hosting", [
        row("#/cloudflare", "Cloudflare", cf.connected ? (cf.account_name || cf.account_id) : "Needed to publish", mark(cf.connected, "Connected", "Not connected")),
        row("#/domain", "Domain", site.domain || (site.live_url ? FW.hostOf(site.live_url) : "workers.dev address after the first publish")),
        row("#/deploys", "Deploys", site.latest_deployment ? "v" + site.latest_deployment.version + " · " + FW.ago(site.latest_deployment.created_at) : "No deploys yet")
      ]) +
      group("Install", [
        row("#/sites", "Switch site", FW.plural(FW.state.sites.length, "site")),
        row("#/transfer", "Export and import", "Move or back up content"),
        row(FW.safeUrl(FW.cfg.classic_admin_url) || "/admin", "Microweber admin", "For experts: modules, users and Microweber themes")
      ]) +
      '<div class="card"><h2>About</h2><div class="sub">Content stays here. Publishing turns it into static pages and a Cloudflare Worker for cart, checkout and forms.</div>' +
        [["Signed in as", FW.cfg.user_name || "Admin"], ["Running in", FW.cfg.desktop ? "FlareWeber desktop" : "browser"], ["FlareWeber", FW.cfg.flareweber_version], ["Microweber", FW.cfg.microweber_version], ["PHP", FW.cfg.php_version],
          ["Worker", res.worker || site.worker || "not created"], ["D1 database", res.d1 || "none"], ["R2 bucket", res.r2 || "none"]].map(function (r) { return r[1] ? '<div class="kv"><span>' + r[0] + "</span><span>" + esc(r[1]) + "</span></div>" : ""; }).join("") + "</div>" +
      '<a class="btn danger block" href="#/site-delete">Delete this site</a></div></div>');
    FW.refreshUnread(site).then(function (n) { var el = document.getElementById("more-unread"); if (here() && el) el.innerHTML = unreadPill(n); });
  }));
})(window.FW);
</script>
@endverbatim
