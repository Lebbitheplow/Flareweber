@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* ---------- custom domain ---------- */

  function statusCard(site) {
    var alts = site.alt_domains || [];
    return site.domain
      ? '<div class="row"><span class="dot green"></span><div class="grow"><div class="h2">' + esc(site.domain) + '</div><div class="sub">Connected to this site' + (site.resources && site.resources.zone_id ? " · zone " + esc(site.resources.zone_id) : "") + '</div>' + (alts.length ? '<div class="sub">' + esc(alts.join(", ")) + ' redirects here</div>' : "") + '</div></div><button type="button" class="btn danger block mt12" data-act="disconnect">Disconnect domain</button>'
      : '<div class="row"><span class="dot grey"></span><div class="grow"><div class="h2">No custom domain</div><div class="sub">' + (site.live_url ? "Visitors use " + esc(FW.hostOf(site.live_url)) + " for now." : "Publish first to get a workers.dev address, then add your own domain.") + '</div></div></div>';
  }

  FW.route(/^#\/domain$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Domain", back: "#/more", tab: "more" });
    var alts = site.alt_domains || [];

    FW.view('<div class="stack"><div class="card" id="d-status">' + statusCard(site) + '</div>' +
      (site.cloudflare_connected ? "" : '<div class="card" style="border-color:var(--orange-bd);background:var(--orange-bg)">Connect your Cloudflare account in <a href="#/cloudflare">More</a> first.</div>') +
      '<div class="card"><label class="lbl" for="d-input">Domain</label><input type="text" id="d-input" placeholder="example.com" value="' + esc(site.domain || "") + '" autocomplete="off" autocapitalize="none" spellcheck="false" inputmode="url">' +
        '<div class="mt12">' + FW.toggle({ id: "d-www", title: "Include www", sub: "www.yourdomain also works and redirects to the address above", on: site.domain ? alts.length > 0 : true }) + '</div>' +
        '<div class="btn-row mt12"><button class="btn" data-act="check">Check</button><button class="btn primary" data-act="connect">Connect</button></div>' +
        '<div id="d-result" class="mt12" aria-live="polite"></div></div>' +
      '<div class="sub">Checking looks the domain up on your Cloudflare account. Connecting adds it to the worker and requests HTTPS.</div></div>', {
      check: function (btn) { check(site, btn); },
      connect: function (btn) { connect(site, btn); },
      disconnect: function (btn) {
        FW.confirm({ title: "Disconnect " + FW.state.site.domain + "?", text: "Visitors using this address see an error until it is connected again. The site stays online at its workers.dev address, and the domain stays in your Cloudflare account.", ok: "Disconnect", danger: true }).then(function (ok) {
          if (!ok) return;
          var restore = FW.busy(btn, "Disconnecting");
          api("/sites/" + site.id + "/domain", { method: "DELETE" }).then(FW.refreshSite).then(function () { toast("Domain disconnected. Publish to update links and emails."); FW.render(); }).catch(function (e) { toast(e.message, true); restore(); });
        });
      }
    });
    // A www address or another subdomain has no www version of its own.
    var input = document.getElementById("d-input"), www = document.getElementById("d-www");
    function hasWww() { var v = clean(input.value); www.disabled = /^www\./.test(v); if (www.disabled) www.checked = false; }
    input.addEventListener("input", hasWww); hasWww();
  }));

  /* Accepts pasted addresses and international names, returns the plain (punycode) host. */
  function clean(v) {
    v = String(v || "").trim().replace(/^[a-z]+:\/\//i, "");
    try { return new URL("https://" + v).hostname.replace(/\.$/, ""); } catch (e) { return ""; }
  }
  function domainInput() {
    var el = document.getElementById("d-input"), v = clean(el.value);
    if (!/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/.test(v)) { toast("Enter a domain, for example example.com", true); el.focus(); return ""; }
    el.value = v;
    return v;
  }
  function nsList(list) { return '<ul class="copy-list">' + (list || []).map(function (n) { return "<li>" + esc(n) + "</li>"; }).join("") + "</ul>"; }

  function check(site, btn) {
    var domain = domainInput(); if (!domain) return;
    var out = document.getElementById("d-result");
    btn.disabled = true; out.innerHTML = '<span class="spin-dark"></span>';
    api("/sites/" + site.id + "/domain/check", { method: "POST", body: { domain: domain } }).then(function (r) {
      var html = "";
      var zoneStatus = r.zone_status || (r.zone && r.zone.status);
      if (r.found || r.created || zoneStatus) {
        html += '<div class="row"><span class="pill ' + (zoneStatus === "active" ? "green" : "orange") + '"><span class="dot"></span>Zone ' + esc(zoneStatus || "found") + '</span><span class="sub">on your Cloudflare account</span></div>';
        if (zoneStatus && zoneStatus !== "active") html += '<div class="sub mt8">The zone is waiting for its nameservers to switch. Set these at your registrar:</div>' + nsList(r.name_servers || (r.zone && r.zone.name_servers));
        else html += '<div class="sub mt8">Ready to connect.</div>';
      } else if (r.on_cloudflare) {
        html += '<div class="pill orange"><span class="dot"></span>Nameservers point to Cloudflare</div><div class="sub mt8">The zone is not on this account yet. Connect will add it.</div>';
      } else {
        html += '<div class="pill grey"><span class="dot"></span>Not on Cloudflare</div>';
        if (r.name_servers && r.name_servers.length) html += '<div class="sub mt8">Set these nameservers at your registrar, then check again:</div>' + nsList(r.name_servers);
        else html += '<div class="sub mt8">Connect will create the zone and show the nameservers to set.</div>';
        if (r.current_nameservers && r.current_nameservers.length) html += '<div class="sub mt8">Current nameservers:</div>' + nsList(r.current_nameservers);
      }
      html += '<button class="btn soft mt12" data-act="check">Check again</button>';
      out.innerHTML = html; btn.disabled = false;
    }).catch(function (e) { out.innerHTML = FW.note("error", "That did not work", esc(e.message)); btn.disabled = false; });
  }

  function connect(site, btn) {
    var domain = domainInput(); if (!domain) return;
    var out = document.getElementById("d-result");
    btn.disabled = true; out.innerHTML = '<div class="row"><span class="spin-dark"></span><span class="sub">Connecting, this can take up to a minute</span></div>';
    api("/sites/" + site.id + "/domain/connect", { method: "POST", body: { domain: domain, include_www: FW.on("d-www") } }).then(function (r) {
      var ns = r.name_servers || (r.details && r.details.name_servers) || (r.zone && r.zone.name_servers);
      var zoneStatus = r.zone_status || (r.details && r.details.zone_status) || (r.zone && r.zone.status);
      out.innerHTML = '<div class="row"><span class="pill green"><span class="dot"></span>Connected</span>' +
        '<span class="pill ' + (r.https_ready ? "green" : "orange") + '">' + (r.https_ready ? "HTTPS ready" : "HTTPS pending") + '</span></div>' +
        (r.https_ready ? '<div class="sub mt8">https://' + esc(domain) + ' is serving your site.</div>' : '<div class="sub mt8">DNS and the certificate are still propagating.' + (zoneStatus && zoneStatus !== "active" && ns && ns.length ? " Set these nameservers at your registrar:" : "") + '</div>' + (zoneStatus && zoneStatus !== "active" && ns && ns.length ? nsList(ns) : "")) +
        '<button class="btn soft mt12" data-act="check">Check again</button>';
      toast("Domain connected");
      FW.refreshSite().then(function (fresh) { var box = document.getElementById("d-status"); if (box && fresh) box.innerHTML = statusCard(fresh); }).catch(function () {});
      btn.disabled = false;
      if (r.publish_required) out.innerHTML += '<div class="mt12">' + FW.note("info", "Publish once more", "Links, the sitemap and the www redirect use the new address after the next publish.") + "</div>";
    }).catch(function (e) {
      var ns = (e.data && e.data.name_servers) || [];
      out.innerHTML = e.code === "zone_not_active" ? FW.note("warn", "The domain is not active on Cloudflare yet", "Set these nameservers at the company where you registered the domain, then connect again. The switch can take up to a day." + nsList(ns)) : FW.note("error", "That did not work", esc(e.message));
      btn.disabled = false;
    });
  }
})(window.FW);
</script>
@endverbatim
