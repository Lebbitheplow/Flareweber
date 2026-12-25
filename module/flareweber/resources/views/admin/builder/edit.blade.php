@verbatim
<script>
/* What people can do to a page: add, move, change and remove sections and what is in them. */
(function (FW) {
  "use strict";
  var B = FW.builder, E = B.edit = {}, toast = FW.toast;

  function def(id) { return B.lib().defs[B.item(id).type]; }
  function done(id) { B.changed("doc"); if (id) B.canvas.section(id); else B.canvas.draw(); B.panel.refresh(); }

  B.redraw = function () { B.canvas.draw(); B.panel.refresh(); if (B.onTitle) B.onTitle(); };

  /* ---------- sections ---------- */

  E.add = function (index) {
    B.pickSection().then(function (type) {
      if (!type) return;
      var s = B.newSection(type), ed = B.ed();
      ed.doc.sections.splice(index, 0, s);
      B.changed("doc"); B.canvas.draw();
      B.canvas.select(s.id, true); B.canvas.flash(s.id);
      if (window.matchMedia("(min-width: 900px)").matches) B.panel.section(s.id, "content"); else B.panel.close();
      FW.say(B.lib().defs[type].name + " added");
    });
  };
  E.move = function (id, step) {
    var list = B.ed().doc.sections, i = B.index(id), to = i + step;
    if (to < 0 || to >= list.length) return;
    list.splice(to, 0, list.splice(i, 1)[0]);
    done(); B.canvas.select(id, true);
    FW.say("Moved to place " + (to + 1) + " of " + list.length);
  };
  E.order = function (ids) {
    var ed = B.ed(), by = {};
    ed.doc.sections.forEach(function (s) { by[s.id] = s; });
    ed.doc.sections = ids.map(function (id) { return by[id]; });
    B.changed("doc"); B.canvas.draw();
  };
  E.copy = function (id) {
    var s = B.clone(B.item(id));
    s.id = B.newId(); delete s.style.anchor;
    B.ed().doc.sections.splice(B.index(id) + 1, 0, s);
    done(); B.canvas.select(s.id, true); B.canvas.flash(s.id);
  };
  E.hide = function (id) {
    var s = B.item(id);
    if (s.style.hidden) delete s.style.hidden; else s.style.hidden = true;
    done();
    toast(s.style.hidden ? "Visitors no longer see this section" : "Visitors see this section again");
  };
  E.remove = function (id) {
    var i = B.index(id);
    B.ed().doc.sections.splice(i, 1);
    B.canvas.select(null, false, true);
    done(); B.panel.page();
    B.offerUndo("Section deleted");
  };
  E.layout = function (id) {
    B.pickLayout(B.item(id)).then(function (type) {
      if (!type) return;
      B.ed().doc.sections[B.index(id)] = B.relayout(B.item(id), type);
      done(id); B.canvas.select(id, true); B.canvas.flash(id);
      B.panel.section(id);
      if (!window.matchMedia("(min-width: 900px)").matches) B.panel.close(); // show what it looks like now
    });
  };

  /* ---------- content ---------- */

  E.set = function (id, path, value, typing) {
    B.put(B.item(id).props, path, value);
    B.changed("doc", typing);
    B.canvas.section(id);
  };
  E.style = function (id, key, value) {
    var s = B.item(id).style;
    if (value === undefined || value === "") delete s[key]; else s[key] = value;
    B.changed("doc", key === "anchor"); B.canvas.draw();
  };
  E.photo = function (id, path) {
    var now = B.get(B.item(id).props, path);
    return B.pickPhoto({ current: now }).then(function (p) {
      if (!p) return;
      E.set(id, path, p); B.panel.refresh();
    });
  };
  E.photos = function (id, path) {
    var f = B.fieldAt(def(id).fields, path);
    return B.pickPhoto({ multiple: true }).then(function (list) {
      if (!list || !list.length) return;
      var all = B.get(B.item(id).props, path).slice();
      list.forEach(function (p) { var x = blankItem(f); x.image = p; all.push(x); });
      if (f.max && all.length > f.max) { all = all.slice(0, f.max); toast("This section holds up to " + f.max + " photos"); }
      E.set(id, path, all); B.panel.refresh();
    });
  };
  E.backdrop = function (id) {
    return B.pickPhoto({ current: B.item(id).style.image }).then(function (p) {
      if (!p) return false;
      var s = B.item(id).style; s.image = p; s.tone = "image";
      done(id);
      return true;
    });
  };
  E.icon = function (id, path) {
    return B.pickIcon(B.get(B.item(id).props, path)).then(function (name) {
      if (name === null) return;
      E.set(id, path, name); B.panel.refresh();
    });
  };
  function blankItem(f) { var x = {}; Object.keys(f.fields).forEach(function (k) { x[k] = B.blank(f.fields[k]); }); return x; }

  /* A new item looks like the ones around it: same photo and icon, words to replace. */
  function another(f, list) {
    var x = blankItem(f), last = list[list.length - 1], first = true;
    Object.keys(f.fields).forEach(function (k) {
      var t = f.fields[k].type;
      if (t === "icon" || t === "image") x[k] = last ? B.clone(last[k]) : x[k];
      if ((t === "text" || t === "area") && (!last || last[k])) { x[k] = first ? "New " + f.itemLabel.toLowerCase() : f.fields[k].label; first = false; }
    });
    return x;
  }
  E.item = function (id, path, i, what) {
    var f = B.fieldAt(def(id).fields, path), list = B.get(B.item(id).props, path), at = i;
    if (what === "add" || what === "copy") {
      if (list.length >= (f.max || 50)) { toast("There is room for " + f.max + " here"); return; }
      at = what === "add" ? list.length : i + 1;
      list.splice(at, 0, another(f, what === "add" ? list : [list[i]]));
    }
    if (what === "remove") { list.splice(i, 1); at = null; }
    if (what === "back" || what === "on") { at = i + (what === "back" ? -1 : 1); if (at < 0 || at >= list.length) return; list.splice(at, 0, list.splice(i, 1)[0]); }
    done(id);
    if (at !== null) B.canvas.mark(path + "." + at);
    if (what === "remove") B.offerUndo(f.itemLabel + " removed");
    return at;
  };

  /* ---------- undo and keys ---------- */

  B.offerUndo = function (text) {
    var t = document.getElementById("fwb-undo");
    if (!t) return;
    t.querySelector("span").textContent = text; t.hidden = false; FW.say(text);
    clearTimeout(B.offerUndo.t);
    B.offerUndo.t = setTimeout(function () { t.hidden = true; }, 7000);
  };
  /* Shortcuts, also while typing in the page. Returns true when the key was used. */
  B.keys = function (e) {
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return false;
    var k = e.key.toLowerCase();
    if (k === "z") { e.preventDefault(); if (e.shiftKey) B.redo(); else B.undo(); return true; }
    if (k === "y") { e.preventDefault(); B.redo(); return true; }
    if (k === "s") { e.preventDefault(); B.commit(); B.ed().saver.flush().catch(function () {}); return true; }
    return false;
  };

  /* ---------- formatting longer texts, in the page and in the panel ---------- */

  var TOOLS = [["bold", "bold", "Bold"], ["italic", "italic", "Italic"], ["h3", "heading", "Heading"], ["ul", "list", "List"], ["ol", "list-ordered", "Numbered list"], ["link", "link", "Link"]];
  B.textTools = function () {
    return TOOLS.map(function (t) { return '<button type="button" data-text="' + t[0] + '" aria-label="' + t[2] + '" title="' + t[2] + '">' + B.icon(t[1]) + "</button>"; }).join("");
  };
  B.textBar = function (bar, area, changed) {
    var doc = area.ownerDocument;
    doc.execCommand("defaultParagraphSeparator", false, "p"); doc.execCommand("styleWithCSS", false, false);
    bar.onpointerdown = bar.onmousedown = function (e) { e.preventDefault(); }; // keep the selection
    bar.onclick = function (e) {
      var b = e.target.closest("[data-text]");
      if (!b) return;
      e.preventDefault(); e.stopPropagation();
      var what = b.getAttribute("data-text"), sel = doc.defaultView.getSelection(), node = sel.anchorNode, inside = function (s) { var n = node && (node.nodeType === 1 ? node : node.parentElement); n = n && n.closest(s); return n && area.contains(n) ? n : null; };
      if (!node || !area.contains(node)) { area.focus(); return; }
      if (what === "h3") doc.execCommand("formatBlock", false, inside("h2,h3") ? "p" : "h3");
      else if (what === "ul") doc.execCommand("insertUnorderedList");
      else if (what === "ol") doc.execCommand("insertOrderedList");
      else if (what === "link") { link(doc, area, sel, inside("a"), changed); return; }
      else doc.execCommand(what);
      changed();
    };
  };
  function link(doc, area, sel, a, changed) {
    var range = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null, empty = sel.isCollapsed, links = B.lib().links, href = a ? a.getAttribute("href") : "";
    Object.keys(links).forEach(function (slug) { if (links[slug] === href) href = "page:" + slug; });
    B.pickLink(href, { clear: !!a }).then(function (to) {
      if (to === null) return;
      var url = to && FWB.safeHref(to, { links: links });
      area.focus();
      if (a) { if (url) a.setAttribute("href", url); else a.replaceWith.apply(a, Array.prototype.slice.call(a.childNodes)); }
      else if (url) {
        if (range) { sel.removeAllRanges(); sel.addRange(range); }
        if (empty) doc.execCommand("insertHTML", false, '<a href="' + FW.esc(url) + '">' + FW.esc(B.linkText(to)) + "</a>&nbsp;"); else doc.execCommand("createLink", false, url);
      }
      changed();
    });
  }
})(window.FW);
</script>
@endverbatim
