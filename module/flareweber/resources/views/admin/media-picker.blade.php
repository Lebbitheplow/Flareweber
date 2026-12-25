@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;
  var IMG = /\.(jpe?g|png|gif|webp|avif|svg|bmp|ico)$/i;
  var ACCEPT = "image/*,video/*,audio/*,.pdf,.zip,.txt,.csv";

  function nameOf(f) { return f.title || f.filename || String(f.url || "").split("/").pop() || "file"; }
  function isImage(f) { return IMG.test(String(f.filename || f.url || "").split("?")[0]); }
  function ext(f) { var m = String(f.filename || f.url || "").match(/\.([a-z0-9]+)(\?.*)?$/i); return m ? m[1].toUpperCase() : "FILE"; }
  function list() { return FW.api("/api/media").then(function (r) { return Array.isArray(r) ? r : (r.media || r.data || []); }); }

  function tile(f, o) {
    var url = FW.safeUrl(f.url);
    return '<button type="button" class="media-tile' + (o.on ? " on" : "") + '" data-act="' + o.act + '" data-id="' + esc(f.id) + '"' + (o.multiple ? ' aria-pressed="' + (o.on ? "true" : "false") + '"' : "") + '>' +
      (o.on ? '<span class="pill navy flag">Selected</span>' : (o.flag ? '<span class="pill grey flag">' + esc(o.flag) + "</span>" : "")) +
      '<div class="img">' + (isImage(f) && url ? '<img src="' + esc(url) + '" alt="" loading="lazy">' : esc(ext(f))) + '</div>' +
      '<div class="meta"><div class="n">' + esc(nameOf(f)) + '</div><div class="z">' + esc(f.size != null ? FW.bytes(f.size) : "") + "</div></div></button>";
  }

  /* Opens the system file chooser. camera uses the phone's camera directly. */
  function choose(o) {
    return new Promise(function (resolve) {
      var input = document.createElement("input");
      input.type = "file"; input.accept = o.images ? "image/*" : ACCEPT; input.multiple = !!o.multiple && !o.camera;
      input.className = "sr"; input.tabIndex = -1; input.setAttribute("aria-hidden", "true"); input.setAttribute("data-chooser", "");
      if (o.camera) input.setAttribute("capture", "environment");
      document.querySelectorAll("[data-chooser]").forEach(function (x) { x.remove(); });
      function end(files) { input.remove(); resolve(files); }
      input.addEventListener("change", function () { end(Array.prototype.slice.call(input.files)); });
      input.addEventListener("cancel", function () { end([]); });
      document.body.appendChild(input); // iOS ignores inputs outside the document
      input.click();
    });
  }
  function hasCamera() { return window.matchMedia("(pointer: coarse)").matches; }

  /* "4.2 MB to 310 KB", or just the size when nothing was saved. */
  function savedInfo(r) {
    var was = Number(r.original_size), now = Number(r.size);
    if (!now) return "Uploaded";
    return was && was > now * 1.02 ? FW.bytes(was) + " reduced to " + FW.bytes(now) + " (" + Math.round((1 - now / was) * 100) + "% saved)" : FW.bytes(now);
  }
  function uploadMedia(file, progress) { return FW.upload("/api/media", file, progress); }

  /* Uploads several files one after the other and draws a progress row for each into box.
     send(file, progress) defaults to the media library. Resolves with the successful results. */
  function uploadQueue(files, box, send) {
    var results = [], failed = 0, key = "q" + Date.now();
    send = send || uploadMedia;
    if (box) {
      box.innerHTML = '<div class="card list mb10" role="group" aria-label="Uploads">' + files.map(function (f, i) {
        return '<div class="queue-row" id="' + key + i + '"><div class="t ellip">' + esc(f.name) + '</div><div class="bar-track"><i></i></div><div class="mono">' + esc(FW.bytes(f.size)) + " · waiting</div></div>";
      }).join("") + "</div>";
    }
    function row(i, share, text, bad) {
      var el = document.getElementById(key + i);
      if (!el) return;
      el.querySelector("i").style.width = Math.round(share * 100) + "%";
      var t = el.querySelector(".mono"); t.textContent = text; t.className = "mono" + (bad ? " txt-red" : "");
    }
    return files.reduce(function (chain, f, i) {
      return chain.then(function () {
        row(i, 0, "Uploading");
        return send(f, function (p) { row(i, p, p < 1 ? "Uploading " + Math.round(p * 100) + "%" : "Optimising"); }).then(function (r) {
          results.push(r); row(i, 1, r && r.size ? savedInfo(r) : "Uploaded");
        }, function (e) { failed++; row(i, 0, "Failed: " + e.message, true); });
      });
    }, Promise.resolve()).then(function () {
      var msg = FW.plural(results.length, "file") + " uploaded" + (failed ? ", " + failed + " failed" : "");
      toast(msg, failed > 0);
      return results;
    });
  }

  /* A photo for a product, a post or a text: your own, or a free one, which is copied into the
     media library. Resolves with a file row {id, url, ...}, an array with {multiple}, or null. */
  function pickMedia(o) { return FW.builder.pickPhoto({ library: true, multiple: o && o.multiple }); }

  FW.media = { nameOf: nameOf, isImage: isImage, ext: ext, list: list, tile: tile, choose: choose, hasCamera: hasCamera };
  FW.uploadMedia = uploadMedia; FW.uploadQueue = uploadQueue; FW.pickMedia = pickMedia;
})(window.FW);
</script>
@endverbatim
