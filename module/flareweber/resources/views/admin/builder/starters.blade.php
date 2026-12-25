@verbatim
<script>
/* Starter sites: a gallery, a preview to click through, and the start of a new site. */
(function (FW) {
  "use strict";
  var B = FW.builder, esc = FW.esc, api = FW.api, list = null, ownPages = 0;
  var name = "", chosen = {}; // what people picked, kept while they look around

  function load() {
    return Promise.all([B.load(), api("/api/builder/templates")]).then(function (r) { list = r[1].templates; ownPages = r[1].own_pages; return list; });
  }
  function find(id) { return list.filter(function (t) { return t.id === id; })[0]; }
  function fill(t, sections) { return JSON.parse(JSON.stringify(sections).split("{name}").join((name || "Your name").replace(/["\\]/g, ""))); }
  function menuOf(t, slug, key) {
    return t.pages.filter(function (p) { return key === "footer" && p.footer !== undefined ? p.footer : p.menu !== false; }).map(function (p) { return { title: p.label || p.title, url: "#p=" + p.slug, current: p.slug === slug, sub: null }; });
  }
  /* A page of a starter site, with header and footer, as html. */
  function html(t, slug, design) {
    var page = t.pages.filter(function (p) { return p.slug === slug; })[0] || t.pages[0], links = {}, l = B.lib();
    t.pages.forEach(function (p) { links[p.slug] = "#p=" + p.slug; });
    var o = B.opts({ links: links, data: Object.assign({}, l.samples, { listing: B.listing(page.kind, null) }) }), title = name || "Your name";
    return B.header(design, title, menuOf(t, page.slug), o) + '<main id="main">' + B.sections({ sections: fill(t, page.sections).map(function (s, i) { return Object.assign({ id: "x" + i, style: {} }, s); }) }, o) + "</main>" + B.footer(design, title, menuOf(t, page.slug, "footer"), o);
  }
  function lookOf(t) {
    var d = B.clone(t.design), p = chosen.palette && B.lib().palettes.filter(function (x) { return x.id === chosen.palette; })[0];
    if (p) { d.palette = p.id; d.colors = p.colors; }
    return d;
  }
  function cards(fresh) {
    return '<div class="fwb-cards tall sites">' + list.map(function (t) { return '<button type="button" class="fwb-card" data-act="look" data-id="' + t.id + '"><span class="fwb-thumb"></span><b>' + esc(t.name) + "</b><small>" + esc(t.description) + "</small></button>"; }).join("") + "</div>";
  }
  function drawCards() {
    document.querySelectorAll(".sites .fwb-card").forEach(function (c) {
      var t = find(c.getAttribute("data-id")), old = c.querySelector(".fwb-thumb"), el = document.createElement("span");
      el.className = "fwb-thumb"; old.replaceWith(el);
      B.thumb(el, function () { return html(t, null, t.design); }, t.design, {});
    });
  }

  /* ---------- step 1: name and template ---------- */

  function gallery(fresh) {
    var site = FW.state.site;
    FW.screen({ title: fresh ? "New site" : "Templates", back: fresh ? "" : "#/design", nav: false });
    FW.load(load(), function () {
      if (!name) name = fresh ? "" : B.lib().name;
      document.body.classList.add("roomy");
      FW.view('<div class="fwb-hello">' + (fresh ? "<h1>What is your site called?</h1>" + '<input type="text" id="st-name" data-input="name" value="' + esc(name) + '" placeholder="Olive and Fig" maxlength="120" autocomplete="off" aria-label="Name of the site"><h2>Pick a starting point</h2><p>Every word, photo and color can be changed later. Look at as many as you like.</p>'
        : "<h2>Pick a new look or a new start</h2><p>Have a look at any of them. Nothing changes until you say so.</p>") + "</div>" + cards(fresh) +
        (fresh ? '<div class="fwb-hello"><button type="button" class="btn" data-act="blank">Start with an empty page instead</button></div>' : ""), {
        name: function (el) { name = el.value.trim(); clearTimeout(gallery.t); gallery.t = setTimeout(drawCards, 500); },
        look: function (el) { chosen = {}; FW.go((fresh ? "#/new/" : "#/templates/") + el.getAttribute("data-id")); },
        blank: function (btn) { if (named()) finish(btn, null, {}); }
      });
      drawCards();
      var input = document.getElementById("st-name");
      if (input && !name && window.matchMedia("(pointer: fine)").matches) input.focus();
    });
  }
  function named() {
    if (name) return true;
    FW.toast("Give your site a name first", true);
    var i = document.getElementById("st-name"); if (i) { i.focus(); i.scrollIntoView({ block: "center" }); }
    return false;
  }

  /* ---------- step 2: look through it, pick colors, use it ---------- */

  function preview(id, fresh) {
    FW.screen({ title: "Template", back: fresh ? "#/new" : "#/templates", nav: false });
    FW.load(list ? Promise.resolve(list) : load(), function () {
      var t = find(id), page = t && t.pages[0].slug, sells = t && t.pages.some(function (p) { return p.kind === "shop"; }), root;
      if (!t) { FW.go(fresh ? "#/new" : "#/templates"); return; }
      if (!name && !fresh) name = B.lib().name;
      document.body.classList.add("fwb-on");
      FW.view('<div class="fwb"><div class="fwb-top"><a class="btn icon" href="' + (fresh ? "#/new" : "#/templates") + '" aria-label="Back to all templates">' + B.icon("arrow-left") + '</a><b class="fwb-title ellip">' + esc(t.name) + '</b><span class="grow"></span><button type="button" class="btn primary" data-act="use">Use this template</button></div>' +
        '<div class="fwb-mid"><div class="fwb-stage fwb-peek" id="st-stage" tabindex="0" role="region" aria-label="Preview of the template"></div><aside class="fwb-side fixed" aria-label="Options"><div class="fwb-sidebody">' +
        (fresh ? FW.field({ id: "st-name", label: "Name of your site", value: name, input: "name", maxlength: 120, placeholder: "Olive and Fig" }) : "") +
        '<div class="field"><span class="lbl">Pages</span><div class="chips" id="st-pages"></div></div><div class="field"><span class="lbl">Colors</span><button type="button" class="btn small" data-act="ownColors">As shown in the template</button><div id="st-pals"></div></div>' +
        (fresh ? FW.toggle({ id: "st-sell", title: "I want to sell products", sub: "Adds a cart, orders and stock", on: chosen.sell === undefined ? sells : chosen.sell, change: "sell" }) : "") + "</div></aside></div></div>", {
        use: function (btn) { if (fresh) { if (named()) finish(btn, t, { sell: FW.on("st-sell") }); } else replace(btn, t); },
        name: function (el) { name = el.value.trim(); draw(true); },
        page: function (el) { page = el.getAttribute("data-id"); draw(); },
        palette: function (el) { chosen.palette = el.getAttribute("data-id"); draw(true); },
        ownColors: function () { chosen.palette = null; draw(true); },
        sell: function (el) { chosen.sell = el.checked; }
      });
      var stage = document.getElementById("st-stage");
      root = stage.attachShadow({ mode: "open" });
      root.adoptedStyleSheets = [B.lib().sheet];
      root.addEventListener("click", function (e) {
        var a = e.target.closest("a, button, summary");
        if (!a) return;
        if (a.tagName !== "SUMMARY") e.preventDefault();
        var m = /^#p=([\w-]+)/.exec(a.getAttribute("href") || "");
        if (m && t.pages.some(function (p) { return p.slug === m[1]; })) { page = m[1]; draw(); }
      });
      root.addEventListener("submit", function (e) { e.preventDefault(); });
      function draw(stay) {
        var d = lookOf(t), y = stage.scrollTop;
        B.useFonts([d.fonts.heading, d.fonts.body]);
        root.innerHTML = "<style>" + FWB.css(d, B.lib().fonts.families) + ":host{display:block}</style><div class=\"fw-site\" data-buttons=\"" + d.buttons + '">' + html(t, page, d) + "</div>";
        stage.scrollTop = stay ? y : 0;
        document.getElementById("st-pages").innerHTML = t.pages.map(function (p) { return '<button type="button" class="chip' + (p.slug === page ? " on" : "") + '" data-act="page" data-id="' + p.slug + '" aria-pressed="' + (p.slug === page) + '">' + esc(p.label || p.title) + "</button>"; }).join("");
        document.getElementById("st-pals").innerHTML = B.paletteButtons(chosen.palette);
      }
      draw();
    });
  }

  /* ---------- making it real ---------- */

  function apply(t, more) { return api("/api/builder/apply", { method: "POST", body: Object.assign({ template: t.id, palette: chosen.palette || undefined }, more) }); }

  function finish(btn, t, o) {
    var restore = FW.busy(btn, "Creating your site"), home = null;
    keepOwn().then(function (keep) {
      if (keep === null) { restore(); return; }
      // Pages first: when that fails there is no half-made site to clean up.
      return apply(t || { id: "empty" }, { name: name, design_only: keep }).then(function (r) {
        home = r.home;
        return api("/sites", { method: "POST", body: { name: name, ecommerce: !!o.sell, forms: true, media: true } });
      }).then(function (site) {
        return FW.loadSites().then(function () { FW.selectSite(site.id); name = ""; chosen = {}; FW.toast("Your site is ready. Make it yours."); FW.go(home ? "#/builder/" + home : "#/edit"); });
      });
    }).catch(function (e) { restore(); FW.toast(e.message, true); });
  }
  /* Somebody may already have pages here, made in Microweber or by an import. */
  function keepOwn() {
    if (!ownPages) return Promise.resolve(false);
    return new Promise(function (resolve) {
      FW.sheet("<h3>You already have " + FW.plural(ownPages, "page") + '</h3><div class="sub">What should happen with ' + (ownPages === 1 ? "it" : "them") + '?</div><div class="stack tight"><button type="button" class="btn primary block" data-act="keep">Keep my pages, use only the look</button><button type="button" class="btn block" data-act="swap">Start with the new pages</button></div><div class="help mt12">With new pages, yours are hidden, not deleted. You find them under Pages, Drafts. Products and posts always stay.</div>', {
        keep: function () { resolve(true); FW.closeSheet(); }, swap: function () { resolve(false); FW.closeSheet(); }
      }, { onClose: function () { resolve(null); } });
    });
  }
  function replace(btn, t) {
    keepOwn().then(function (keep) {
      if (keep === null) return;
      return (ownPages ? Promise.resolve(true) : FW.confirm({ title: "Use " + t.name + "?", text: "Your site gets the pages, menu and look of this template.", ok: "Use it" })).then(function (ok) {
        if (!ok) return;
        var restore = FW.busy(btn, "Setting up");
        return apply(t, { design_only: keep }).then(function (r) { chosen = {}; FW.toast(keep ? "Your site has a new look" : "Your new pages are ready"); FW.go(r.home ? "#/builder/" + r.home : "#/design"); }).catch(function (e) { restore(); FW.toast(e.message, true); });
      });
    });
  }

  FW.route(/^#\/templates$/, FW.requireSite(function () { gallery(false); }));
  FW.route(/^#\/templates\/([\w-]+)$/, FW.requireSite(function (m) { preview(m[1], false); }));
  FW.route(/^#\/new\/([\w-]+)$/, function (m) { if (FW.state.sites.length) FW.go("#/new"); else preview(m[1], true); });
  FW.newSite = function () { gallery(true); };
})(window.FW);
</script>
@endverbatim
