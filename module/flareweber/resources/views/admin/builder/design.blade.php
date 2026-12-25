@verbatim
<script>
/* The look of the whole site: colors, fonts, shapes, logo, header and footer. */
(function (FW) {
  "use strict";
  var B = FW.builder, P = B.panel, A = P.actions, esc = FW.esc;
  var PARTS = [["colors", "Colors"], ["fonts", "Fonts"], ["shapes", "Shapes"], ["logo", "Name and logo"], ["header", "Header"], ["footer", "Footer"]];
  var own = false, allFonts = false;

  function d() { return B.ed().design; }
  function changed(soon) { B.changed("design", soon); B.canvas.look(); B.canvas.chrome(); }

  P.design = function (part, quiet) {
    var now = P.kind();
    part = part || (now.kind === "design" ? now.part : "colors");
    P.set({ kind: "design", part: part });
    if (!quiet) { B.canvas.select(null, false, true); P.reveal(); }
    P.show('<div class="chips scroll">' + PARTS.map(function (p) { return '<button type="button" class="chip' + (p[0] === part ? " on" : "") + '" data-act="part" data-id="' + p[0] + '" aria-pressed="' + (p[0] === part) + '">' + p[1] + "</button>"; }).join("") + "</div>" + VIEW[part]() +
      (part === "header" || part === "footer" || part === "logo" ? "" : '<a class="btn block mt16" href="#/templates">' + B.icon("sparkles") + "Browse all templates</a>"), "Design of your site", true);
    var on = document.querySelector(".fwb-side .chip.on");
    if (on) on.parentNode.scrollLeft = on.offsetLeft - 60;
  };
  A.part = function (el) { P.design(el.getAttribute("data-id"), true); };
  function refresh() { var b = document.querySelector(".fwb-sidebody"), y = b ? b.scrollTop : 0; P.design(null, true); b = document.querySelector(".fwb-sidebody"); if (b) b.scrollTop = y; }

  function seg(key, list, value) {
    return '<div class="fwb-seg" role="group">' + list.map(function (x) { return '<button type="button" data-act="setDesign" data-key="' + key + '" data-id="' + x[0] + '" aria-pressed="' + (x[0] === value) + '">' + x[1] + "</button>"; }).join("") + "</div>";
  }
  function line(label, html) { return '<div class="field"><span class="lbl">' + label + "</span>" + html + "</div>"; }
  A.setDesign = function (el) { B.put(d(), el.getAttribute("data-key"), el.getAttribute("data-id")); changed(); refresh(); };

  /* ---------- colors ---------- */

  function rgb(h) { return [1, 3, 5].map(function (i) { return parseInt(h.slice(i, i + 2), 16); }); }
  function mix(a, b, share) { var x = rgb(a), y = rgb(b); return "#" + x.map(function (v, i) { return Math.round(v * share + y[i] * (1 - share)).toString(16).padStart(2, "0"); }).join(""); }
  function readable(on, wish) { return wish && FWB.contrast(on, wish) >= 4.5 ? wish : (FWB.contrast(on, "#ffffff") >= FWB.contrast(on, "#111111") ? "#ffffff" : "#111111"); }
  /* People pick four colors, everything else follows from them and stays readable. */
  function derive(c) {
    var text = FWB.contrast(c.bg, c.text) >= 4.5 ? c.text : readable(c.bg), night = FWB.contrast(c.bg, "#ffffff") > FWB.contrast(c.bg, "#000000");
    var dark = night ? mix(c.bg, "#000000", 0.55) : mix(c.brand, "#101014", 0.22);
    var brand = c.brand, steps = 0;
    while (FWB.contrast(brand, c.bg) < 3 && steps++ < 12) brand = mix(brand, text, 0.88);
    return { bg: c.bg, text: text, brand: brand, accent: c.accent, brandText: readable(brand), soft: mix(c.brand, c.bg, night ? 0.1 : 0.07), line: mix(text, c.bg, 0.14), muted: soften(text, c.bg), dark: dark, darkText: readable(dark, night ? text : mix(c.bg, "#ffffff", 0.7)) };
  }
  function soften(text, bg) { var s = 0.62, m; do { m = mix(text, bg, s); s += 0.05; } while (FWB.contrast(m, bg) < 4.6 && s < 1); return m; }
  var MOODS = { clean: "Clean", warm: "Warm", bold: "Bold", natural: "Natural", elegant: "Elegant", playful: "Playful", dark: "Dark" };

  B.paletteButtons = function (current) {
    var list = B.lib().palettes;
    return Object.keys(MOODS).map(function (m) {
      return '<div class="fwb-mood">' + MOODS[m] + '</div><div class="fwb-pals">' + list.filter(function (p) { return p.mood === m; }).map(function (p) {
        var c = p.colors;
        return '<button type="button" data-act="palette" data-id="' + p.id + '" aria-pressed="' + (p.id === current) + '"><i style="background:' + c.bg + '"><u style="background:' + c.brand + '"></u><u style="background:' + c.accent + '"></u><u style="background:' + c.dark + '"></u></i>' + esc(p.name) + "</button>";
      }).join("") + "</div>";
    }).join("");
  };
  function colors() {
    var c = d().colors, mine = own || d().palette === "custom";
    return (mine ? '<div class="fwb-colors">' + [["brand", "Main color", "Buttons and links"], ["bg", "Background", ""], ["text", "Text", ""], ["accent", "Second color", "Small details"]].map(function (x) {
      return '<label><input type="color" data-color="' + x[0] + '" value="' + c[x[0]] + '"><span><b>' + x[1] + "</b>" + (x[2] ? "<small>" + x[2] + "</small>" : "") + "</span></label>";
    }).join("") + '</div><div class="help mb10">All other shades are worked out from these, so text stays easy to read.</div>' : '<button type="button" class="btn block mb10" data-act="own">' + B.icon("palette") + "Use my own colors</button>") + B.paletteButtons(d().palette);
  }
  A.own = function () { own = true; refresh(); };
  A.palette = function (el) {
    var p = B.lib().palettes.filter(function (x) { return x.id === el.getAttribute("data-id"); })[0];
    own = false; d().palette = p.id; d().colors = B.clone(p.colors); changed(); refresh();
  };

  /* ---------- fonts ---------- */

  function fonts() {
    var l = B.lib(), f = d().fonts, fam = l.fonts.families;
    B.useFonts(l.fonts.pairs.reduce(function (o, p) { return o.concat(p.heading, p.body); }, []));
    function options(v) { return Object.keys(fam).map(function (k) { return { value: k, label: fam[k].name }; }); }
    return '<div class="fwb-fonts">' + l.fonts.pairs.map(function (p) {
      return '<button type="button" data-act="pair" data-id="' + p.id + '" aria-pressed="' + (p.heading === f.heading && p.body === f.body) + '"><b style="font-family:' + esc(fam[p.heading].stack) + ";font-weight:" + p.headingWeight + '">' + esc(p.name) + '</b><span style="font-family:' + esc(fam[p.body].stack) + '">The quick brown fox</span></button>';
    }).join("") + "</div>" + line("Text size", seg("size", [["s", "Small"], ["m", "Normal"], ["l", "Large"]], d().size)) +
      '<details class="fwb-more" data-open="allfonts"' + (allFonts ? " open" : "") + "><summary>Mix my own</summary>" + FW.field({ id: "bd-heading", label: "Headings", value: f.heading, options: options() }) + FW.field({ id: "bd-body", label: "Text", value: f.body, options: options() }) + "</details>";
  }
  A.pair = function (el) {
    var p = B.lib().fonts.pairs.filter(function (x) { return x.id === el.getAttribute("data-id"); })[0];
    d().fonts = { heading: p.heading, body: p.body, weight: String(p.headingWeight) }; changed(); refresh();
  };

  function weightOf(font) { var p = B.lib().fonts.pairs.filter(function (x) { return x.heading === font; })[0]; return p ? String(p.headingWeight) : "600"; }

  function shapes() {
    return line("Corners", seg("radius", [["none", "Sharp"], ["s", "Slight"], ["m", "Round"], ["l", "Very round"]], d().radius)) + line("Buttons", seg("buttons", [["solid", "Filled"], ["outline", "Outline"], ["soft", "Soft"]], d().buttons)) +
      FW.toggle({ id: "bd-pill", title: "Pill-shaped buttons", on: d().pill });
  }

  /* ---------- name, header, footer ---------- */

  function logo() {
    var v = d().logo;
    return FW.field({ id: "bd-name", label: "Name of the site", value: B.ed().name, maxlength: 120, help: "Shown at the top of every page when there is no logo." }) + P.imageField("Logo", v, "logo").replace(/<details[\s\S]*<\/details>/, "") +
      (v ? '<div class="field"><label class="lbl" for="bd-logo">Size of the logo</label><input type="range" id="bd-logo" min="24" max="90" value="' + d().logoHeight + '"></div>' : "");
  }
  var TONES = [["base", "Plain"], ["soft", "Tinted"], ["brand", "Color"], ["dark", "Dark"]];
  function header() {
    var h = d().header;
    return line("Arrangement", seg("header.layout", [["left", "Name left"], ["center", "Name in the middle"], ["split", "Menu left"]], h.layout)) + line("Background", seg("header.tone", TONES, h.tone)) +
      '<div class="field fwb-link"><label class="lbl" for="bd-hbutton">Button</label><input type="text" id="bd-hbutton" value="' + esc(h.button.label) + '" placeholder="No button" maxlength="40">' + P.linkButton(h.button.href, "header.button.href", !!h.button.label) + "</div>" +
      FW.toggle({ id: "bd-sticky", title: "Stays visible while scrolling", on: h.sticky }) + FW.toggle({ id: "bd-search", title: "Search", on: h.search }) + FW.toggle({ id: "bd-account", title: "Customer account", sub: "For shops", on: h.account }) +
      '<a class="btn block mt16" href="#/menus">' + B.icon("menu") + "Edit the menu</a>";
  }
  var NETS = [["instagram", "Instagram"], ["facebook", "Facebook"], ["tiktok", "TikTok"], ["youtube", "YouTube"], ["linkedin", "LinkedIn"], ["x-twitter", "X"], ["pinterest", "Pinterest"], ["whatsapp", "WhatsApp"]];
  function footer() {
    var f = d().footer, icons = B.lib().icons;
    var c = {}; f.contact.forEach(function (x) { c[x.icon] = x.text; });
    return line("Arrangement", seg("footer.layout", [["columns", "Columns"], ["simple", "One line"], ["center", "Centered"]], f.layout)) + line("Background", seg("footer.tone", TONES, f.tone)) +
      FW.field({ id: "bd-ftext", label: "Short text", type: "textarea", rows: 2, value: f.text }) +
      FW.field({ id: "bd-cmail", label: "Email", type: "email", value: c.mail || "", autocapitalize: "none" }) + FW.field({ id: "bd-cphone", label: "Phone", value: c.phone || "" }) + FW.field({ id: "bd-cmap", label: "Address", type: "textarea", rows: 2, value: c["map-pin"] || "" }) +
      '<div class="h3 mt16">Social media</div>' + NETS.filter(function (n) { return icons[n[0]]; }).map(function (n) {
        var hit = f.social.filter(function (s) { return s.icon === n[0]; })[0];
        return '<div class="fwb-net">' + B.icon(n[0]) + '<input type="text" data-net="' + n[0] + '" data-name="' + n[1] + '" aria-label="Address of your ' + n[1] + ' page" placeholder="' + n[1] + ' address" value="' + esc(hit ? hit.href : "") + '" autocapitalize="none"></div>';
      }).join("") + '<div class="help mb10">Paste the address of your page. Empty ones are not shown.</div>' + FW.field({ id: "bd-copy", label: "Last line", value: f.copyright, placeholder: "© " + new Date().getFullYear() + " " + B.ed().name });
  }
  var VIEW = { colors: colors, fonts: fonts, shapes: shapes, logo: logo, header: header, footer: footer };

  function contact() {
    var f = d().footer, rest = f.contact.filter(function (x) { return ["mail", "phone", "map-pin"].indexOf(x.icon) < 0; }), mail = FW.val("bd-cmail"), phone = FW.val("bd-cphone"), map = FW.val("bd-cmap"), list = [];
    if (mail) list.push({ icon: "mail", text: mail, href: FW.isEmail(mail) ? "mailto:" + mail : "" });
    if (phone) list.push({ icon: "phone", text: phone, href: "tel:" + phone.replace(/[^\d+]/g, "") });
    if (map) list.push({ icon: "map-pin", text: map, href: "" });
    f.contact = list.concat(rest);
  }
  /* Everything typed or switched in this panel lands here. */
  B.designInput = function (t, final) {
    var v = t.type === "checkbox" ? t.checked : t.value, x = d();
    if (t.hasAttribute("data-color")) {
      var c = B.clone(x.colors); c[t.getAttribute("data-color")] = v;
      x.palette = "custom"; x.colors = derive(c); changed(!final);
      return;
    }
    if (t.hasAttribute("data-net")) {
      var url = v.trim() ? FW.richText.normalUrl(v) : "", icon = t.getAttribute("data-net"), order = NETS.map(function (n) { return n[0]; });
      x.footer.social = x.footer.social.filter(function (s) { return s.icon !== icon; }).concat(url ? [{ icon: icon, title: t.getAttribute("data-name"), href: url }] : []).sort(function (a, b) { return order.indexOf(a.icon) - order.indexOf(b.icon); });
      changed(true); return;
    }
    if (final && t.type !== "checkbox" && t.tagName !== "SELECT") return;
    switch (t.id) {
      case "bd-heading": case "bd-body": x.fonts[t.id === "bd-heading" ? "heading" : "body"] = v; allFonts = true; if (t.id === "bd-heading") x.fonts.weight = weightOf(v); break;
      case "bd-pill": x.pill = v; break;
      case "bd-sticky": x.header.sticky = v; break;
      case "bd-search": x.header.search = v; break;
      case "bd-account": x.header.account = v; break;
      case "bd-name": if (!v.trim()) return; B.ed().name = v.trim(); break;
      case "bd-logo": x.logoHeight = Number(v); break;
      case "bd-hbutton": x.header.button.label = v; break;
      case "bd-ftext": x.footer.text = v; break;
      case "bd-copy": x.footer.copyright = v; break;
      case "bd-cmail": case "bd-cphone": case "bd-cmap": contact(); break;
      default: return;
    }
    changed(true);
  };
  B.designLink = function (path) { B.pickLink(B.get(d(), path)).then(function (to) { if (to !== null) { B.put(d(), path, to); changed(); refresh(); } }); };

  /* The logo uses the same field as photos in a section. */
  ["photo", "noPhoto"].forEach(function (name) {
    var section = A[name];
    A[name] = function (el) {
      if (P.kind().kind !== "design") { section(el); return; }
      if (name === "noPhoto") { d().logo = null; changed(); refresh(); return; }
      B.pickPhoto({ current: d().logo, tab: "mine" }).then(function (p) { if (p) { d().logo = p; changed(); refresh(); } });
    };
  });
})(window.FW);
</script>
@endverbatim
