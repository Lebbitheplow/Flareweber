@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  FW.route(/^#\/posts\/(\d+)$/, FW.requireSite(function (m) {
    var id = m[1];
    FW.screen({ title: "Post", back: "#/pages/posts", nav: false });

    FW.load(api("/api/posts/" + id), function (d) {
      var complex = FW.richText.isComplex(d.body);
      FW.screen({ title: d.is_active === false ? "Hidden post" : "Post", sub: "All changes saved", back: "#/pages/posts", nav: false,
        right: '<a class="btn soft" href="#/posts/' + esc(id) + '/settings">Settings</a><button type="button" class="btn icon" data-act="menu" aria-label="More actions"><span class="dots"><i></i><i></i><i></i></span></button>' });
      document.body.classList.add("writing");

      var auto = FW.autosave({
        save: function (patch) { return api("/api/posts/" + id, { method: "PATCH", body: patch }); },
        onState: function (s, e) {
          if (!document.getElementById("post-body")) return;
          var now = new Date(), t = ("0" + now.getHours()).slice(-2) + ":" + ("0" + now.getMinutes()).slice(-2);
          FW.setSub({ dirty: "Editing", saving: "Saving", saved: "Saved " + t, failed: "Not saved" }[s]);
          document.getElementById("save-problem").innerHTML = s === "failed" ? FW.note("error", "Your last changes are not saved", esc(e.message) + '<br><button type="button" class="btn small mt8" data-act="save">Try again</button>') : "";
        }
      });
      var missingTitle = false;
      FW.guard = { auto: true, dirty: function () { return missingTitle || auto.dirty(); }, save: function () { return missingTitle ? Promise.reject(new Error("The post needs a title")) : auto.flush(); } };

      var cover = FW.safeUrl(d.image);
      FW.view('<div class="writer" id="post-body"><div id="save-problem" aria-live="polite"></div>' +
        (cover ? '<div class="cover mb10"><img src="' + esc(cover) + '" alt="Cover image"></div>' : "") +
        '<label class="sr" for="p-title">Title</label><textarea class="writer-title" id="p-title" data-input="title" rows="1" maxlength="190" placeholder="Title">' + esc(d.title) + '</textarea><div class="crumb-err" id="title-err" role="alert"></div>' +
        (complex
          ? FW.note("warn", "This post has a layout from the Microweber editor", "Writing here would reduce it to plain text, headings, lists, quotes, links and images." +
              '<div class="btn-row wrap mt12">' + (d.edit_url ? '<button type="button" class="btn navy" data-act="site">Edit there</button>' : "") + '<button type="button" class="btn" data-act="simplify">Simplify and write here</button></div>')
          : FW.richText.html({ id: "p-body", label: "Post text", full: true, placeholder: "Start writing" })) + "</div>", {
        title: function (el) {
          var v = el.value.replace(/\s*\n\s*/g, " ");
          if (v !== el.value) el.value = v;
          grow(); missingTitle = !v.trim();
          document.getElementById("title-err").textContent = missingTitle ? "The post needs a title before it can be saved" : "";
          if (missingTitle) auto.drop("title"); else auto.set("title", v.trim());
        },
        save: function () { auto.flush().catch(function () {}); },
        site: function () { FW.leaveTo(d.edit_url); },
        simplify: function () {
          FW.confirm({ title: "Simplify this post?", text: "Blocks, columns, modules and styling made in the Microweber editor are removed from this post as soon as you change the text. This cannot be undone here.", ok: "Simplify", danger: true }).then(function (ok) {
            if (!ok) return;
            document.querySelector("#post-body > .note").outerHTML = FW.richText.html({ id: "p-body", label: "Post text", full: true, placeholder: "Start writing" });
            mount();
          });
        },
        menu: function () {
          FW.sheet('<h3>' + esc(FW.val("p-title") || d.title) + '</h3><div class="menu">' + (d.edit_url ? '<button type="button" data-act="site">Edit in the Microweber editor</button>' : "") + '<button type="button" data-act="toggle">' + (d.is_active === false ? "Show on the site" : "Hide from the site") + "</button>" +
            '<button type="button" data-act="copy">Duplicate</button><button type="button" data-act="publish">Publish the site</button><button type="button" class="danger" data-act="del">Delete</button></div>', {
            site: function () { FW.closeSheet(); FW.leaveTo(d.edit_url); },
            publish: function () { FW.closeSheet(); FW.go("#/publish"); },
            copy: function () { FW.closeSheet(); FW.mayLeave().then(function (ok) { if (ok) FW.content.duplicate("posts", d); }); },
            del: function () { FW.closeSheet(); FW.content.remove("posts", d, "#/pages/posts"); },
            toggle: function () {
              FW.closeSheet();
              FW.mayLeave().then(function (ok) {
                if (!ok) return;
                return api("/api/posts/" + id, { method: "PATCH", body: { is_active: d.is_active === false } }).then(function () { toast(d.is_active === false ? "Visible after the next publish" : "Hidden after the next publish"); FW.render(); });
              }).catch(function (e) { toast(e.message, true); });
            }
          });
        }
      });

      var title = document.getElementById("p-title");
      function grow() { title.style.height = "auto"; title.style.height = title.scrollHeight + "px"; }
      function mount() { return FW.richText.mount("p-body", d.body, function (html) { auto.set("body", html); }); }
      grow();
      title.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); if (editor) editor.focus(); } });
      var editor = complex ? null : mount();
    });
  }));
})(window.FW);
</script>
@endverbatim
