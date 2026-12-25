@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* ---------- Cloudflare accounts ---------- */

  FW.route(/^#\/cloudflare$/, function () {
    FW.screen({ title: "Cloudflare", back: "#/more", tab: "more", nav: !!FW.state.site });
    FW.load(FW.loadCloudflare(), function (cf) {
      var conns = cf.connections && cf.connections.length ? cf.connections : (cf.connection_id ? [{ id: cf.connection_id, account_id: cf.account_id, account_name: cf.account_name, method: cf.method, status: cf.connected ? "connected" : "disconnected" }] : []);
      var site = FW.state.site;
      FW.view('<div class="stack">' +
        (conns.length ? '<div class="card list">' + conns.map(function (c) {
          var ok = c.status === "connected" || (c.status == null && cf.connected);
          var current = site && String(site.cloudflare_connection_id) === String(c.id);
          return '<div class="li" style="flex-wrap:wrap"><div class="grow" style="min-width:180px"><div class="t">' + esc(c.account_name || c.account_id || "Account") + (current ? ' <span class="pill blue">this site</span>' : "") + '</div>' +
            '<div class="s">' + esc(c.account_id || "") + ' · ' + esc(c.method === "token" ? "API token" : (c.method === "oauth" ? "OAuth" : "connected")) + '</div></div>' +
            (ok ? '<span class="pill green"><span class="dot"></span>Connected</span><button class="btn small danger" data-act="disconnect" data-id="' + esc(c.id) + '">Disconnect</button>'
                : '<span class="pill orange"><span class="dot"></span>Disconnected</span>') +
            (!current && site && ok ? '<button class="btn small" data-act="use" data-id="' + esc(c.id) + '">Use for this site</button>' : "") + '</div>';
        }).join("") + '</div>' : '<div class="card"><div class="h2">No Cloudflare account</div><div class="sub">Connect one to publish. Sites you already created keep their data.</div></div>') +
        '<div class="btn-row"><a class="btn" href="#/welcome/add">' + (conns.length ? "Add another account" : "Connect Cloudflare") + '</a>' +
        (conns.length && !cf.connected ? '<a class="btn primary" href="#/welcome/add">Reconnect</a>' : "") + '</div>' +
        '<div class="sub">Each site publishes into one account: one Worker, one D1 database and one R2 bucket per site. Free tier friendly.</div></div>', {
        disconnect: function (el) {
          FW.confirm({ title: "Disconnect this account?", text: "Publishing stops until you reconnect. Deployed sites keep running and keep their data.", ok: "Disconnect", danger: true }).then(function (ok) {
            if (!ok) return;
            api("/cloudflare/" + el.getAttribute("data-id") + "/disconnect", { method: "POST" })
              .then(function () { toast("Disconnected"); FW.loadSites().catch(function () {}).then(function () { FW.render(); }); })
              .catch(function (e) { toast(e.message, true); });
          });
        },
        use: function (el) {
          api("/sites/" + site.id, { method: "PUT", body: { cloudflare_connection_id: Number(el.getAttribute("data-id")) } })
            .then(function () { toast("Site now publishes to this account"); return FW.refreshSite(); }).then(function () { FW.render(); })
            .catch(function (e) { toast(e.message, true); });
        }
      });
    });
  });

  /* ---------- Payments ---------- */

  FW.route(/^#\/payments$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Payments", back: "#/more", tab: "more" });
    FW.load(api("/sites/" + site.id + "/stripe/status").catch(function (e) {
      if (e.status === 404) return { connected: !!site.stripe_connected, method: site.stripe_method || null, account_id: site.settings && site.settings.stripe_account_id, oauth_available: !!FW.cfg.stripe_oauth_available, _fallback: true };
      throw e;
    }), function (st) {
      var oauth = st.oauth_available != null ? !!st.oauth_available : !!FW.cfg.stripe_oauth_available;
      var html = '<div class="stack">' +
        (site.ecommerce ? "" : '<div class="card" style="border-color:var(--orange-bd);background:var(--orange-bg)">Selling is switched off for this site. Turn on <a href="#/site-settings">Sell products</a> to take payments.</div>') +
        '<div class="card"><div class="row"><span class="dot ' + (st.connected ? "green" : "grey") + '"></span><div class="grow"><div class="h2">' + (st.connected ? "Stripe connected" : "Stripe not connected") + '</div>' +
          '<div class="sub">' + (st.connected ? esc(st.account_id || "") + (st.method ? " · " + (st.method === "key" ? "API key" : "Stripe Connect") : "") : "Connect Stripe so checkout works on the live shop.") + '</div></div>' +
          (st.connected ? '<button class="btn small danger" data-act="disconnect">Disconnect</button>' : "") + '</div></div>';
      if (!st.connected) {
        html += '<div class="two-up">' +
          (oauth ? '<div class="card"><div class="h2">Connect with Stripe</div><div class="sub">Sign in to Stripe in your browser and authorise this site.</div><button class="btn primary block mt12" data-act="oauth">Connect with Stripe</button></div>' : "") +
          '<div class="card"><div class="h2">Use an API key</div><div class="sub">Paste a secret or restricted key from the Stripe dashboard (Developers, API keys).</div>' +
            '<div class="help">A restricted key needs write access to Checkout Sessions, Webhook Endpoints, Refunds, Coupons and Promotion codes, and read access to Payment Intents and Tax.</div><div class="mt12"><label class="lbl" for="sk">Secret key</label><input type="password" id="sk" placeholder="sk_live_ or rk_live_" autocomplete="off"></div>' +
            '<button class="btn primary block mt12" data-act="key">Verify and save</button></div></div>';
      }
      html += '<div class="sub">Webhooks are registered automatically on publish. Refunds can be made from each order, disputes are handled in the Stripe dashboard.</div></div>';

      FW.view(html, {
        oauth: function (btn) {
          btn.disabled = true;
          FW.oauthHandoff("/sites/" + site.id + "/stripe/connect", function (r) {
            btn.disabled = false;
            if (r.status === "connected") { toast("Stripe connected"); FW.refreshSite().catch(function () {}).then(function () { FW.render(); }); }
            else toast(r.message || "Stripe connection failed", true);
          }, btn);
        },
        key: function (btn) {
          var key = document.getElementById("sk").value.trim();
          if (!key) { toast("Paste a Stripe secret key", true); return; }
          btn.disabled = true;
          api("/sites/" + site.id + "/stripe/key", { method: "POST", body: { secret_key: key } })
            .then(function () { toast("Stripe connected"); return FW.refreshSite(); }).then(function () { FW.render(); })
            .catch(function (e) { toast(e.message, true); btn.disabled = false; });
        },
        disconnect: function () {
          FW.confirm({ title: "Disconnect Stripe?", text: "Checkout stops working on the live shop after the next publish.", ok: "Disconnect", danger: true }).then(function (ok) {
            if (!ok) return;
            api("/sites/" + site.id + "/stripe/disconnect", { method: "POST" })
              .then(function () { toast("Stripe disconnected"); return FW.refreshSite(); }).then(function () { FW.render(); })
              .catch(function (e) { toast(e.message, true); });
          });
        }
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
