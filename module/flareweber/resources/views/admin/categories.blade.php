@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function load(type) { return api("/api/categories?type=" + type).then(function (r) { return Array.isArray(r) ? r : (r.categories || r.data || []); }); }

  /* [{cat, depth}] in tree order; categories with a missing parent end up at the top. */
  function ordered(cats) {
    var out = [], seen = {}, ids = {};
    cats.forEach(function (c) { ids[c.id] = true; });
    (function walk(parent, depth) {
      cats.forEach(function (c) {
        var p = c.parent_id && ids[c.parent_id] ? c.parent_id : null;
        if (String(p) !== String(parent) || seen[c.id]) return;
        seen[c.id] = true;
        out.push({ cat: c, depth: depth });
        walk(c.id, depth + 1);
      });
    })(null, 0);
    return out;
  }
  function options(cats, skip) {
    var below = null; // depth of the skipped category while inside it: nothing can move below itself
    return ordered(cats).filter(function (x) {
      if (below !== null && x.depth > below) return false;
      below = String(x.cat.id) === String(skip) ? x.depth : null;
      return below === null;
    }).map(function (x) { return { value: x.cat.id, label: new Array(x.depth + 1).join("\u00a0\u00a0\u00a0") + x.cat.title }; });
  }
  function boxes(cats, ids) {
    ids = (ids || []).map(String);
    return cats.length ? ordered(cats).map(function (x) {
      return '<div style="padding-left:' + Math.min(x.depth, 4) * 22 + 'px">' + FW.check({ value: x.cat.id, label: x.cat.title, on: ids.indexOf(String(x.cat.id)) >= 0 }) + "</div>";
    }).join("") : '<div class="sub" style="padding:10px 0">No categories yet.</div>';
  }
  /* Checkbox list for the editors. The screen handles data-act="newcat". */
  function picker(cats, ids) {
    return '<div class="pick-list" id="cat-list" role="group" aria-label="Categories">' + boxes(cats, ids) + '</div><button type="button" class="btn soft" data-act="newcat">New category</button>';
  }
  function selected() { return Array.prototype.map.call(document.querySelectorAll("#cat-list input:checked"), function (i) { return Number(i.value); }).sort(function (a, b) { return a - b; }); }
  function addTo(cats, c) {
    var now = selected().concat(c.id), list = document.getElementById("cat-list");
    cats.push(c);
    if (!list) return;
    list.innerHTML = boxes(cats, now);
    list.dispatchEvent(new Event("change", { bubbles: true }));
  }
  function create(type, cats) {
    return FW.prompt({ title: "New category", ok: "Create", fields: [{ name: "title", label: "Name", required: true, maxlength: 120 }]
      .concat(cats.length ? [{ name: "parent", label: "Below", options: [{ value: "", label: "None, top level" }].concat(options(cats)) }] : []) }).then(function (v) {
      if (!v) return null;
      var body = { title: v.title.trim(), type: type };
      if (v.parent) body.parent_id = Number(v.parent);
      return api("/api/categories", { method: "POST", body: body }).then(function (c) {
        toast("Category created");
        return { id: c.id, title: c.title || body.title, slug: c.slug, parent_id: c.parent_id || body.parent_id || null, count: 0 };
      });
    }).catch(function (e) { toast(e.message, true); return null; });
  }
  FW.categories = { load: load, ordered: ordered, options: options, picker: picker, selected: selected, addTo: addTo, create: create };

  /* ---------- screen, shared by products and posts ---------- */

  FW.route(/^#\/shop\/categories(\/(post|product))?$/, FW.requireSite(function (m, site) {
    var type = m[2] || (site.ecommerce ? "product" : "post"), shop = type === "product";
    FW.screen({ title: "Categories", back: shop ? "#/shop" : "#/pages/posts", tab: shop ? "shop" : "pages", right: '<button type="button" class="btn navy small" data-act="add">Add</button>' });
    FW.load(load(type), function (cats) {
      function find(el) { return cats.filter(function (c) { return String(c.id) === el.getAttribute("data-id"); })[0]; }
      var tabs = shop ? FW.shopTabs("categories") : "";
      FW.view(tabs + (site.ecommerce ? '<div class="chips"><a class="chip' + (shop ? " on" : "") + '" href="#/shop/categories/product"' + (shop ? ' aria-current="page"' : "") + '>Products</a><a class="chip' + (shop ? "" : " on") + '" href="#/shop/categories/post"' + (shop ? "" : ' aria-current="page"') + ">Posts</a></div>" : "") +
        (cats.length ? '<div class="card list">' + ordered(cats).map(function (x) {
          return '<div class="li" style="padding-left:' + (15 + Math.min(x.depth, 4) * 20) + 'px"><button type="button" class="grow plain-btn" data-act="edit" data-id="' + esc(x.cat.id) + '"><div class="t wrap2">' + esc(x.cat.title) + '</div><div class="s ellip">' + esc(x.cat.slug || "") + " · " + esc(FW.plural(x.cat.count || 0, type)) + "</div></button>" +
            '<button type="button" class="btn small" data-act="edit" data-id="' + esc(x.cat.id) + '" aria-label="Edit ' + esc(x.cat.title) + '">Edit</button></div>';
        }).join("") + "</div>" : FW.empty("No categories yet", "Group " + type + "s so visitors can browse them.", '<button type="button" class="btn soft" data-act="add">Add a category</button>')), {
        add: function () { create(type, cats).then(function (c) { if (c) FW.render(); }); },
        edit: function (el) {
          var c = find(el);
          FW.sheet("<h3>Edit category</h3>" + '<form data-form="save" novalidate>' + FW.field({ id: "cat-title", label: "Name", value: c.title, maxlength: 120, required: true }) +
            FW.field({ id: "cat-parent", label: "Below", value: c.parent_id || "", options: [{ value: "", label: "None, top level" }].concat(options(cats, c.id)) }) +
            '<div class="btn-row"><button type="button" class="btn danger" data-act="del">Delete</button><button class="btn primary">Save</button></div></form>', {
            save: function (form) {
              var title = FW.val("cat-title"), parent = FW.val("cat-parent");
              if (!title) { toast("The name is required", true); return; }
              var patch = FW.diff({ title: c.title, parent_id: c.parent_id || null }, { title: title, parent_id: parent ? Number(parent) : null });
              if (!Object.keys(patch).length) { FW.closeSheet(); return; }
              var restore = FW.busy(form.querySelector(".primary"));
              api("/api/categories/" + c.id, { method: "PATCH", body: patch }).then(function () { toast("Saved"); FW.render(); }).catch(function (e) { toast(e.message, true); restore(); });
            },
            del: function () {
              FW.confirm({ title: "Delete " + c.title + "?", text: "The " + type + "s in it are kept, they only lose this category.", ok: "Delete", danger: true }).then(function (ok) {
                if (ok) api("/api/categories/" + c.id, { method: "DELETE" }).then(function () { toast("Deleted"); FW.render(); }).catch(function (e) { toast(e.message, true); });
              });
            }
          });
        }
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
