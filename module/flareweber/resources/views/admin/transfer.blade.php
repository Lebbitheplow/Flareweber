@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;

  FW.route(/^#\/transfer$/, function () {
    var site = FW.state.site;
    FW.screen({ title: "Export and import", back: site ? "#/more" : "#/new", nav: false });
    FW.view('<div class="cols two"><form class="card" data-form="export"><h2>Export</h2><div class="sub mb10">Downloads a zip with pages, posts, products, menus and site settings.</div>' +
      (site ? '<label class="choice"><input type="radio" name="scope" value="one" checked><span><b>' + esc(site.name) + '</b><span>Settings of this site plus the content</span></span></label><label class="choice"><input type="radio" name="scope" value="all"><span><b>All sites</b><span>Settings of every site on this install plus the content</span></span></label>' : "") +
      FW.check({ id: "x-media", label: "Include media files", sub: "Images and other uploads. The file can get large.", on: true }) +
      '<button class="btn primary block lg mt12">Download zip</button><div class="help">API keys and tokens are never part of an export. Orders and customers live on Cloudflare; export those as CSV from the shop.</div></form>' +
      '<form class="card" data-form="import"><h2>Import</h2><div class="sub mb10">Adds the content of a FlareWeber export to this install.</div>' +
      '<button type="button" class="btn block" data-act="choose">Choose zip file</button><div class="help" id="i-name">No file chosen</div>' +
      '<div id="i-progress"></div><button class="btn primary block lg mt12" id="i-go" disabled>Import</button><div id="i-result" class="mt12" aria-live="polite"></div></form></div>', {
      "export": function (form) {
        var scope = form.elements.scope ? form.elements.scope.value : "all", a = document.createElement("a");
        // A plain download, so a large zip never has to fit in memory.
        a.href = FW.urlFor("/api/export?site=" + (scope === "one" ? site.id : "") + "&media=" + (FW.on("x-media") ? 1 : 0));
        a.download = "";
        document.body.appendChild(a); a.click(); a.remove();
        toast("Preparing the export. The download starts on its own.");
      },
      choose: function () {
        var input = document.createElement("input");
        document.querySelectorAll("[data-chooser]").forEach(function (x) { x.remove(); });
        input.type = "file"; input.accept = ".zip,application/zip"; input.className = "sr"; input.tabIndex = -1; input.setAttribute("aria-hidden", "true"); input.setAttribute("data-chooser", "");
        input.addEventListener("change", function () {
          file = input.files[0] || null; input.remove();
          document.getElementById("i-name").textContent = file ? file.name + ", " + FW.bytes(file.size) : "No file chosen";
          document.getElementById("i-go").disabled = !file; document.getElementById("i-result").innerHTML = "";
        });
        document.body.appendChild(input); input.click();
      },
      "import": function () {
        if (!file) return;
        if (!/\.zip$/i.test(file.name)) { toast("Choose a zip file made by the FlareWeber export", true); return; }
        FW.confirm({ title: "Import " + file.name + "?", text: "The content is added to this install. Nothing that is here now is deleted.", ok: "Import" }).then(function (ok) {
          if (!ok) return;
          var here = FW.alive(), restore = FW.busy(document.getElementById("i-go"), "Importing"), box = document.getElementById("i-progress");
          box.innerHTML = '<div class="bar-track mt12"><i></i></div><div class="help"></div>';
          FW.upload("/api/import", file, function (p) { if (here()) { box.querySelector("i").style.width = Math.round(p * 100) + "%"; box.querySelector(".help").textContent = p < 1 ? "Uploading " + Math.round(p * 100) + "%" : "Reading the content. This can take a minute."; } }).then(function (r) {
            var warn = r.warnings || [];
            if (here()) {
              box.innerHTML = "";
              document.getElementById("i-result").innerHTML = FW.note("info", "Import finished", [FW.plural(r.sites || 0, "site"), FW.plural(r.content || 0, "page, post or product", "pages, posts and products"), FW.plural(r.media || 0, "media file")].map(esc).join("<br>")) +
                (warn.length ? '<div class="mt12">' + FW.note("warn", FW.plural(warn.length, "thing") + " to check", "<ul>" + warn.map(function (w) { return "<li>" + esc(w) + "</li>"; }).join("") + "</ul>") + "</div>" : "") + '<a class="btn soft mt12" href="#/pages" data-follow>See the pages</a>';
            }
            return FW.loadSites();
          }).catch(function (e) { if (here()) { box.innerHTML = ""; document.getElementById("i-result").innerHTML = FW.note("error", "The import did not work", esc(e.message)); } }).then(restore);
        });
      }
    });
    var file = null;
  });
})(window.FW);
</script>
@endverbatim
