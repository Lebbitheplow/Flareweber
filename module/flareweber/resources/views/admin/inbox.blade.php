@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function text(v) { return Array.isArray(v) ? v.join(", ") : (v && typeof v === "object" ? JSON.stringify(v) : String(v == null ? "" : v)); }
  function label(k) { var s = String(k).replace(/[_\-\[\]]+/g, " ").trim(); return s.charAt(0).toUpperCase() + s.slice(1); }
  function pick(data, re, test) {
    var hit = "";
    Object.keys(data || {}).forEach(function (k) { var v = text(data[k]).trim(); if (!hit && v && (!re || re.test(k)) && (!test || test(v))) hit = v; });
    return hit;
  }
  function emailOf(d) { return pick(d, /mail/i, FW.isEmail) || pick(d, null, FW.isEmail); }
  function nameOf(d) { return pick(d, /^(full[ _-]?|your[ _-]?|first[ _-]?)?name$/i) || pick(d, /name/i) || emailOf(d) || "Anonymous"; }
  function messageOf(d) { return pick(d, /message|comment|question|body|text/i) || Object.keys(d || {}).filter(function (k) { return !/name|mail/i.test(k); }).map(function (k) { return text(d[k]); }).join(", "); }

  /* Keeps the badge on Home and More current without waiting for a visit to Home. */
  FW.refreshUnread = function (site) {
    if (!site || !(site.settings && site.settings.forms)) { FW.setBadge(0); return Promise.resolve(0); }
    return api("/api/dashboard?site=" + site.id).then(function (d) { if (FW.state.site && FW.state.site.id === site.id) FW.setBadge(d.forms_unread || 0); return d.forms_unread || 0; }).catch(function () { return 0; });
  };

  FW.route(/^#\/inbox$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Inbox", back: "#/more", tab: "more", right: '<button type="button" class="btn small" data-act="csv">Export CSV</button>' });
    var none = { csv: function () { toast("There are no messages yet", true); } };
    if (!(site.settings && site.settings.forms)) { FW.view(FW.empty("Contact forms are off", "Switch them on in the site settings to collect messages from visitors.", '<a class="btn soft" href="#/site-settings">Site settings</a>'), none); return; }
    var gate = FW.unpublished(site, "Messages");
    if (gate) { FW.view(gate, none); return; }

    var here = FW.alive(), base = "/api/sites/" + site.id + "/forms", form = "", unreadOnly = false, entries = [], forms = [], next = null, seq = 0;
    FW.view('<div id="inbox-chips"></div><div id="inbox-list" aria-live="polite"><div class="empty"><span class="spin-dark"></span></div></div>', {
      form: function (el) { form = el.getAttribute("data-id"); chips(); fetchPage(); },
      unread: function () { unreadOnly = !unreadOnly; chips(); fetchPage(); },
      more: function (el) { FW.busy(el, "Loading"); fetchPage(next); },
      again: function () { fetchPage(); },
      csv: function () { FW.download(base + ".csv" + (form ? "?form=" + encodeURIComponent(form) : ""), "messages.csv"); },
      open: function (el) { open(entries.filter(function (e) { return String(e.id) === el.getAttribute("data-id"); })[0]); }
    });

    function unread() { return forms.reduce(function (n, f) { return n + (Number(f.unread) || 0); }, 0); }
    function chips() {
      FW.setBadge(unread());
      FW.setSub(unread() ? unread() + " unread" : "All read");
      function chip(on, act, id, t) { return '<button type="button" class="chip' + (on ? " on" : "") + '" aria-pressed="' + on + '" data-act="' + act + '" data-id="' + esc(id) + '">' + esc(t) + "</button>"; }
      document.getElementById("inbox-chips").innerHTML = '<div class="chips" role="group" aria-label="Filter">' + chip(unreadOnly, "unread", "", "Unread only") + (forms.length > 1 ? chip(form === "", "form", "", "All forms") : "") +
        (forms.length > 1 ? forms.map(function (f) { return chip(form === f.name, "form", f.name, label(f.name) + (f.unread ? " (" + f.unread + " new)" : "")); }).join("") : "") + "</div>";
    }
    function fetchPage(before) {
      var mine = ++seq, q = [];
      if (form) q.push("form=" + encodeURIComponent(form));
      if (unreadOnly) q.push("unread=1");
      if (before) q.push("before=" + encodeURIComponent(before));
      api(base + (q.length ? "?" + q.join("&") : "")).then(function (r) {
        if (!here() || mine !== seq) return;
        entries = before ? entries.concat(r.entries || []) : (r.entries || []); forms = r.forms || []; next = r.next_before;
        chips(); draw();
      }).catch(function (e) {
        if (here() && mine === seq) document.getElementById("inbox-list").innerHTML = FW.noDatabase(e) ? FW.noDatabaseView("Messages") : FW.empty("Messages did not load", e.message, '<button type="button" class="btn soft" data-act="again">Try again</button>');
      });
    }
    function draw() {
      document.getElementById("inbox-list").innerHTML = entries.length ? '<div class="card list">' + entries.map(function (e) {
        return '<button type="button" class="li tap' + (e.read ? "" : " unread") + '" data-act="open" data-id="' + esc(e.id) + '"><div class="avatar" aria-hidden="true">' + esc(FW.initials(nameOf(e.data))) + '</div><div class="grow"><div class="t ellip">' + esc(nameOf(e.data)) + (e.read ? "" : ' <span class="pill blue">New</span>') +
          '</div><div class="s sans ellip">' + esc(messageOf(e.data)) + '</div><div class="s sans">' + esc(label(e.form)) + " · " + esc(FW.ago(e.created_at)) + '</div></div><span class="chev-right"></span></button>';
      }).join("") + "</div>" + (next ? '<button type="button" class="btn block mt12" data-act="more">Load more</button>' : "")
        : (unreadOnly || form ? FW.empty("Nothing here", unreadOnly ? "Every message has been read." : "This form has no messages.") : FW.empty("No messages yet", "When a visitor sends a form on the live site, it shows up here."));
    }
    function mark(e, read) {
      if (e.read === read) return Promise.resolve();
      return api(base + "/" + e.id, { method: "PATCH", body: { read: read } }).then(function () {
        e.read = read;
        forms.forEach(function (f) { if (f.name === e.form) f.unread = Math.max(0, (Number(f.unread) || 0) + (read ? -1 : 1)); });
        if (here()) { chips(); draw(); }
      });
    }
    function open(e) {
      if (!e) return;
      var mail = emailOf(e.data), quoted = messageOf(e.data).split("\n").map(function (l) { return "> " + l; }).join("\n").slice(0, 1200);
      FW.sheet("<h3>" + esc(nameOf(e.data)) + '</h3><div class="sub">' + esc(label(e.form)) + " · " + esc(FW.when(e.created_at)) + '</div><div class="stack tight">' + Object.keys(e.data || {}).map(function (k) {
        return '<div><span class="lbl">' + esc(label(k)) + '</span><div class="message">' + (esc(text(e.data[k])) || '<span class="sub">empty</span>') + "</div></div>";
      }).join("") + '</div><div class="btn-row wrap mt16">' + (mail ? '<a class="btn primary" data-follow href="' + esc(FW.mailto(mail, "Re: your message to " + site.name, "\n\n" + quoted)) + '">Reply by email</a>' : "") +
        '<button type="button" class="btn" data-act="unread">Mark as unread</button><button type="button" class="btn danger" data-act="del">Delete</button></div>' + (mail ? "" : '<div class="help mt12">This form did not ask for an email address, so there is no reply address.</div>'), {
        unread: function () { FW.closeSheet(); mark(e, false).then(function () { toast("Marked as unread"); }, function (x) { toast(x.message, true); }); },
        del: function () {
          FW.confirm({ title: "Delete this message?", text: "It is removed from the site database for good.", ok: "Delete", danger: true }).then(function (ok) {
            if (ok) api(base + "/" + e.id, { method: "DELETE" }).then(function () {
              toast("Message deleted");
              if (!e.read) forms.forEach(function (f) { if (f.name === e.form) f.unread = Math.max(0, f.unread - 1); });
              entries = entries.filter(function (x) { return x !== e; }); if (here()) { chips(); draw(); }
            }).catch(function (x) { toast(x.message, true); });
          });
        }
      });
      mark(e, true).catch(function (x) { toast(x.message, true); });
    }
    fetchPage();
  }));
})(window.FW);
</script>
@endverbatim
