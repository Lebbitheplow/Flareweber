@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;

  /* ---------- values ---------- */

  /* Only http(s), mailto and root-relative links ever reach an href or src. */
  function safeUrl(u) {
    u = String(u == null ? "" : u).replace(/[\u0000-\u0020]+/g, function (m, i, all) { return i === 0 || i + m.length === all.length ? "" : "%20"; });
    if (/^https?:\/\/[^\/\\]/i.test(u) || /^mailto:[^\s]+$/i.test(u)) return u;
    return /^\/(?![\/\\])/.test(u) ? u : "";
  }
  function isEmail(v) { return /^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/.test(String(v || "").trim()); }
  function mailto(email, subject, body) {
    if (!isEmail(email)) return "";
    var q = [];
    if (subject) q.push("subject=" + encodeURIComponent(subject));
    if (body) q.push("body=" + encodeURIComponent(body));
    return "mailto:" + encodeURIComponent(email).replace(/%40/g, "@") + (q.length ? "?" + q.join("&") : "");
  }
  /* "12.50" or "12,50" -> 1250. Empty -> null. Anything else -> NaN. */
  function parseCents(text) {
    text = String(text == null ? "" : text).trim().replace(",", ".");
    if (text === "") return null;
    return /^\d+(\.\d{1,2})?$/.test(text) ? Math.round(Number(text) * 100) : NaN;
  }
  function amount(cents) { return cents == null ? "" : (Number(cents) / 100).toFixed(2); }
  function plural(n, one, many) { return n + " " + (Number(n) === 1 ? one : (many || one + "s")); }
  function debounce(fn, ms) {
    var t = null;
    return function () { var a = arguments, self = this; clearTimeout(t); t = setTimeout(function () { fn.apply(self, a); }, ms); };
  }

  /* Keys of now that differ from before: the body of a PATCH. */
  function diff(before, now) {
    var out = {};
    Object.keys(now).forEach(function (k) { if (JSON.stringify(now[k]) !== JSON.stringify(before[k])) out[k] = now[k]; });
    return out;
  }

  /* ---------- markup ---------- */

  function field(o) {
    var id = esc(o.id), help = o.help ? '<div class="help" id="' + id + '-help">' + esc(o.help) + '</div>' : "";
    var attrs = ' id="' + id + '" name="' + esc(o.name || o.id) + '"' + (o.help ? ' aria-describedby="' + id + '-help"' : "") +
      (o.required ? ' aria-required="true"' : "") + (o.input ? ' data-input="' + esc(o.input) + '"' : "") + (o.change ? ' data-change="' + esc(o.change) + '"' : "") + (o.disabled ? " disabled" : "");
    ["placeholder", "step", "min", "max", "maxlength", "inputmode", "autocomplete", "autocapitalize", "spellcheck", "rows"].forEach(function (k) {
      if (o[k] != null) attrs += " " + k + '="' + esc(o[k]) + '"';
    });
    var control;
    if (o.options) {
      control = "<select" + attrs + ">" + o.options.map(function (x) {
        return '<option value="' + esc(x.value) + '"' + (String(x.value) === String(o.value == null ? "" : o.value) ? " selected" : "") + ">" + esc(x.label) + "</option>";
      }).join("") + "</select>";
    } else if (o.type === "textarea") control = '<textarea class="plain"' + attrs + ">" + esc(o.value) + "</textarea>";
    else control = '<input type="' + esc(o.type || "text") + '"' + attrs + ' value="' + esc(o.value) + '">';
    return '<div class="field"><label class="lbl" for="' + id + '">' + esc(o.label) + "</label>" + control + help + "</div>";
  }
  /* A whole-row label, so the text is part of the tap target and names the switch. */
  function toggle(o) {
    return '<label class="toggle-row" for="' + esc(o.id) + '"><span><span class="t">' + esc(o.title) + "</span>" + (o.sub ? '<span class="s">' + esc(o.sub) + "</span>" : "") + "</span>" +
      '<span class="switch"><input type="checkbox" role="switch" id="' + esc(o.id) + '"' + (o.on ? " checked" : "") + (o.disabled ? " disabled" : "") + (o.change ? ' data-change="' + esc(o.change) + '"' : "") + (o.key != null ? ' data-id="' + esc(o.key) + '"' : "") + '><span aria-hidden="true"></span></span></label>';
  }
  function check(o) {
    return '<label class="check"><input type="checkbox"' + (o.id ? ' id="' + esc(o.id) + '"' : "") + (o.value != null ? ' value="' + esc(o.value) + '"' : "") + (o.on ? " checked" : "") + (o.disabled ? " disabled" : "") +
      (o.change ? ' data-change="' + esc(o.change) + '"' : "") + "><span>" + esc(o.label) + (o.sub ? '<small>' + esc(o.sub) + "</small>" : "") + "</span></label>";
  }
  /* kind: info | warn | error. html must already be escaped. */
  function note(kind, title, html) {
    var word = { warn: "Warning", error: "Problem", info: "Note" }[kind] || "Note";
    return '<div class="note ' + kind + '" role="note"><b><span class="sr">' + word + ": </span>" + esc(title) + "</b>" + (html ? "<div>" + html + "</div>" : "") + "</div>";
  }
  function empty(title, text, button) {
    return '<div class="empty"><b>' + esc(title) + "</b>" + esc(text || "") + (button ? "<br>" + button : "") + "</div>";
  }
  function val(id) { var el = document.getElementById(id); return el ? el.value.trim() : ""; }
  function on(id) { var el = document.getElementById(id); return !!(el && el.checked); }
  /* Long forms: a save bar that knows whether read() differs from what was loaded.
     o = {read() -> values, send(patch, values) -> Promise, after(result)}. Sets the leave guard. */
  function saveBar(label) {
    return '<div class="savebar"><span class="state" id="save-state">No changes</span><button type="submit" class="btn primary auto" id="save-btn" disabled>' + esc(label || "Save") + "</button></div>";
  }
  function trackForm(form, o) {
    var base = o.read(), flying = null;
    function patch() { return diff(base, o.read()); }
    function dirty() { return form.isConnected && Object.keys(patch()).length > 0; }
    function paint() {
      var d = dirty(), btn = document.getElementById("save-btn"), st = document.getElementById("save-state");
      if (btn && !flying) btn.disabled = !d;
      if (st) st.textContent = flying ? "Saving" : (d ? "Unsaved changes" : (o.saved ? "Saved" : "No changes"));
    }
    function save() {
      if (flying) return flying;
      var problem = o.check && o.check(o.read());
      if (problem) return Promise.reject(new Error(problem));
      var values = o.read(), body = diff(base, values), here = FW.alive();
      if (!Object.keys(body).length) return Promise.resolve();
      var restore = busy(document.getElementById("save-btn"));
      flying = o.send(body, values).then(function (r) { flying = null; restore(); base = values; o.saved = true; if (here()) { paint(); if (o.after) o.after(r, body); } return r; },
        function (e) { flying = null; restore(); paint(); throw e; });
      paint();
      return flying;
    }
    ["input", "change", "click"].forEach(function (n) { form.addEventListener(n, function () { setTimeout(paint, 0); }); });
    FW.guard = { dirty: dirty, save: save };
    return { save: function () { return save().catch(function (e) { toast(e.message, true); }); }, paint: paint, dirty: dirty, rebase: function () { base = o.read(); paint(); } };
  }
  /* Disables a button and shows progress; returns the function that restores it. */
  function busy(btn, text) {
    if (!btn) return function () {};
    var html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spin' + (btn.matches(".primary, .navy, .danger-fill") ? "" : "-dark sm") + '"></span> ' + esc(text || "Saving");
    return function () { btn.disabled = false; btn.innerHTML = html; };
  }

  /* ---------- live data that only exists after the first publish ---------- */

  function unpublished(site, what) {
    return site.published_at ? "" : empty("Nothing here yet", "Publish the site first. " + what + " from the live site show up here.", '<a class="btn soft" href="#/publish">Publish now</a>');
  }
  function noDatabase(e) { return !!e && (e.code === "no_database" || e.status === 501); }
  function noDatabaseView(what) {
    return empty("No database yet", what + " are stored in the site database on Cloudflare. It is created by the first publish with the shop or forms switched on.", '<a class="btn soft" href="#/publish">Publish</a>');
  }

  /* ---------- copy, download, upload ---------- */

  function copy(text, msg) {
    var p = navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(text) : Promise.reject();
    return p.catch(function () {
      var t = document.createElement("textarea"), prev = document.activeElement;
      t.value = text; t.setAttribute("readonly", ""); t.className = "sr";
      (document.querySelector(".sheet-bg:last-of-type .sheet") || document.body).appendChild(t);
      t.select();
      var ok = document.execCommand("copy");
      t.remove(); if (prev) prev.focus();
      if (!ok) throw new Error("Copying is blocked in this browser");
    }).then(function () { toast(msg || "Copied"); }, function (e) { toast(e.message, true); });
  }
  function download(path, name) {
    return fetch(FW.urlFor(path), { headers: { "Accept": "text/csv, application/json", "X-Requested-With": "XMLHttpRequest" }, credentials: "same-origin" }).then(function (res) {
      if (!res.ok) return res.json().catch(function () { return {}; }).then(function (d) { throw FW.errorFrom(res.status, d); });
      return res.blob();
    }).then(function (blob) {
      var a = document.createElement("a");
      a.href = URL.createObjectURL(blob); a.download = name;
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000);
      toast("Download started");
    }).catch(function (e) { toast(noDatabase(e) ? "There is no data to export yet. Publish the site first." : e.message, true); });
  }
  /* POST of a file with progress (0..1), which fetch cannot report. */
  function upload(path, file, progress, name) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData(), x = new XMLHttpRequest();
      fd.append("file", file, name || file.name || "upload");
      x.open("POST", FW.urlFor(path));
      x.setRequestHeader("Accept", "application/json");
      x.setRequestHeader("X-CSRF-TOKEN", FW.csrf());
      x.setRequestHeader("X-Requested-With", "XMLHttpRequest");
      if (progress) x.upload.onprogress = function (e) { if (e.lengthComputable) progress(e.loaded / e.total); };
      x.onerror = function () { reject(new Error("The upload was interrupted")); };
      x.onload = function () {
        var d = {};
        try { d = JSON.parse(x.responseText); } catch (e) { if (x.status < 300) { reject(new Error("The server sent an unexpected answer")); return; } }
        if (x.status === 401) { window.location.href = "/admin/login"; return; }
        if (x.status >= 200 && x.status < 300) resolve(d); else reject(FW.errorFrom(x.status, d));
      };
      x.send(fd);
    });
  }

  /* ---------- reference lists, fetched once ---------- */

  var refs = {};
  function ref(name) {
    if (!refs[name]) refs[name] = FW.api("/api/" + name).then(function (r) { return Array.isArray(r) ? r : (r[name] || r.data || []); }).catch(function (e) { delete refs[name]; throw e; });
    return refs[name];
  }

  /* ---------- autosave: one request at a time, later edits go into the next one ---------- */

  function autosave(o) {
    var pending = {}, flying = null, timer = null, failed = false;
    function has(p) { return Object.keys(p).length > 0; }
    function state(s, e) { if (o.onState) o.onState(s, e); }
    function send() {
      clearTimeout(timer);
      if (flying) return flying.then(function () { return has(pending) && !failed ? send() : null; });
      if (!has(pending)) return Promise.resolve();
      var patch = pending;
      pending = {}; failed = false;
      state("saving");
      flying = o.save(patch).then(function (r) {
        flying = null;
        if (!has(pending)) state("saved", r); else state("dirty");
        return r;
      }, function (e) {
        flying = null; failed = true;
        Object.keys(patch).forEach(function (k) { if (!(k in pending)) pending[k] = patch[k]; });
        state("failed", e);
        throw e;
      });
      return flying;
    }
    return {
      set: function (key, value) {
        pending[key] = value;
        state("dirty");
        clearTimeout(timer);
        timer = setTimeout(function () { send().catch(function () {}); }, o.delay || 1200);
      },
      drop: function (key) { delete pending[key]; },
      flush: send,
      dirty: function () { return has(pending) || !!flying; },
      failed: function () { return failed; }
    };
  }

  FW.safeUrl = safeUrl; FW.isEmail = isEmail; FW.mailto = mailto; FW.parseCents = parseCents; FW.amount = amount; FW.plural = plural; FW.debounce = debounce;
  FW.field = field; FW.toggle = toggle; FW.check = check; FW.note = note; FW.empty = empty; FW.val = val; FW.on = on; FW.busy = busy; FW.diff = diff; FW.saveBar = saveBar; FW.trackForm = trackForm;
  FW.unpublished = unpublished; FW.noDatabase = noDatabase; FW.noDatabaseView = noDatabaseView;
  FW.copy = copy; FW.download = download; FW.upload = upload; FW.ref = ref; FW.autosave = autosave;
})(window.FW);
</script>
@endverbatim
