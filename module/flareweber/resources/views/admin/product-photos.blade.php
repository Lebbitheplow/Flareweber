@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* Photo grid of one product. Every change is stored right away, independent of the form. */
  FW.productPhotos = function (box, id, images, title) {
    var busyUploads = false;
    box.innerHTML = '<div data-queue></div><div data-grid></div><div class="btn-row wrap mt12">' +
      (FW.media.hasCamera() ? '<button type="button" class="btn" data-ph="camera">Take a photo</button>' : "") +
      '<button type="button" class="btn" data-ph="upload">Upload photos</button><button type="button" class="btn" data-ph="pick">Choose from library</button></div>';
    var grid = box.querySelector("[data-grid]"), queue = box.querySelector("[data-queue]");

    function draw() {
      grid.innerHTML = images.length ? '<div class="photos" data-sort-group>' + images.map(function (im, i) {
        var url = FW.safeUrl(im.url), name = "photo " + (i + 1);
        return '<div class="photo" data-sort-id="' + esc(im.id) + '" data-sort-name="Photo">' + (i === 0 ? '<span class="pill navy main-tag">Main photo</span>' : "") + '<img src="' + esc(url) + '" alt="' + esc(title + ", " + name) + '">' +
          '<div class="bar">' + FW.sortButtons(im.id, name, i, images.length, ["earlier", "later"]) + '<button type="button" class="btn icon" data-ph="remove" data-id="' + esc(im.id) + '" aria-label="Remove ' + name + '"><svg viewBox="0 0 24 24"><path d="M5 7h14M10 7V5h4v2M7 7l1 13h8l1-13"/></svg></button></div></div>';
      }).join("") + "</div>" : '<div class="sub">No photos yet. The first photo is the one shown in the shop.</div>';
    }
    function refresh() {
      return api("/api/products/" + id).then(function (d) { images = d.images || []; if (box.isConnected) draw(); });
    }
    function send(how) {
      if (busyUploads) { toast("Wait for the current upload to finish", true); return; }
      FW.media.choose(how).then(function (files) {
        if (!files.length) return;
        busyUploads = true;
        return FW.uploadQueue(files, queue, function (f, p) { return FW.upload("/api/products/" + id + "/images", f, p); }).then(refresh);
      }).catch(function (e) { toast(e.message, true); }).then(function () { busyUploads = false; });
    }

    box.addEventListener("click", function (e) {
      var b = e.target.closest("[data-ph]");
      if (!b) return;
      var what = b.getAttribute("data-ph");
      if (what === "camera") send({ images: true, camera: true });
      else if (what === "upload") send({ images: true, multiple: true });
      else if (what === "pick") {
        FW.pickMedia({ images: true, multiple: true }).then(function (files) {
          if (!files || !files.length) return;
          return files.reduce(function (chain, f) {
            return chain.then(function () { return api("/api/products/" + id + "/images", { method: "POST", body: { url: FW.mediaPath(f.url) } }); });
          }, Promise.resolve()).then(function () { toast(FW.plural(files.length, "photo") + " added"); }).catch(function (e) { toast(e.message, true); }).then(refresh);
        }).catch(function (e) { toast(e.message, true); });
      } else if (what === "remove") {
        FW.confirm({ title: "Remove this photo?", text: "The file stays in the media library.", ok: "Remove", danger: true }).then(function (ok) {
          if (ok) api("/api/products/" + id + "/images/" + b.getAttribute("data-id"), { method: "DELETE" }).then(function () { toast("Photo removed"); return refresh(); }).catch(function (e) { toast(e.message, true); });
        });
      }
    });
    FW.sortable(grid, function (ids) {
      images.sort(function (a, b) { return ids.indexOf(String(a.id)) - ids.indexOf(String(b.id)); });
      var focus = document.activeElement && document.activeElement.closest("[data-sort-id]"), dir = document.activeElement && document.activeElement.getAttribute("data-sort"), fid = focus && focus.getAttribute("data-sort-id");
      draw();
      var again = fid && dir && grid.querySelector('[data-sort-id="' + CSS.escape(fid) + '"] [data-sort="' + dir + '"]');
      if (again) (again.disabled ? again.parentNode.querySelector("[data-sort]:not(:disabled)") : again).focus();
      api("/api/products/" + id + "/images/reorder", { method: "POST", body: { ids: ids.map(Number) } }).then(function () { toast("Photo order saved"); }, function (e) { toast(e.message, true); refresh(); });
    });
    draw();
    return { refresh: refresh };
  };
})(window.FW);
</script>
@endverbatim
