@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function normalFrom(v) {
    v = String(v || "").trim();
    try { if (/^https?:\/\//i.test(v)) v = new URL(v).pathname; } catch (e) { return v; }
    if (v && v[0] !== "/") v = "/" + v;
    return v.length > 1 ? v.replace(/\/+$/, "") : v;
  }
  function same(a, b) { return normalFrom(a).toLowerCase() === normalFrom(b).toLowerCase(); }

  function problem(rule, list, index) {
    var from = rule.from, to = rule.to;
    if (!from) return "Enter the old address";
    if (/[\s?#*\\]/.test(from) || !/^\/(?!\/)/.test(from)) return "The old address is a path such as /old-page, without spaces, ? or #";
    if (from === "/") return "The home page cannot redirect";
    if (/^\/(api|fw|media)(\/|$)/i.test(from)) return "Addresses below /api, /fw and /media are used by the site itself";
    if (!/^https?:\/\//i.test(FW.safeUrl(to)) && !/^\/(?![\/\\])\S*$/.test(to)) return "The new address is a path such as /new-page or a full https:// address";
    if (same(from, to) && /^\//.test(to)) return "Both addresses are the same";
    var i;
    for (i = 0; i < list.length; i++) if (i !== index && same(list[i].from, from)) return "There already is a redirect for " + from;
    // Follow the chain: a visitor must never be sent in circles.
    var at = to, steps = 0;
    while (/^\//.test(at) && steps++ <= list.length) {
      if (same(at.split(/[?#]/)[0], from)) return "This would send visitors in a circle";
      var hop = list.filter(function (r, n) { return n !== index && same(r.from, at.split(/[?#]/)[0]); })[0];
      if (!hop) break;
      at = hop.to;
    }
    return "";
  }

  FW.route(/^#\/redirects$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Redirects", back: "#/more", tab: "more", right: '<button type="button" class="btn navy small" data-act="add">Add</button>' });
    var here = FW.alive(), list = ((site.settings && site.settings.redirects) || []).map(function (r) { return { from: r.from, to: r.to, code: Number(r.code) || 301 }; });

    function draw() {
      FW.setSub(FW.plural(list.length, "redirect"));
      FW.view((list.length ? '<div class="card list">' + list.map(function (r, i) {
        return '<div class="li"><button type="button" class="grow plain-btn" data-act="edit" data-id="' + i + '"><div class="t" style="overflow-wrap:anywhere">' + esc(r.from) + '</div><div class="s" style="overflow-wrap:anywhere">to ' + esc(r.to) + '</div></button><span class="pill grey">' + (r.code === 302 ? "302 temporary" : "301 permanent") + "</span></div>";
      }).join("") + "</div>" : FW.empty("No redirects", "Send visitors from an old address to a new one. Changing the address of a published page adds one for you.", '<button type="button" class="btn soft" data-act="add">Add a redirect</button>')) +
        '<div class="sub mt12">Redirects apply after the next publish.</div>', { add: function () { edit(-1); }, edit: function (el) { edit(Number(el.getAttribute("data-id"))); } });
    }
    function store(next, msg) {
      return api("/sites/" + site.id, { method: "PUT", body: { settings: { redirects: next } } }).then(FW.refreshSite).then(function () { list = next; toast(msg); FW.closeSheet(); if (here()) draw(); });
    }
    function edit(i) {
      var r = list[i] || { from: "", to: "", code: 301 };
      FW.sheet("<h3>" + (i < 0 ? "New redirect" : "Edit redirect") + '</h3><form data-form="save" novalidate>' +
        FW.field({ id: "r-from", label: "Old address", value: r.from, placeholder: "/old-page", autocapitalize: "none", spellcheck: "false", inputmode: "url" }) +
        FW.field({ id: "r-to", label: "New address", value: r.to, placeholder: "/new-page or https://", autocapitalize: "none", spellcheck: "false", inputmode: "url" }) +
        FW.field({ id: "r-code", label: "Type", value: r.code, options: [{ value: 301, label: "301, moved for good" }, { value: 302, label: "302, only for now" }], help: "Search engines carry the ranking over with 301. Browsers remember it, so use 302 when you plan to go back." }) +
        '<div class="err" id="r-problem" role="alert"></div><div class="btn-row">' + (i < 0 ? "" : '<button type="button" class="btn danger" data-act="del">Delete</button>') + '<button class="btn primary">Save</button></div></form>', {
        save: function (form) {
          var rule = { from: normalFrom(FW.val("r-from")), to: FW.val("r-to"), code: Number(FW.val("r-code")) }, err = problem(rule, list, i);
          document.getElementById("r-problem").textContent = err;
          if (err) return;
          var next = list.slice();
          if (i < 0) next.push(rule); else next[i] = rule;
          var restore = FW.busy(form.querySelector(".primary"));
          store(next, "Redirect saved").catch(function (e) { restore(); var el = document.getElementById("r-problem"); if (el) el.textContent = e.message; });
        },
        del: function (btn) {
          var restore = FW.busy(btn, "Deleting");
          store(list.filter(function (x, n) { return n !== i; }), "Redirect deleted").catch(function (e) { restore(); toast(e.message, true); });
        }
      }, { focus: i < 0 ? "#r-from" : null });
    }
    draw();
  }));
})(window.FW);
</script>
@endverbatim
