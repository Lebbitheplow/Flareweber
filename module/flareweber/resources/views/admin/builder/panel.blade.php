@verbatim
<script>
/* The panel next to the page: its list of sections, and the settings of the chosen one. */
(function (FW) {
  "use strict";
  var B = FW.builder, P = B.panel = {}, esc = FW.esc;
  var root = null, now = { kind: "page" }, open = {}, actions = {};
  P.actions = actions;

  P.mount = function (el) {
    root = el; now = { kind: "page" }; open = {};
    root.addEventListener("input", function (e) { edit(e, false); });
    root.addEventListener("change", function (e) { edit(e, true); });
    root.addEventListener("toggle", function (e) { var d = e.target; if (d.dataset && d.dataset.open) open[d.dataset.open] = d.open; }, true);
    FW.sortable(root, function (ids, group) {
      if (group.hasAttribute("data-sections")) { B.edit.order(ids); return; }
      var path = group.getAttribute("data-list"), list = B.get(B.item(now.id).props, path);
      open = {};
      B.edit.set(now.id, path, ids.map(function (i) { return list[Number(i)]; }));
      P.refresh();
    });
    P.page(true);
  };
  function wide() { return window.matchMedia("(min-width: 900px)").matches; }
  P.show = function (html, title, back) {
    root.innerHTML = '<div class="fwb-sidehead">' + (back ? '<button type="button" class="btn icon" data-act="overview" aria-label="All sections">' + B.icon("arrow-left") + "</button>" : "") + '<h2 class="grow ellip">' + esc(title) + '</h2><button type="button" class="btn icon fwb-close" data-act="closePanel" aria-label="Close">' + B.icon("x") + '</button></div><div class="fwb-sidebody">' + html + "</div>";
  };
  P.reveal = function (yes) { root.classList.toggle("open", yes !== false); };
  P.close = function () { P.reveal(false); };
  P.kind = function () { return now; };
  P.set = function (state) { now = state; };

  /* ---------- the page: sections in order, what to check, first steps ---------- */

  P.page = function (quiet) {
    now = { kind: "page" };
    if (!quiet) P.reveal();
    var ed = B.ed(), list = ed.doc.sections, defs = B.lib().defs, issues = B.issues(ed.doc, ed.design);
    var tips = localStorage.getItem("fw.builder.tips") ? "" : '<div class="fwb-tips"><b>Three things to know</b><ol><li>Click any text and type.</li><li>Click a photo or an icon to swap it.</li><li>Use the blue button between sections to add more.</li></ol><button type="button" class="btn small" data-act="tipsDone">Got it</button></div>';
    P.show(tips + (list.length ? '<div class="fwb-list" data-sort-group data-sections>' + list.map(function (s, i) {
      var name = defs[s.type] ? defs[s.type].name : s.type, words = s.props.heading || s.props.text || s.props.quote || "";
      return '<div class="fwb-row" data-sort-id="' + esc(s.id) + '" data-sort-name="' + esc(name) + '"><button type="button" class="grow plain-btn tap" data-act="open" data-id="' + esc(s.id) + '"><span class="t ellip">' + esc(String(words).slice(0, 70) || name) + '</span><span class="s ellip">' + esc(name) + (s.style.hidden ? " · hidden" : "") + "</span></button>" + FW.sortButtons(s.id, name, i, list.length) + "</div>";
    }).join("") + "</div>" : '<div class="sub">This page has no sections yet.</div>') +
      '<button type="button" class="btn primary block mt12" data-act="addSection">' + B.icon("plus") + "Add section</button>" +
      (issues.length ? '<div class="fwb-check"><b>Before you publish</b>' + issues.slice(0, 12).map(function (x, i) { return '<button type="button" data-act="issue" data-id="' + i + '">' + B.icon("circle-alert") + "<span>" + esc(x.text) + "</span></button>"; }).join("") + (issues.length > 12 ? '<div class="sub">and ' + (issues.length - 12) + " more</div>" : "") + "</div>" : ""), "This page");
    P.issues = issues;
  };
  actions.overview = function () { B.canvas.select(null, false, true); P.page(); };
  actions.closePanel = P.close;
  actions.tipsDone = function () { localStorage.setItem("fw.builder.tips", "1"); P.page(true); };
  actions.open = function (el) { var id = el.getAttribute("data-id"); B.canvas.select(id, true, true); P.section(id, "content", true); };
  actions.addSection = function () { var id = B.canvas.selected(); B.edit.add(id ? B.index(id) + 1 : B.ed().doc.sections.length); };
  actions.issue = function (el) {
    var x = P.issues[Number(el.getAttribute("data-id"))];
    if (x.design) { P.design(x.design); return; }
    B.canvas.select(x.id, true, true); P.focus(x.id, x.path);
  };

  /* ---------- one section ---------- */

  P.follow = function (id) {
    if (!id) { if (now.kind === "section") { P.page(true); P.close(); } return; }
    if (now.kind === "section" && now.id === id) return;
    // On a phone the panel covers half the page, so it only opens when asked to.
    if (wide()) P.section(id); else { now = { kind: "section", id: id, tab: "content" }; P.section(id, null, false); }
  };
  P.section = function (id, tab, reveal) {
    var s = B.item(id);
    if (!s) { P.page(true); return; }
    var d = B.lib().defs[s.type];
    if (now.id !== id) open = {};
    now = { kind: "section", id: id, tab: tab || (now.kind === "section" && now.tab) || "content" };
    P.show('<div class="fwb-tabs" role="tablist">' + ["content", "look"].map(function (t) { return '<button type="button" role="tab" aria-selected="' + (now.tab === t) + '" data-act="tab" data-id="' + t + '">' + (t === "content" ? "Content" : "Look") + "</button>"; }).join("") + "</div>" +
      (now.tab === "content" ? fields(d.fields, s.props, "") + feedNote(d) : look(s, d)), d.name, true);
    if (reveal) P.reveal();
  };
  P.refresh = function () {
    var top = root.querySelector(".fwb-sidebody"), y = top ? top.scrollTop : 0;
    if (now.kind === "page") P.page(true);
    else if (now.kind === "design") P.design(now.part, true);
    else P.section(now.id);
    top = root.querySelector(".fwb-sidebody"); if (top) top.scrollTop = y;
  };
  actions.tab = function (el) { P.section(now.id, el.getAttribute("data-id")); };
  function feedNote(d) {
    if (!d.data && !d.only) return "";
    var shop = d.only === "shop" || d.data === "products" || d.data === "categories";
    return FW.note("info", shop ? "Filled from your shop" : "Filled from your posts", (shop ? "New products appear here by themselves. " : "New posts appear here by themselves. ") + '<a href="' + (shop ? "#/shop" : "#/pages/posts") + '">' + (shop ? "Go to products" : "Go to posts") + "</a>");
  }

  function idOf(path) { return "bf-" + path.replace(/\./g, "-"); }
  function fields(list, props, prefix) { return Object.keys(list).map(function (k) { return field(list[k], props[k], prefix + k); }).join(""); }
  function field(f, v, path) {
    var id = idOf(path), o = { id: id, label: f.label, value: v }, html;
    if (f.type === "toggle") return FW.toggle({ id: id, title: f.label, on: v });
    if (f.type === "list") return listField(f, v || [], path);
    if (f.type === "image") return imageField(f.label, v, path);
    if (f.type === "icon") return '<div class="field"><span class="lbl">' + esc(f.label) + '</span><button type="button" class="btn fwb-iconbtn" data-act="icon" data-path="' + path + '">' + (v ? B.icon(v) : "") + (v ? "Change icon" : "Choose an icon") + "</button></div>";
    if (f.type === "button") return '<div class="field fwb-link"><label class="lbl" for="' + id + '">' + esc(f.label) + '</label><input type="text" id="' + id + '" data-sub="label" value="' + esc(v ? v.label : "") + '" placeholder="No button" maxlength="120">' + linkButton(v ? v.href : "", path + ".href", !!(v && v.label)) + "</div>";
    if (f.type === "link") return '<div class="field"><span class="lbl">' + esc(f.label) + "</span>" + linkButton(v, path, false) + "</div>";
    if (f.type === "rich") return '<div class="field"><span class="lbl" id="' + id + '-l">' + esc(f.label) + '</span><div class="fwb-rich"><div class="fwb-richbar" data-richbar="' + path + '">' + B.textTools() + '</div><div class="fwb-richarea" id="' + id + '" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="' + id + '-l" data-rich="' + path + '">' + rich(v) + "</div></div></div>";
    if (f.type === "select") o.options = Object.keys(f.options).map(function (k) { return { value: k, label: f.options[k] }; });
    if (f.type === "category") o.options = [{ value: 0, label: "All of them" }].concat((B.lib().feeds.categories || []).map(function (c) { return { value: c.id, label: c.title }; }));
    if (f.type === "number") { o.type = "number"; o.min = f.min; o.max = f.max; o.inputmode = "numeric"; }
    if (f.type === "area") { o.type = "textarea"; o.rows = 3; }
    html = FW.field(o);
    return html;
  }
  function rich(v) { return String(v || "").replace(/href="(page:[^"]*)"/g, function (_, h) { return 'href="' + esc(FWB.safeHref(h, { links: B.lib().links })) + '"'; }); }
  function linkButton(href, path, needed) {
    var lost = needed && B.goesNowhere(href);
    return '<button type="button" class="fwb-goes' + (lost ? " lost" : "") + '" data-act="link" data-path="' + path + '">' + B.icon(lost ? "circle-alert" : "link") + "<span>" + esc(B.goesNowhere(href) ? "Choose where it goes" : "Goes to: " + B.linkText(href)) + "</span></button>";
  }
  var SPOTS = ["0% 0%", "50% 0%", "100% 0%", "0% 50%", "50% 50%", "100% 50%", "0% 100%", "50% 100%", "100% 100%"];
  function imageField(label, v, path) {
    return '<div class="field"><span class="lbl">' + esc(label) + '</span><div class="fwb-img"><button type="button" class="fwb-imgbtn" data-act="photo" data-path="' + path + '" aria-label="' + (v ? "Change photo" : "Choose a photo") + '">' + (v && v.src ? '<img src="' + esc(FW.safeUrl(v.src)) + '" alt="">' : B.icon("image")) + "</button><div><button type=\"button\" class=\"btn small\" data-act=\"photo\" data-path=\"" + path + '">' + (v ? "Change photo" : "Choose a photo") + "</button>" + (v ? '<button type="button" class="btn small ghost" data-act="noPhoto" data-path="' + path + '">Remove</button>' : "") + "</div></div>" +
      (v ? '<details class="fwb-more" data-open="' + path + '"' + (open[path] ? " open" : "") + '><summary>Description and crop</summary><label class="lbl" for="' + idOf(path) + '-alt">What is in the photo</label><input type="text" id="' + idOf(path) + '-alt" data-alt="' + path + '" value="' + esc(v.alt) + '" maxlength="300"><div class="help">Read aloud to people who cannot see it, and used by search engines.</div><span class="lbl mt12">Part that always stays visible</span><div class="fwb-spots">' + SPOTS.map(function (s, i) { return '<button type="button" data-act="spot" data-path="' + path + '" data-id="' + s + '" aria-pressed="' + ((v.focus || "50% 50%") === s) + '" aria-label="' + ["Top left", "Top", "Top right", "Left", "Middle", "Right", "Bottom left", "Bottom", "Bottom right"][i] + '"></button>'; }).join("") + "</div></details>" : "") + "</div>";
  }
  function titleOf(f, item) {
    var keys = Object.keys(f.fields), text = keys.filter(function (k) { return /text|area/.test(f.fields[k].type) && item[k]; })[0];
    return text ? String(item[text]) : f.itemLabel;
  }
  function listField(f, list, path) {
    var photos = f.fields.image && Object.keys(f.fields).length < 3, one = f.itemLabel.toLowerCase();
    return '<div class="field"><span class="lbl">' + esc(f.label) + '</span><div class="fwb-items" data-sort-group data-list="' + path + '">' + list.map(function (item, i) {
      var at = path + "." + i, name = titleOf(f, item), key = at, img = item.image && item.image.src;
      return '<details class="fwb-item" data-sort-id="' + i + '" data-sort-name="' + esc(name) + '" data-open="' + key + '"' + (open[key] ? " open" : "") + "><summary>" + (img ? '<img src="' + esc(FW.safeUrl(img)) + '" alt="">' : (item.icon ? B.icon(item.icon) : "")) + '<span class="grow ellip">' + esc(name) + "</span></summary><div>" + fields(f.fields, item, at + ".") +
        '<div class="fwb-itemend">' + FW.sortButtons(i, name, i, list.length) + '<button type="button" class="btn small danger" data-act="dropItem" data-path="' + path + '" data-id="' + i + '">Remove</button></div></div></details>';
    }).join("") + '</div><div class="btn-row">' + (photos ? '<button type="button" class="btn small" data-act="addPhotos" data-path="' + path + '">' + B.icon("plus") + "Add photos</button>" : '<button type="button" class="btn small" data-act="addItem" data-path="' + path + '">' + B.icon("plus") + "Add " + esc(one) + "</button>") + "</div></div>";
  }

  /* ---------- typing in the panel ---------- */

  function pathOf(el) { return el.id && el.id.indexOf("bf-") === 0 ? el.id.slice(3).replace(/-/g, ".") : ""; }
  function edit(e, final) {
    var t = e.target;
    if (now.kind === "design") { B.designInput(t, final); return; }
    if (now.kind !== "section" || !B.item(now.id)) return;
    var props = B.item(now.id).props, d = B.lib().defs[B.item(now.id).type];
    if (t.hasAttribute("data-rich")) { if (!final) B.edit.set(now.id, t.getAttribute("data-rich"), B.canvas.rich(t), true); return; }
    if (t.hasAttribute("data-alt")) { B.get(props, t.getAttribute("data-alt")).alt = t.value; B.changed("doc", true); return; }
    if (t.id === "bl-anchor") { if (final) { t.value = slug(t.value); B.edit.style(now.id, "anchor", t.value); } return; }
    var path = pathOf(t), f = path && B.fieldAt(d.fields, path);
    if (!f) return;
    if (t.type === "checkbox") { if (final) B.edit.set(now.id, path, t.checked); return; }
    if (t.tagName === "SELECT") { if (final) B.edit.set(now.id, path, f.type === "category" ? Number(t.value) : t.value); return; }
    if (final) return;
    if (f.type === "button") { B.edit.set(now.id, path + ".label", t.value, true); return; }
    if (f.type === "number") { var n = Math.round(Number(t.value)); if (t.value === "" || isNaN(n)) return; B.edit.set(now.id, path, Math.max(f.min || 0, Math.min(f.max || 100, n)), true); return; }
    B.edit.set(now.id, path, t.value, true);
  }
  function slug(v) { v = String(v).trim().replace(/^#/, "").replace(/[^A-Za-z0-9_-]+/g, "-").replace(/^[^A-Za-z]+|-+$/g, ""); return v.slice(0, 60); }
  /* Text typed on the page shows up here as well. */
  P.typed = function (id, path, value) {
    if (now.kind !== "section" || now.id !== id) return;
    var el = document.getElementById(idOf(path));
    if (!el) return;
    if (el.hasAttribute("data-rich")) el.innerHTML = rich(value); else el.value = value;
  };
  P.focus = function (id, path) {
    P.section(id, "content", true);
    var parts = path.split("."), at = "";
    parts.forEach(function (k) { at += (at ? "." : "") + k; if (/^\d+$/.test(k)) open[at] = true; });
    P.section(id, "content");
    var el = document.getElementById(idOf(path));
    if (el) { el.scrollIntoView({ block: "center" }); el.focus({ preventScroll: true }); if (el.select && el.type === "text") el.select(); }
  };

  function at(el) { return el.getAttribute("data-path"); }
  actions.icon = function (el) { B.edit.icon(now.id, at(el)); };
  actions.photo = function (el) { B.edit.photo(now.id, at(el)); };
  actions.noPhoto = function (el) { B.edit.set(now.id, at(el), null); P.refresh(); };
  actions.spot = function (el) { var v = B.clone(B.get(B.item(now.id).props, at(el))); v.focus = el.getAttribute("data-id"); B.edit.set(now.id, at(el), v); P.refresh(); };
  actions.link = function (el) {
    var path = at(el);
    if (now.kind === "design") { B.designLink(path); return; }
    B.pickLink(B.get(B.item(now.id).props, path)).then(function (to) { if (to !== null) { B.edit.set(now.id, path, to); P.refresh(); } });
  };
  actions.addItem = function (el) { open = {}; var i = B.edit.item(now.id, at(el), 0, "add"); if (i !== undefined) { open[at(el) + "." + i] = true; P.refresh(); } };
  actions.addPhotos = function (el) { B.edit.photos(now.id, at(el)); };
  actions.dropItem = function (el) { open = {}; B.edit.item(now.id, at(el), Number(el.getAttribute("data-id")), "remove"); };
  P.linkButton = linkButton; P.imageField = imageField;

  /* ---------- the look of one section ---------- */

  var TONES = [["base", "Plain"], ["soft", "Tinted"], ["brand", "Color"], ["dark", "Dark"], ["image", "Photo"]], SPACES = [["none", "None"], ["s", "Little"], ["m", "Normal"], ["l", "A lot"]];
  var PATTERNS = [["none", "None"], ["glow", "Glow"], ["dots", "Dots"], ["grid", "Grid"], ["waves", "Waves"], ["diagonal", "Stripes"]];
  function choice(key, list, value) {
    return '<div class="fwb-seg" role="group">' + list.map(function (x) { return '<button type="button" data-act="style" data-key="' + key + '" data-id="' + x[0] + '" aria-pressed="' + (x[0] === value) + '">' + x[1] + "</button>"; }).join("") + "</div>";
  }
  function look(s, d) {
    var c = B.ed().design.colors, fill = { base: [c.bg, c.text], soft: [c.soft, c.text], brand: [c.brand, c.brandText], dark: [c.dark, c.darkText] };
    return '<button type="button" class="btn block" data-act="layout">' + B.icon("layout-template") + 'Change the layout</button><div class="help mb10">Your words and photos stay.</div>' +
      '<div class="field"><span class="lbl">Background</span><div class="fwb-tones">' + TONES.map(function (t) {
        var paint = t[0] === "image" ? (s.style.image ? "background:center/cover url('" + esc(encodeURI(decodeURI(s.style.image.src))) + "');color:#fff" : "background:#e2e8f0;color:#0f172a") : "background:" + fill[t[0]][0] + ";color:" + fill[t[0]][1];
        return '<button type="button" data-act="tone" data-id="' + t[0] + '" aria-pressed="' + (s.style.tone === t[0]) + '"><i style="' + paint + '">Aa</i>' + t[1] + "</button>";
      }).join("") + "</div>" + (s.style.tone === "image" ? '<button type="button" class="btn small mt12" data-act="backdrop">Change the background photo</button>' : "") + "</div>" +
      '<div class="field"><span class="lbl">Space above and below</span>' + choice("space", SPACES, s.style.space) + '</div><div class="field"><span class="lbl">Pattern</span>' + choice("pattern", PATTERNS, s.style.pattern) + "</div>" +
      FW.toggle({ id: "bl-hidden", title: "Hide from visitors", sub: "Keep it here for later", on: !!s.style.hidden, change: "hide" }) +
      '<details class="fwb-more"><summary>Name for links</summary><label class="lbl" for="bl-anchor">Name</label><input type="text" id="bl-anchor" value="' + esc(s.style.anchor || "") + '" placeholder="prices" maxlength="60" autocapitalize="none"><div class="help">Lets you link straight to this section, for example with yoursite.com/#prices.</div></details>';
  }
  actions.layout = function () { B.edit.layout(now.id); };
  actions.backdrop = function () { B.edit.backdrop(now.id).then(function () { P.refresh(); }); };
  actions.hide = function () { B.edit.hide(now.id); };
  actions.style = function (el) { B.edit.style(now.id, el.getAttribute("data-key"), el.getAttribute("data-id")); P.refresh(); };
  actions.tone = function (el) {
    var t = el.getAttribute("data-id");
    if (t === "image" && !B.item(now.id).style.image) { actions.backdrop(); return; }
    B.edit.style(now.id, "tone", t); P.refresh();
  };
})(window.FW);
</script>
@endverbatim
