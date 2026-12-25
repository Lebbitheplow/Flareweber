@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;

  /* ---------- sanitizer: rebuilds the markup from a small allowlist ---------- */

  var KEEP = { P: 1, BR: 1, STRONG: 1, EM: 1, H2: 1, H3: 1, UL: 1, OL: 1, LI: 1, A: 1, BLOCKQUOTE: 1, IMG: 1 };
  var RENAME = { B: "STRONG", I: "EM", H1: "H2", H4: "H3", H5: "H3", H6: "H3" };
  var DROP = /^(SCRIPT|STYLE|HEAD|TITLE|META|LINK|TEMPLATE|IFRAME|OBJECT|EMBED|SVG|MATH|NOSCRIPT|FORM|INPUT|BUTTON|SELECT|TEXTAREA|AUDIO|VIDEO|CANVAS)$/;
  var BLOCK = /^(P|H2|H3|UL|OL|BLOCKQUOTE)$/;
  var SECTION = /^(DIV|SECTION|ARTICLE|HEADER|FOOTER|MAIN|ASIDE|FIGURE|FIGCAPTION|TABLE|TBODY|THEAD|TR|TD|TH|DL|DT|DD|PRE|ADDRESS)$/;

  /* Inline styles from office suites that stand for bold and italic. */
  function styleTags(el) {
    var st = el.style || {}, out = [];
    var w = st.fontWeight;
    if (w === "bold" || Number(w) >= 600) out.push("STRONG");
    if (st.fontStyle === "italic") out.push("EM");
    return out;
  }

  function clean(html) {
    var doc = new DOMParser().parseFromString("<body>" + String(html || "") + "</body>", "text/html"); // inert: nothing loads or runs
    var root = doc.createElement("div");
    var block = null; // open paragraph that collects loose inline content

    function inlineTarget(parent) {
      if (parent !== root) return parent;
      if (!block) { block = doc.createElement("P"); root.appendChild(block); }
      return block;
    }
    function walk(node, parent) {
      Array.prototype.slice.call(node.childNodes).forEach(function (n) {
        if (n.nodeType === 3) {
          var text = n.nodeValue.replace(/[\t\r\n ]+/g, " ");
          if (text === "" || (text === " " && parent === root && !block)) return;
          inlineTarget(parent).appendChild(doc.createTextNode(text));
          return;
        }
        if (n.nodeType !== 1) return;
        var tag = n.tagName.toUpperCase();
        if (DROP.test(tag)) return;
        tag = RENAME[tag] || tag;
        // Google Docs wraps everything in <b style="font-weight:normal">.
        if (tag === "STRONG" && /^(normal|400)$/.test(n.style.fontWeight)) { walk(n, parent); return; }

        if (SECTION.test(tag)) {
          if (parent === root) { block = null; walk(n, root); block = null; }
          else walk(n, parent);
          return;
        }
        if (!KEEP[tag]) {
          var target = parent;
          styleTags(n).forEach(function (t) { var w = doc.createElement(t); inlineTarget(target).appendChild(w); target = w; });
          walk(n, target);
          return;
        }
        var el = doc.createElement(tag);
        if (tag === "A") {
          var href = FW.safeUrl(n.getAttribute("href"));
          if (!href) { walk(n, parent); return; }
          el.setAttribute("href", href);
          if (n.getAttribute("target") === "_blank") { el.setAttribute("target", "_blank"); el.setAttribute("rel", "noopener"); }
        }
        if (tag === "IMG") {
          var src = FW.safeUrl(n.getAttribute("src"));
          if (!src || /^mailto:/i.test(src)) return;
          el.setAttribute("src", src);
          el.setAttribute("alt", n.getAttribute("alt") || "");
          inlineTarget(parent).appendChild(el);
          return;
        }
        if (tag === "BR") { if (parent !== root || block) inlineTarget(parent).appendChild(el); return; }
        if (tag === "LI" && !/^(UL|OL)$/.test(parent.tagName)) { walk(n, parent); return; }
        if (BLOCK.test(tag)) {
          var list = /^(UL|OL)$/.test(tag);
          // Blocks live at the top level, inside quotes, or as lists inside list items.
          if (parent === root || parent.tagName === "BLOCKQUOTE" || (list && parent.tagName === "LI")) {
            if (parent === root) block = null;
            parent.appendChild(el);
            walk(n, el);
            if (parent === root) block = null;
          } else walk(n, parent);
          return;
        }
        (tag === "LI" ? parent : inlineTarget(parent)).appendChild(el);
        walk(n, el);
      });
    }
    walk(doc.body, root);

    // Drop what is empty, including blank lines: spacing is the job of the template.
    Array.prototype.slice.call(root.querySelectorAll("p,h2,h3,li,ul,ol,blockquote,strong,em,a")).reverse().forEach(function (el) {
      if (!el.textContent.replace(/\u00a0/g, " ").trim() && !el.querySelector("img")) el.remove();
    });
    return root.innerHTML;
  }

  /* True when cleaning would throw away layout, modules or styling made in the site editor. */
  function isComplex(html) {
    if (!html) return false;
    var body = new DOMParser().parseFromString("<body>" + html + "</body>", "text/html").body;
    if (body.querySelector("[style*=background], [style*=grid], [style*=flex], module, table, iframe, video, audio, form, svg, script, style, figure, pre")) return true;
    // Microweber wraps plain text in div.element; any other class on a block is a layout.
    return Array.prototype.some.call(body.querySelectorAll("[class]"), function (el) {
      return !/^(P|SPAN|A|IMG|STRONG|EM|B|I|LI)$/.test(el.tagName) && Array.prototype.some.call(el.classList, function (c) { return !/^(element|edit|editable|lead)$/.test(c); });
    });
  }

  /* ---------- editor ---------- */

  var TOOLS = [
    ["bold", "Bold", "<b>B</b>"], ["italic", "Italic", "<i>I</i>"], ["h2", "Heading 2", "H2"], ["h3", "Heading 3", "H3"],
    ["ul", "Bulleted list", '<svg viewBox="0 0 24 24"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r=".8"/><circle cx="4.5" cy="12" r=".8"/><circle cx="4.5" cy="18" r=".8"/></svg>'],
    ["ol", "Numbered list", '<svg viewBox="0 0 24 24"><path d="M10 6h10M10 12h10M10 18h10M4 4.5 5.5 4v4M4 11h2.5L4 14.5h2.5M4 17h2v3H4"/></svg>'],
    ["quote", "Quote", '<svg viewBox="0 0 24 24"><path d="M5 7h5v5c0 3-2 4.5-4 5M14 7h5v5c0 3-2 4.5-4 5"/></svg>'],
    ["link", "Link", '<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/></svg>'],
    ["image", "Image", '<svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="14" rx="2"/><path d="m4 16 5-5 4 4 2-2 5 5"/></svg>'],
    ["undo", "Undo", '<svg viewBox="0 0 24 24"><path d="M9 7 4 12l5 5M4 12h10a5 5 0 0 1 0 10"/></svg>']
  ];
  var active = null; // editor that owns the selection

  function html(o) {
    return '<div class="rt' + (o.full ? " full" : "") + '" id="' + esc(o.id) + '"><div class="rt-bar" role="toolbar" aria-label="Formatting">' +
      TOOLS.map(function (t) { return '<button type="button" data-rt="' + t[0] + '" aria-label="' + t[1] + '" title="' + t[1] + '"' + (/undo|image|link/.test(t[0]) ? "" : ' aria-pressed="false"') + ">" + t[2] + "</button>"; }).join("") +
      '</div><div class="rt-area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="' + esc(o.label || "Text") + '" data-placeholder="' + esc(o.placeholder || "Write something") + '"></div></div>';
  }

  /* Turns the markup from html() into a live editor. change(html) runs after every edit. */
  function mount(id, value, change) {
    var root = document.getElementById(id), area = root.querySelector(".rt-area"), bar = root.querySelector(".rt-bar");
    var range = null;
    area.innerHTML = clean(value);
    mark();

    function get() { return clean(area.innerHTML); }
    function mark() { area.classList.toggle("blank", !area.textContent.trim() && !area.querySelector("img,li")); }
    function changed() { mark(); change(get()); }
    function exec(cmd, arg) { document.execCommand(cmd, false, arg); }
    function saveRange() { var s = window.getSelection(); if (s.rangeCount && area.contains(s.anchorNode)) range = s.getRangeAt(0).cloneRange(); }
    function restore() {
      area.focus();
      var s = window.getSelection();
      if (!range) { range = document.createRange(); range.selectNodeContents(area); range.collapse(false); }
      s.removeAllRanges(); s.addRange(range);
    }
    function closest(sel) {
      var s = window.getSelection(), n = s.rangeCount ? s.anchorNode : null;
      n = n && (n.nodeType === 1 ? n : n.parentElement);
      n = n && n.closest(sel);
      return n && area.contains(n) && n !== area ? n : null;
    }
    function paint() {
      var state = { bold: document.queryCommandState("bold") && !closest("h2,h3"), italic: document.queryCommandState("italic"), h2: !!closest("h2"), h3: !!closest("h3"),
        ul: document.queryCommandState("insertUnorderedList"), ol: document.queryCommandState("insertOrderedList"), quote: !!closest("blockquote") };
      Object.keys(state).forEach(function (k) { bar.querySelector('[data-rt="' + k + '"]').setAttribute("aria-pressed", state[k] ? "true" : "false"); });
    }
    function insertImage(file) {
      restore();
      exec("insertHTML", '<img src="' + esc(FW.safeUrl(file.url)) + '" alt="' + esc(file.alt || "") + '"><p><br></p>');
      saveRange(); changed();
    }
    function addLink() {
      saveRange();
      var a = closest("a"), picked = window.getSelection().toString();
      FW.prompt({ title: a ? "Edit link" : "Add a link", ok: a ? "Update" : "Add link",
        text: a ? "Clear the address to remove the link." : "",
        fields: [{ name: "url", label: "Address", value: a ? a.getAttribute("href") : "", placeholder: "https:// or /about", inputmode: "url", autocapitalize: "none", required: !a }]
          .concat(!a && !picked ? [{ name: "text", label: "Link text", placeholder: "Read more" }] : []),
        check: function (v) { return !v.url.trim() || FW.safeUrl(normal(v.url)) ? "" : "Use a web address, an email address or a path that starts with /"; }
      }).then(function (v) {
        if (!v) return;
        var url = v.url.trim() && FW.safeUrl(normal(v.url));
        if (a) {
          if (url) a.setAttribute("href", url);
          else { while (a.firstChild) a.parentNode.insertBefore(a.firstChild, a); a.remove(); }
          area.focus();
        } else {
          restore();
          if (picked) exec("createLink", url);
          else exec("insertHTML", '<a href="' + esc(url) + '">' + esc((v.text || "").trim() || v.url.trim()) + "</a>&nbsp;");
        }
        changed();
      });
    }

    /* Chromium leaves the new list inside the old paragraph and moves the caret to its start. */
    function list(cmd) {
      var s = window.getSelection(), from = s.anchorNode, at = s.anchorOffset, to = s.focusNode, end = s.focusOffset, text = from && from.nodeType === 3 && to.nodeType === 3;
      exec(cmd);
      area.querySelectorAll("p > ul, p > ol").forEach(function (l) {
        var p = l.parentNode;
        while (p.firstChild) p.parentNode.insertBefore(p.firstChild, p);
        p.remove();
        if (!text && l.lastChild) { from = to = l.lastChild; at = end = from.childNodes.length && !from.querySelector("br") ? from.childNodes.length : 0; }
      });
      if (from && from.isConnected && area.contains(from) && area.contains(to)) s.setBaseAndExtent(from, at, to, end);
    }

    var run = {
      bold: function () { exec("bold"); }, italic: function () { exec("italic"); },
      h2: function () { exec("formatBlock", closest("h2") ? "p" : "h2"); }, h3: function () { exec("formatBlock", closest("h3") ? "p" : "h3"); },
      ul: function () { list("insertUnorderedList"); }, ol: function () { list("insertOrderedList"); },
      quote: function () { if (closest("blockquote")) exec("outdent"); else exec("formatBlock", "blockquote"); },
      undo: function () { exec("undo"); }
    };
    bar.addEventListener("mousedown", function (e) { if (e.target.closest("button")) e.preventDefault(); }); // keep the selection
    bar.addEventListener("click", function (e) {
      var b = e.target.closest("[data-rt]");
      if (!b) return;
      var what = b.getAttribute("data-rt");
      if (what === "link") { addLink(); return; }
      if (what === "image") { saveRange(); FW.pickMedia({ images: true }).then(function (f) { if (f) insertImage(f); }); return; }
      if (!area.contains(window.getSelection().anchorNode)) restore();
      run[what](); paint(); changed();
    });
    area.addEventListener("focus", function () { active = api; exec("defaultParagraphSeparator", "p"); exec("styleWithCSS", false); });
    area.addEventListener("input", changed);
    area.addEventListener("keydown", function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") { e.preventDefault(); addLink(); } });
    area.addEventListener("paste", function (e) {
      var data = e.clipboardData;
      if (!data) return;
      e.preventDefault();
      var pictures = Array.prototype.filter.call(data.files || [], function (f) { return /^image\//.test(f.type); });
      var markup = data.getData("text/html"), text = data.getData("text/plain");
      if (pictures.length && !text) {
        saveRange();
        toast("Uploading the pasted image");
        FW.uploadMedia(pictures[0]).then(function (f) { if (area.isConnected) insertImage(f); }).catch(function (err) { toast(err.message, true); });
        return;
      }
      if (markup) {
        var tidy = clean(markup), one = tidy.match(/^<p>([\s\S]*)<\/p>$/);
        exec("insertHTML", one && one[1].indexOf("<p>") < 0 ? one[1] : tidy); // a single line stays inline
      }
      else if (/\n\s*\n/.test(text)) exec("insertHTML", text.split(/\n\s*\n/).map(function (p) { return "<p>" + esc(p.trim()).replace(/\n/g, "<br>") + "</p>"; }).join(""));
      else exec("insertText", text);
    });
    area.addEventListener("drop", function (e) { e.preventDefault(); }); // dropped markup would skip the cleaning
    area.addEventListener("click", function (e) { if (e.target.tagName === "IMG") imageSheet(e.target); });

    function imageSheet(img) {
      FW.sheet('<h3>Image</h3><form data-form="alt">' + FW.field({ id: "rt-alt", label: "Description for screen readers and search", value: img.getAttribute("alt"), placeholder: "A fern on a windowsill" }) +
        '<div class="btn-row"><button type="button" class="btn danger" data-act="remove">Remove image</button><button class="btn primary">Save</button></div></form>', {
        alt: function () { img.setAttribute("alt", FW.val("rt-alt")); FW.closeSheet(); changed(); },
        remove: function () { img.remove(); FW.closeSheet(); changed(); }
      });
    }
    var api = { get: get, area: area, paint: paint, focus: function () { area.focus(); } };
    return api;
  }

  /* People type addresses without a scheme. */
  function normal(u) {
    u = String(u || "").trim();
    if (/^(https?:|mailto:|\/|#)/i.test(u)) return u;
    if (FW.isEmail(u)) return "mailto:" + u;
    return /^[a-z0-9-]+(\.[a-z0-9-]+)+([\/?#].*)?$/i.test(u) ? "https://" + u : u;
  }

  document.addEventListener("selectionchange", function () {
    if (active && active.area.isConnected && active.area.contains(window.getSelection().anchorNode)) active.paint();
  });
  // Keeps the format strip above the on-screen keyboard, which does not resize fixed elements on iOS.
  if (window.visualViewport) {
    var place = function () {
      var v = window.visualViewport;
      document.documentElement.style.setProperty("--kb", Math.max(0, Math.round(window.innerHeight - v.height - v.offsetTop)) + "px");
    };
    window.visualViewport.addEventListener("resize", place);
    window.visualViewport.addEventListener("scroll", place);
  }

  FW.richText = { html: html, mount: mount, clean: clean, isComplex: isComplex, normalUrl: normal };
})(window.FW);
</script>
@endverbatim
