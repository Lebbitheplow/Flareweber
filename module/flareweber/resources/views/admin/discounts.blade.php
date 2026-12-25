@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function worth(d) { return d.percent_off != null ? d.percent_off + "% off" : FW.money(d.amount_off_cents, d.currency) + " off"; }
  function problem(e) {
    if (e.code === "stripe_not_connected") return FW.empty("Connect Stripe first", "Discount codes are stored in your Stripe account.", '<a class="btn soft" href="#/payments">Open payments</a>');
    if (e.code === "stripe_permission") return FW.note("warn", "The Stripe key may not manage discounts", "You use a restricted key without access to coupons. In the Stripe dashboard open Developers, API keys, edit the key and set these to Write:<ul><li>Coupons</li><li>Promotion codes</li></ul>Then save it and try again. If Stripe shows a new key, enter it under <a href=\"#/payments\">Payments</a>." + '<br><button type="button" class="btn small mt12" data-act="again">Try again</button>');
    return "";
  }

  FW.route(/^#\/shop\/discounts$/, FW.requireShop(function (m, site) {
    var url = "/api/sites/" + site.id + "/discounts", cur = FW.currencyOf(site), here;
    var commerce = (site.settings && site.settings.commerce) || {};
    FW.screen({ title: "Discounts", back: "#/shop", tab: "shop", right: '<button type="button" class="btn navy small" data-act="add">Add</button>' });
    FW.loading();
    here = FW.alive();
    api(url).then(function (r) { if (here()) draw(Array.isArray(r) ? r : (r.discounts || r.data || [])); }, function (e) {
      if (!here()) return;
      var html = problem(e);
      if (!html) { FW.error(e, location.hash); return; }
      FW.screen({ title: "Discounts", back: "#/shop", tab: "shop" });
      FW.view(FW.shopTabs("discounts") + html, { again: function () { FW.render(); } });
    });

    function state(d) {
      if (!d.active) return ["grey", "Off"];
      if (d.expires_at && FW.date(d.expires_at) < new Date()) return ["grey", "Expired"];
      if (d.max_redemptions && d.times_redeemed >= d.max_redemptions) return ["grey", "Used up"];
      return ["green", "Active"];
    }
    function draw(list) {
      FW.view(FW.shopTabs("discounts") + (commerce.promotion_codes === false ? '<div class="mb10">' + FW.note("warn", "Customers cannot enter codes right now", 'Promo codes are switched off in <a href="#/store-settings">Store settings</a>.') + "</div>" : "") +
        (list.length ? '<div class="card list">' + list.map(function (d, i) {
          var s = state(d), facts = [d.times_redeemed + (d.max_redemptions ? " of " + d.max_redemptions : "") + " used"];
          if (d.minimum_amount_cents) facts.push("from " + FW.money(d.minimum_amount_cents, d.currency || cur));
          if (d.expires_at) facts.push("until " + FW.date(d.expires_at).toLocaleDateString());
          return '<div class="li"><div class="grow"><div class="t" style="font-family:var(--mono);overflow-wrap:anywhere">' + esc(d.code) + ' <span class="pill ' + s[0] + '">' + s[1] + '</span></div><div class="s sans">' + esc(worth(d)) + " · " + esc(facts.join(" · ")) + "</div></div>" +
            '<button type="button" class="btn icon" data-act="copy" data-id="' + i + '" aria-label="Copy ' + esc(d.code) + '"><svg viewBox="0 0 24 24"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M15 5H6a2 2 0 0 0-2 2v9"/></svg></button>' +
            '<label class="switch"><input type="checkbox" role="switch" data-change="toggle" data-id="' + i + '" aria-label="' + esc(d.code) + ' active"' + (d.active ? " checked" : "") + '><span aria-hidden="true"></span></label></div>';
        }).join("") + '</div><div class="sub mt12">Codes work on the live shop at once, no publish needed. Stripe does not allow changing the value of a code. Switch it off and create a new one instead.</div>'
          : FW.empty("No discount codes yet", "Customers enter a code during checkout.", '<button type="button" class="btn soft" data-act="add">Create a code</button>')), {
        add: function () { create(list); },
        copy: function (el) { FW.copy(list[Number(el.getAttribute("data-id"))].code, "Code copied"); },
        toggle: function (el) {
          var d = list[Number(el.getAttribute("data-id"))], want = el.checked;
          el.disabled = true;
          api(url + "/" + encodeURIComponent(d.id), { method: "PATCH", body: { active: want } }).then(function () { d.active = want; toast(d.code + (want ? " is active" : " is off")); if (here()) draw(list); })
            .catch(function (e) { el.disabled = false; el.checked = !want; toast(e.code === "stripe_permission" ? "Your Stripe key may not change promotion codes. Give it write access in the Stripe dashboard." : e.message, true); });
        }
      });
    }

    function create() {
      FW.sheet('<h3>New discount code</h3><form data-form="go" novalidate>' +
        FW.field({ id: "d-code", label: "Code", placeholder: "WELCOME10", autocapitalize: "characters", autocomplete: "off", spellcheck: "false", maxlength: 40, required: true, help: "Letters, numbers and dashes. Customers can type it in any case." }) +
        '<div class="two-up">' + FW.field({ id: "d-kind", label: "Type", change: "kind", options: [{ value: "percent", label: "Percentage" }, { value: "amount", label: "Fixed amount" }] }) + FW.field({ id: "d-value", label: "Value", inputmode: "decimal", placeholder: "10", required: true }) + "</div>" +
        '<div class="two-up">' + FW.field({ id: "d-until", label: "Valid until", type: "date", help: "Optional" }) + FW.field({ id: "d-max", label: "Total uses", inputmode: "numeric", placeholder: "Unlimited", help: "Optional" }) + "</div>" +
        FW.field({ id: "d-min", label: "Minimum order (" + cur + ")", inputmode: "decimal", placeholder: "None", help: "Optional" }) +
        '<div class="err" id="d-err" role="alert"></div><button class="btn primary block lg">Create code</button></form>', {
        kind: function (el) { document.querySelector('label[for="d-value"]').textContent = el.value === "percent" ? "Value" : "Value (" + cur + ")"; document.getElementById("d-value").placeholder = el.value === "percent" ? "10" : "5.00"; },
        go: function (form) {
          var code = FW.val("d-code").toUpperCase(), percent = FW.val("d-kind") === "percent", cents = FW.parseCents(FW.val("d-value")), min = FW.parseCents(FW.val("d-min")), max = FW.val("d-max"), until = FW.val("d-until"), err = "";
          var end = until ? new Date(until + "T23:59:59") : null;
          if (!/^[A-Z0-9-]{3,40}$/.test(code)) err = "The code needs 3 to 40 letters, numbers or dashes";
          else if (!cents || (percent && cents > 10000)) err = percent ? "Enter a percentage between 1 and 100" : "Enter an amount, for example 5.00";
          else if (end && end <= new Date()) err = "The end date is in the past";
          else if (max && !/^[1-9]\d*$/.test(max)) err = "Total uses has to be a whole number";
          else if (isNaN(min) && min !== null) err = "Enter the minimum order as a number";
          document.getElementById("d-err").textContent = err;
          if (err) return;
          var body = { code: code };
          if (percent) body.percent_off = cents / 100; else body.amount_off_cents = cents;
          if (end) body.expires_at = end.toISOString();
          if (max) body.max_redemptions = Number(max);
          if (min) body.minimum_amount_cents = min;
          var restore = FW.busy(form.querySelector(".primary"), "Creating");
          api(url, { method: "POST", body: body }).then(function () { toast(code + " created"); if (here()) FW.render(); }).catch(function (e) {
            restore();
            var el = document.getElementById("d-err");
            if (el) el.textContent = e.code === "stripe_permission" ? "Your Stripe key may not create discounts. Give it write access to Coupons and Promotion codes in the Stripe dashboard." : e.message;
          });
        }
      }, { focus: "#d-code" });
    }
  }));
})(window.FW);
</script>
@endverbatim
