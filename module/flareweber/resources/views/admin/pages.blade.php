@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function flatten(tree, depth, out) {
    (tree || []).forEach(function (n) {
      out.push({ node: n, depth: depth });
      if (n.children && n.children.length) flatten(n.children, depth + 1, out);
    });
    return out;
  }
  function pathOf(url) {
    try { var u = new URL(url, location.origin); return u.pathname === "/" ? "/" : u.pathname.replace(/\/$/, ""); } catch (e) { return url || ""; }
  }
  function listOf(r, key) { return Array.isArray(r) ? r : (r[key] || r.data || []); }

  /* Shared with the page settings, post editor and menu screens. */
  FW.content = {
    pathOf: pathOf,
    tree: function (kind) { return api("/api/" + kind).then(function (r) { return listOf(r, kind); }); },
    flatten: function (tree) { return flatten(tree, 0, []); },
    duplicate: function (res, p) {
      return api("/api/" + res + "/" + p.id + "/duplicate", { method: "POST" }).then(function (r) {
        toast("Copy created");
        if (r && r.id) FW.go((res === "products" ? "#/shop/products/" : "#/" + res + "/") + r.id); else FW.render();
      }).catch(function (e) { toast(e.message, true); });
    },
    remove: function (res, p, back) {
      return FW.confirm({ title: "Delete " + (p.title || "this item") + "?", text: "It moves to the Microweber trash and disappears from the site on the next publish." + (p.children && p.children.length ? " Pages below it move up one level." : ""), ok: "Delete", danger: true }).then(function (ok) {
        if (!ok) return;
        return api("/api/" + res + "/" + p.id, { method: "DELETE" }).then(function () { toast("Deleted"); FW.guard = null; if (back) FW.go(back); else FW.render(); }).catch(function (e) { toast(e.message, true); });
      });
    }
  };

  function row(item) {
    var p = item.node, indent = "";
    for (var i = 0; i < Math.min(item.depth, 5); i++) indent += '<span class="tree-indent"></span>';
    return '<div class="li">' + indent + '<button type="button" class="grow plain-btn tap" data-act="open" data-id="' + esc(p.id) + '">' +
      '<div class="t wrap2">' + esc(p.title || "(untitled)") + (p.is_home ? ' <span class="pill blue">Home page</span>' : "") + (p.is_active === false ? ' <span class="pill grey">Hidden</span>' : "") + "</div>" +
      '<div class="s ellip">' + esc(pathOf(p.url)) + (p.updated_at ? " · " + esc(FW.ago(p.updated_at)) : "") + "</div></button>" +
      '<button type="button" class="btn icon" data-act="menu" data-id="' + esc(p.id) + '" aria-label="Actions for ' + esc(p.title || "untitled") + '"><span class="dots"><i></i><i></i><i></i></span></button></div>';
  }

  FW.route(/^#\/pages(\/(posts|drafts))?$/, FW.requireSite(function (m) {
    var tab = m[2] || "pages", res = tab === "posts" ? "posts" : "pages";
    FW.screen({ title: tab === "posts" ? "Posts" : (tab === "drafts" ? "Drafts" : "Pages"), back: "#/home", tab: "pages",
      right: tab === "drafts" ? "" : '<button type="button" class="btn navy small" data-act="add">' + (tab === "posts" ? "Add post" : "Add page") + "</button>" });

    FW.load(Promise.all([FW.content.tree("pages"), FW.content.tree("posts")]), function (r) {
      var pageTree = r[0], pages = flatten(pageTree, 0, []), posts = flatten(r[1], 0, []);
      var drafts = pages.concat(posts).filter(function (i) { return i.node.is_active === false; }).map(function (i) { return { node: i.node, depth: 0 }; });
      var list = tab === "posts" ? posts : (tab === "drafts" ? drafts : pages);
      var all = {}, q = "";
      pages.concat(posts).forEach(function (i) { all[String(i.node.id)] = i.node; });
      function kind(p) { return p.content_type === "post" ? "posts" : "pages"; }
      function tabLink(id, href, label, n) { return '<a href="' + href + '"' + (tab === id ? ' class="on" aria-current="page"' : "") + ">" + label + "<b>" + n + "</b></a>"; }

      function body() {
        var hits = q ? list.filter(function (i) { return (i.node.title || "").toLowerCase().indexOf(q) >= 0; }).map(function (i) { return { node: i.node, depth: 0 }; }) : list;
        if (hits.length) return '<div class="card list">' + hits.map(row).join("") + "</div>";
        if (q) return FW.empty("Nothing matches", "Try another title.");
        return FW.empty(tab === "drafts" ? "No drafts" : "Nothing here yet", tab === "drafts" ? "Hidden pages and posts show up here." : "Create your first " + (tab === "posts" ? "post" : "page") + " to get started.");
      }
      function open(p) { if (kind(p) === "posts") FW.go("#/posts/" + p.id); else FW.go("#/builder/" + p.id); }

      FW.view('<div class="tabs">' + tabLink("pages", "#/pages", "Pages", pages.length) + tabLink("posts", "#/pages/posts", "Posts", posts.length) + tabLink("drafts", "#/pages/drafts", "Drafts", drafts.length) + '<a href="#/menus">Menus</a></div>' +
        '<div class="tools">' + (list.length > 5 ? '<input type="search" data-input="q" placeholder="Search titles" aria-label="Search titles">' : "") +
          (tab === "pages" && pages.length > 1 ? '<button type="button" class="btn soft" data-act="reorder">Reorder</button>' : "") +
          (tab === "posts" ? '<a class="btn soft" href="#/shop/categories/post">Categories</a>' : "") + "</div>" +
        '<div id="page-list">' + body() + "</div>" +
        '<div class="sub mt12">' + (tab === "posts" ? "Tap a post to write. " : (tab === "pages" ? "Tap a page to edit it. " : "")) + "The menu on each row has settings, duplicate, hide and delete.</div>", {
        q: function (el) { q = el.value.trim().toLowerCase(); document.getElementById("page-list").innerHTML = body(); },
        open: function (el) { var p = all[el.getAttribute("data-id")]; if (p) open(p); },
        add: function () { if (res === "posts") addPost(); else FW.builder.newPage().then(function (p) { if (p) FW.go("#/builder/" + p.id); }); },
        reorder: function () { FW.go("#/pages/reorder"); },
        menu: function (el) {
          var p = all[el.getAttribute("data-id")];
          if (!p) return;
          var k = kind(p), url = FW.safeUrl(p.url);
          FW.sheet("<h3>" + esc(p.title || "(untitled)") + '</h3><div class="sub mono">' + esc(pathOf(p.url)) + '</div><div class="menu">' +
            (k === "posts" ? '<button type="button" data-act="write">Write</button>' : "") +
            (k === "pages" ? '<button type="button" data-act="edit">Edit</button>' : "") +
            '<button type="button" data-act="settings">' + (k === "posts" ? "Post settings" : "Page settings") + "</button>" +
            (url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener" data-follow>View here before publishing</a>' : "") +
            '<button type="button" data-act="copy">Duplicate</button>' +
            (p.is_home ? "" : '<button type="button" data-act="toggle">' + (p.is_active === false ? "Show on the site" : "Hide from the site") + '</button><button type="button" class="danger" data-act="del">Delete</button>') + "</div>" +
            (p.is_home ? '<div class="help">The home page cannot be hidden or deleted. Make another page the home page first.</div>' : ""), {
            write: function () { FW.go("#/posts/" + p.id); },
            settings: function () { FW.go(k === "posts" ? "#/posts/" + p.id + "/settings" : "#/pages/" + p.id); },
            edit: function () { FW.go("#/builder/" + p.id); },
            copy: function () { FW.closeSheet(); FW.content.duplicate(k, p); },
            toggle: function () {
              FW.closeSheet();
              api("/api/" + k + "/" + p.id, { method: "PATCH", body: { is_active: p.is_active === false } })
                .then(function () { toast(p.is_active === false ? "Visible after the next publish" : "Hidden after the next publish"); FW.render(); })
                .catch(function (e) { toast(e.message, true); });
            },
            del: function () { FW.closeSheet(); FW.content.remove(k, p); }
          });
        }
      });
    });
  }));

  function addPost() {
    FW.prompt({ title: "New post", ok: "Create", fields: [{ name: "title", label: "Title", required: true, maxlength: 190, placeholder: "Six ferns that survive a dark flat" }] }).then(function (v) {
      if (!v) return;
      return api("/api/posts", { method: "POST", body: { title: v.title.trim() } }).then(function (r) { toast("Created"); FW.go("#/posts/" + r.id); });
    }).catch(function (e) { toast(e.message, true); });
  }

  /* ---------- reorder: every group of siblings sorts on its own ---------- */

  function sortItem(n, i, group) {
    return '<div data-sort-id="' + esc(n.id) + '" data-sort-name="' + esc(n.title) + '"><div class="sort-row"><div class="grow"><div class="t wrap2">' + esc(n.title || "(untitled)") + '</div><div class="s ellip">' + esc(pathOf(n.url)) + "</div></div>" +
      FW.sortButtons(n.id, n.title || "untitled", i, group.length) + "</div>" + sortGroup(n.children || []) + "</div>";
  }
  function sortGroup(nodes) { return '<div class="sort-group" data-sort-group>' + nodes.map(sortItem).join("") + "</div>"; }

  FW.route(/^#\/pages\/reorder$/, FW.requireSite(function () {
    FW.screen({ title: "Reorder pages", back: "#/pages", tab: "pages", right: '<a class="btn navy small" href="#/pages">Done</a>' });
    FW.load(FW.content.tree("pages"), function (tree) {
      FW.view('<div class="card list" id="sorter">' + sortGroup(tree) + '</div><div class="sub mt12">Use the arrows, or drag a page by its handle. Pages below it move along. Each move is saved right away. To move a page below another one, change its parent in the page settings.</div>');
      var last = Promise.resolve();
      FW.sortable(document.getElementById("sorter"), function (ids) {
        last = last.catch(function () {}).then(function () { return api("/api/pages/reorder", { method: "POST", body: { ids: ids.map(Number) } }); })
          .then(function () { toast("Order saved"); }, function (e) { toast(e.message, true); FW.render(); });
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
