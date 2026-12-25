/*
 * FlareWeber builder: renders section templates and the design in the browser.
 * src/Builder/Template.php and Design.php do the same on the server; the
 * tests render every section with both and compare. Change them together.
 */
(function (root, factory) {
  if (typeof module === "object" && module.exports) module.exports = factory();
  else root.FWB = factory();
})(typeof self !== "undefined" ? self : this, function () {
  "use strict";

  var TAG = /\{\{\s*([#^\/&]?)\s*([^}]*?)\s*\}\}/g;
  var HELPERS = { e: 1, br: 1, icon: 1, img: 1, btn: 1, href: 1, map: 1, video: 1, frame: 1 };
  var cache = {};

  function esc(v) {
    return String(v == null || v === false || v === true ? "" : typeof v === "object" ? "" : v)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
  }

  function parse(source) {
    if (cache[source]) return cache[source];
    var rootNode = { body: [] }, stack = [rootNode], last = 0, m;
    TAG.lastIndex = 0;
    while ((m = TAG.exec(source))) {
      var top = stack[stack.length - 1];
      if (m.index > last) top.body.push({ t: "text", v: source.slice(last, m.index) });
      last = TAG.lastIndex;
      if (m[1] === "#" || m[1] === "^") {
        var node = { t: m[1], key: m[2], body: [] };
        top.body.push(node);
        stack.push(node);
      } else if (m[1] === "/") {
        if (stack.length < 2 || top.key !== m[2]) throw new Error("Unexpected {{/" + m[2] + "}}");
        stack.pop();
      } else if (m[1] === "&") {
        top.body.push({ t: "&", key: m[2] });
      } else {
        var args = (m[2].match(/"[^"]*"|\S+/g) || []).map(function (a) { return a.replace(/^"|"$/g, ""); });
        if (HELPERS[args[0]]) top.body.push({ t: "h", name: args[0], args: args.slice(1) });
        else top.body.push({ t: "v", key: m[2] });
      }
    }
    if (stack.length > 1) throw new Error("Missing {{/" + stack.pop().key + "}}");
    if (last < source.length) rootNode.body.push({ t: "text", v: source.slice(last) });
    return (cache[source] = rootNode.body);
  }

  function isObject(v) { return v !== null && typeof v === "object" && !Array.isArray(v); }
  function filled(v) {
    if (Array.isArray(v)) return v.length > 0;
    if (isObject(v)) {
      if ("src" in v) return !!v.src;
      if ("label" in v && "href" in v) return !!v.label;
      return Object.keys(v).length > 0;
    }
    return v !== null && v !== undefined && v !== false && v !== "" && v !== 0;
  }

  /** The value of a key and the path of the object it was found in. */
  function find(frames, key) {
    var parts = key.split("."), i;
    if (key === ".") return { value: frames[frames.length - 1].value, path: frames[frames.length - 1].path };
    for (i = frames.length - 1; i >= 0; i--) {
      var v = frames[i].value;
      if (isObject(v) && Object.prototype.hasOwnProperty.call(v, parts[0])) {
        var path = frames[i].path;
        parts.forEach(function (p) {
          v = v !== null && typeof v === "object" && Object.prototype.hasOwnProperty.call(v, p) ? v[p] : undefined;
          path += (path ? "." : "") + p;
        });
        return { value: v, path: path };
      }
    }
    return { value: undefined, path: frames[0].path + (frames[0].path ? "." : "") + key };
  }

  function safeHref(value, opts) {
    var href = String(isObject(value) ? value.href || "" : value == null ? "" : value).trim();
    var page = /^page:([\w\/-]*)(#[\w-]+)?$/.exec(href);
    if (page) return opts.links && opts.links[page[1]] ? opts.links[page[1]] + (page[2] || "") : "#";
    return /^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i.test(href) && !/[\s<>"]/.test(href) ? href : "#";
  }

  function svg(name, opts) {
    var body = opts.icons && opts.icons[name];
    return body ? '<svg class="s-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + "</svg>" : "";
  }

  function encode(text) {
    return encodeURIComponent(text).replace(/[!'()*]/g, function (c) { return "%" + c.charCodeAt(0).toString(16).toUpperCase(); });
  }

  function frame(src, title) {
    return '<iframe src="' + esc(src) + '" title="' + title + '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
  }

  /** YouTube and Vimeo addresses, or a video file. */
  function video(value) {
    var url = typeof value === "string" ? value.trim() : "";
    var yt = /^https:\/\/(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^\s#]*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{6,20})/.exec(url);
    if (yt) return frame("https://www.youtube-nocookie.com/embed/" + yt[1], "Video");
    var vimeo = /^https:\/\/(?:www\.|player\.)?vimeo\.com\/(?:video\/)?(\d{4,12})/.exec(url);
    if (vimeo) return frame("https://player.vimeo.com/video/" + vimeo[1], "Video");
    return /^(https:\/\/|\/(?!\/))[^\s<>"?#]+\.(mp4|webm)$/i.test(url) ? '<video src="' + esc(url) + '" controls playsinline preload="metadata"></video>' : "";
  }

  function helper(node, frames, opts) {
    var a = node.args, edit = !!opts.edit;
    if (node.name === "e") {
      if (!edit) return "";
      if (!a.length) return ' data-e-item="' + esc(frames[frames.length - 1].path) + '"';
      return ' data-e="' + esc(find(frames, a[0]).path) + '"';
    }
    if (node.name === "icon") {
      if (a[0].charAt(0) === "=") return svg(a[0].slice(1), opts);
      var ic = find(frames, a[0]);
      var drawn = svg(ic.value, opts);
      return edit && drawn ? '<span class="s-ico" data-e-icon="' + esc(ic.path) + '">' + drawn + "</span>" : drawn ? '<span class="s-ico">' + drawn + "</span>" : "";
    }
    var f = find(frames, a[0]);
    if (node.name === "br") return esc(f.value).replace(/\r\n|\r|\n/g, "<br>");
    if (node.name === "href") return esc(safeHref(f.value, opts));
    if (node.name === "map") return filled(f.value) ? frame("https://www.google.com/maps?output=embed&q=" + encode(String(f.value).replace(/\s+/g, " ").trim()), "Map") : "";
    if (node.name === "video") return video(f.value);
    if (node.name === "frame") return /^https:\/\/[^\s<>"]+$/.test(f.value || "") ? frame(f.value, "Embedded page") : "";
    if (node.name === "btn") {
      if (!isObject(f.value) || !f.value.label) return "";
      return '<a class="' + esc(a[1] || "s-btn") + '" href="' + esc(safeHref(f.value, opts)) + '"' +
        (/^https?:/i.test(f.value.href || "") ? ' target="_blank" rel="noopener"' : "") +
        (edit ? ' data-e-btn="' + esc(f.path) + '"' : "") + ">" + esc(f.value.label) + "</a>";
    }
    if (node.name === "img") {
      var img = isObject(f.value) ? f.value : {}, mark = edit ? ' data-e-img="' + esc(f.path) + '"' : "";
      if (!img.src || !/^(https?:\/\/|\/(?!\/))/.test(img.src)) return edit ? '<span class="' + esc(((a[1] || "") + " s-empty").trim()) + '"' + mark + "></span>" : "";
      return "<img" + (a[1] ? ' class="' + esc(a[1]) + '"' : "") + ' src="' + esc(img.src) + '" alt="' + esc(img.alt || "") + '"' +
        (/^\d{1,3}% \d{1,3}%$/.test(img.focus || "") ? ' style="object-position:' + img.focus + '"' : "") + ' loading="lazy" decoding="async"' + mark + ">";
    }
    return "";
  }

  function run(nodes, frames, opts) {
    return nodes.map(function (n) {
      if (n.t === "text") return n.v;
      if (n.t === "h") return helper(n, frames, opts);
      if (n.key === "@n") return String(frames[frames.length - 1].n || "");
      if (n.key === "@h") return opts.first ? "h1" : "h2";
      var f = find(frames, n.key);
      if (n.t === "v") return esc(f.value);
      if (n.t === "&") return typeof f.value === "string" ? f.value.replace(/href="(page:[^"]*)"/g, function (_, href) { return 'href="' + esc(safeHref(href, opts)) + '"'; }) : "";
      if (n.t === "^") return filled(f.value) ? "" : run(n.body, frames, opts);
      if (!filled(f.value)) return "";
      if (Array.isArray(f.value)) {
        return f.value.map(function (item, i) { return run(n.body, frames.concat({ value: item, path: f.path + "." + i, n: i + 1 }), opts); }).join("");
      }
      return run(n.body, isObject(f.value) ? frames.concat({ value: f.value, path: f.path, n: frames[frames.length - 1].n }) : frames, opts);
    }).join("");
  }

  function render(source, props, opts) {
    return run(parse(source), [{ value: props, path: "", n: 0 }], opts);
  }

  function pick(value, allowed, fallback) { return allowed.indexOf(value) >= 0 ? value : fallback; }

  /** Products, posts or categories for a section that lists them. */
  function feed(def, props, opts) {
    if (!def.data) return {};
    var data = opts.data || {}, all = data[def.data] || [], out = {};
    if (def.data === "listing") return data.listing || {};
    var list = opts.edit && !all.length ? (opts.samples || {})[def.data] || [] : all;
    var category = Number(props.category) || 0, count = Math.min(24, Math.max(1, Math.floor(Number(def.limit || props.count)) || 6));
    if (category && all.length) list = list.filter(function (x) { return (x.categories || []).indexOf(category) >= 0; });
    out[def.data] = list.slice(0, count);
    return out;
  }

  /**
   * One section of a page document. def = {id, category, html, defaults, data?}.
   * opts.first: the heading of this section is the page's h1.
   */
  function section(def, item, opts) {
    var props = {}, style = item.style || {}, base = def.style || {}, k;
    for (k in def.defaults) props[k] = def.defaults[k];
    for (k in item.props || {}) props[k] = item.props[k];
    var data = feed(def, props, opts);
    if (def.data && def.data !== "listing" && !data[def.data].length && !opts.edit) return "";
    var picture = style.image === undefined ? base.image : style.image;
    var image = isObject(picture) && /^(https?:\/\/|\/(?!\/))[^\s"'()<>\\]+$/.test(picture.src || "") ? picture : null;
    var tone = pick(style.tone || base.tone, ["base", "soft", "brand", "dark", "image"], "base");
    if (tone === "image" && !image) tone = "dark";
    return '<section class="s s-' + def.category + " s-" + def.id + '" id="' + esc(/^[\w-]+$/.test(style.anchor || "") ? style.anchor : item.id) + '" data-tone="' + tone +
      '" data-space="' + pick(style.space || base.space, ["none", "s", "m", "l"], "m") + '" data-pattern="' + pick(style.pattern || base.pattern, ["none", "dots", "grid", "glow", "waves", "diagonal"], "none") + '"' +
      (opts.edit ? ' data-e-section="' + esc(item.id) + '"' + (style.hidden ? " data-hidden" : "") : "") + ">" +
      (tone === "image" ? '<img class="s-bgimg" src="' + esc(image.src) + '" alt="" loading="lazy" decoding="async"' + (/^\d{1,3}% \d{1,3}%$/.test(image.focus || "") ? ' style="object-position:' + image.focus + '"' : "") + ">" : "") +
      run(parse(def.html), [{ value: data, path: "@data" }, { value: props, path: "", n: 0 }], opts) + "</section>";
  }

  var COLORS = ["bg", "soft", "text", "muted", "line", "brand", "brandText", "accent", "dark", "darkText"];
  var RADIUS = { none: [0, 0, 0], s: [6, 10, 6], m: [12, 18, 10], l: [20, 32, 16] };
  var SIZE = { s: ".94", m: "1", l: "1.08" };

  function light(hex) {
    var c = [1, 3, 5].map(function (i) { var v = parseInt(hex.slice(i, i + 2), 16) / 255; return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  /** Contrast between two colours, from 1 (the same) to 21. */
  function contrast(a, b) { var x = light(a), y = light(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }

  /** The custom properties of a design, for .fw-site. */
  function vars(design, families) {
    var r = RADIUS[design.radius], head = families[design.fonts.heading], c = design.colors;
    // A dark brand colour would disappear on dark sections; buttons there turn light instead.
    var seen = contrast(c.brand, c.dark) >= 2;
    return COLORS.map(function (name) { return "--s-" + name + ":" + design.colors[name] + ";"; }).join("") +
      "--s-darkAcc:" + (seen ? c.brand : c.darkText) + ";--s-darkAccText:" + (seen ? c.brandText : c.dark) + ";--s-font-head:" + head.stack + ";--s-font-body:" + families[design.fonts.body].stack +
      ";--s-head-weight:" + design.fonts.weight + ";--s-head-track:" + (head.category === "script" || head.category === "mono" ? "0" : "-.015em") +
      ";--s-radius:" + r[0] + "px;--s-radius-l:" + r[1] + "px;--s-btn-radius:" + (design.pill ? 999 : r[2]) + "px" +
      ";--s-size:" + SIZE[design.size] + ";--s-logo-h:" + design.logoHeight + "px";
  }

  function css(design, families) {
    return ":root{--fw-accent:" + design.colors.brand + ";--fw-accent-text:" + design.colors.brandText + "}.fw-site{" + vars(design, families) + "}";
  }

  function fontFaces(ids, families, base) {
    return ids.filter(function (id, i) { return ids.indexOf(id) === i; }).map(function (id) {
      return families[id].files.map(function (f) {
        return '@font-face{font-family:"' + families[id].name + '";font-style:' + f.style + ";font-weight:" + f.weight +
          ';font-display:swap;src:url("' + base + "/fonts/" + f.file + '") format("woff2");unicode-range:' + f.range + "}";
      }).join("");
    }).join("");
  }

  return { contrast: contrast, vars: vars, css: css, fontFaces: fontFaces, render: render, section: section, parse: parse, esc: esc, svg: svg, safeHref: safeHref, filled: filled };
});
