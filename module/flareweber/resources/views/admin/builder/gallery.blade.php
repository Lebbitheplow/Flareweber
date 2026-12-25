@verbatim
<script>
/* Galleries with live pictures: sections to add, other layouts, templates for new pages. */
(function (FW) {
  "use strict";
  var B = FW.builder, esc = FW.esc, uid = 0;

  var GROUPS = [["popular", "Popular"], ["hero", "Page start"], ["content", "Text and photo"], ["features", "Highlights"], ["services", "Services and prices"], ["gallery", "Photos"], ["cta", "Call to action"], ["contact", "Contact and forms"], ["testimonials", "Reviews"], ["shop", "Shop"], ["blog", "Blog"], ["events", "Events"], ["pricing", "Plans"], ["faq", "Questions"], ["team", "Team"], ["stats", "Numbers"], ["logos", "Logos"], ["media", "Video and more"]];
  var POPULAR = ["hero-split", "hero-cover", "content-image", "features-cards", "services-cards", "gallery-grid", "content-checks", "testimonials-cards", "cta-center", "faq-list", "contact-split", "team-grid", "services-hours", "contact-map", "media-video", "events-list"];

  function card(id, name, sub) {
    return '<button type="button" class="fwb-card" data-act="pick" data-id="' + esc(id) + '"><span class="fwb-thumb"></span><b>' + esc(name) + "</b>" + (sub ? "<small>" + esc(sub) + "</small>" : "") + "</button>";
  }
  function draw(box, make, o) {
    box.querySelectorAll("[data-act=pick] .fwb-thumb").forEach(function (t) {
      var id = t.parentNode.getAttribute("data-id");
      B.thumb(t, function () { return make(id); }, B.ed() ? B.ed().design : B.lib().design, o || { max: 330, min: 90 });
    });
  }
  function example(def, item) {
    var l = B.lib(), o = B.opts({ data: Object.assign({}, l.samples, { listing: B.listing(def.only, null) }), edit: false });
    o.first = false;
    return FWB.section(def, item, o);
  }

  B.pickSection = function () {
    return new Promise(function (resolve) {
      var n = ++uid, ed = B.ed(), site = FW.state.site, group = ed.doc.sections.length ? "popular" : "hero", q = "", all = B.lib().sections.filter(function (d) { return !d.only || d.only === ed.kind; });
      var groups = GROUPS.filter(function (g) { return g[0] === "popular" || all.some(function (d) { return d.category === g[0]; }); });
      FW.sheet('<div class="fwb-galhead"><h3>Add a section</h3><input type="search" data-input="q" placeholder="Search, for example opening hours" aria-label="Search sections"><div class="chips scroll" id="gs-c-' + n + '"></div></div><div id="gs-' + n + '"></div>', {
        q: function (el) { q = el.value.trim().toLowerCase(); show(); },
        group: function (el) { group = el.getAttribute("data-id"); q = ""; var i = el.closest(".sheet").querySelector("input"); i.value = ""; show(); el.closest(".sheet").scrollTop = 0; },
        pick: function (el) { resolve(el.getAttribute("data-id")); FW.closeSheet(); }
      }, { stack: true, wide: true, full: true, onClose: function () { resolve(null); } });
      function show() {
        var box = document.getElementById("gs-" + n), chips = document.getElementById("gs-c-" + n);
        chips.innerHTML = groups.map(function (g) { return '<button type="button" class="chip' + (!q && g[0] === group ? " on" : "") + '" data-act="group" data-id="' + g[0] + '" aria-pressed="' + (!q && g[0] === group) + '">' + g[1] + "</button>"; }).join("");
        var label = {}; GROUPS.forEach(function (g) { label[g[0]] = g[1].toLowerCase(); });
        var list = q ? all.filter(function (d) { var t = " " + (d.name + " " + d.tags + " " + label[d.category]).toLowerCase(); return q.split(/\s+/).every(function (w) { return t.indexOf(w) >= 0; }); })
          : (group === "popular" ? POPULAR.map(function (id) { return B.lib().defs[id]; }).filter(Boolean) : all.filter(function (d) { return d.category === group; }));
        box.innerHTML = list.length ? (group === "shop" && !q && site && !site.ecommerce ? FW.note("info", "Your shop is switched off", 'Visitors can look at products but not buy them yet. Switch it on in <a href="#/more">More</a>.') : "") + '<div class="fwb-cards">' + list.map(function (d) { return card(d.id, d.name); }).join("") + "</div>" : FW.empty("Nothing matches", "Try another word, or pick a group above.");
        draw(box, function (id) { var d = B.lib().defs[id]; return example(d, { id: "x", props: {}, style: {} }); });
      }
      show();
    });
  };

  /* Every layout of the same kind, drawn with the section's own words and photos. */
  B.pickLayout = function (item) {
    return new Promise(function (resolve) {
      var n = ++uid, d = B.lib().defs[item.type], near = B.lib().sections.filter(function (x) { return x.category === d.category && (!x.only || x.only === B.ed().kind) && !!x.form === !!d.form; });
      if (d.category === "features") near = near.concat(["content-steps", "content-rows", "content-facts"].map(function (id) { return B.lib().defs[id]; }));
      if (d.category === "pricing") near = near.concat([B.lib().defs["services-prices"]]);
      FW.sheet('<h3>Change the layout</h3><div class="sub">Your words and photos move along. What a layout has no room for comes back when you switch again.</div><div id="gl-' + n + '"><div class="fwb-cards">' + near.map(function (x) { return card(x.id, x.name, x.id === d.id ? "Now" : ""); }).join("") + "</div></div>",
        { pick: function (el) { var id = el.getAttribute("data-id"); resolve(id === d.id ? null : id); FW.closeSheet(); } }, { stack: true, wide: true, full: true, onClose: function () { resolve(null); } });
      draw(document.getElementById("gl-" + n), function (id) { return example(B.lib().defs[id], id === d.id ? item : B.relayout(item, id)); });
    });
  };

  /* A new page: pick a template, give it a name. Resolves the new page or null. */
  B.newPage = function () {
    return B.load().then(function () { return new Promise(function (resolve) {
      var n = ++uid, pages = B.lib().pages, made = null;
      FW.sheet('<h3>New page</h3><div class="sub">Pick one to start from. Everything can be changed later.</div><div id="gp-' + n + '"><div class="fwb-cards tall">' + pages.map(function (p) { return card(p.id, p.name, p.description); }).join("") + "</div></div>", {
        pick: function (el) {
          var t = pages.filter(function (p) { return p.id === el.getAttribute("data-id"); })[0];
          FW.prompt({ title: "Name of the page", stack: true, ok: "Create page", text: "It shows in the menu and in search results.", fields: [{ name: "title", label: "Name", value: t.id === "empty" ? "" : t.title, required: true, maxlength: 190, placeholder: "About us" }] }).then(function (v) {
            if (!v) return;
            return FW.api("/api/builder/pages", { method: "POST", body: { title: v.title.trim(), template: t.id, in_menu: t.menu !== false } }).then(function (page) { made = page; FW.closeSheet(); });
          }).catch(function (e) { FW.toast(e.message, true); });
        }
      }, { stack: true, wide: true, full: true, onClose: function () { resolve(made); } });
      draw(document.getElementById("gp-" + n), function (id) {
        var t = pages.filter(function (p) { return p.id === id; })[0], l = B.lib();
        return t.sections.length ? B.sections({ sections: JSON.parse(JSON.stringify(t.sections).split("{name}").join(l.name.replace(/["\\]/g, ""))) }, B.opts({ data: Object.assign({}, l.samples, { listing: B.listing(t.kind, null) }) })) : '<div style="height:900px"></div>';
      }, {});
    }); }).catch(function (e) { FW.toast(e.message, true); return null; });
  };

  /* All pages, to jump to another one. */
  B.switchPage = function () {
    B.pages().then(function (list) {
      var now = B.ed() ? B.ed().page.id : 0;
      function row(x) {
        var p = x.p;
        return '<button type="button" class="li tap" data-act="go" data-id="' + esc(p.id) + '"' + (p.id === now ? ' aria-current="page"' : "") + ">" + new Array(Math.min(x.depth, 4) + 1).join('<span class="tree-indent"></span>') + '<span class="icon-box' + (p.id === now ? " blue" : "") + '">' + B.icon(p.is_home ? "house" : "file-text") + '</span><span class="grow"><span class="t ellip">' + esc(p.title) + '</span><span class="s ellip">' + esc(FW.content.pathOf(p.url)) + "</span></span></button>";
      }
      var shown = list.filter(function (x) { return x.p.is_active !== false; }), hidden = list.filter(function (x) { return x.p.is_active === false; });
      FW.sheet('<h3>Pages</h3><div class="card list">' + shown.map(row).join("") + "</div>" + (hidden.length ? '<details class="fwb-hid"><summary>' + FW.plural(hidden.length, "hidden page") + '</summary><div class="card list">' + hidden.map(row).join("") + "</div></details>" : "") + '<div class="stack tight mt12"><button type="button" class="btn primary block" data-act="add">' + B.icon("plus") + 'New page</button><a class="btn block" href="#/pages">Manage pages</a><a class="btn block" href="#/menus">Edit the menu</a></div>', {
        go: function (el) { FW.closeSheet(); FW.go("#/builder/" + el.getAttribute("data-id")); },
        add: function () { FW.closeSheet(); B.newPage().then(function (p) { if (p) FW.go("#/builder/" + p.id); }); }
      });
    }).catch(function (e) { FW.toast(e.message, true); });
  };
})(window.FW);
</script>
@endverbatim
