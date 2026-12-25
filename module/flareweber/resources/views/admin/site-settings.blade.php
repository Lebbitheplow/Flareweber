@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* Template cards from the server, with the bundled ones as a fallback. */
  FW.templates = function () {
    return FW.ref("templates").catch(function () { return [{ id: "default", name: "Default" }, { id: "big", name: "Big" }]; });
  };
  FW.templatePicker = function (list, current) {
    return '<div class="tpl-grid" role="radiogroup" aria-label="Template">' + list.map(function (t) {
      var on = String(t.id) === String(current), shot = FW.safeUrl(t.screenshot);
      return '<button type="button" role="radio" aria-checked="' + on + '" class="tpl' + (on ? " on" : "") + '" data-act="tpl" data-id="' + esc(t.id) + '"><div class="art' + (shot ? " shot" : "") + '">' + (shot ? '<img src="' + esc(shot) + '" alt="" loading="lazy">' : '<i style="width:70%"></i><i style="width:45%"></i>') + '</div><div class="name">' + esc(t.name || t.id) +
        (t.version ? ' <span class="mono">' + esc(t.version) + "</span>" : "") + '<span class="tpl-mark">' + (on ? "Selected" : "") + "</span></div></button>";
    }).join("") + "</div>";
  };
  FW.markTemplate = function (id) {
    document.querySelectorAll(".tpl").forEach(function (b) {
      var on = b.getAttribute("data-id") === String(id);
      b.className = "tpl" + (on ? " on" : ""); b.setAttribute("aria-checked", on); b.querySelector(".tpl-mark").textContent = on ? "Selected" : "";
    });
  };

  FW.route(/^#\/site-settings$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Site settings", back: "#/more", nav: false });
    FW.load(FW.templates(), function (templates) {
      var st = site.settings || {}, active = templates.filter(function (t) { return t.active; })[0], tpl = (active && active.id) || st.template || "default", own = tpl === "flareweber", others = Number(site.shared_content_with) || 0;
      FW.view('<form data-form="save" id="site-form" novalidate><div class="cols two"><div class="stack">' +
        '<div class="card">' + FW.field({ id: "s-name", label: "Site name", value: site.name, maxlength: 120, required: true }) + "</div>" +
        '<div class="card">' +
          FW.toggle({ id: "s-ecom", title: "Sell products", sub: "Cart, checkout, orders and stock", on: site.ecommerce }) +
          FW.toggle({ id: "s-accounts", title: "Customer accounts", sub: "Buyers can register and see their orders at /account/. Needs the shop. Resetting a password needs email to be set up.", on: st.accounts !== false }) +
          FW.toggle({ id: "s-forms", title: "Contact forms", sub: "Messages are stored in the site database and shown in the inbox", on: !!st.forms }) +
          FW.toggle({ id: "s-search", title: "Search", sub: "Adds a search page at /search/", on: st.search !== false }) +
          FW.toggle({ id: "s-media", title: "Photos in Cloudflare storage", sub: "Publishing stays fast with many photos. Uses Cloudflare R2; switch it off if your account does not have it.", on: st.media !== false }) +
          FW.toggle({ id: "s-sync", title: "Update live stock on publish", sub: "Stock changes made here are applied to the live shop. Sales made in the meantime are kept.", on: st.sync_inventory !== false }) + "</div>" +
        '</div><div class="stack">' + (others ? FW.note("info", "Shared with " + esc(FW.plural(others, "other site")), "All sites on this computer use the same pages, look and currency. Changes reach each of them with its next publish.") : "") +
        '<div class="card list"><a class="li tap" href="#/design"><div class="grow"><div class="t">Design</div><div class="s sans">Colors, fonts, header and footer</div></div><span class="chev-right"></span></a>' +
          '<a class="li tap" href="#/templates"><div class="grow"><div class="t">Starter sites</div><div class="s sans">Ready-made sites to start over from</div></div><span class="chev-right"></span></a>' +
          '<a class="li tap" href="#/email"><div class="grow"><div class="t">Email</div><div class="s sans">Sender, contact address and notices</div></div><span class="chev-right"></span></a>' +
          (site.ecommerce ? '<a class="li tap" href="#/store-settings"><div class="grow"><div class="t">Store settings</div><div class="s sans">Currency, shipping, tax and promo codes</div></div><span class="chev-right"></span></a>' : "") + "</div>" +
        '<details class="card"' + (own ? "" : " open") + '><summary class="t">Use a Microweber theme instead</summary><div class="sub mt12">For people who know Microweber. The page builder, the starter sites and the design settings only work with the FlareWeber theme. Pages you built are kept and come back when you switch back.</div><div class="mt12">' + FW.templatePicker(templates, tpl) + "</div></details>" +
        '<a class="btn danger block" href="#/site-delete">Delete this site</a></div></div>' + FW.saveBar("Save settings") + "</form>", {
        tpl: function (el) { tpl = el.getAttribute("data-id"); FW.markTemplate(tpl); },
        save: function () { form.save(); }
      });
      var form = FW.trackForm(document.getElementById("site-form"), {
        read: function () { return { name: FW.val("s-name"), ecommerce: FW.on("s-ecom"), accounts: FW.on("s-accounts"), forms: FW.on("s-forms"), search: FW.on("s-search"), media: FW.on("s-media"), sync_inventory: FW.on("s-sync"), template: tpl }; },
        check: function (v) { return v.name ? "" : "The site needs a name"; },
        send: function (patch) {
          var body = {};
          if (patch.name !== undefined) { body.name = patch.name; delete patch.name; }
          if (Object.keys(patch).length) body.settings = patch;
          return api("/sites/" + site.id, { method: "PUT", body: body }).then(FW.refreshSite);
        },
        after: function () { site = FW.state.site; toast("Saved. Publish to apply it to the live site."); }
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
