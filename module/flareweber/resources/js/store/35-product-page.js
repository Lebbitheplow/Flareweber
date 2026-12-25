/*
 * FlareWeber storefront: product page.
 *
 * Adds option selectors and a quantity next to the theme's own add-to-cart
 * button. Themes without such a button get a bar at the bottom of the page.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var HOLDERS = ".module-shop-cart-add, .mw-add-to-cart-holder";
  var LISTINGS = ".module-shop-products, .module-posts, [data-type='shop/products'], [data-type='posts']";
  var NOT_PRODUCTS = /^\/?(|thank-you|account|search|cart|checkout|shop|404\.html)\/?$/i;
  var MISS_KEY = "fw_not_product:";

  FW.productPage = null;
  FW.productPageReady = Promise.resolve(null);

  /* ---------- finding the theme's elements ---------- */

  function themeButtons(productId) {
    var buttons = FW.all(FW.CART_TRIGGERS).filter(function (b) {
      return FW.productIdOf(b) === productId && !b.closest(LISTINGS);
    });
    // Sold out at build time: the theme shows a disabled button without a binding.
    FW.all(HOLDERS).forEach(function (holder) {
      if (holder.closest(LISTINGS)) return;
      FW.all("button[disabled]", holder).forEach(function (b) {
        if (buttons.indexOf(b) >= 0 || FW.productIdOf(b) !== productId) return;
        b.setAttribute("data-fw-add-to-cart-id", String(productId));
        b.setAttribute("data-fw-was-sold-out", "");
        buttons.push(b);
      });
    });
    var inHolder = buttons.filter(function (b) { return b.closest(HOLDERS); });
    return inHolder.length ? inHolder : buttons;
  }

  function themePrice(holder) {
    var selectors = [".price-holder .price", ".price-holder", ".product-price", ".price"];
    for (var i = 0; i < selectors.length; i++) {
      var found = FW.all(selectors[i], holder).filter(function (el) { return !el.querySelector("button, input, select, a"); })[0];
      if (found) return found;
    }
    return null;
  }

  function plain(text) {
    return String(text || "").toLowerCase().replace(/[^a-z0-9\u00c0-\uffff]+/g, "");
  }

  /** The theme may print its own controls for the options; ours replace them. */
  function hideThemeOptions(holder, options) {
    options.forEach(function (option) {
      var controls = FW.all("select, input[type=radio], input[type=checkbox]", holder).filter(function (c) {
        return !c.closest(".fw-ui") && plain(c.name) === plain(option.name);
      });
      if (!controls.length) return;
      var block = controls[0];
      while (block.parentElement && block.parentElement !== holder && holder.contains(block.parentElement)) {
        var other = FW.all("select, input:not([type=hidden]), textarea, button", block.parentElement)
          .some(function (c) { return controls.indexOf(c) < 0; });
        if (other) break;
        block = block.parentElement;
      }
      controls.forEach(function (c) { c.disabled = true; });
      block.style.display = "none";
    });
  }

  /** Inserts above the row the button is in, not inside a flex row. */
  function insertBefore(button, holder, element) {
    var node = button;
    while (node.parentElement && node.parentElement !== holder && holder.contains(node.parentElement) &&
      /flex|grid/.test(window.getComputedStyle(node.parentElement).display)) {
      node = node.parentElement;
    }
    node.parentElement.insertBefore(element, node);
  }

  /* ---------- controls ---------- */

  function optionFields(options, compact) {
    return options.map(function (option, i) {
      var id = "fw-option-" + i;
      return '<div class="fw-field"><label class="' + (compact ? "fw-sr" : "fw-label") + '" for="' + id + '">' + FW.esc(option.name) + "</label>" +
        '<select class="fw-input" id="' + id + '" data-option="' + i + '"></select></div>';
    }).join("");
  }

  function quantityField() {
    return '<div class="fw-qty" role="group" aria-label="Quantity"><button type="button" data-step="-1" aria-label="One less">&minus;</button>' +
      '<input type="number" inputmode="numeric" min="1" max="999" step="1" value="1" aria-label="Quantity" data-quantity>' +
      '<button type="button" data-step="1" aria-label="One more">+</button></div>';
  }

  function fillOptions(page) {
    page.selects.forEach(function (select, i) {
      var option = page.options[i];
      select.innerHTML = '<option value="">Choose ' + FW.esc(option.name.toLowerCase()) + "</option>" + option.values.map(function (value) {
        var state = FW.valueState(page.variants, page.selection, i, value);
        return '<option value="' + FW.esc(value) + '"' + (state === "missing" ? " disabled" : "") + ">" +
          FW.esc(value + (state === "sold_out" ? " (sold out)" : state === "missing" ? " (not available)" : "")) + "</option>";
      }).join("");
      select.value = page.selection[i];
    });
  }

  /** Shows price, stock and buttons for the current selection. */
  function update(page) {
    var variant = FW.findVariant(page.variants, page.selection);
    var price = FW.priceOf(page.product, page.variants, variant);
    var was = Number(page.product.compare_at_cents) || 0;
    var stock = FW.stockText(variant);
    var soldOut = variant ? stock.out : !page.variants.some(function (v) { return FW.inStock(v.quantity); });

    page.variant = variant;
    if (page.options.length || page.ownPrice) {
      page.price.textContent = (price.from ? "From " : "") + FW.money(price.cents, price.currency);
    }
    page.was.hidden = !(was > price.cents);
    page.was.textContent = was > price.cents ? FW.money(was, price.currency) : "";

    page.stock.textContent = soldOut ? "Sold out" : stock.text;
    page.stock.classList.toggle("fw-out", soldOut);
    page.buttons.forEach(function (b) { b.disabled = soldOut; });
    if (page.quantity) {
      page.quantity.max = variant && Number(variant.quantity) > 0 ? Math.min(Number(variant.quantity), 999) : 999;
    }
  }

  function wire(page, root) {
    page.selects = FW.all("[data-option]", root);
    page.stock = root.querySelector("[data-stock]");
    page.selects.forEach(function (select, i) {
      select.addEventListener("change", function () {
        page.selection = FW.selectValue(page.variants, page.selection, i, select.value);
        select.removeAttribute("aria-invalid");
        FW.hideToast();
        fillOptions(page);
        update(page);
      });
    });
    var own = root.querySelector("[data-quantity]");
    if (own) {
      page.quantity = own;
      root.querySelector(".fw-qty").addEventListener("click", function (event) {
        var step = Number(event.target.getAttribute && event.target.getAttribute("data-step"));
        if (!step) return;
        var next = FW.parseQuantity(own.value) + step;
        own.value = Math.max(1, Math.min(next, Number(own.max) || 999));
      });
      own.addEventListener("change", function () {
        own.value = Math.min(FW.parseQuantity(own.value), Number(own.max) || 999);
      });
    }
    fillOptions(page);
    update(page);
  }

  /** Adds the chosen variant, or points at the option that is missing. */
  function addSelected(page, button) {
    var missing = FW.missingOptions(page.options, page.selection);
    if (missing || !page.variant) {
      var text = missing || "This combination is not available.";
      FW.toast(text, { error: true });
      page.selects.forEach(function (select, i) {
        if (!page.selection[i]) select.setAttribute("aria-invalid", "true");
      });
      var target = page.selects.filter(function (s, i) { return !page.selection[i]; })[0] || page.selects[0];
      if (target) {
        target.scrollIntoView({ block: "center" });
        target.focus({ preventScroll: true });
      }
      return;
    }
    var quantity = page.quantity ? FW.parseQuantity(page.quantity.value) : 1;
    FW.busy(button, FW.addToCart({ variant_id: page.variant.id }, quantity)).catch(FW.toastError);
  }

  /* ---------- layouts ---------- */

  function nextToButton(page, buttons) {
    var holder = buttons[0].closest(HOLDERS) || FW.cartScope(buttons[0]) || buttons[0].parentElement;
    if (!holder.contains(buttons[0])) holder = buttons[0].parentElement;
    hideThemeOptions(holder, page.options);

    var themeQuantity = holder.querySelector(FW.QUANTITY_INPUTS);
    var price = themePrice(holder);
    page.ownPrice = !price;
    page.buttons = buttons;
    page.quantity = themeQuantity;

    var box = FW.element('<div class="fw-ui fw-buy">' +
      (price ? "" : '<p class="fw-buy-price"><span data-price></span></p>') +
      optionFields(page.options, false) +
      '<div class="fw-row" style="justify-content:flex-start">' + (themeQuantity ? "" : quantityField()) +
      '<p class="fw-stock" data-stock role="status"></p></div></div>');
    page.price = price || box.querySelector("[data-price]");
    page.was = FW.element('<del class="fw-ui fw-was" hidden></del>');
    if (holder.querySelector("del, s, .price-old, .old-price")) page.was = document.createElement("del"); // the theme shows it
    else page.price.insertAdjacentElement(price && page.price.tagName !== "SPAN" ? "beforeend" : "afterend", page.was);
    if (price && page.price.contains(page.was)) {
      // Keep the crossed out price when the text of the price changes.
      var label = document.createElement("span");
      while (price.firstChild !== page.was) label.appendChild(price.firstChild);
      price.insertBefore(label, page.was);
      page.price = label;
    }
    insertBefore(buttons[0], holder, box);
    box.style.color = window.getComputedStyle(holder).color; // not the color of the price around it

    buttons.forEach(function (b) {
      if (!b.hasAttribute("data-fw-was-sold-out")) return;
      if (page.variants.some(function (v) { return FW.inStock(v.quantity); })) b.textContent = "Add to cart";
    });
    wire(page, box);
  }

  function bottomBar(page) {
    var bar = FW.element('<div class="fw-ui fw-bar" role="region" aria-label="Buy ' + FW.esc(page.product.title) + '"><div class="fw-bar-row">' +
      '<div class="fw-bar-name"><span class="fw-bar-title">' + FW.esc(page.product.title) + "</span>" +
      '<span data-price></span> <del class="fw-was" data-was hidden></del> <span class="fw-stock fw-muted" data-stock role="status"></span></div>' +
      optionFields(page.options, true) + quantityField() +
      '<button type="button" class="fw-btn" data-add>Add to cart</button></div></div>');
    page.ownPrice = true;
    page.price = bar.querySelector("[data-price]");
    page.was = bar.querySelector("[data-was]");
    page.buttons = [bar.querySelector("[data-add]")];
    page.buttons[0].addEventListener("click", function () { page.add(page.buttons[0]); });
    wire(page, bar);
    document.body.appendChild(bar);

    // Keep the end of the page and the cart button clear of the bar.
    var padding = parseFloat(window.getComputedStyle(document.body).paddingBottom) || 0;
    function measure() {
      document.documentElement.style.setProperty("--fw-bar-h", bar.offsetHeight + "px");
      document.body.style.paddingBottom = padding + bar.offsetHeight + "px";
    }
    measure();
    window.addEventListener("resize", measure);
  }

  function setUp(data) {
    var product = data.product;
    var variants = data.variants || [];
    if (!product || !variants.length) return null;
    var options = FW.optionsOf(product);
    var page = {
      product: product, variants: variants, options: options,
      selection: FW.initialSelection(options), variant: null, quantity: null
    };
    page.add = function (button) { addSelected(page, button); };

    var buttons = themeButtons(product.id);
    if (buttons.length) nextToButton(page, buttons);
    else bottomBar(page);
    FW.productPage = page;
    return page;
  }

  FW.initProductPage = function () {
    if (FW.features.product === false) return; // the compiler knows this page is not a product
    var path = window.location.pathname;
    var slug = FW.lastSegment(path);
    if (NOT_PRODUCTS.test(path) || !slug || FW.session.get(MISS_KEY + path)) return;
    FW.productPageReady = FW.api("/products/" + encodeURIComponent(slug)).then(setUp, function (error) {
      if (error.status === 404) FW.session.set(MISS_KEY + path, "1");
      return null;
    });
  };
})();
