@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;

  function shell(name) { return window.flareweber && typeof window.flareweber[name] === "function"; }

  /* Explains that sites on one install share their pages, and offers separate workspaces in the desktop app. */
  FW.sharedNote = function (creating) {
    var desktop = shell("newWorkspace");
    return FW.note("info", creating ? "This will be a second address for the same content" : "These sites publish the same pages",
      (creating ? "All sites on this install share their pages, posts, products, media, template and currency. " : "Pages, posts, products, media, template and currency are shared by every site on this install. Only the address, the Cloudflare account and the settings differ. ") +
      "A separate website needs its own workspace" + (desktop ? "." : ": a second installation of FlareWeber. In the desktop app you can create one from this screen.") +
      (desktop ? '<div class="btn-row wrap mt12"><button type="button" class="btn navy" data-act="newWorkspace">New workspace</button></div>' : ""));
  };
  FW.workspaceActions = {
    newWorkspace: function (btn) {
      btn.disabled = true;
      Promise.resolve().then(function () { return window.flareweber.newWorkspace(); }).catch(function (e) { toast((e && e.message) || "The workspace could not be created", true); }).then(function () { btn.disabled = false; });
    },
    workspace: function (btn) {
      var restore = FW.busy(btn, "Opening");
      Promise.resolve().then(function () { return window.flareweber.switchWorkspace(btn.getAttribute("data-id")); }).catch(function (e) { toast((e && e.message) || "The workspace could not be opened", true); }).then(restore);
    }
  };
  /* Fills box with the list of workspaces; does nothing outside the desktop app. */
  FW.drawWorkspaces = function (box) {
    if (!box || !shell("workspaces")) return;
    Promise.resolve().then(function () { return window.flareweber.workspaces(); }).then(function (w) {
      var list = (w && w.list) || [];
      if (!box.isConnected || !list.length) return;
      box.innerHTML = '<div class="eyebrow-mono">Workspaces on this computer</div><div class="card list">' + list.map(function (x) {
        var on = x.slug === w.current;
        return '<div class="li"><div class="avatar" aria-hidden="true">' + esc(FW.initials(x.name)) + '</div><div class="grow"><div class="t ellip">' + esc(x.name) + "</div>" + (on ? '<div class="s sans">Open now</div>' : "") + "</div>" +
          (!on && shell("switchWorkspace") ? '<button type="button" class="btn small" data-act="workspace" data-id="' + esc(x.slug) + '" aria-label="Open ' + esc(x.name) + '">Open</button>' : "") + "</div>";
      }).join("") + '</div><div class="sub mt8">Each workspace is a website of its own, with separate pages, products and settings.</div>';
    }).catch(function () { /* the shell may not support this yet */ });
  };
})(window.FW);
</script>
@endverbatim
