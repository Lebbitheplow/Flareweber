@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function addressLines(s) {
    var a = (s && s.address) || {};
    return [s && s.name, a.line1, a.line2, [a.postal_code, a.city].filter(Boolean).join(" "), a.state, a.country].filter(Boolean);
  }
  function left(o) { return Math.max(0, (Number(o.total_cents) || 0) - (Number(o.refunded_cents) || 0)); }

  FW.route(/^#\/shop\/orders\/(\d+)$/, FW.requireShop(function (m, site) {
    var id = m[1], url = "/api/sites/" + site.id + "/orders/" + id;
    FW.screen({ title: "Order #" + id, back: "#/shop/orders", nav: false });
    FW.load(api(url), draw);

    function draw(o) {
      var cur = o.currency, paid = o.status === "paid" || o.status === "processing", review = o.status === "review", done = o.status === "fulfilled";
      var canRefund = (paid || review || done) && left(o) > 0 && o.payment_status !== "refunded";
      var canCancel = o.status === "pending" || paid || review;
      var ship = o.shipping_address, lines = addressLines(ship), stripe = FW.safeUrl(o.stripe_url), track = FW.safeUrl(o.tracking_url);
      FW.screen({ title: "Order #" + o.id, sub: FW.when(o.created_at), back: "#/shop/orders", nav: false });

      function sum(label, cents, cls, sign) { return cents ? '<div class="' + (cls || "") + '"><span>' + label + "</span><span>" + (sign || "") + esc(FW.money(cents, cur)) + "</span></div>" : ""; }

      FW.view('<div class="cols two"><div class="stack"><div class="row" style="flex-wrap:wrap">' + FW.orderPill(o) + (o.fulfilled_at ? '<span class="sub">Fulfilled ' + esc(FW.when(o.fulfilled_at)) + "</span>" : "") + "</div>" +
        (review ? FW.note("warn", "Check this payment before you send anything", "The customer paid, but the amount or currency does not match what the shop calculated. This can happen when a price changed during checkout. Compare it with the payment in Stripe. If it is fine, accept it. Otherwise refund it." +
          '<div class="btn-row wrap mt12"><button type="button" class="btn navy" data-act="accept">Accept payment</button>' + (stripe ? '<a class="btn" href="' + esc(stripe) + '" target="_blank" rel="noopener">Open in Stripe</a>' : "") + "</div>") : "") +
        (o.status === "pending" ? FW.note("info", "Waiting for Stripe", "The customer has not finished paying. Unpaid checkouts expire on their own after a day.") : "") +
        '<div class="card list">' + ((o.items || []).map(function (i) {
          return '<div class="li"><div class="grow"><div class="t wrap2">' + esc(i.title || "Item") + '</div><div class="s">' + esc(i.quantity) + " × " + esc(FW.money(i.unit_price_cents, cur)) + (i.sku ? " · " + esc(i.sku) : "") + '</div></div><div class="t">' + esc(FW.money((i.quantity || 1) * (i.unit_price_cents || 0), cur)) + "</div></div>";
        }).join("") || '<div class="li"><span class="sub">No line items</span></div>') +
        '<div class="totals">' + (o.subtotal_cents != null ? "<div><span>Subtotal</span><span>" + esc(FW.money(o.subtotal_cents, cur)) + "</span></div>" : "") + sum("Discount", o.discount_cents, "", "-") +
          (o.shipping_cents != null ? "<div><span>Shipping" + (o.shipping_method ? ", " + esc(o.shipping_method) : "") + "</span><span>" + esc(FW.money(o.shipping_cents, cur)) + "</span></div>" : "") + sum("Tax", o.tax_cents) +
          '<div class="sum"><span>Total</span><span>' + esc(FW.money(o.total_cents, cur)) + "</span></div>" + sum("Refunded", o.refunded_cents, "", "-") + (o.refunded_cents ? '<div class="sum"><span>Kept</span><span>' + esc(FW.money(left(o), cur)) + "</span></div>" : "") + "</div></div>" +
        '</div><div class="stack"><div class="card"><h2 class="mb10">Customer</h2>' +
          (lines.length ? '<div class="address">' + esc(lines.join("\n")) + "</div>" : '<div class="address">' + esc(o.customer_name || "No name on file") + '</div><div class="sub">No shipping address: nothing in this order needed shipping.</div>') +
          (o.email ? '<div class="address">' + esc(o.email) + "</div>" : "") + (o.phone || (ship && ship.phone) ? '<div class="address">' + esc(o.phone || ship.phone) + "</div>" : "") +
          '<div class="btn-row wrap mt12">' + (lines.length ? '<button type="button" class="btn soft" data-act="address">Copy address</button>' : "") + (FW.isEmail(o.email) ? '<a class="btn soft" href="' + esc(FW.mailto(o.email, "Your order #" + o.id + " from " + site.name)) + '">Email</a>' : "") + "</div></div>" +
        (done || o.tracking_number || o.tracking_url ? '<div class="card"><h2 class="mb10">Delivery</h2>' + (o.tracking_number ? '<div class="kv"><span>Tracking number</span><span>' + esc(o.tracking_number) + "</span></div>" : '<div class="sub">No tracking number was added.</div>') +
          '<div class="btn-row wrap mt12">' + (track ? '<a class="btn soft" href="' + esc(track) + '" target="_blank" rel="noopener">Track parcel</a>' : "") + '<button type="button" class="btn soft" data-act="fulfil">' + (o.tracking_number ? "Edit tracking" : "Add tracking") + "</button></div></div>" : "") +
        (canRefund || canCancel || stripe ? '<div class="card"><h2 class="mb10">More</h2><div class="btn-row wrap">' + (canRefund ? '<button type="button" class="btn" data-act="refund">Refund</button>' : "") + (canCancel ? '<button type="button" class="btn danger" data-act="cancel">Cancel order</button>' : "") +
          (stripe && !review ? '<a class="btn" href="' + esc(stripe) + '" target="_blank" rel="noopener">Open in Stripe</a>' : "") + "</div></div>" : "") + "</div></div>" +
        (paid ? '<div class="savebar"><button type="button" class="btn green block lg" data-act="fulfil">Mark as fulfilled</button></div>' : ""), {
        address: function () { FW.copy(lines.join("\n"), "Address copied"); },
        fulfil: function () { fulfilSheet(o); },
        refund: function () { refundSheet(o); },
        accept: function (btn) {
          FW.confirm({ title: "Accept this payment?", text: "The order moves to paid and can be fulfilled.", ok: "Accept" }).then(function (ok) { if (ok) change({ status: "paid" }, btn, "Order accepted"); });
        },
        cancel: function (btn) {
          FW.confirm({ title: "Cancel order #" + o.id + "?", text: o.status === "pending" ? "The customer is not notified." : "This does not give the money back. Use Refund for that. The customer is not notified.", ok: "Cancel order", cancel: "Keep order", danger: true }).then(function (ok) { if (ok) change({ status: "cancelled" }, btn, "Order cancelled"); });
        }
      });
    }

    function change(body, btn, msg) {
      var here = FW.alive(), restore = FW.busy(btn);
      return api(url, { method: "PATCH", body: body }).then(function (o) { if (here()) draw(o); toast(msg); }).catch(function (e) { toast(e.message, true); restore(); });
    }

    function fulfilSheet(o) {
      var again = o.status === "fulfilled", mailReady = !!(site.email && site.email.ready), can = mailReady && FW.isEmail(o.email);
      FW.sheet("<h3>" + (again ? "Tracking" : "Mark as fulfilled") + '</h3><form data-form="go" novalidate>' +
        FW.field({ id: "t-no", label: "Tracking number", value: o.tracking_number, placeholder: "Optional", autocapitalize: "characters", maxlength: 100 }) +
        FW.field({ id: "t-url", label: "Tracking link", value: o.tracking_url, placeholder: "https://", inputmode: "url", autocapitalize: "none", help: "Optional. The page of the carrier that shows this parcel." }) +
        FW.check({ id: "t-mail", label: "Email the customer", on: can && !again, disabled: !can, sub: can ? "A shipping notice goes to " + o.email : (mailReady ? "There is no email address on this order" : "Email is not set up for this site yet. See Email in More.") }) +
        '<div class="err" id="t-err" role="alert"></div><button class="btn green block lg mt12">' + (again ? "Save" : "Fulfil") + "</button></form>", {
        go: function (form) {
          var link = FW.val("t-url"), body = { status: "fulfilled", tracking_number: FW.val("t-no") || null, tracking_url: link || null, notify: FW.on("t-mail") };
          if (link && !/^https?:\/\//i.test(FW.safeUrl(link))) { document.getElementById("t-err").textContent = "The tracking link has to start with https://"; return; }
          var here = FW.alive(), restore = FW.busy(form.querySelector(".btn"));
          api(url, { method: "PATCH", body: body }).then(function (r) {
            if (!here()) return;
            FW.closeSheet(); draw(r);
            if (body.notify && !r.notified) toast("Saved, but the email was not sent" + (r.notify_error ? ": " + r.notify_error : ""), true);
            else toast((again ? "Tracking saved" : "Order fulfilled") + (r.notified ? ". The customer was emailed." : ""));
          }).catch(function (e) { restore(); var el = document.getElementById("t-err"); if (el) el.textContent = e.message; });
        }
      });
    }

    function refundSheet(o) {
      var max = left(o), cur = o.currency;
      FW.sheet('<h3>Refund order #' + esc(o.id) + '</h3><div class="sub">Up to ' + esc(FW.money(max, cur)) + ' can be refunded. The money goes back through Stripe the way it was paid.</div><form data-form="go" novalidate>' +
        '<label class="choice"><input type="radio" name="kind" value="full" checked data-change="kind"><span><b>Everything, ' + esc(FW.money(max, cur)) + '</b></span></label><label class="choice"><input type="radio" name="kind" value="part" data-change="kind"><span><b>Part of it</b></span></label>' +
        '<div id="r-part" class="mt12" hidden>' + FW.field({ id: "r-amount", label: "Amount (" + cur + ")", inputmode: "decimal", placeholder: FW.amount(max) }) + "</div>" +
        FW.check({ id: "r-stock", label: "Put the items back in stock", sub: "Adds every item of this order to the live stock again" }) +
        '<div class="err" id="r-err" role="alert"></div><button class="btn danger-fill block lg mt12">Continue</button></form>', {
        kind: function (el) { var part = el.value === "part"; document.getElementById("r-part").hidden = !part; if (part) document.getElementById("r-amount").focus(); },
        go: function (form) {
          var part = form.elements.kind.value === "part", cents = part ? FW.parseCents(FW.val("r-amount")) : max, restock = FW.on("r-stock"), err = "";
          if (!cents || isNaN(cents)) err = "Enter an amount, for example 12.50"; else if (cents > max) err = "The most you can refund is " + FW.money(max, cur);
          document.getElementById("r-err").textContent = err;
          if (err) return;
          var body = { restock: restock };
          if (part) body.amount_cents = cents;
          FW.confirm({ title: "Refund " + FW.money(cents, cur) + " to the customer?", text: "This cannot be undone." + (restock ? " The items go back in stock." : ""), ok: "Refund " + FW.money(cents, cur), danger: true }).then(function (ok) {
            if (!ok) return;
            var here = FW.alive();
            toast("Refunding");
            api(url + "/refund", { method: "POST", body: body }).then(function (r) { if (here()) draw(r); toast(FW.money(cents, cur) + " refunded"); })
              .catch(function (e) { toast(e.code === "not_refundable" ? "This payment cannot be refunded any more. Check it in Stripe." : e.message, true); });
          });
        }
      });
    }
  }));
})(window.FW);
</script>
@endverbatim
