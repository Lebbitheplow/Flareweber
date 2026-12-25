@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* Microweber names menus "header_menu"; show "Header menu". */
  function menuName(n) { n = String(n || "Menu").replace(/_/g, " "); return n.charAt(0).toUpperCase() + n.slice(1); }

  FW.route(/^#\/menus(\/(\d+))?$/, FW.requireSite(function (m) {
    FW.screen({ title: "Menus", back: "#/pages", tab: "pages", right: '<button type="button" class="btn navy small" data-act="add">Add item</button>' });

    FW.load(Promise.all([api("/api/menus"), FW.content.tree("pages").catch(function () { return []; }), FW.content.tree("posts").catch(function () { return []; })]), function (r) {
      var menus = Array.isArray(r[0]) ? r[0] : (r[0].menus || r[0].data || []);
      var pages = FW.content.flatten(r[1]), posts = FW.content.flatten(r[2]), content = {}, items = {};
      pages.concat(posts).forEach(function (i) { content[i.node.id] = i.node; });
      if (!menus.length) { FW.view(FW.empty("No menus yet", "Every starter site comes with a menu at the top and one at the bottom.", '<a class="btn soft" href="#/templates">See the starter sites</a>')); return; }
      var menu = menus.filter(function (x) { return String(x.id) === m[2]; })[0] || menus[0];

      (function index(list, parent) { (list || []).forEach(function (i) { items[i.id] = { item: i, parent: parent, siblings: list }; index(i.children, i); }); })(menu.items, null);

      function target(i) {
        if (i.content_id) return content[i.content_id] ? "Page: " + content[i.content_id].title : "Page";
        return "Link: " + (i.url || "none");
      }
      function row(i, n, list) {
        return '<div data-sort-id="' + esc(i.id) + '" data-sort-name="' + esc(i.title) + '"><div class="sort-row"><button type="button" class="grow plain-btn" data-act="edit" data-id="' + esc(i.id) + '" style="min-height:44px"><div class="t wrap2">' + esc(i.title || "(untitled)") + '</div><div class="s ellip">' + esc(target(i)) + "</div></button>" +
          FW.sortButtons(i.id, i.title || "item", n, list.length) + "</div>" + group(i.children || []) + "</div>";
      }
      function group(list) { return '<div class="sort-group" data-sort-group>' + list.map(row).join("") + "</div>"; }
      function done(msg) { return function () { toast(msg); FW.render(); }; }
      function fail(e) { toast(e.message, true); }

      FW.view((menus.length > 1 ? '<div class="chips">' + menus.map(function (x) { return '<a class="chip' + (x === menu ? " on" : "") + '" href="#/menus/' + esc(x.id) + '"' + (x === menu ? ' aria-current="page"' : "") + ">" + esc(menuName(x.name)) + "</a>"; }).join("") + "</div>" : '<div class="eyebrow-mono">' + esc(menuName(menu.name)) + "</div>") +
        ((menu.items || []).length ? '<div class="card list" id="sorter">' + group(menu.items) + '</div><div class="sub mt12">Tap an item to rename it, change where it points or put it below another item. Move items with the arrows or by the handle. Changes go live with the next publish.</div>'
          : FW.empty("This menu is empty", "Add pages or links for visitors to navigate with.", '<button type="button" class="btn soft" data-act="add">Add an item</button>')), {
        add: function () { itemSheet(null); },
        edit: function (el) { itemSheet(items[el.getAttribute("data-id")]); }
      });
      var sorter = document.getElementById("sorter");
      if (sorter) FW.sortable(sorter, function (ids) {
        api("/api/menus/" + menu.id + "/reorder", { method: "POST", body: { ids: ids.map(Number) } }).then(function () { toast("Order saved"); }, function (e) { fail(e); FW.render(); });
      });

      function itemSheet(entry) {
        var i = entry && entry.item, custom = i ? !i.content_id : false;
        var parents = [{ value: "", label: "None, top level" }];
        (function walk(list, depth) {
          (list || []).forEach(function (x) { if (x === i) return; parents.push({ value: x.id, label: new Array(depth + 1).join("\u00a0\u00a0\u00a0") + x.title }); walk(x.children, depth + 1); });
        })(menu.items, 0);
        var pageOptions = [{ value: "", label: "Choose a page" }].concat(pages.map(function (p) { return { value: p.node.id, label: new Array(p.depth + 1).join("\u00a0\u00a0\u00a0") + p.node.title }; }))
          .concat(posts.map(function (p) { return { value: p.node.id, label: "Post: " + p.node.title }; }));

        FW.sheet("<h3>" + (i ? "Edit menu item" : "Add menu item") + '</h3><form data-form="save" novalidate>' +
          (i ? "" : '<div class="chips" role="group" aria-label="Type"><button type="button" class="chip on" aria-pressed="true" data-act="kind" data-id="page">Page</button><button type="button" class="chip" aria-pressed="false" data-act="kind" data-id="link">Custom link</button></div>' +
            '<div id="mi-page-box">' + FW.field({ id: "mi-page", label: "Page", options: pageOptions }) + "</div>") +
          '<div id="mi-url-box"' + (custom ? "" : " hidden") + ">" + FW.field({ id: "mi-url", label: "Address", value: custom ? i.url : "", placeholder: "https://example.com or /about", autocapitalize: "none", inputmode: "url" }) + "</div>" +
          (i && !custom ? '<div class="field"><span class="lbl">Points to</span>' + esc(target(i)) + "</div>" : "") +
          FW.field({ id: "mi-title", label: "Label", value: i ? i.title : "", maxlength: 120, help: i ? "" : "Empty uses the page title." }) +
          (parents.length > 1 ? FW.field({ id: "mi-parent", label: "Below item", value: entry && entry.parent ? entry.parent.id : "", options: parents, help: "Items below another one show up as a submenu." }) : "") +
          '<div class="err" id="mi-err" role="alert"></div><div class="btn-row">' + (i ? '<button type="button" class="btn danger" data-act="del">Delete</button>' : "") + '<button class="btn primary">' + (i ? "Save" : "Add") + "</button></div></form>", {
          kind: function (el) {
            custom = el.getAttribute("data-id") === "link";
            el.parentNode.querySelectorAll(".chip").forEach(function (c) { c.className = "chip" + (c === el ? " on" : ""); c.setAttribute("aria-pressed", c === el); });
            document.getElementById("mi-url-box").hidden = !custom; document.getElementById("mi-page-box").hidden = custom;
          },
          save: function (form) {
            var title = FW.val("mi-title"), url = FW.richText.normalUrl(FW.val("mi-url")), parent = FW.val("mi-parent") ? Number(FW.val("mi-parent")) : null, body, req, err = "";
            if (custom && !(FW.safeUrl(url) || /^#[\w-]*$/.test(url))) err = "Use a web address, an email address or a path that starts with /";
            if (custom && !title) err = "A custom link needs a label";
            if (!i && !custom && !FW.val("mi-page")) err = "Choose a page";
            if (i && !title) err = "The label is required";
            document.getElementById("mi-err").textContent = err;
            if (err) return;
            if (i) {
              body = FW.diff({ title: i.title, url: custom ? i.url : undefined, parent_id: entry.parent ? entry.parent.id : null }, { title: title, url: custom ? url : undefined, parent_id: parent });
              if (!Object.keys(body).length) { FW.closeSheet(); return; }
              req = api("/api/menus/items/" + i.id, { method: "PATCH", body: body });
            } else {
              body = custom ? { title: title, url: url } : { content_id: Number(FW.val("mi-page")) };
              if (!custom && title) body.title = title;
              if (parent) body.parent_id = parent;
              req = api("/api/menus/" + menu.id + "/items", { method: "POST", body: body });
            }
            var restore = FW.busy(form.querySelector(".primary"));
            req.then(done(i ? "Saved" : "Added")).catch(function (e) { fail(e); restore(); });
          },
          del: function () {
            FW.confirm({ title: "Delete " + (i.title || "this item") + "?", text: "Only the menu item goes away, the page stays." + ((i.children || []).length ? " Items below it are deleted too." : ""), ok: "Delete", danger: true }).then(function (ok) {
              if (ok) api("/api/menus/items/" + i.id, { method: "DELETE" }).then(done("Deleted")).catch(fail);
            });
          }
        });
      }
    });
  }));
})(window.FW);
</script>
@endverbatim
