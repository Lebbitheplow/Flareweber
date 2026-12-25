@verbatim
<script>
/* The editor screen: top bar, page, panel. */
(function (FW) {
  "use strict";
  var B = FW.builder, esc = FW.esc, api = FW.api;

  function bar() {
    function btn(act, icon, label, id) { return '<button type="button" class="btn icon" data-act="' + act + '"' + (id ? ' id="' + id + '"' : "") + ' aria-label="' + label + '" title="' + label + '">' + B.icon(icon) + "</button>"; }
    return '<div class="fwb-top"><a class="btn icon" href="#/pages" aria-label="Back to all pages" title="Back to all pages">' + B.icon("arrow-left") + "</a>" +
      '<button type="button" class="fwb-title" data-act="pages" aria-haspopup="dialog"><b id="fwb-name" class="ellip"></b><span class="chev-down"></span></button><span class="fwb-state" id="fwb-state" role="status"></span><span class="grow"></span>' +
      btn("undo", "undo-2", "Undo", "fwb-back") + btn("redo", "redo-2", "Redo", "fwb-fwd") +
      '<span class="fwb-devices" role="group" aria-label="Preview size">' + btn("wide", "monitor", "On a computer", "fwb-wide") + btn("phone", "smartphone", "On a phone", "fwb-phone") + "</span>" +
      '<button type="button" class="btn fwb-hide" data-act="design">' + B.icon("palette") + "Design</button>" +
      '<button type="button" class="btn fwb-hide" data-act="look">' + B.icon("external-link") + "Preview</button>" +
      '<button type="button" class="btn primary" data-act="publish">' + "Publish" + "</button></div>";
  }
  function frame() {
    return '<div class="fwb">' + bar() + '<div class="fwb-mid"><div class="fwb-stage" id="fwb-stage"></div><aside class="fwb-side" id="fwb-side" aria-label="Settings"></aside></div>' +
      '<div class="fwb-low"><button type="button" data-act="addSection">' + B.icon("plus") + 'Add</button><button type="button" data-act="overview">' + B.icon("layers") + 'Sections</button><button type="button" data-act="design">' + B.icon("palette") + 'Design</button><button type="button" data-act="look">' + B.icon("external-link") + "Preview</button></div>" +
      '<div id="fwb-undo" class="fwb-undo" hidden><span></span><button type="button" data-act="undoLast">Undo</button></div></div>';
  }

  FW.route(/^#\/builder\/(\d+)(?:\/(design|header|footer|check))?$/, FW.requireSite(function (m) {
    FW.screen({ nav: false, title: "Edit page" });
    FW.load(Promise.all([B.load(), api("/api/builder/pages/" + m[1]), B.pages()]), function (r) {
      var page = r[1];
      B.live(page); B.pageList = r[2];
      if (!page.active) { offer(page.page); return; }
      document.body.classList.add("fwb-on");
      B.open({ page: page.page, kind: page.kind, doc: page.doc, listing: B.listing(page.kind, page.listing), design: B.clone(page.design), name: page.name });

      var acts = Object.assign({}, B.panel.actions, {
        pages: B.switchPage, undo: B.undo, redo: B.redo,
        undoLast: function () { document.getElementById("fwb-undo").hidden = true; B.undo(); },
        wide: function () { device("wide"); }, phone: function () { device("phone"); },
        design: function () { B.panel.design(); },
        look: function (btn) {
          var restore = FW.busy(btn, "");
          B.commit();
          B.ed().saver.flush().then(function () { restore(); real(page.page); }).catch(function (e) { restore(); FW.toast(e.message, true); });
        },
        publish: function () {
          var issues = B.issues(B.ed().doc, B.ed().design);
          (issues.length ? FW.confirm({ title: FW.plural(issues.length, "thing") + " to look at first", html: '<ul class="fwb-list-plain">' + issues.slice(0, 6).map(function (x) { return "<li>" + esc(x.text) + "</li>"; }).join("") + "</ul>", ok: "Publish anyway", cancel: "Show me" }) : Promise.resolve(true)).then(function (go) {
            if (go) FW.go("#/publish"); else if (go === false) B.panel.page();
          });
        }
      });
      FW.view(frame(), acts);
      B.onSaveState = state; B.onHistory = history; B.onTitle = null;
      document.getElementById("fwb-name").textContent = page.page.title;
      B.canvas.mount(document.getElementById("fwb-stage"));
      B.panel.mount(document.getElementById("fwb-side"));
      device(window.innerWidth < 700 ? "phone" : "wide");
      history(0, 0);
      state(page.saved ? "saved" : "");
      if (m[2] === "check") B.panel.page(); else if (m[2]) B.panel.design(m[2] === "design" ? "colors" : m[2]);
    });
  }));

  /* The real page, to click through the way a visitor would. */
  function real(page) {
    var el = document.createElement("div"), opener = document.activeElement;
    el.className = "fwb-real";
    el.innerHTML = '<div class="fwb-top"><b class="grow ellip">Preview</b><span class="fwb-devices" role="group" aria-label="Preview size"><button type="button" class="btn icon" data-w="" aria-label="On a computer" title="On a computer">' + B.icon("monitor") + '</button><button type="button" class="btn icon" data-w="390px" aria-label="On a phone" title="On a phone">' + B.icon("smartphone") + '</button></span><button type="button" class="btn primary" data-w="x">Back to editing</button></div><div class="fwb-stage phone"><iframe title="Preview of ' + esc(page.title) + '" src="' + esc(FW.safeUrl(page.url)) + '" style="width:100%;height:100%"></iframe></div>';
    function close() { el.remove(); document.removeEventListener("keydown", key, true); if (opener && opener.isConnected) opener.focus(); }
    function key(e) { if (!el.isConnected) document.removeEventListener("keydown", key, true); else if (e.key === "Escape") { e.preventDefault(); close(); } }
    function width(w) { el.querySelector("iframe").style.width = w || "100%"; el.querySelectorAll("[data-w]").forEach(function (b) { b.setAttribute("aria-pressed", b.getAttribute("data-w") === w ? "true" : "false"); }); }
    el.addEventListener("click", function (e) {
      var b = e.target.closest("[data-w]");
      if (b) { if (b.getAttribute("data-w") === "x") close(); else width(b.getAttribute("data-w")); }
    });
    document.addEventListener("keydown", key, true);
    document.querySelector(".fwb").appendChild(el);
    width(B.canvas.mode() === "phone" ? "390px" : "");
    el.querySelector(".primary").focus();
  }

  function device(mode) {
    B.canvas.device(mode);
    ["wide", "phone"].forEach(function (k) { document.getElementById("fwb-" + k).setAttribute("aria-pressed", k === mode ? "true" : "false"); });
  }
  function history(back, on) {
    var a = document.getElementById("fwb-back"), b = document.getElementById("fwb-fwd");
    if (a) { a.disabled = !back; b.disabled = !on; document.getElementById("fwb-undo").hidden = true; }
  }
  function state(s, e) {
    var el = document.getElementById("fwb-state");
    if (!el) return;
    el.className = "fwb-state" + (s === "failed" ? " bad" : "");
    if (s === "failed") {
      el.innerHTML = 'Not saved. <button type="button" data-act="retrySave">Try again</button>';
      el.querySelector("button").onclick = function () { B.ed().saver.flush().catch(function () {}); };
      FW.toast(e && e.message ? e.message : "Your changes could not be saved", true);
    } else el.textContent = { saving: "Saving", dirty: "Saving", saved: "Saved" }[s] || "";
  }
  document.addEventListener("keydown", function (e) { if (document.body.classList.contains("fwb-on") && !document.querySelector(".sheet-bg")) { if (!/^(INPUT|TEXTAREA)$/.test(e.target.tagName) || e.key.toLowerCase() === "s") B.keys(e); } });

  /* The site still uses a Microweber theme, which this editor cannot show. */
  function offer(page) {
    FW.screen({ title: page.title, back: "#/pages", nav: false });
    FW.view('<div class="stack"><div class="card"><div class="h2">Switch to the page builder</div><div class="sub mt8">Your site uses a Microweber theme. The builder has its own designs: click on texts and photos to change them, and add ready-made sections.</div>' +
      '<div class="sub mt8">The texts of your pages, your products, posts and menus stay. The arrangement made in the old theme is not carried over. You can go back to the old theme in the site settings.</div>' +
      '<div class="stack tight mt16"><button type="button" class="btn primary block" data-act="keep">Switch and keep my pages</button><a class="btn block" href="#/templates">Start from a template</a>' + (page.edit_url ? '<button type="button" class="btn ghost block" data-act="old">Open the Microweber editor</button>' : "") + "</div></div></div>", {
      keep: function (btn) {
        var restore = FW.busy(btn, "Switching");
        api("/api/builder/activate", { method: "POST" }).then(function () { FW.render(); }).catch(function (e) { restore(); FW.toast(e.message, true); });
      },
      old: function () { FW.leaveTo(page.edit_url); }
    });
  }

  /* "#/design" opens the home page with the design panel, for links from other screens. */
  FW.route(/^#\/(design|edit)$/, function (m) {
    FW.screen({ title: "Edit page", nav: false });
    FW.load(FW.content.tree("pages"), function (tree) {
      var home = tree.filter(function (p) { return p.is_home; })[0] || tree[0];
      if (!home) { FW.go("#/templates"); return; }
      window.history.replaceState(null, "", "#/builder/" + home.id + (m[1] === "design" ? "/design" : ""));
      FW.render();
    });
  });
})(window.FW);
</script>
@endverbatim
