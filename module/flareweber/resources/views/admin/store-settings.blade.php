@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* The shape of COMMERCE with every default filled in. */
  function normal(c) {
    c = c || {};
    var s = c.shipping || {}, t = c.tax || {};
    return { shipping: { enabled: !!s.enabled, zones: s.zones || [] }, tax: { automatic: !!t.automatic, behavior: t.behavior === "inclusive" ? "inclusive" : "exclusive" }, promotion_codes: c.promotion_codes !== false, collect_phone: !!c.collect_phone };
  }

  FW.route(/^#\/store-settings$/, FW.requireSite(function (m, site) {
    FW.screen({ title: "Store settings", back: "#/more", nav: false });
    var problems = [];
    function soft(name) { return FW.ref(name).catch(function (e) { problems.push(e.message); return []; }); }

    FW.load(Promise.all([soft("currencies"), soft("countries")]), function (r) {
      var st = site.settings || {}, c = normal(st.commerce), cur = FW.currencyOf(site), others = Number(site.shared_content_with) || 0;
      var currencies = r[0].map(function (x) { return { value: x.code, label: x.code + ", " + x.name }; });
      if (!currencies.some(function (x) { return x.value === cur; })) currencies.unshift({ value: cur, label: cur });
      function behavior(id, title, sub) { return '<label class="choice"><input type="radio" name="behavior" value="' + id + '"' + (c.tax.behavior === id ? " checked" : "") + "><span><b>" + title + "</b><span>" + sub + "</span></span></label>"; }

      FW.view('<form data-form="save" id="store-form" novalidate><div class="cols two"><div class="stack">' +
        (problems.length ? FW.note("error", "Some lists did not load", esc(problems[0]) + ' <button type="button" class="btn small mt8" data-act="again">Try again</button>') : "") +
        (site.ecommerce ? "" : FW.note("warn", "Selling is switched off", 'These settings apply once you turn on Sell products in the <a href="#/site-settings">site settings</a>.')) +
        '<div class="card">' + FW.field({ id: "c-cur", label: "Currency", value: cur, options: currencies, change: "currency" }) + '<div class="help">Shared by the whole install' + (others ? ", so it also changes " + esc(FW.plural(others, "other site")) : "") + '.</div><div id="cur-warn" class="mt12" hidden>' + FW.note("warn", "Prices are not converted", "A product that costs 34.00 now costs 34.00 in the new currency. Check your prices, shipping rates and fixed discounts.") + "</div></div>" +
        '<div class="card">' + FW.toggle({ id: "c-ship", title: "Shipping", sub: "Ask for an address and charge for delivery in the checkout", on: c.shipping.enabled, change: "ship" }) +
          '<div id="ship-off" class="help"' + (c.shipping.enabled ? " hidden" : "") + '>While this is off, customers are not asked for an address, also not for products that need shipping.</div><div id="ship-zones" class="mt12"' + (c.shipping.enabled ? "" : " hidden") + "></div></div>" +
        '</div><div class="stack"><div class="card">' + FW.toggle({ id: "c-tax", title: "Calculate tax automatically", sub: "Stripe Tax works out VAT, GST or sales tax from the customer's address. Stripe charges for it.", on: c.tax.automatic, change: "tax" }) +
          '<div id="tax-status" class="mt12" aria-live="polite"></div>' +
          '<div id="tax-mode" class="mt12"' + (c.tax.automatic ? "" : " hidden") + '><span class="lbl">Your prices</span>' + behavior("exclusive", "Do not include tax", "Tax is added on top in the checkout. Common in the US and Canada.") + behavior("inclusive", "Include tax", "Customers pay the price they see. Common in Europe, the UK and Australia.") + "</div></div>" +
        '<div class="card">' + FW.toggle({ id: "c-promo", title: "Promo codes", sub: "Show a field for discount codes in the checkout", on: c.promotion_codes }) + FW.toggle({ id: "c-phone", title: "Ask for a phone number", sub: "Useful when your carrier needs one", on: c.collect_phone }) + "</div>" +
        (site.ecommerce ? '<a class="btn block" href="#/shop/discounts">Manage discount codes</a>' : "") + "</div></div>" + FW.saveBar("Save store settings") + "</form>", {
        again: function () { FW.render(); },
        currency: function (el) { document.getElementById("cur-warn").hidden = el.value === cur; zones.draw(); },
        ship: function (el) { document.getElementById("ship-zones").hidden = !el.checked; document.getElementById("ship-off").hidden = el.checked; },
        tax: function (el) { document.getElementById("tax-mode").hidden = !el.checked; taxStatus(); },
        save: function () { form.save(); }
      });

      var zones = FW.shippingZones(document.getElementById("ship-zones"), c.shipping.zones, r[1], function () { return FW.val("c-cur") || cur; }, function () { if (form) form.paint(); });
      function read() {
        return { currency: FW.val("c-cur"), commerce: { shipping: { enabled: FW.on("c-ship"), zones: zones.value() },
          tax: { automatic: FW.on("c-tax"), behavior: document.getElementById("store-form").elements.behavior.value }, promotion_codes: FW.on("c-promo"), collect_phone: FW.on("c-phone") } };
      }
      var form = FW.trackForm(document.getElementById("store-form"), {
        read: read,
        check: function (v) { return zones.problem(v.commerce.shipping.enabled); },
        send: function (patch) { return api("/sites/" + site.id, { method: "PUT", body: { settings: patch } }).then(FW.refreshSite); },
        after: function () { site = FW.state.site; cur = FW.val("c-cur"); document.getElementById("cur-warn").hidden = true; toast("Saved. Publish to apply it to the live shop."); }
      });

      var here = FW.alive(), status = null;
      function taxStatus() {
        var on = FW.on("c-tax"), box = document.getElementById("tax-status");
        if (!on) { box.innerHTML = '<div class="help">No tax is calculated. Your prices are what customers pay.</div>'; return; }
        if (status) { box.innerHTML = taxNote(status); return; }
        box.innerHTML = '<span class="sub">Checking your Stripe Tax setup</span>';
        api("/sites/" + site.id + "/tax/status").then(function (s) { status = s; if (here() && FW.on("c-tax")) box.innerHTML = taxNote(s); }).catch(function (e) {
          if (here()) box.innerHTML = e.code === "stripe_not_connected" ? FW.note("warn", "Stripe is not connected", 'Automatic tax needs Stripe. Connect it under <a href="#/payments">Payments</a>.')
            : FW.note("warn", "The Stripe Tax setup could not be checked", esc(e.message) + ". Make sure you added at least one tax registration in Stripe, otherwise no tax is charged.");
        });
      }
      function taxNote(s) {
        var url = FW.safeUrl(s.dashboard_url), link = url ? '<br><a class="btn small mt12" href="' + esc(url) + '" target="_blank" rel="noopener">Open Stripe Tax</a>' : "";
        if (!Number(s.registrations)) return '<div class="note warn strong" role="alert"><b>No tax is being charged</b><div>Automatic tax is on, but your Stripe account has no tax registrations. Stripe then calculates zero tax on every order. Add the countries or states where you are registered.' + link + "</div></div>";
        if (!s.active) return FW.note("warn", "Stripe Tax is not active yet", "Finish the setup in Stripe, for example your business address. Until then checkout can fail." + link);
        return FW.note("info", "Stripe Tax is set up", FW.plural(s.registrations, "tax registration") + ". Tax is only charged where you are registered." + link);
      }
      taxStatus();
    });
  }));
})(window.FW);
</script>
@endverbatim
