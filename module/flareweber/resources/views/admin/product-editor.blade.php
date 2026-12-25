@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  function dec(v) { return v == null ? "" : FW.amount(Math.round(Number(v) * 100)); }

  FW.route(/^#\/shop\/products\/(\d+)$/, FW.requireShop(function (m, site) {
    var id = m[1];
    FW.screen({ title: "Product", back: "#/shop", nav: false });

    FW.load(Promise.all([api("/api/products/" + id), FW.categories.load("product")]), function (r) {
      var d = r[0], cats = r[1], cur = d.currency || FW.currencyOf(site), body = d.body || "", complex = FW.richText.isComplex(d.body), variants = null, form = null;
      FW.screen({ title: d.title, sub: d.is_active === false ? "Hidden" : "Visible", back: "#/shop", nav: false, right: '<button type="button" class="btn icon" data-act="menu" aria-label="More actions"><span class="dots"><i></i><i></i><i></i></span></button>' });

      FW.view('<form data-form="save" id="product-form" novalidate><div class="cols two"><div class="stack">' +
        '<div class="card"><h2 class="mb10">Photos</h2><div id="p-photos"></div></div>' +
        '<div class="card">' + FW.field({ id: "p-title", label: "Title", value: d.title, maxlength: 190, required: true }) +
          '<div class="two-up">' + FW.field({ id: "p-price", label: "Price (" + cur + ")", value: dec(d.price), inputmode: "decimal", required: true }) +
          FW.field({ id: "p-compare", label: "Compare-at price", value: dec(d.compare_at_price), inputmode: "decimal", placeholder: "Optional", help: "The old price, shown struck through." }) + "</div>" +
          '<span class="lbl mt16">Description</span><div id="p-text">' + (complex
            ? FW.note("warn", "This description has a layout from the Microweber editor", 'Writing here would reduce it to plain text, headings, lists, quotes, links and images.<div class="btn-row wrap mt12">' + (d.edit_url ? '<button type="button" class="btn navy" data-act="site">Edit there</button>' : "") + '<button type="button" class="btn" data-act="simplify">Simplify and write here</button></div>')
            : FW.richText.html({ id: "p-body", label: "Description", placeholder: "What makes it worth buying" })) + "</div></div>" +
        '<div class="card"><h2 class="mb10">Options and variants</h2><div id="p-variants"></div></div>' +
        '</div><div class="stack">' +
        '<div class="card">' + FW.toggle({ id: "p-active", title: "Visible in the shop", sub: "Hidden products are left out of the next publish", on: d.is_active !== false }) +
          FW.toggle({ id: "p-ship", title: "Needs shipping", sub: "Switch off for downloads, services and gift cards", on: d.requires_shipping !== false }) + "</div>" +
        '<div class="card" id="p-stock"><h2 class="mb10">Stock</h2><div id="p-stock-single">' + FW.toggle({ id: "p-track", title: "Track stock", sub: "The shop stops selling when it reaches zero", on: d.qty != null, change: "track" }) +
          '<div class="two-up mt12"><div id="p-qty-box"' + (d.qty == null ? " hidden" : "") + ">" + FW.field({ id: "p-qty", label: "In stock", value: d.qty == null ? "" : d.qty, inputmode: "numeric" }) + "</div>" +
          FW.field({ id: "p-sku", label: "SKU", value: d.sku, maxlength: 100, placeholder: "Optional" }) + '</div></div><div id="p-stock-multi" class="sub" hidden>Stock and SKU are set for each variant.</div></div>' +
        '<div class="card"><h2>Categories</h2>' + FW.categories.picker(cats, d.category_ids || []) + "</div>" +
        '<div class="card">' + FW.slugField("p-slug", d.slug, false) + "</div>" + FW.seoCard(d) +
        "</div></div>" + FW.saveBar("Save product") + "</form>", {
        save: function () { form.save(); },
        slug: function () { FW.slugWarning("p-slug", d.slug); },
        track: function (el) { document.getElementById("p-qty-box").hidden = !el.checked; if (el.checked && !FW.val("p-qty")) document.getElementById("p-qty").value = "0"; },
        newcat: function () { FW.categories.create("product", cats).then(function (c) { if (c) FW.categories.addTo(cats, c); }); },
        site: function () { FW.leaveTo(d.edit_url); },
        simplify: function () {
          FW.confirm({ title: "Simplify this description?", text: "Blocks, modules and styling made in the Microweber editor are removed when you change the text and save.", ok: "Simplify", danger: true }).then(function (ok) {
            if (!ok) return;
            document.getElementById("p-text").innerHTML = FW.richText.html({ id: "p-body", label: "Description", placeholder: "What makes it worth buying" });
            mountText();
          });
        },
        menu: function () {
          var url = FW.safeUrl(d.url);
          FW.sheet("<h3>" + esc(d.title) + '</h3><div class="menu">' + (url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener" data-follow>View here before publishing</a>' : "") +
            '<button type="button" data-act="copy">Duplicate</button>' + (d.edit_url ? '<button type="button" data-act="classic">Open in the Microweber editor</button>' : "") + '<button type="button" class="danger" data-act="del">Delete</button></div>', {
            copy: function () { FW.closeSheet(); FW.mayLeave().then(function (ok) { if (ok) FW.content.duplicate("products", d); }); },
            classic: function () { FW.closeSheet(); FW.leaveTo(d.edit_url); },
            del: function () { FW.closeSheet(); FW.content.remove("products", d, "#/shop"); }
          });
        }
      });

      function mountText() { FW.richText.mount("p-body", d.body, function (html) { body = html; if (form) form.paint(); }); }
      function stockMode() {
        var multi = !!variants && variants.has();
        document.getElementById("p-stock-single").hidden = multi; document.getElementById("p-stock-multi").hidden = !multi;
      }
      if (!complex) mountText();
      FW.productPhotos(document.getElementById("p-photos"), id, d.images || [], d.title);
      variants = FW.productVariants(document.getElementById("p-variants"), d, cur, function () { stockMode(); if (form) form.paint(); });
      stockMode();

      function money(field) { var c = FW.parseCents(FW.val(field)); return c == null ? null : c / 100; }
      function read() {
        var v = { title: FW.val("p-title"), price: money("p-price"), compare_at_price: money("p-compare"), body: body, is_active: FW.on("p-active"), requires_shipping: FW.on("p-ship"), slug: FW.slugify(FW.val("p-slug")),
          category_ids: FW.categories.selected(), meta_title: FW.val("c-meta-title"), description: FW.val("c-desc"), meta_keywords: FW.val("c-meta-kw"), options: variants.options(), variants: variants.variants() };
        if (!variants.has()) { v.sku = FW.val("p-sku") || null; v.qty = FW.on("p-track") ? Number(FW.val("p-qty")) : null; }
        return v;
      }
      form = FW.trackForm(document.getElementById("product-form"), {
        read: read,
        check: function (v) {
          if (!v.title) return "The title is required";
          if (v.price == null || isNaN(v.price)) return "Enter the price as a number, for example 34.00";
          if (v.compare_at_price != null && !(v.compare_at_price > v.price)) return "The compare-at price has to be higher than the price";
          if (!v.slug) return "The address is required";
          if (!variants.has() && FW.on("p-track") && !/^\d+$/.test(FW.val("p-qty"))) return "Stock has to be a whole number";
          return variants.problem();
        },
        // Changing options rebuilds the variants on the server, so their details follow in a second request.
        send: function (patch, values) {
          var url = "/api/products/" + id, rows = patch.variants;
          if (!patch.options) return api(url, { method: "PATCH", body: patch });
          delete patch.variants;
          return api(url, { method: "PATCH", body: patch }).then(function (r) {
            return values.options.length ? api(url, { method: "PATCH", body: { variants: rows || values.variants } }).then(function () { return r; }) : r;
          });
        },
        after: function (x, patch) {
          toast(x && x.redirect_added ? "Saved. The old address now redirects here." : "Saved. Publish to update the live shop.");
          if (patch.slug !== undefined) { d.slug = (x && x.slug) || patch.slug; document.getElementById("p-slug").value = d.slug; FW.slugWarning("p-slug", d.slug); form.rebase(); }
          d.title = FW.val("p-title");
          FW.setSub(FW.on("p-active") ? "Visible" : "Hidden");
          document.getElementById("hdr-title").textContent = d.title;
        }
      });
    });
  }));
})(window.FW);
</script>
@endverbatim
