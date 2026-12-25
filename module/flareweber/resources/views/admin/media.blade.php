@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast, M = FW.media;
  var PAGE = 60;

  FW.route(/^#\/media$/, FW.requireSite(function (m, site) {
    var files = [], filter = "all", q = "", shown = PAGE;
    var right = '<button type="button" class="btn navy small" data-act="upload">Upload</button>';
    FW.screen({ title: "Media", back: "#/home", tab: "media", right: right });

    function unused() { return files.filter(function (f) { return f.used === false; }); }
    function rows() {
      return (filter === "unused" ? unused() : files).filter(function (f) { return !q || M.nameOf(f).toLowerCase().indexOf(q) >= 0; });
    }
    function chip(id, label) { return '<button type="button" class="chip' + (filter === id ? " on" : "") + '" aria-pressed="' + (filter === id) + '" data-act="filter" data-id="' + id + '">' + esc(label) + "</button>"; }
    function draw() {
      var total = files.reduce(function (n, f) { return n + (Number(f.size) || 0); }, 0);
      FW.setSub(FW.plural(files.length, "file") + " · " + FW.bytes(total));
      var list = rows(), known = files.some(function (f) { return f.used !== undefined; });
      document.getElementById("media-chips").innerHTML = files.length ? chip("all", "All " + files.length) + (known ? chip("unused", "Unused " + unused().length) : "") : "";
      document.getElementById("media-list").innerHTML = list.length
        ? (filter === "unused" ? '<div class="sub mb10">No page, post, product or template setting refers to these files.</div>' : "") +
          '<div class="media-grid">' + list.slice(0, shown).map(function (f) { return M.tile(f, { act: "open", flag: f.used === false && filter !== "unused" ? "Unused" : "" }); }).join("") + "</div>" +
          (list.length > shown ? '<button type="button" class="btn soft block mt12" data-act="more">Show more</button>' : "") +
          '<div class="sub mt12">' + (site.settings && site.settings.media === false ? "Files are bundled with the site on publish." : "Files are synced to the site's R2 bucket on publish and served from /media/.") + "</div>"
        : (files.length ? FW.empty("Nothing matches", filter === "unused" ? "Every file is used somewhere." : "Try another name.")
          : FW.empty("No media yet", "Upload images and files to use them in pages, posts and products.", '<button type="button" class="btn soft" data-act="upload">Upload files</button>'));
    }
    function send(how) {
      M.choose(how).then(function (chosen) {
        if (!chosen.length) return;
        var here = FW.alive();
        FW.uploadQueue(chosen, document.getElementById("media-queue")).then(function () {
          return M.list();
        }).then(function (r) { if (here()) { files = r; filter = "all"; draw(); } }).catch(function (e) { toast(e.message, true); });
      });
    }

    FW.load(M.list(), function (r) {
      files = r;
      FW.view('<div id="media-queue" aria-live="polite"></div><div class="tools"><input type="search" data-input="q" placeholder="Search by name" aria-label="Search media"></div>' +
        '<div class="chips" id="media-chips" role="group" aria-label="Filter"></div><div id="media-list"></div>', {
        upload: function () {
          if (!M.hasCamera()) { send({ multiple: true }); return; }
          FW.sheet('<h3>Add media</h3><div class="btn-row wrap"><button type="button" class="btn navy lg" data-act="camera">Camera</button><button type="button" class="btn lg" data-act="roll">Photo roll or files</button></div>' +
            '<div class="help mt12">Large images are resized to 2560 pixels and compressed on upload.</div>', {
            camera: function () { FW.closeSheet(); send({ camera: true, images: true }); },
            roll: function () { FW.closeSheet(); send({ multiple: true }); }
          });
        },
        q: function (el) { q = el.value.trim().toLowerCase(); shown = PAGE; draw(); },
        filter: function (el) { filter = el.getAttribute("data-id"); shown = PAGE; draw(); },
        more: function () { shown += PAGE; draw(); },
        open: function (el) { fileSheet(files.filter(function (f) { return String(f.id) === el.getAttribute("data-id"); })[0]); }
      });
      draw();
    });

    function fileSheet(f) {
      if (!f) return;
      var url = FW.safeUrl(f.url), name = M.nameOf(f);
      FW.sheet('<h3>' + esc(name) + '</h3>' +
        (M.isImage(f) && url ? '<div class="cover mb10"><img src="' + esc(url) + '" alt="" style="object-fit:contain;max-height:40vh"></div>' : "") +
        '<div class="card" style="padding:4px 14px"><div class="kv"><span>Size</span><span>' + esc(f.size != null ? FW.bytes(f.size) : "unknown") + "</span></div>" +
          (f.used !== undefined ? '<div class="kv"><span>Used on the site</span><span>' + (f.used ? "Yes" : "No") + "</span></div>" : "") +
          (f.updated_at ? '<div class="kv"><span>Updated</span><span>' + esc(FW.when(f.updated_at)) + "</span></div>" : "") +
          '<div class="kv"><span>URL</span><span>' + esc(f.url || "") + "</span></div></div>" +
        '<div class="btn-row wrap mt16">' + (url ? '<button type="button" class="btn" data-act="copy">Copy URL</button><a class="btn" href="' + esc(url) + '" target="_blank" rel="noopener" data-follow>Open</a>' : "") +
          '<button type="button" class="btn danger" data-act="del">Delete</button></div>', {
        copy: function () { FW.copy(new URL(url, location.origin).href, "URL copied"); },
        del: function () {
          FW.confirm({ title: "Delete " + name + "?", text: f.used ? "This file is in use. Pages that show it will have a broken image after the next publish." : "The file is removed from the media library.", ok: "Delete", danger: true }).then(function (ok) {
            if (!ok) return;
            api("/api/media/" + encodeURIComponent(f.id), { method: "DELETE" }).then(function () {
              toast("Deleted"); files = files.filter(function (x) { return x !== f; }); if (document.getElementById("media-list")) draw();
            }).catch(function (e) { toast(e.message, true); });
          });
        }
      });
    }
  }));
})(window.FW);
</script>
@endverbatim
