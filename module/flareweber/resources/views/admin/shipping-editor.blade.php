@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;
  var MAX_RATES = 5; // Stripe Checkout shows at most five shipping options

  function uniqueId(name, taken) {
    var base = FW.slugify(name).slice(0, 30) || "zone", id = base, n = 2;
    while (taken.indexOf(id) >= 0) id = base + "-" + n++;
    return id;
  }
  function days(r) {
    if (r.min_days == null && r.max_days == null) return "";
    if (r.min_days != null && r.max_days != null && r.min_days !== r.max_days) return r.min_days + " to " + r.max_days + " days";
    return FW.plural(r.max_days != null ? r.max_days : r.min_days, "day");
  }

  /* Shipping zones and their rates. Works on a copy; changed() runs after every edit, value() returns it. */
  FW.shippingZones = function (box, zones, countries, currency, changed) {
    zones = JSON.parse(JSON.stringify(zones || []));
    var names = {};
    countries.forEach(function (c) { names[c.code] = c.name; });

    function countryText(z) {
      var list = z.countries.map(function (c) { return names[c] || c; });
      return list.length ? list.slice(0, 4).join(", ") + (list.length > 4 ? " and " + (list.length - 4) + " more" : "") : "No countries yet";
    }
    function rateText(r) {
      return [(r.amount_cents ? FW.money(r.amount_cents, currency()) : "Free"), r.amount_cents && r.free_over_cents != null ? "free from " + FW.money(r.free_over_cents, currency()) : "", days(r)].filter(Boolean).join(" · ");
    }
    function draw() {
      box.innerHTML = zones.map(function (z, i) {
        return '<div class="card list mb10"><div class="li"><div class="grow"><div class="t wrap2">' + esc(z.name) + '</div><div class="s sans">' + esc(countryText(z)) + '</div></div><button type="button" class="btn small" data-z="zone" data-i="' + i + '" aria-label="Edit zone ' + esc(z.name) + '">Edit</button></div>' +
          z.rates.map(function (r, j) {
            return '<div class="li"><div class="grow"><div class="t wrap2" style="font-weight:500">' + esc(r.name) + '</div><div class="s sans">' + esc(rateText(r)) + '</div></div><button type="button" class="btn small" data-z="rate" data-i="' + i + '" data-j="' + j + '" aria-label="Edit rate ' + esc(r.name) + '">Edit</button></div>';
          }).join("") + '<div class="li"><button type="button" class="btn soft" data-z="rate" data-i="' + i + '" data-j="' + z.rates.length + '"' + (z.rates.length >= MAX_RATES ? " disabled" : "") + ">Add rate</button>" +
          (z.rates.length ? (z.rates.length >= MAX_RATES ? '<span class="sub">Checkout shows at most ' + MAX_RATES + " rates</span>" : "") : '<span class="crumb-err" style="margin:0">Needs at least one rate</span>') + "</div></div>";
      }).join("") + '<button type="button" class="btn" data-z="zone" data-i="' + zones.length + '">Add shipping zone</button>';
    }
    function redraw() { draw(); changed(); }

    function zoneSheet(i) {
      var z = zones[i], picked = {}, taken = {}, q = "";
      if (z) z.countries.forEach(function (c) { picked[c] = true; });
      zones.forEach(function (x, n) { if (n !== i) x.countries.forEach(function (c) { taken[c] = x.name; }); });
      function free() { return countries.filter(function (c) { return !taken[c.code]; }); }
      function rows() {
        var hits = countries.filter(function (c) { return !q || (c.name + " " + c.code).toLowerCase().indexOf(q) >= 0; });
        return hits.map(function (c) { return FW.check({ value: c.code, label: c.name, on: !!picked[c.code], disabled: !!taken[c.code], sub: taken[c.code] ? "Already in " + taken[c.code] : "", change: "country" }); }).join("") || '<div class="sub" style="padding:12px 0">No country matches</div>';
      }
      function count() { document.getElementById("z-count").textContent = FW.plural(Object.keys(picked).length, "country", "countries") + " selected"; }
      FW.sheet("<h3>" + (z ? "Edit shipping zone" : "New shipping zone") + '</h3><form data-form="save" novalidate>' + FW.field({ id: "z-name", label: "Name", value: z ? z.name : "", placeholder: "United Kingdom, Europe, Worldwide", maxlength: 80 }) +
        '<div class="field"><label class="lbl" for="z-q">Countries</label><input type="search" id="z-q" data-input="find" placeholder="Search countries" autocomplete="off"></div><div class="row"><span class="sub grow" id="z-count" style="margin:0" aria-live="polite"></span><button type="button" class="btn small" data-act="all">Select the rest</button><button type="button" class="btn small" data-act="none">Clear</button></div>' +
        '<div class="pick-list" id="z-list" role="group" aria-label="Countries">' + rows() + '</div><div class="err" id="z-err" role="alert"></div><div class="btn-row">' + (z ? '<button type="button" class="btn danger" data-act="del">Delete zone</button>' : "") + '<button class="btn primary">Done</button></div></form>', {
        find: function (el) { q = el.value.trim().toLowerCase(); document.getElementById("z-list").innerHTML = rows(); },
        country: function (el) { if (el.checked) picked[el.value] = true; else delete picked[el.value]; count(); },
        all: function () { free().forEach(function (c) { picked[c.code] = true; }); document.getElementById("z-list").innerHTML = rows(); count(); },
        none: function () { picked = {}; document.getElementById("z-list").innerHTML = rows(); count(); },
        del: function () {
          FW.confirm({ title: "Delete " + z.name + "?", text: "Customers in these countries cannot order anything that needs shipping any more.", ok: "Delete", danger: true }).then(function (ok) { if (ok) { zones.splice(i, 1); redraw(); } });
        },
        save: function () {
          var name = FW.val("z-name"), codes = countries.map(function (c) { return c.code; }).filter(function (c) { return picked[c]; }), err = !name ? "Give the zone a name" : (!codes.length ? "Pick at least one country" : "");
          document.getElementById("z-err").textContent = err;
          if (err) return;
          if (z) { z.name = name; z.countries = codes; } else zones.push({ id: uniqueId(name, zones.map(function (x) { return x.id; })), name: name, countries: codes, rates: [] });
          FW.closeSheet(); redraw();
        }
      });
      count();
    }

    function rateSheet(i, j) {
      var z = zones[i], r = z.rates[j];
      FW.sheet("<h3>" + (r ? "Edit rate" : "New rate") + " for " + esc(z.name) + '</h3><form data-form="save" novalidate>' + FW.field({ id: "r-name", label: "Name", value: r ? r.name : "", placeholder: "Standard, Express", maxlength: 80, help: "Customers see this in the checkout." }) +
        '<div class="two-up">' + FW.field({ id: "r-price", label: "Price (" + currency() + ")", value: r ? FW.amount(r.amount_cents) : "", inputmode: "decimal", placeholder: "5.00", help: "0 means free." }) +
        FW.field({ id: "r-free", label: "Free from (" + currency() + ")", value: r ? FW.amount(r.free_over_cents) : "", inputmode: "decimal", placeholder: "Never", help: "Optional. Order value for free delivery." }) + "</div>" +
        '<div class="two-up">' + FW.field({ id: "r-min", label: "Fastest delivery in days", value: r && r.min_days != null ? r.min_days : "", inputmode: "numeric", placeholder: "Optional" }) + FW.field({ id: "r-max", label: "Slowest delivery in days", value: r && r.max_days != null ? r.max_days : "", inputmode: "numeric", placeholder: "Optional" }) + "</div>" +
        '<div class="err" id="r-err" role="alert"></div><div class="btn-row">' + (r ? '<button type="button" class="btn danger" data-act="del">Delete rate</button>' : "") + '<button class="btn primary">Done</button></div></form>', {
        del: function () { z.rates.splice(j, 1); FW.closeSheet(); redraw(); },
        save: function () {
          var name = FW.val("r-name"), price = FW.parseCents(FW.val("r-price")), free = FW.parseCents(FW.val("r-free")), min = FW.val("r-min"), max = FW.val("r-max"), err = "";
          if (!name) err = "Give the rate a name"; else if (price === null || isNaN(price)) err = "Enter the price, for example 5.00";
          else if (free !== null && isNaN(free)) err = "Enter the free delivery amount as a number";
          else if ([min, max].some(function (d) { return d !== "" && (!/^\d{1,3}$/.test(d) || Number(d) < 1 || Number(d) > 365); })) err = "Delivery takes between 1 and 365 days, in whole numbers";
          else if (min !== "" && max !== "" && Number(min) > Number(max)) err = "The fastest delivery cannot take longer than the slowest";
          document.getElementById("r-err").textContent = err;
          if (err) return;
          z.rates[j] = { id: r ? r.id : uniqueId(name, z.rates.map(function (x) { return x.id; })), name: name, amount_cents: price, free_over_cents: free, min_days: min === "" ? null : Number(min), max_days: max === "" ? null : Number(max) };
          FW.closeSheet(); redraw();
        }
      });
    }

    box.addEventListener("click", function (e) {
      var b = e.target.closest("[data-z]");
      if (!b) return;
      if (b.getAttribute("data-z") === "zone") zoneSheet(Number(b.getAttribute("data-i"))); else rateSheet(Number(b.getAttribute("data-i")), Number(b.getAttribute("data-j")));
    });
    if (!countries.length) toast("The country list did not load", true);
    draw();
    return {
      draw: draw,
      value: function () { return JSON.parse(JSON.stringify(zones)); },
      problem: function (enabled) {
        if (!zones.length) return enabled ? "Add a shipping zone, or switch shipping off" : "";
        var bad = zones.filter(function (z) { return !z.rates.length; })[0];
        return bad ? "The zone " + bad.name + " needs at least one rate" : "";
      }
    };
  };
})(window.FW);
</script>
@endverbatim
