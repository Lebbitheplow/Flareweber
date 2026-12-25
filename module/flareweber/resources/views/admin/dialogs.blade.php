@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc;
  var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), summary, [contenteditable=true], [tabindex]:not([tabindex="-1"])';
  var layers = [], uid = 0;

  function top() { return layers[layers.length - 1] || null; }

  /* Everything behind the topmost dialog is inert: no clicks, no focus, not read out. */
  function refreshInert() {
    var open = layers.length > 0;
    ["hdr", "app", "nav"].forEach(function (id) { document.getElementById(id).inert = open; });
    layers.forEach(function (l, i) { l.bg.inert = i < layers.length - 1; });
    document.body.classList.toggle("locked", open);
  }

  function settle(layer) { var fn = layer.onClose; layer.onClose = null; if (fn) fn(); }

  function fill(layer, html, actions, opts) {
    layer.actions = actions || {};
    layer.onClose = opts.onClose || null;
    layer.body.innerHTML = html;
    layer.panel.className = "sheet" + (opts.wide ? " wide" : "") + (opts.full ? " full" : "");
    layer.panel.scrollTop = 0;
    var h = layer.body.querySelector("h3");
    if (h) { h.id = h.id || "sheet-title-" + (++uid); layer.panel.setAttribute("aria-labelledby", h.id); layer.panel.removeAttribute("aria-label"); }
    else { layer.panel.removeAttribute("aria-labelledby"); layer.panel.setAttribute("aria-label", opts.label || "Dialog"); }
    var target = opts.focus ? layer.body.querySelector(opts.focus) : null;
    (target || layer.panel).focus({ preventScroll: !target });
  }

  /* Opens a sheet. Replaces the current one, or goes on top of it with {stack: true}. */
  function sheet(html, actions, opts) {
    opts = opts || {};
    var layer = top();
    if (layer && !opts.stack) { settle(layer); fill(layer, html, actions, opts); return; }

    var bg = document.createElement("div");
    bg.className = "sheet-bg";
    bg.innerHTML = '<div class="sheet" role="dialog" aria-modal="true" tabindex="-1"><div class="sheet-handle"></div>' +
      '<button type="button" class="sheet-x" aria-label="Close">&times;</button><div class="sheet-body"></div></div>';
    layer = { bg: bg, panel: bg.firstChild, body: bg.querySelector(".sheet-body"), opener: document.activeElement, actions: {}, onClose: null };
    document.body.appendChild(bg);
    layers.push(layer);
    FW.delegate(layer.body, function () { return layer.actions; });
    bg.querySelector(".sheet-x").addEventListener("click", closeSheet);
    // Only a press that starts on the backdrop closes: selecting text and releasing outside must not.
    bg.addEventListener("pointerdown", function (e) { layer.pressed = e.target === bg; });
    bg.addEventListener("click", function (e) { if (e.target === bg && layer.pressed) closeSheet(); });
    refreshInert();
    fill(layer, html, actions, opts);
  }

  function closeSheet() {
    var layer = layers.pop();
    if (!layer) return;
    layer.bg.remove();
    refreshInert();
    var back = layer.opener;
    if (back && !back.isConnected && back.dataset && back.dataset.act) { // the list was redrawn meanwhile
      back = document.querySelector('#app [data-act="' + CSS.escape(back.dataset.act) + '"]' + (back.dataset.id ? '[data-id="' + CSS.escape(back.dataset.id) + '"]' : ""));
    }
    if (back && back.isConnected && back !== document.body) back.focus({ preventScroll: true });
    else if (top()) top().panel.focus();
    else document.getElementById("app").focus({ preventScroll: true });
    settle(layer);
  }
  function closeAll() { while (layers.length) closeSheet(); }

  document.addEventListener("keydown", function (e) {
    var layer = top();
    if (!layer) return;
    if (e.key === "Escape") { e.preventDefault(); closeSheet(); return; }
    if (e.key !== "Tab") return;
    var list = Array.prototype.filter.call(layer.panel.querySelectorAll(FOCUSABLE), function (el) { return el.getClientRects().length > 0; });
    if (!list.length) { e.preventDefault(); return; }
    var first = list[0], last = list[list.length - 1], now = document.activeElement;
    if (e.shiftKey && (now === first || now === layer.panel)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && now === last) { e.preventDefault(); first.focus(); }
  });

  /* ---------- ready-made dialogs ---------- */

  function confirm(o) {
    return new Promise(function (resolve) {
      sheet('<h3>' + esc(o.title) + '</h3><div class="sub">' + esc(o.text || "") + '</div>' + (o.html || "") +
        '<div class="btn-row"><button type="button" class="btn" data-act="no">' + esc(o.cancel || "Cancel") + '</button>' +
        '<button type="button" class="btn ' + (o.danger ? "danger-fill" : "primary") + '" data-act="yes">' + esc(o.ok || "Confirm") + '</button></div>',
        { yes: function () { resolve(true); closeSheet(); }, no: closeSheet },
        { stack: o.stack, onClose: function () { resolve(false); } });
    });
  }

  /* fields: [{name, label, type, value, placeholder, help, required, options, step, min, max}]
     check(values) may return a message, which keeps the dialog open. Resolves null on cancel. */
  function prompt(o) {
    var list = o.fields || [];
    return new Promise(function (resolve) {
      var html = list.map(function (f) { f.id = "pf-" + f.name; return FW.field(f); }).join("");
      sheet('<h3>' + esc(o.title) + '</h3>' + (o.text ? '<div class="sub">' + esc(o.text) + '</div>' : "") +
        '<form data-form="ok" novalidate>' + html + '<div class="err" id="pf-error" role="alert"></div>' +
        '<div class="btn-row"><button type="button" class="btn" data-act="no">Cancel</button>' +
        '<button type="submit" class="btn primary">' + esc(o.ok || "Save") + '</button></div></form>', {
        no: closeSheet,
        ok: function (form) {
          var v = {}, problem = "";
          list.forEach(function (f) {
            v[f.name] = form.elements[f.name].value;
            if (f.required && !v[f.name].trim() && !problem) problem = f.label + " is required";
          });
          problem = problem || (o.check && o.check(v)) || "";
          if (problem) { document.getElementById("pf-error").textContent = problem; return; }
          resolve(v);
          closeSheet();
        }
      }, { stack: o.stack, focus: "input, select, textarea", onClose: function () { resolve(null); } });
    });
  }

  /* Asked before leaving a screen with unsaved work. Resolves true when leaving is fine. */
  function askLeave(guard) {
    return new Promise(function (resolve) {
      sheet('<h3>' + (guard.auto ? "Your last changes could not be saved" : "You have unsaved changes") + '</h3>' +
        '<div class="sub">' + (guard.auto ? "The server did not accept them. Try once more, or leave without them." : "Save them before leaving this screen?") + '</div>' +
        '<div class="err" id="leave-error" role="alert"></div>' +
        '<div class="stack tight"><button type="button" class="btn primary block" data-act="save">Save and leave</button>' +
        '<button type="button" class="btn danger block" data-act="drop">Leave without saving</button>' +
        '<button type="button" class="btn block" data-act="stay">Keep editing</button></div>', {
        save: function (btn) {
          btn.disabled = true;
          Promise.resolve(guard.save()).then(function () {
            if (guard.dirty()) throw new Error("Some changes are still not saved.");
            resolve(true); closeSheet();
          }).catch(function (e) { btn.disabled = false; var el = document.getElementById("leave-error"); if (el) el.textContent = e.message; });
        },
        drop: function () { resolve(true); closeSheet(); },
        stay: closeSheet
      }, { stack: true, onClose: function () { resolve(false); } });
    });
  }

  FW.sheet = sheet; FW.closeSheet = closeSheet; FW.closeAll = closeAll;
  FW.confirm = confirm; FW.prompt = prompt; FW.askLeave = askLeave;
})(window.FW);
</script>
@endverbatim
