@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function slugify(v) {
    var s = String(v || "").trim().toLowerCase();
    if (s.normalize) s = s.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
    return s.replace(/[^\p{L}\p{N}\-_]+/gu, "-").replace(/-{2,}/g, "-").replace(/^-|-$/g, "");
  }
  FW.slugify = slugify;

  /* Address field with the redirect warning; the screen adds the input handler "slug". */
  FW.slugField = function (id, value, disabled) {
    return FW.field({ id: id, label: "Address (slug)", value: value, input: "slug", autocapitalize: "none", spellcheck: "false", disabled: disabled, help: disabled ? "The home page always lives at /." : "Lower case words joined by dashes." }) +
      '<div id="' + id + '-warn" class="slug-warn" aria-live="polite"></div>';
  };
  FW.slugWarning = function (id, original) {
    var now = slugify(FW.val(id)), el = document.getElementById(id + "-warn");
    if (el) el.innerHTML = now && now !== original ? FW.note("warn", "The address changes to /" + now, 'If this was already published, a redirect from the old address is added for you. Links and search results keep working. See <a href="#/redirects">Redirects</a>.') : "";
  };
  FW.seoCard = function (d, o) {
    return '<div class="card"><h2 class="mb10">Search engines</h2>' +
      FW.field({ id: "c-meta-title", label: "SEO title", value: d.meta_title, placeholder: d.title, maxlength: 190, help: "Shown as the headline in search results. Empty uses the title." }) +
      (o && o.noDescription ? "" : FW.field({ id: "c-desc", label: "SEO description", type: "textarea", rows: 3, value: d.description, maxlength: 500, help: "One or two sentences, about 155 characters." })) +
      FW.field({ id: "c-meta-kw", label: "Keywords", value: d.meta_keywords, placeholder: "ferns, house plants", help: "Separated by commas. Most search engines ignore these." }) + "</div>";
  };

  function parentOptions(tree, selfId) {
    var out = [{ value: "", label: "None, top level" }];
    (function walk(nodes, depth) {
      nodes.forEach(function (n) {
        if (String(n.id) === String(selfId)) return; // never below itself or its own children
        out.push({ value: n.id, label: new Array(depth + 1).join("\u00a0\u00a0\u00a0") + (n.title || "(untitled)") });
        walk(n.children || [], depth + 1);
      });
    })(tree, 0);
    return out;
  }

  /* ---------- settings of one page or post ---------- */

  FW.route(/^#\/(pages)\/(\d+)$|^#\/(posts)\/(\d+)\/settings$/, FW.requireSite(function (m) {
    var res = m[1] || m[3], id = m[2] || m[4], post = res === "posts";
    var back = post ? "#/posts/" + id : "#/pages";
    FW.screen({ title: post ? "Post settings" : "Page settings", back: back, nav: false, right: '<button type="button" class="btn icon" data-act="menu" aria-label="More actions"><span class="dots"><i></i><i></i><i></i></span></button>' });

    FW.load(Promise.all([api("/api/" + res + "/" + id), post ? FW.categories.load("post") : FW.content.tree("pages")]), function (r) {
      var d = r[0], cats = post ? r[1] : null, cover = d.image || null;
      FW.setSub(d.title);

      FW.view('<form data-form="save" id="settings-form" novalidate><div class="cols two"><div class="stack">' +
        '<div class="card">' + FW.field({ id: "c-title", label: "Title", value: d.title, maxlength: 190, required: true }) + FW.slugField("c-slug", d.slug, !!d.is_home) +
          (post ? "" : FW.field({ id: "c-parent", label: "Below page", value: d.parent_id || "", options: parentOptions(r[1], id), help: "Menus and addresses can follow this structure." })) + "</div>" +
        '<div class="card">' + FW.toggle({ id: "c-active", title: "Visible on the site", sub: d.is_home ? "The home page is always visible" : "Hidden content is left out of the next publish", on: d.is_active !== false, disabled: !!d.is_home }) +
          (post ? "" : FW.toggle({ id: "c-home", title: "Home page", sub: d.is_home ? "To change this, open another page and make it the home page" : "Replaces the current home page", on: !!d.is_home, disabled: !!d.is_home })) + "</div>" +
        (post ? '<div class="card"><h2 class="mb10">Cover image</h2><div id="cover"></div></div>' : "") +
        "</div><div class=\"stack\">" +
        (post ? '<div class="card">' + FW.field({ id: "c-desc", label: "Excerpt", type: "textarea", rows: 3, value: d.description, maxlength: 500, help: "Shown in lists of posts and used as the description in search results." }) + "</div>" +
          '<div class="card"><h2>Categories</h2>' + FW.categories.picker(cats, d.category_ids || []) + "</div>" : "") +
        FW.seoCard(d, { noDescription: post }) + "</div></div>" + FW.saveBar("Save settings") + "</form>", {
        save: function () { form.save(); },
        slug: function () { FW.slugWarning("c-slug", d.slug); },
        cover: function () { FW.pickMedia({ images: true }).then(function (f) { if (f) setCover(f.url); }); },
        uncover: function () {
          api("/api/posts/" + id, { method: "PATCH", body: { image: null } }).then(function () { cover = null; drawCover(); toast("Cover image removed"); }).catch(function (e) { toast(e.message, true); });
        },
        newcat: function () { FW.categories.create("post", cats).then(function (c) { if (c) FW.categories.addTo(cats, c); }); },
        menu: function () {
          FW.sheet('<h3>' + esc(d.title) + '</h3><div class="menu"><button type="button" data-act="edit">' + (post ? "Write" : "Edit the page") + '</button><button type="button" data-act="copy">Duplicate</button>' +
            (d.is_home ? "" : '<button type="button" class="danger" data-act="del">Delete</button>') + "</div>", {
            edit: function () { FW.closeSheet(); FW.go((post ? "#/posts/" : "#/builder/") + d.id); },
            copy: function () { FW.closeSheet(); FW.mayLeave().then(function (ok) { if (ok) FW.content.duplicate(res, d); }); },
            del: function () { FW.closeSheet(); FW.content.remove(res, d, post ? "#/pages/posts" : "#/pages"); }
          });
        }
      });
      if (post) drawCover();

      function drawCover() {
        var box = document.getElementById("cover"), url = FW.safeUrl(cover);
        if (box) box.innerHTML = (url ? '<div class="cover mb10"><img src="' + esc(url) + '" alt="Current cover image"></div>' : '<div class="sub mb10">Shown on top of the post and in lists.</div>') +
          '<div class="btn-row"><button type="button" class="btn" data-act="cover">' + (url ? "Replace" : "Choose image") + "</button>" + (url ? '<button type="button" class="btn danger" data-act="uncover">Remove</button>' : "") + "</div>";
      }
      function setCover(url) {
        var here = FW.alive();
        api("/api/posts/" + id + "/image", { method: "POST", body: { url: relative(url) } }).then(function (x) { if (!here()) return; cover = (x && (x.image || x.url)) || url; drawCover(); toast("Cover image saved"); }).catch(function (e) { toast(e.message, true); });
      }
      function read() {
        var v = { title: FW.val("c-title"), meta_title: FW.val("c-meta-title"), description: FW.val("c-desc"), meta_keywords: FW.val("c-meta-kw") };
        if (!d.is_home) { v.slug = slugify(FW.val("c-slug")); v.is_active = FW.on("c-active"); }
        if (post) v.category_ids = FW.categories.selected();
        else { v.parent_id = FW.val("c-parent") ? Number(FW.val("c-parent")) : null; if (!d.is_home) v.is_home = FW.on("c-home"); }
        return v;
      }
      var form = FW.trackForm(document.getElementById("settings-form"), {
        read: read,
        check: function (v) { return !v.title ? "The title is required" : (!d.is_home && !v.slug ? "The address is required" : (v.is_home && !v.is_active ? "The home page has to be visible" : "")); },
        send: function (patch) { return api("/api/" + res + "/" + id, { method: "PATCH", body: patch }); },
        after: function (x, patch) {
          toast(x && x.redirect_added ? "Saved. The old address now redirects here." : "Saved");
          if (patch.is_home) { FW.render(); return; }
          if (patch.slug !== undefined) d.slug = (x && x.slug) || patch.slug;
          document.getElementById("c-slug").value = d.slug || ""; FW.slugWarning("c-slug", d.slug); form.rebase();
          FW.setSub(FW.val("c-title"));
        }
      });
    });
  }));

  /* The API takes media paths, not absolute addresses. */
  function relative(url) {
    try { var u = new URL(url, location.origin); return u.origin === location.origin || /^\/userfiles\//.test(u.pathname) ? u.pathname : url; } catch (e) { return url; }
  }
  FW.mediaPath = relative;
})(window.FW);
</script>
@endverbatim
