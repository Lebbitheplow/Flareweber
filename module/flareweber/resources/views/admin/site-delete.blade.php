@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;
  var LABELS = { worker: "Worker", preview_worker: "Preview worker", d1: "D1 database", r2: "R2 bucket", domains: "Domains" };

  function inventory(site) {
    var r = site.resources || {}, hosts = [site.domain].concat(site.alt_domains || []).filter(Boolean), out = [];
    if (r.worker || site.worker) out.push(["Worker " + (r.worker || site.worker), "The live website goes offline" + (site.live_url ? " at " + FW.hostOf(site.live_url) : "")]);
    if (r.preview_worker) out.push(["Preview worker " + r.preview_worker, "The preview address stops working"]);
    if (r.d1) out.push(["D1 database " + r.d1, "Every order, customer account, message and live stock count is erased"]);
    if (r.r2) out.push(["R2 bucket " + r.r2, "All published media files are erased. The originals here are kept."]);
    if (hosts.length) out.push([FW.plural(hosts.length, "domain connection") + ": " + hosts.join(", "), "The addresses stop pointing to this site. The domain stays in your account."]);
    return out;
  }

  function resourceRows(res) {
    return Object.keys(res).map(function (k) {
      var v = String(res[k]);
      return '<div class="kv"><span>' + esc(LABELS[k] || k) + '</span><span class="' + (/^failed/.test(v) ? "txt-red" : "") + '">' + esc(v) + "</span></div>";
    }).join("");
  }

  FW.route(/^#\/site-delete$/, FW.requireSite(function (m, site) {
    var things = inventory(site);
    FW.screen({ title: "Delete site", sub: site.name, back: "#/more", nav: false });
    FW.view('<form class="stack" data-form="go" novalidate style="max-width:640px;margin:0 auto">' +
      FW.note("info", "Your content is not deleted", "Pages, posts, products and media stay in this install. Only the FlareWeber site with its settings, connections and deploy history is removed.") +
      (site.ecommerce && site.published_at ? FW.note("warn", "Save your orders first", 'Download the CSV files if you still need them.<div class="btn-row wrap mt12"><button type="button" class="btn small" data-act="csv" data-id="orders">Orders CSV</button><button type="button" class="btn small" data-act="csv" data-id="customers">Customers CSV</button></div>') : "") +
      (things.length ? '<div class="card">' + FW.check({ id: "x-res", label: "Also delete everything on Cloudflare", sub: "Off: the live site keeps running in your Cloudflare account and you manage it there.", change: "res" }) +
        '<div id="x-list" hidden>' + FW.note("error", "This is destroyed for good, there is no backup", "<ul>" + things.map(function (t) { return "<li><strong>" + esc(t[0]) + "</strong><br>" + esc(t[1]) + "</li>"; }).join("") + "</ul>") + "</div></div>" : "") +
      '<div class="card">' + FW.field({ id: "x-name", label: "Type the site name to confirm", input: "name", autocomplete: "off", autocapitalize: "none", spellcheck: "false", help: "The name is: " + site.name }) + "</div>" +
      '<div id="x-problem" aria-live="assertive"></div><button class="btn danger-fill block lg" id="x-go" disabled>Delete site</button></form>', {
      res: function (el) { document.getElementById("x-list").hidden = !el.checked; document.getElementById("x-go").textContent = el.checked ? "Delete site and Cloudflare resources" : "Delete site"; },
      name: function (el) { document.getElementById("x-go").disabled = el.value.trim() !== site.name.trim(); },
      csv: function (el) { var k = el.getAttribute("data-id"); FW.download("/api/sites/" + site.id + "/" + k + ".csv", k + ".csv"); },
      go: function () {
        if (FW.val("x-name") !== site.name.trim()) return;
        var all = FW.on("x-res"), restore = FW.busy(document.getElementById("x-go"), "Deleting");
        api("/sites/" + site.id, { method: "DELETE", body: { confirm: site.name, delete_resources: all } }).then(function (r) {
          localStorage.removeItem("fw.site");
          return FW.loadSites().then(function () { result(r.resources || {}, all); });
        }).catch(function (e) {
          restore();
          var res = (e.data && e.data.resources) || null, box = document.getElementById("x-problem");
          if (!box) return;
          // The site is kept while something on Cloudflare is left, so this can be repeated.
          box.innerHTML = FW.note("error", "The site was not deleted", esc(e.message) + (res ? resourceRows(res) : ""));
          box.scrollIntoView({ block: "center" });
        });
      }
    });

    function result(res, all) {
      FW.screen({ title: "Site deleted", nav: false });
      FW.view('<div class="stack" style="max-width:640px;margin:0 auto">' +
        '<div class="card"><h2>' + esc(site.name) + ' was removed</h2>' + (all ? resourceRows(res) : '<div class="sub">' + (things.length ? "The live site keeps running in your Cloudflare account." : "Nothing was published for this site.") + "</div>") + "</div>" +
        '<a class="btn primary block" href="#/">Continue</a></div>');
    }
  }));
})(window.FW);
</script>
@endverbatim
