@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, toast = FW.toast;
  var MAX_OPTIONS = 3, MAX_VARIANTS = 100;

  function key(options) { return JSON.stringify(options); }
  function combos(opts) {
    return opts.reduce(function (rows, o) {
      var out = [];
      rows.forEach(function (r) { o.values.forEach(function (v) { out.push(r.concat(v)); }); });
      return out;
    }, [[]]);
  }

  /* Options (Size: S, M, L) and the table of variants they produce.
     changed() runs after every edit; money problems are reported by problem(). */
  FW.productVariants = function (box, d, currency, changed) {
    var opts = (d.options || []).map(function (o) { return { name: o.name, values: o.values.slice() }; });
    var store = {};
    (d.variants || []).forEach(function (v) { store[key(v.options)] = { sku: v.sku || "", price: v.price == null ? "" : FW.amount(Math.round(v.price * 100)), qty: v.qty == null ? "" : String(v.qty) }; });

    function usable() { return opts.filter(function (o) { return o.name.trim() && o.values.length; }); }
    /* A new combination inherits from the closest existing one, so adding an option keeps prices. */
    function entry(options) {
      var k = key(options);
      if (!store[k]) {
        var near = Object.keys(store).filter(function (x) { var a = JSON.parse(x); return a.length < options.length && a.every(function (v) { return options.indexOf(v) >= 0; }); })
          .sort(function (a, b) { return JSON.parse(b).length - JSON.parse(a).length; })[0];
        store[k] = near ? { sku: "", price: store[near].price, qty: store[near].qty } : { sku: "", price: "", qty: "" };
      }
      return store[k];
    }

    function optionCard(o, i) {
      return '<div class="card mb10" style="padding:14px"><div class="row" style="align-items:flex-end"><div class="grow">' +
        FW.field({ id: "opt-name-" + i, label: "Option " + (i + 1), value: o.name, placeholder: "Size, Colour, Material", maxlength: 60 }) + '</div><button type="button" class="btn danger" data-v="drop" data-i="' + i + '" aria-label="Remove option ' + esc(o.name || i + 1) + '">Remove</button></div>' +
        '<div class="mt12"><span class="lbl">Values</span><div class="tags">' + o.values.map(function (v, j) { return '<span class="tag">' + esc(v) + '<button type="button" data-v="untag" data-i="' + i + '" data-j="' + j + '" aria-label="Remove value ' + esc(v) + '">&times;</button></span>'; }).join("") + "</div></div>" +
        '<div class="row mt8"><input type="text" id="opt-value-' + i + '" data-value="' + i + '" placeholder="Add a value, for example ' + (/colou?r/i.test(o.name) ? "Green" : "Small") + '" aria-label="New value for ' + esc(o.name || "option " + (i + 1)) + '" maxlength="80"><button type="button" class="btn" data-v="tag" data-i="' + i + '">Add</button></div></div>';
    }
    function table() {
      var u = usable();
      if (!u.length) return "";
      var rows = combos(u);
      if (rows.length > MAX_VARIANTS) return FW.note("error", rows.length + " combinations are too many", "A product can have up to " + MAX_VARIANTS + " variants. Remove some values.");
      return '<div class="section-title mt16"><div class="h3">' + FW.plural(rows.length, "variant") + '</div><button type="button" class="btn small" data-v="fill">Set all at once</button></div>' +
        '<table class="vtable"><thead><tr><th scope="col">Variant</th><th scope="col">Price (' + esc(currency) + ')</th><th scope="col">SKU</th><th scope="col">Stock</th></tr></thead><tbody>' + rows.map(function (r) {
          var e = entry(r), name = r.join(" / "), k = esc(key(r));
          function cell(f, label, hint, mode, cls) { return '<td data-label="' + label + '"' + (cls ? ' class="' + cls + '"' : "") + '><input type="text" data-cell="' + f + '" data-key="' + k + '" value="' + esc(e[f]) + '" placeholder="' + esc(hint) + '" inputmode="' + mode + '" aria-label="' + esc(label + " of " + name) + '"></td>'; }
          return '<tr><th scope="row">' + esc(name) + "</th>" + cell("price", "Price", "Product price", "decimal") + cell("sku", "SKU", "None", "text", "span2") + cell("qty", "Stock", "Not tracked", "numeric") + "</tr>";
        }).join("") + '</tbody></table><div class="help">An empty price uses the product price. Empty stock means it is never sold out.</div>';
    }
    function draw(focus) {
      box.innerHTML = (opts.length ? opts.map(optionCard).join("") : '<div class="sub mb10">Sell one product in several versions, such as sizes or colours. Each version can have its own price, SKU and stock.</div>') +
        (opts.length < MAX_OPTIONS ? '<button type="button" class="btn soft" data-v="add">' + (opts.length ? "Add another option" : "Add options") + "</button>" : "") + '<div id="variant-table">' + table() + "</div>";
      var f = focus && document.getElementById(focus);
      if (f) f.focus();
      changed();
    }
    function addValue(i) {
      var input = document.getElementById("opt-value-" + i), added = 0;
      input.value.split(",").map(function (v) { return v.trim(); }).filter(Boolean).forEach(function (v) {
        if (opts[i].values.some(function (x) { return x.toLowerCase() === v.toLowerCase(); })) { toast(v + " is already in the list", true); return; }
        opts[i].values.push(v); added++;
      });
      if (added) draw("opt-value-" + i);
    }

    box.addEventListener("click", function (e) {
      var b = e.target.closest("[data-v]");
      if (!b) return;
      var i = Number(b.getAttribute("data-i")), what = b.getAttribute("data-v");
      if (what === "add") { opts.push({ name: "", values: [] }); draw("opt-name-" + (opts.length - 1)); }
      else if (what === "tag") addValue(i);
      else if (what === "untag") { opts[i].values.splice(Number(b.getAttribute("data-j")), 1); draw("opt-value-" + i); }
      else if (what === "drop") {
        FW.confirm({ title: "Remove " + (opts[i].name || "this option") + "?", text: "The variants are rebuilt without it when you save.", ok: "Remove", danger: true }).then(function (ok) { if (ok) { opts.splice(i, 1); draw(); } });
      } else if (what === "fill") {
        FW.prompt({ title: "Set for all variants", ok: "Apply", text: "Leave a field empty to keep what is there.", fields: [{ name: "price", label: "Price (" + currency + ")", inputmode: "decimal" }, { name: "qty", label: "Stock", inputmode: "numeric" }],
          check: function (v) { return (isNaN(FW.parseCents(v.price)) && v.price.trim()) || !/^\d*$/.test(v.qty.trim()) ? "Enter numbers only" : ""; } }).then(function (v) {
          if (!v) return;
          combos(usable()).forEach(function (r) { var x = entry(r); if (v.price.trim()) x.price = v.price.trim(); if (v.qty.trim()) x.qty = v.qty.trim(); });
          draw();
        });
      }
    });
    box.addEventListener("keydown", function (e) {
      if (e.key !== "Enter" || !e.target.hasAttribute("data-value")) return;
      e.preventDefault(); addValue(Number(e.target.getAttribute("data-value")));
    });
    box.addEventListener("input", function (e) {
      var c = e.target.getAttribute("data-cell"), n = (e.target.id || "").match(/^opt-name-(\d+)$/);
      if (c) store[e.target.getAttribute("data-key")][c] = e.target.value;
      if (n) {
        var was = usable().length;
        opts[n[1]].name = e.target.value;
        if (usable().length !== was) document.getElementById("variant-table").innerHTML = table();
      }
      changed();
    });

    function options() { return usable().map(function (o) { return { name: o.name.trim(), values: o.values.slice() }; }); }
    draw();
    return {
      has: function () { return usable().length > 0; },
      options: options,
      variants: function () {
        var u = usable();
        return u.length ? combos(u).slice(0, MAX_VARIANTS + 1).map(function (r) {
          var e = entry(r), cents = FW.parseCents(e.price);
          return { options: r, sku: e.sku.trim() || null, price: cents == null || isNaN(cents) ? null : cents / 100, qty: e.qty.trim() === "" ? null : Number(e.qty) };
        }) : [];
      },
      problem: function () {
        var typed = Array.prototype.filter.call(box.querySelectorAll("[data-value]"), function (i) { return i.value.trim(); })[0];
        if (typed) return 'Press Add to use the value "' + typed.value.trim() + '", or clear the field';
        var names = opts.map(function (o) { return o.name.trim().toLowerCase(); });
        if (opts.some(function (o) { return o.values.length && !o.name.trim(); })) return "Give every option a name, for example Size";
        if (opts.some(function (o) { return o.name.trim() && !o.values.length; })) return "Add at least one value to every option";
        if (names.some(function (n, i) { return n && names.indexOf(n) !== i; })) return "Two options have the same name";
        var u = usable(), rows = u.length ? combos(u) : [], bad = "";
        if (rows.length > MAX_VARIANTS) return "There are more than " + MAX_VARIANTS + " variants";
        rows.forEach(function (r) {
          var e = entry(r);
          if (isNaN(FW.parseCents(e.price)) && e.price.trim()) bad = bad || "Check the price of " + r.join(" / ");
          if (!/^\d*$/.test(e.qty.trim())) bad = bad || "Stock of " + r.join(" / ") + " has to be a whole number";
        });
        return bad;
      }
    };
  };
})(window.FW);
</script>
@endverbatim
