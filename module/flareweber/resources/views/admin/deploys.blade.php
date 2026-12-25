@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function isRunning(d) { return d.status === "running" || d.status === "pending"; }

  /* ---------- deploy history ---------- */

  FW.route(/^#\/deploys$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Deploys", sub: (site.worker || site.name) + " · production", back: "#/more", tab: "more" });
    FW.load(api("/sites/" + site.id + "/deployments"), function (deps) {
      deps = Array.isArray(deps) ? deps : (deps.deployments || deps.data || []);
      deps.sort(function (a, b) { return FW.date(b.created_at || 0) - FW.date(a.created_at || 0) || (b.id - a.id); });
      var live = null;
      // An imported site brings its history along, but nothing of it is live from here.
      deps.forEach(function (d) { if (!live && site.published_at && d.status === "success" && d.environment !== "preview") live = d; });
      var byId = {};
      deps.forEach(function (d) { byId[String(d.id)] = d; });

      if (!deps.length) {
        FW.view('<div class="empty"><b>No deploys yet</b>Publish the site to create the first version.<br><a class="btn soft" href="#/publish">Publish</a></div>');
        return;
      }

      var liveCard = live
        ? '<div class="card"><div class="row"><span class="dot green"></span><span class="eyebrow-mono txt-green" style="margin:0">Live now</span><div class="grow"></div><span class="mono">v' + esc(live.version) + '</span></div>' +
          '<div class="h2 mt12">' + esc(live.url ? FW.hostOf(live.url) : site.name) + '</div>' +
          '<div class="sub">' + esc(FW.when(live.created_at)) + (live.finished_at && live.created_at ? ' · ' + Math.max(1, Math.round((FW.date(live.finished_at) - FW.date(live.created_at)) / 1000)) + 's build' : "") + '</div>' +
          '<div class="btn-row mt12" style="justify-content:flex-start">' + (live.url ? '<a class="btn soft" href="' + esc(FW.safeUrl(live.url)) + '" target="_blank" rel="noopener" style="flex:0 0 auto">Open site</a>' : "") +
          (live.log ? '<button class="btn soft" data-act="log" data-id="' + esc(live.id) + '" style="flex:0 0 auto">Build log</button>' : "") + '</div>' +
          '<pre class="log light" id="log-' + esc(live.id) + '" hidden>' + esc(live.log || "") + '</pre></div>'
        : '<div class="card"><div class="row"><span class="dot grey"></span><span class="eyebrow-mono" style="margin:0">Nothing live yet</span></div><div class="sub mt8">This site has not been published from here.</div></div>';

      var rows = deps.filter(function (d) { return !live || d.id !== live.id; }).map(function (d) {
        var preview = d.environment === "preview";
        var failed = d.status === "failed", cancelled = d.status === "cancelled";
        var title = failed ? "Failed" : cancelled ? "Cancelled" : (preview ? "Preview build" : (d.status === "success" ? "Production release" : "In progress"));
        var action = "";
        if (cancelled) action = d.log ? '<button type="button" class="btn small" data-act="log" data-id="' + esc(d.id) + '">Log</button>' : "";
        else if (isRunning(d)) action = '<a class="btn small" href="#/publish/build/' + esc(d.id) + '">View</a>';
        else if (failed) action = d.log ? '<button class="btn small danger" data-act="log" data-id="' + esc(d.id) + '">Log</button>' : "";
        else if (preview) action = d.url ? '<a class="btn small" href="' + esc(FW.safeUrl(d.url)) + '" target="_blank" rel="noopener">Open</a>' : "";
        else if (d.status === "success" && d.worker_version_id) action = '<button class="btn small" data-act="rollback" data-id="' + esc(d.id) + '">Roll back</button>';
        return '<div class="li' + (failed ? " failed" : "") + '" style="flex-wrap:wrap"><div class="grow"><div class="t" style="font-weight:500">' +
          (failed ? '<span class="dot red" style="margin-right:7px"></span>' : "") + esc(title) + (cancelled ? ' <span class="pill grey">nothing changed</span>' : "") + (preview ? ' <span class="pill grey">preview</span>' : "") + (isRunning(d) ? ' <span class="pill blue">running</span>' : "") + '</div>' +
          '<div class="s">v' + esc(d.version) + ' · ' + esc(FW.when(d.created_at)) + (d.url && !preview ? ' · ' + esc(FW.hostOf(d.url)) : "") + '</div></div>' + action +
          '<pre class="log light" id="log-' + esc(d.id) + '" hidden style="flex-basis:100%">' + esc(d.log || "") + '</pre></div>';
      }).join("");

      FW.view(liveCard + (rows ? '<div class="card list mt12">' + rows + '</div>' : "") +
        '<div class="sub mt12">Rollback swaps the live worker version. Content drafts are untouched. Preview builds cannot be rolled back to.</div>', {
        log: function (el) { var p = document.getElementById("log-" + el.getAttribute("data-id")); if (p) p.hidden = !p.hidden; },
        rollback: function (el) {
          var d = byId[el.getAttribute("data-id")];
          FW.confirm({ title: "Roll back to v" + d.version + "?", text: "Visitors get that version immediately. Your content here stays as it is.", ok: "Roll back" }).then(function (ok) {
            if (!ok) return;
            el.disabled = true;
            api("/sites/" + site.id + "/deployments/" + d.id + "/rollback", { method: "POST" }).then(function (r) {
              if (r && r.id && (isRunning(r) || r.status === "running")) { FW.deploy.start(site.id, r); toast("Rolling back"); FW.go("#/publish/build/" + r.id); return; }
              toast(r && r.status === "failed" ? "Rollback failed" : "Rolled back to v" + d.version, r && r.status === "failed");
              FW.refreshSite().catch(function () {}).then(function () { FW.render(); });
            }).catch(function (e) { toast(e.message, true); el.disabled = false; });
          });
        }
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
