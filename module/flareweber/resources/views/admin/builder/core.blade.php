@verbatim
<script>
/* The page builder. FW.builder holds what its parts share: the library of sections, the page
   being edited, history and saving. Rendering itself is done by builder/engine.js (FWB). */
(function (FW) {
  "use strict";
  var api = FW.api, B = FW.builder = {}, lib = null, loading = null;

  function clone(v) { return v === undefined ? undefined : JSON.parse(JSON.stringify(v)); }
  function same(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
  function file(name) {
    return fetch(FW.cfg.builder + "/" + name + "?v=" + encodeURIComponent(FW.cfg.builder_version || "")).then(function (r) {
      if (!r.ok) throw new Error("The builder could not be loaded. Reload the page.");
      return r;
    });
  }

  B.clone = clone; B.same = same;
  B.lib = function () { return lib; };

  /* Sections, fonts, icons and so on: once per visit. */
  B.load = function () {
    if (!loading) {
      loading = Promise.all([api("/api/builder"), file("icons.json").then(function (r) { return r.json(); })]).then(function (r) {
        lib = r[0];
        lib.icons = r[1];
        lib.defs = {};
        lib.sections.forEach(function (d) { lib.defs[d.id] = d; });
        return fetch(lib.css).then(function (x) { return x.text(); });
      }).then(function (text) {
        // Thumbnails have no screen of their own, so heights based on it become fixed.
        lib.sheet = new CSSStyleSheet();
        lib.sheet.replaceSync(text.replace(/(\d+(?:\.\d+)?)[sdl]?vh/g, function (_, n) { return n * 7.6 + "px"; }));
        return lib;
      }).catch(function (e) { loading = null; throw e; });
    }
    return loading;
  };
  /* Pages, menus, products and the design change while people work. */
  B.live = function (r) {
    ["links", "menus", "feeds", "design", "name", "active"].forEach(function (k) { if (r[k] !== undefined) lib[k] = r[k]; });
  };
  B.icon = function (name) { return FWB.svg(name, { icons: lib.icons }); };

  /* ---------- rendering ---------- */

  B.opts = function (extra) {
    var o = { icons: lib.icons, links: lib.links, data: lib.feeds, samples: lib.samples }, k;
    for (k in extra || {}) o[k] = extra[k];
    return o;
  };
  /* Shop and blog overviews show examples while there is nothing to list. */
  B.listing = function (kind, listing) {
    var key = kind === "shop" ? "products" : "posts";
    return listing && listing[key] && listing[key].length ? listing : { products: lib.samples.products, posts: lib.samples.posts, title: "", chips: null, pages: null };
  };
  B.sections = function (doc, opts) {
    var first = true;
    return doc.sections.map(function (item) {
      var def = lib.defs[item.type], html;
      if (!def) return "";
      opts.first = first && !(item.style && item.style.hidden);
      html = FWB.section(def, item, opts);
      if (html.indexOf("<h1") >= 0) first = false;
      return html;
    }).join("");
  };
  B.header = function (design, name, menu, opts) {
    return FWB.render(lib.chrome.header, Object.assign({}, design.header, { logo: design.logo, name: name, home: lib.home, menu: menu || [] }), opts);
  };
  B.footer = function (design, name, menu, opts) {
    var f = design.footer;
    return FWB.render(lib.chrome.footer, Object.assign({}, f, {
      social: f.social.length ? { list: f.social } : null, contact: f.contact.length ? { list: f.contact } : null,
      copyright: f.copyright || "© " + new Date().getFullYear() + " " + name, logo: design.logo, name: name, home: lib.home, menu: menu || []
    }), opts);
  };

  var fonts = {};
  /* Makes fonts available to the admin page itself, for thumbnails and font names. */
  B.useFonts = function (ids) {
    ids = ids.filter(function (id) { return lib.fonts.families[id] && !fonts[id]; });
    if (!ids.length) return;
    ids.forEach(function (id) { fonts[id] = true; });
    var el = document.createElement("style");
    el.textContent = FWB.fontFaces(ids, lib.fonts.families, lib.base);
    document.head.appendChild(el);
  };

  /* Draws html, scaled down, into el once el comes into view. make() returns the html. */
  var watcher = new IntersectionObserver(function (seen) {
    seen.forEach(function (s) { if (s.isIntersecting && s.target._draw) { watcher.unobserve(s.target); s.target._draw(); s.target._draw = null; } });
  }, { rootMargin: "300px" });
  B.thumb = function (el, make, design, o) {
    o = o || {};
    el._draw = function () {
      B.useFonts([design.fonts.heading, design.fonts.body]);
      var root = el.shadowRoot || el.attachShadow({ mode: "open" }), width = o.width || 1180;
      root.adoptedStyleSheets = [lib.sheet];
      root.innerHTML = "<style>" + FWB.css(design, lib.fonts.families) + ":host{display:block;overflow:hidden;position:relative}.fw-site{width:" + width + "px;transform-origin:0 0;pointer-events:none;min-height:0}" +
        "*{animation:none!important;transition:none!important}.s-header.-sticky{position:static}</style><div class=\"fw-site\" data-buttons=\"" + design.buttons + "\">" + make() + "</div>";
      var site = root.querySelector(".fw-site");
      site.inert = true;
      function fit() {
        var k = el.clientWidth / width;
        if (!k) return;
        site.style.transform = "scale(" + k + ")";
        if (o.max) el.style.height = Math.max(o.min || 60, Math.min(o.max, site.offsetHeight * k)) + "px";
      }
      fit();
      new ResizeObserver(fit).observe(el);
      if (o.max) new ResizeObserver(fit).observe(site);
    };
    watcher.observe(el);
  };

  /* ---------- making and changing sections ---------- */

  B.newId = function () {
    var id = "s";
    while (id.length < 9) id += Math.floor(Math.random() * 36).toString(36);
    return id;
  };
  /* Links to pages this site does not have are left empty, so the editor can point them out. */
  B.fit = function (v) {
    if (typeof v === "string") {
      var m = /^page:([\w\/-]*)/.exec(v);
      return m && !(m[1] in lib.links) ? "" : v.split("{name}").join(lib.name);
    }
    if (Array.isArray(v)) return v.map(B.fit);
    if (v && typeof v === "object") { var o = {}; Object.keys(v).forEach(function (k) { o[k] = B.fit(v[k]); }); return o; }
    return v;
  };
  B.newSection = function (type, props, style) {
    var def = lib.defs[type];
    return { id: B.newId(), type: type, props: B.fit(Object.assign(clone(def.defaults), clone(props || {}))),
      style: Object.assign({ tone: "base", space: "m", pattern: "none" }, clone(def.style), clone(style || {})) };
  };

  /* Another layout for the same content: what both have in common moves over, the rest is
     remembered in case people switch back. */
  var kept = {};
  B.relayout = function (item, type) {
    var from = lib.defs[item.type], to = lib.defs[type], known = kept[item.id] = Object.assign(kept[item.id] || {}, clone(item.props));
    var next = B.newSection(type), base = Object.assign({ tone: "base", space: "m", pattern: "none" }, from.style);
    Object.keys(to.fields).forEach(function (k) {
      if (k in known) { var v = carry(to.fields[k], known[k], next.props[k]); if (v !== undefined) next.props[k] = v; }
    });
    next.id = item.id;
    ["tone", "space", "pattern", "image", "anchor", "hidden"].forEach(function (k) { if (item.style[k] !== undefined && !same(item.style[k], base[k])) next.style[k] = clone(item.style[k]); });
    return next;
  };
  function carry(field, value, fallback) {
    var isList = Array.isArray(value), isObj = value && typeof value === "object" && !isList;
    if (field.type === "list") {
      if (!isList || !value.length) return isList ? [] : undefined;
      return value.slice(0, field.max || 50).map(function (item) {
        var out = {};
        Object.keys(field.fields).forEach(function (k) { var v = k in item ? carry(field.fields[k], item[k], undefined) : undefined; out[k] = v === undefined ? B.blank(field.fields[k]) : v; });
        return out;
      });
    }
    if (field.type === "image") return isObj && "src" in value ? clone(value) : (value === null ? fallback : undefined);
    if (field.type === "button") return isObj && "href" in value ? clone(value) : (typeof value === "string" && value ? { label: "More", href: value } : undefined);
    if (field.type === "link") return typeof value === "string" ? value : (isObj && value.href ? value.href : undefined);
    if (field.type === "toggle") return typeof value === "boolean" ? value : undefined;
    if (field.type === "select") return field.options[value] !== undefined ? String(value) : undefined;
    if (field.type === "number" || field.type === "category") return typeof value === "number" ? value : undefined;
    if (isList || isObj || value == null || typeof value === "boolean") return undefined;
    if (field.type === "rich") return /</.test(value) ? value : (value ? "<p>" + FW.esc(value).replace(/\n+/g, "</p><p>") + "</p>" : "");
    if (/</.test(value) && field.type !== "icon") { var d = new DOMParser().parseFromString(value, "text/html"); return d.body.textContent.trim(); }
    return value;
  }
  B.blank = function (f) {
    if (f.type === "list") return [];
    if (f.type === "image") return null;
    if (f.type === "button") return { label: "", href: "" };
    if (f.type === "toggle") return false;
    if (f.type === "number") return f.min || 0;
    if (f.type === "category") return 0;
    if (f.type === "select") return Object.keys(f.options)[0];
    return "";
  };

  /* Paths look like items.2.title. */
  B.get = function (obj, path) { return path.split(".").reduce(function (o, k) { return o == null ? undefined : o[k]; }, obj); };
  B.put = function (obj, path, value) {
    var keys = path.split("."), last = keys.pop(), o = keys.reduce(function (x, k) { return x[k]; }, obj);
    o[last] = value;
  };
  B.fieldAt = function (fields, path) {
    var f = null;
    path.split(".").forEach(function (k) { if (/^\d+$/.test(k)) return; f = (f ? f.fields : fields)[k]; });
    return f || null;
  };

  /* ---------- things to look at before publishing ---------- */

  var SAMPLE = /hello@example\.com|\+?1? ?555 0100|000 000 0000|12 Example Street|Street 1, City/;
  B.goesNowhere = function (href) {
    var m = /^page:([\w\/-]*)/.exec(href || "");
    return !href || href === "#" || (m ? !(m[1] in lib.links) : FWB.safeHref(href, { links: lib.links }) === "#");
  };
  B.issues = function (doc, design) {
    var out = [];
    function walk(item, fields, props, path) {
      Object.keys(fields).forEach(function (k) {
        var f = fields[k], v = props[k], at = path + k;
        if (f.type === "list") (v || []).forEach(function (x, i) { walk(item, f.fields, x, at + "." + i + "."); });
        else if (f.type === "button" && v && v.label && B.goesNowhere(v.href)) out.push({ id: item.id, path: at, text: 'The button "' + v.label + '" does not go anywhere yet' });
        else if (typeof v === "string" && SAMPLE.test(v)) out.push({ id: item.id, path: at, text: "Example contact details: " + v.replace(/^(tel|mailto):/, "") });
        else if (typeof v === "string" && /^Ask a happy customer/.test(v)) out.push({ id: item.id, path: at, text: "A quote is still an example", kind: "quote" });
      });
    }
    doc.sections.forEach(function (item) { if (!item.style.hidden && lib.defs[item.type]) walk(item, lib.defs[item.type].fields, item.props, ""); });
    var seen = {};
    out = out.filter(function (x) { var k = x.id + (x.kind || x.text); if (seen[k]) return false; seen[k] = 1; return true; });
    if (design.footer.contact.some(function (c) { return SAMPLE.test(c.text + " " + c.href); })) out.push({ design: "footer", text: "The footer still has example contact details" });
    return out;
  };

  /* ---------- state of the open page ---------- */

  var ed = null, past = [], future = [], known = "", timer = null;
  B.ed = function () { return ed; };
  B.open = function (state) {
    ed = state; past = []; future = []; kept = {};
    known = snap();
    ed.saver = FW.autosave({
      delay: 900,
      save: function (patch) {
        var jobs = Promise.resolve();
        if ("doc" in patch) jobs = jobs.then(function () { return api("/api/builder/pages/" + ed.page.id, { method: "PUT", body: { doc: ed.doc } }); });
        if ("design" in patch) jobs = jobs.then(function () { return api("/api/builder/design", { method: "PUT", body: { design: ed.design, name: ed.name } }); }).then(function (r) { lib.design = r.design; lib.name = r.name; });
        return jobs;
      },
      onState: function (s, e) { if (B.onSaveState) B.onSaveState(s, e); }
    });
    FW.guard = { dirty: ed.saver.dirty, save: function () { B.commit(); return ed.saver.flush(); }, auto: true };
  };
  function snap() { return JSON.stringify({ doc: ed.doc, design: ed.design, name: ed.name }); }
  /* Call after every change; what is "doc" or "design". Typing becomes one undo step per pause. */
  B.changed = function (what, soon) {
    ed.saver.set(what, true);
    clearTimeout(timer);
    if (soon) timer = setTimeout(B.commit, 700); else B.commit();
  };
  B.commit = function () {
    clearTimeout(timer);
    if (!ed) return;
    var now = snap();
    if (now === known) return;
    past.push(known); if (past.length > 120) past.shift();
    future = []; known = now;
    if (B.onHistory) B.onHistory(past.length, future.length);
  };
  function travel(from, to) {
    B.commit();
    if (!from.length) return;
    to.push(known);
    var before = JSON.parse(known), next = JSON.parse(known = from.pop());
    ed.doc = next.doc; ed.design = next.design; ed.name = next.name;
    if (!same(before.doc, next.doc)) ed.saver.set("doc", true);
    if (!same(before.design, next.design) || before.name !== next.name) ed.saver.set("design", true);
    if (B.onHistory) B.onHistory(past.length, future.length);
    B.redraw();
  }
  B.undo = function () { travel(past, future); };
  B.redo = function () { travel(future, past); };
  B.item = function (id) { return ed.doc.sections.filter(function (s) { return s.id === id; })[0] || null; };
  B.index = function (id) { return ed.doc.sections.map(function (s) { return s.id; }).indexOf(id); };
})(window.FW);
</script>
@endverbatim
