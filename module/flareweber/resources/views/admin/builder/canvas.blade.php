@verbatim
<script>
/* The page as visitors see it, in a frame, with everything on it ready to be clicked and typed into. */
(function (FW) {
  "use strict";
  var B = FW.builder, C = B.canvas = {}, esc = FW.esc;
  var host, frame, doc, win, main, ui, scale = 1, mode = "wide";
  var on = null, over = null, spot = null, item = null, typing = null, finger = false;

  var CSS = "html{scroll-behavior:auto}body{margin:0;cursor:default}#fwb-head,#fwb-foot{display:contents}#fwb-ui{position:absolute;top:0;left:0;width:0;height:0;z-index:2147483000;font:500 13px/1.2 system-ui,sans-serif}" +
    "#fwb-ui{.at{position:absolute}.in{zoom:var(--z,1)}.at[hidden]{display:none}.line{position:absolute;pointer-events:none;box-sizing:border-box}.line.over{border:calc(2px*var(--z)) dashed #2893ff99}.line.on{border:calc(3px*var(--z)) solid #2893ff}" +
    ".bar{display:flex;gap:2px;padding:4px;border-radius:12px;background:#0f172a;box-shadow:0 8px 28px #0f172a55;width:max-content}.bar b{display:block;color:#fff;font:600 12.5px/36px system-ui,sans-serif;padding:0 10px 0 8px;max-width:190px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}" +
    ".bar button{display:grid;place-items:center;min-width:36px;height:36px;padding:0 8px;border:0;border-radius:9px;background:none;color:#e2e8f0;cursor:pointer;font:600 12.5px/1 system-ui,sans-serif}.bar button:hover,.bar button:focus-visible,.bar button[aria-pressed=true]{background:#2893ff;color:#fff}.bar button:disabled{opacity:.35;background:none}" +
    "svg.s-svg{width:18px;height:18px;display:block}}#fwb-ui .plus,.fwb-empty .plus{display:flex;align-items:center;gap:6px;height:36px;padding:0 14px 0 10px;border:0;border-radius:99px;background:#2893ff;color:#fff;font:600 13px/1 system-ui,sans-serif;box-shadow:0 4px 16px #0f172a40;cursor:pointer;white-space:nowrap}#fwb-ui .plus:hover{background:#187de0}#fwb-ui .plus svg,.fwb-empty .plus svg{width:18px;height:18px}" +
    "#fwb-ui .pic{display:flex;align-items:center;gap:7px;height:36px;padding:0 13px;border:0;border-radius:99px;background:#0f172ae6;color:#fff;font:600 13px/1 system-ui,sans-serif;cursor:pointer;white-space:nowrap}" +
    "[contenteditable]{outline:0;cursor:text;border-radius:3px;-webkit-user-modify:auto}[contenteditable]:hover{box-shadow:0 0 0 calc(2px*var(--z)) #2893ff88}[contenteditable]:focus{box-shadow:0 0 0 calc(2px*var(--z)) #2893ff}" +
    "[data-e-img],[data-e-icon],[data-e-btn]{cursor:pointer}[data-e-icon]:hover,[data-e-btn]:hover{outline:calc(2px*var(--z)) solid #2893ff;outline-offset:2px}.fwb-lost{outline:calc(2px*var(--z)) dashed #f76707!important;outline-offset:3px}" +
    "#fwb-head:hover>*,#fwb-foot:hover>*{outline:calc(2px*var(--z)) dashed #2893ff99;outline-offset:calc(-2px*var(--z))}#fwb-head a,#fwb-foot a{cursor:pointer}" +
    "[data-hidden]{opacity:.38}[data-hidden]::after{content:'Hidden from visitors';position:absolute;top:12px;left:12px;padding:8px 12px;border-radius:8px;background:#0f172a;color:#fff;font:600 13px/1 system-ui,sans-serif;z-index:3}" +
    ".fwb-note{position:relative;z-index:2;display:block;width:fit-content;max-width:90%;margin:0 auto 14px;padding:9px 14px;border:0;border-radius:99px;background:#fff7ed;color:#87560c;font:600 13px/1.3 system-ui,sans-serif;box-shadow:0 0 0 1px #ffd7b0;cursor:pointer;text-align:center}" +
    ".fwb-empty{min-height:70vh;display:grid;place-content:center;justify-items:center;gap:16px;text-align:center;padding:40px 20px;font:400 16px/1.5 system-ui,sans-serif;color:#49566c;background:#f8fafc}.fwb-empty b{font-size:22px;color:#0f172a}iframe{pointer-events:none}" +
    "@media (prefers-reduced-motion:no-preference){.fwb-new{animation:fwb-new .9s ease-out}}@keyframes fwb-new{from{box-shadow:inset 0 0 0 6px #2893ff}}";

  /* ---------- set-up ---------- */

  C.mount = function (el) {
    host = el; on = over = spot = item = typing = null;
    frame = document.createElement("iframe");
    frame.title = "Your page. Click anything to change it.";
    el.innerHTML = ""; el.appendChild(frame);
    doc = frame.contentDocument; win = frame.contentWindow;
    doc.open();
    doc.write('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style id="fwb-look"></style><link rel="stylesheet" href="' + esc(B.lib().css) + '"><style>' + CSS + '</style></head><body class="fw-body"><div class="fw-site"><div id="fwb-head"></div><main id="main"></main><div id="fwb-foot"></div></div><div id="fwb-ui"></div></body></html>');
    doc.close();
    main = doc.getElementById("main"); ui = doc.getElementById("fwb-ui");
    ui.innerHTML = '<div class="line over" hidden></div><div class="line on" hidden></div><div class="at" data-ui="plus" hidden><div class="in"><button type="button" class="plus" data-do="add">' + B.icon("plus") + 'Add section</button></div></div>' +
      '<div class="at" data-ui="pic" hidden><div class="in"><button type="button" class="pic" data-do="pic">' + B.icon("camera") + 'Change photo</button></div></div>' +
      '<div class="at" data-ui="item" hidden><div class="in bar" role="toolbar" aria-label="This item"></div></div><div class="at" data-ui="bar" hidden><div class="in bar" role="toolbar" aria-label="This section"></div></div><div class="at" data-ui="text" hidden><div class="in bar" role="toolbar" aria-label="Text"></div></div>';
    listen();
    new ResizeObserver(size).observe(host);
    new win.ResizeObserver(place).observe(doc.body);
    C.device(mode === "phone" ? "phone" : "wide");
    C.draw();
  };
  C.device = function (m) { mode = m; host.classList.toggle("phone", m === "phone"); size(); };
  C.mode = function () { return mode; };
  function size() {
    var w = host.clientWidth, h = host.clientHeight, small = w < 700;
    if (!w || !frame) return;
    var want = mode === "phone" ? (small ? w : 390) : Math.max(w, 1100);
    scale = Math.min(1, w / want);
    if (mode === "phone") scale = 1;
    frame.style.width = want + "px"; frame.style.height = h / scale + "px";
    frame.style.transform = scale === 1 ? "" : "scale(" + scale + ")";
    doc.documentElement.style.setProperty("--z", 1 / scale);
    place();
  }

  /* ---------- drawing ---------- */

  function opts() { var ed = B.ed(); return B.opts({ edit: true, data: Object.assign({}, B.lib().feeds, { listing: ed.listing }) }); }
  C.draw = function () {
    var ed = B.ed(), top = win.scrollY;
    C.look();
    main.innerHTML = ed.doc.sections.length ? B.sections(ed.doc, opts()) : '<div class="fwb-empty"><b>This page is empty</b><span>Add your first section. You can change every word and photo in it.</span><button type="button" class="plus" data-do="add">' + B.icon("plus") + "Add section</button></div>";
    Array.prototype.forEach.call(main.children, ready);
    C.chrome();
    if (on && !B.item(on)) on = null;
    win.scrollTo(0, top);
    item = spot = over = null;
    bars(); place();
  };
  C.section = function (id) {
    var old = el(id), index = B.index(id), ed = B.ed();
    if (!old || index < 0) { C.draw(); return; }
    var box = doc.createElement("div"), o = opts(), h1 = main.querySelector("h1");
    // The page's h1 may be in this section, or it has none yet.
    o.first = !ed.doc.sections[index].style.hidden && (!h1 || old.contains(h1));
    box.innerHTML = FWB.section(B.lib().defs[ed.doc.sections[index].type], ed.doc.sections[index], o);
    if (!box.firstChild) return;
    old.replaceWith(box.firstChild);
    ready(el(id));
    item = spot = null;
    bars(); place();
  };
  C.look = function () {
    var ed = B.ed(), l = B.lib();
    B.useFonts([ed.design.fonts.heading, ed.design.fonts.body]);
    doc.getElementById("fwb-look").textContent = FWB.fontFaces([ed.design.fonts.heading, ed.design.fonts.body], l.fonts.families, l.base) + FWB.css(ed.design, l.fonts.families);
    doc.querySelector(".fw-site").setAttribute("data-buttons", ed.design.buttons);
  };
  C.chrome = function () {
    var ed = B.ed(), menus = B.lib().menus, o = B.opts();
    doc.getElementById("fwb-head").innerHTML = B.header(ed.design, ed.name, menus.header, o);
    doc.getElementById("fwb-foot").innerHTML = B.footer(ed.design, ed.name, menus.footer.length ? menus.footer : menus.header, o);
  };
  function el(id) { return main.querySelector('[data-e-section="' + id + '"]'); }

  /* After drawing: text can be typed into, dead buttons are marked, examples say so. */
  function ready(section) {
    var it = section.dataset ? B.item(section.dataset.eSection) : null;
    if (!it) return;
    var def = B.lib().defs[it.type], feeds = B.lib().feeds;
    section.querySelectorAll("[data-e]").forEach(function (t) {
      var f = B.fieldAt(def.fields, t.getAttribute("data-e"));
      if (!f) return;
      t.setAttribute("contenteditable", f.type === "rich" ? "true" : "plaintext-only");
      if (t.contentEditable !== "true" && t.contentEditable !== "plaintext-only") t.setAttribute("contenteditable", "true");
      t.setAttribute("role", "textbox"); t.setAttribute("aria-label", f.label);
      t.spellcheck = false;
    });
    section.querySelectorAll("[data-e-btn]").forEach(function (b) {
      var v = B.get(it.props, b.getAttribute("data-e-btn"));
      if (v && B.goesNowhere(v.href)) { b.classList.add("fwb-lost"); b.title = "This button does not go anywhere yet. Click to choose."; }
    });
    section.querySelectorAll("details").forEach(function (d) { d.open = true; });
    var what = def.only || { products: "shop", categories: "shop", posts: "blog" }[def.data];
    if (what && !feeds[what === "shop" ? "products" : "posts"].length) {
      var note = doc.createElement("button");
      note.type = "button"; note.className = "fwb-note"; note.setAttribute("data-do", what === "shop" ? "products" : "posts");
      note.textContent = what === "shop" ? "These are examples. Visitors see your own products here. Add your first product" : "These are examples. Visitors see your own posts here. Write your first post";
      section.insertBefore(note, section.firstChild);
    }
  }

  /* ---------- floating controls ---------- */

  function part(name) { return ui.querySelector('[data-ui="' + name + '"]'); }
  function tool(act, icon, label, off) { return '<button type="button" data-do="' + act + '" aria-label="' + label + '" title="' + label + '"' + (off ? " disabled" : "") + ">" + B.icon(icon) + "</button>"; }
  function bars() {
    var it = on && B.item(on), i = on ? B.index(on) : -1, n = B.ed().doc.sections.length;
    if (it) {
      var def = B.lib().defs[it.type];
      part("bar").firstChild.innerHTML = (host.clientWidth < 700 ? "" : "<b>" + esc(def.name) + "</b>") + tool("edit", "sliders-horizontal", "All settings") + tool("layout", "layout-template", "Change the layout") +
        (it.style.tone === "image" ? tool("backdrop", "image", "Change the background photo") : "") + tool("up", "arrow-up", "Move up", i === 0) + tool("down", "arrow-down", "Move down", i === n - 1) +
        tool("copy", "copy", "Duplicate") + tool("hide", it.style.hidden ? "eye" : "eye-off", it.style.hidden ? "Show to visitors" : "Hide from visitors") + tool("remove", "trash-2", "Delete");
    }
    if (item) {
      var at = listOf(item), list = at && B.get(it.props, at.list), f = at && B.fieldAt(B.lib().defs[it.type].fields, at.list);
      if (!list) item = null;
      else part("item").firstChild.innerHTML = tool("item-back", "arrow-left", "Move this " + f.itemLabel.toLowerCase() + " back", at.i === 0) + tool("item-on", "arrow-right", "Move this " + f.itemLabel.toLowerCase() + " forward", at.i === list.length - 1) +
        tool("item-copy", "copy-plus", "Add another " + f.itemLabel.toLowerCase(), list.length >= (f.max || 50)) + tool("item-remove", "trash-2", "Remove this " + f.itemLabel.toLowerCase());
    }
  }
  function box(e) { var r = e.getBoundingClientRect(); return { x: r.left + win.scrollX, y: r.top + win.scrollY, w: r.width, h: r.height }; }
  function put(node, x, y) {
    node.hidden = false;
    var w = node.offsetWidth, max = doc.documentElement.clientWidth;
    node.style.left = Math.max(6, Math.min(x, max - w - 6)) + "px"; node.style.top = Math.max(6, y) + "px";
  }
  function line(cls, e) {
    var l = ui.querySelector(".line." + cls);
    l.hidden = !e;
    if (e) { var r = box(e); l.style.cssText = "left:0;top:" + r.y + "px;width:" + r.w + "px;height:" + r.h + "px"; }
  }
  function place() {
    if (!ui || !doc.body) return;
    var s = on && el(on), h = over && el(over), z = 1 / scale, a = s || h, r;
    line("on", s); line("over", h && h !== s ? h : null);
    ["bar", "plus", "pic", "item", "text"].forEach(function (n) { part(n).hidden = true; });
    if (typing && typing.isConnected && typing.contentEditable === "true") {
      r = box(typing);
      put(part("text"), r.x, Math.max(win.scrollY + 6, r.y - 52 * z));
    }
    if (s) {
      r = box(s);
      var bar = part("bar"), head = doc.querySelector(".s-header.-sticky"), top = win.scrollY + (head ? head.offsetHeight : 0) + 8 * z;
      bar.hidden = false;
      put(bar, r.x + r.w - bar.offsetWidth - 10 * z, Math.min(Math.max(r.y + 8 * z, top), r.y + r.h - 50 * z));
    }
    if (a) { r = box(a); part("plus").hidden = false; put(part("plus"), r.x + r.w / 2 - part("plus").offsetWidth / 2, r.y + r.h - 18 * z); }
    if (spot && spot.isConnected) { r = box(spot); part("pic").hidden = false; put(part("pic"), r.x + r.w / 2 - part("pic").offsetWidth / 2, r.y + r.h / 2 - 18 * z); }
    if (s && item && item.isConnected) { r = box(item); part("item").hidden = false; put(part("item"), r.x, r.y - 48 * z); }
  }

  /* ---------- selection ---------- */

  C.select = function (id, scroll, quiet) {
    if (on !== id) { item = null; on = id; bars(); }
    if (scroll && id) {
      var s = el(id), r = s && s.getBoundingClientRect();
      if (r && (r.top < 0 || r.top > win.innerHeight * 0.6)) win.scrollTo({ top: Math.max(0, r.top + win.scrollY - 90), behavior: win.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
    }
    place();
    if (!quiet) B.panel.follow(id);
  };
  C.selected = function () { return on; };
  C.flash = function (id) { var s = el(id); if (s) s.classList.add("fwb-new"); };
  function listOf(node) { var p = node.getAttribute("data-e-item"), m = /^(.*)\.(\d+)$/.exec(p); return m ? { list: m[1], i: Number(m[2]) } : null; }

  /* ---------- typing ---------- */

  /* The frame shows real addresses; the page keeps "page:about". */
  C.rich = function (node) {
    var copy = node.cloneNode(true), back = {}, links = B.lib().links;
    Object.keys(links).forEach(function (slug) { back[links[slug]] = "page:" + slug; });
    copy.querySelectorAll("a").forEach(function (a) { var h = a.getAttribute("href") || "", p = h.split("#"); if (back[p[0]] && p[0]) a.setAttribute("href", back[p[0]] + (p[1] ? "#" + p[1] : "")); });
    copy.querySelectorAll("[style]").forEach(function (x) { x.removeAttribute("style"); });
    return copy.textContent.trim() ? copy.innerHTML : "";
  };
  function typed(t) {
    var id = t.closest("[data-e-section]").dataset.eSection, path = t.getAttribute("data-e"), it = B.item(id), f = B.fieldAt(B.lib().defs[it.type].fields, path);
    var value = f.type === "rich" ? C.rich(t) : t.innerText.replace(/\u00a0/g, " ").replace(/\n+$/, "");
    if (f.type !== "area" && f.type !== "rich") value = value.replace(/\s*\n\s*/g, " ");
    B.put(it.props, path, value);
    B.changed("doc", true);
    B.panel.typed(id, path, value);
    place();
  }

  function listen() {
    doc.addEventListener("input", function (e) { var t = e.target.closest && e.target.closest("[data-e]"); if (t) typed(t); });
    doc.addEventListener("focusin", function (e) {
      var t = e.target.closest("[data-e]");
      if (!t) return;
      typing = t;
      if (t.contentEditable === "true") { part("text").firstChild.innerHTML = B.textTools(); B.textBar(part("text").firstChild, t, function () { typed(t); }); }
      C.select(t.closest("[data-e-section]").dataset.eSection);
      item = t.closest("[data-e-item]"); bars(); place();
    });
    doc.addEventListener("focusout", function (e) {
      var t = e.target.closest("[data-e]");
      if (!t || (e.relatedTarget && ui.contains(e.relatedTarget))) return;
      typing = null; B.commit(); place();
      if (t.isConnected && !t.textContent.trim()) setTimeout(function () { if (t.isConnected && doc.activeElement !== t) C.section(t.closest("[data-e-section]").dataset.eSection); }, 150);
    });
    doc.addEventListener("paste", function (e) {
      var t = e.target.closest && e.target.closest("[data-e]");
      if (!t || !e.clipboardData) return;
      e.preventDefault();
      var markup = e.clipboardData.getData("text/html"), text = e.clipboardData.getData("text/plain");
      if (t.contentEditable === "true" && markup) doc.execCommand("insertHTML", false, FW.richText.clean(markup).replace(/<img[^>]*>/g, ""));
      else doc.execCommand("insertText", false, text);
    });
    doc.addEventListener("drop", function (e) { e.preventDefault(); });
    doc.addEventListener("submit", function (e) { e.preventDefault(); });
    doc.addEventListener("keydown", function (e) {
      var t = e.target.closest && e.target.closest("[data-e]");
      if (B.keys(e)) return;
      if (e.key === "Escape") { if (t) t.blur(); else C.select(null); return; }
      if (t && e.key === "Enter" && t.contentEditable !== "true") {
        var f = B.fieldAt(B.lib().defs[B.item(t.closest("[data-e-section]").dataset.eSection).type].fields, t.getAttribute("data-e"));
        if (f && f.type !== "area") { e.preventDefault(); t.blur(); }
      }
    });
    doc.addEventListener("pointerover", function (e) {
      if (e.pointerType !== "mouse" || ui.contains(e.target)) return;
      var s = e.target.closest("[data-e-section]"), id = s ? s.dataset.eSection : null, img = e.target.closest("[data-e-img]");
      if (id !== over || img !== spot) { over = id; spot = img; place(); }
    });
    doc.documentElement.addEventListener("pointerleave", function () { over = spot = null; place(); });
    win.addEventListener("scroll", place, { passive: true });
    ui.addEventListener("pointerdown", function (e) { if (typing) e.preventDefault(); });
    // Safari does not say what a click was made with.
    doc.addEventListener("pointerdown", function (e) { finger = e.pointerType === "touch"; }, true);
    doc.addEventListener("click", click);
    // On an iPhone only things below a listener other than the document's get clicks at all.
    doc.querySelector(".fw-site").addEventListener("click", function () {});
  }

  function click(e) {
    var act = e.target.closest("[data-do]"), t = e.target;
    if (act) { e.preventDefault(); run(act.getAttribute("data-do")); return; }
    if (ui.contains(t)) return;
    if (t.closest("a, summary, button, label")) e.preventDefault();
    if (t.closest("#fwb-head")) { B.panel.design("header"); return; }
    if (t.closest("#fwb-foot")) { B.panel.design("footer"); return; }
    var s = t.closest("[data-e-section]");
    if (!s) { C.select(null); return; }
    var id = s.dataset.eSection, icon = t.closest("[data-e-icon]"), btn = t.closest("[data-e-btn]"), img = t.closest("[data-e-img]"), had = on === id;
    item = null;
    C.select(id);
    item = t.closest("[data-e-item]"); bars();
    if (icon) B.edit.icon(id, icon.getAttribute("data-e-icon"));
    else if (btn) B.panel.focus(id, btn.getAttribute("data-e-btn"));
    else if (img) {
      // With a finger the first tap selects, so nobody opens the photos while scrolling.
      if (finger && !(had && spot === img)) spot = img;
      else { spot = img; run("pic"); }
    }
    place();
  }

  function run(what) {
    var at = item && listOf(item), id = on || over;
    if (what === "add") { B.edit.add(id ? B.index(id) + 1 : B.ed().doc.sections.length); return; }
    if (what === "products" || what === "posts") { FW.go(what === "products" ? "#/shop" : "#/pages/posts"); return; }
    if (what === "pic") { if (spot) B.edit.photo(spot.closest("[data-e-section]").dataset.eSection, spot.getAttribute("data-e-img")); return; }
    if (what.indexOf("item-") === 0) { if (at) B.edit.item(on, at.list, at.i, what.slice(5)); return; }
    if (what === "edit") { B.panel.section(on, "content", true); return; }
    if (what === "layout") { B.edit.layout(on); return; }
    if (what === "backdrop") { B.edit.backdrop(on); return; }
    if (what === "up" || what === "down") { B.edit.move(on, what === "up" ? -1 : 1); return; }
    if (what === "copy") B.edit.copy(on);
    if (what === "hide") B.edit.hide(on);
    if (what === "remove") B.edit.remove(on);
  }
  /* Keeps an item marked after its list was changed and drawn again. */
  C.mark = function (path) { item = on && el(on) && el(on).querySelector('[data-e-item="' + path + '"]'); bars(); place(); };
  C.focusText = function (id) { var t = el(id) && el(id).querySelector("[data-e]"); if (t) { t.focus(); } };
})(window.FW);
</script>
@endverbatim
