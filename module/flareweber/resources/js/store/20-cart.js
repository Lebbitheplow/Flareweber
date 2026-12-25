/*
 * FlareWeber storefront: cart button, cart drawer and checkout.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var COUNT_KEY = "fw_cart_count";
  var COUNTRY_KEY = "fw_country";
  var EMAIL_KEY = "fw_email";

  var ICON_CART = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.7 11.4a1.6 1.6 0 0 0 1.6 1.2h8.4a1.6 1.6 0 0 0 1.6-1.2L21 7H6"/></svg>';
  var ICON_CLOSE = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
  var ICON_REMOVE = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';

  var fab = null;
  var overlay = null;
  var drawer = null;
  var parts = {};
  var releaseFocus = null;
  var returnFocus = null;
  var cart = null;
  var working = false;

  /* ---------- count ---------- */

  FW.countItems = function (items) {
    return (items || []).reduce(function (n, item) { return n + (Number(item.quantity_in_cart) || 0); }, 0);
  };

  function countText(count) {
    return count === 0 ? "Your cart is empty" : count + (count === 1 ? " item" : " items") + " in your cart";
  }

  function showCount() {
    var count = Number(FW.local.get(COUNT_KEY)) || 0;
    if (!fab) {
      fab = FW.element('<button type="button" class="fw-ui fw-fab"></button>');
      fab.addEventListener("click", function () { FW.openCart(); });
      document.body.appendChild(fab);
    }
    fab.innerHTML = ICON_CART + (count ? '<span class="fw-badge" aria-hidden="true">' + (count > 99 ? "99+" : count) + "</span>" : "");
    fab.setAttribute("aria-label", "Open cart. " + countText(count) + ".");

    // Cart modules of the theme were rendered empty at build time.
    FW.all(".mw-cart-small .no-items, .mw-cart > .alert").forEach(function (el) { el.textContent = countText(count); });
    FW.all(".js-shopping-cart-quantity").forEach(function (el) { el.textContent = String(count); });
  }

  /** Every cart response goes through here. */
  function accept(data) {
    cart = data;
    FW.local.set(COUNT_KEY, FW.countItems(data.items) || null);
    showCount();
    if (drawer) render();
    return data;
  }

  FW.refreshCart = function () {
    return FW.api("/cart").then(accept);
  };

  /* ---------- drawer ---------- */

  function build() {
    if (drawer) return;
    overlay = FW.element('<div class="fw-ui fw-overlay"></div>');
    drawer = FW.element(
      '<div class="fw-ui fw-drawer" role="dialog" aria-modal="true" aria-labelledby="fw-cart-title" tabindex="-1">' +
        '<div class="fw-drawer-head"><div class="fw-drawer-title" role="heading" aria-level="2" id="fw-cart-title">Your cart</div>' +
        '<button type="button" class="fw-icon" data-close aria-label="Close cart">' + ICON_CLOSE + "</button></div>" +
        '<div class="fw-drawer-body"><p class="fw-muted" data-loading style="padding:24px 0">Loading your cart...</p>' +
        '<ul class="fw-lines" data-lines></ul>' +
        '<div class="fw-empty" data-empty hidden><p>Your cart is empty.</p>' +
        '<button type="button" class="fw-btn fw-plain" data-close>Continue shopping</button></div></div>' +
        '<form class="fw-drawer-foot" data-foot hidden novalidate>' +
        '<p class="fw-sum"><span>Subtotal</span><span data-total></span></p>' +
        '<p class="fw-muted" data-note style="margin:2px 0 14px"></p>' +
        '<div class="fw-field" data-country hidden><label class="fw-label" for="fw-cart-country">Deliver to</label>' +
        '<select class="fw-input" id="fw-cart-country" autocomplete="country"></select></div>' +
        '<div class="fw-field"><label class="fw-label" for="fw-cart-email">Email (optional)</label>' +
        '<input class="fw-input" id="fw-cart-email" type="email" inputmode="email" autocomplete="email"></div>' +
        '<button type="submit" class="fw-btn fw-wide" data-checkout>Checkout</button>' +
        '<p class="fw-msg" data-message role="alert"></p></form>' +
        '<p class="fw-sr" data-live role="status" aria-live="polite"></p>' +
        "</div>"
    );
    document.body.appendChild(overlay);
    document.body.appendChild(drawer);

    ["loading", "lines", "empty", "foot", "total", "note", "country", "checkout", "message", "live"].forEach(function (name) {
      parts[name] = drawer.querySelector("[data-" + name + "]");
    });
    parts.countrySelect = drawer.querySelector("#fw-cart-country");
    parts.email = drawer.querySelector("#fw-cart-email");
    parts.email.value = FW.session.get(EMAIL_KEY) || "";

    overlay.addEventListener("click", FW.closeCart);
    FW.all("[data-close]", drawer).forEach(function (b) { b.addEventListener("click", FW.closeCart); });
    parts.lines.addEventListener("click", onLineClick);
    parts.countrySelect.addEventListener("change", function () {
      FW.local.set(COUNTRY_KEY, parts.countrySelect.value || null);
      FW.say(parts.message, "");
    });
    parts.foot.addEventListener("submit", checkout);
  }

  FW.cartIsOpen = function () {
    return !!drawer && drawer.classList.contains("fw-show");
  };

  FW.openCart = function () {
    build();
    FW.hideToast();
    if (!FW.cartIsOpen()) {
      returnFocus = document.activeElement;
      overlay.classList.add("fw-show");
      drawer.classList.add("fw-show");
      document.documentElement.style.overflow = "hidden";
      releaseFocus = FW.trapFocus(drawer, FW.closeCart);
      drawer.focus({ preventScroll: true });
    }
    FW.say(parts.message, "");
    if (!cart) parts.loading.hidden = false;
    prefillEmail();
    return FW.refreshCart().catch(function (error) {
      parts.loading.hidden = false;
      parts.loading.textContent = error.message;
    });
  };

  FW.closeCart = function () {
    if (!FW.cartIsOpen()) return;
    overlay.classList.remove("fw-show");
    drawer.classList.remove("fw-show");
    document.documentElement.style.overflow = "";
    releaseFocus();
    if (returnFocus && document.contains(returnFocus)) returnFocus.focus({ preventScroll: true });
  };

  function prefillEmail() {
    if (parts.email.value || !FW.knownAccount || !FW.knownAccount()) return;
    FW.api("/customers/me").then(function (me) {
      if (!parts.email.value) parts.email.value = me.email || "";
    }).catch(function () { /* signed out */ });
  }

  /* ---------- rendering ---------- */

  function lineNote(item) {
    var available = Number(item.quantity_available);
    if (item.unavailable) return "No longer available";
    if (available === -1) return "";
    if (available <= 0) return "Sold out";
    return item.quantity_in_cart > available ? "Only " + available + " left" : "";
  }

  function lineHtml(item, currency) {
    var name = item.product_title || item.title || "Item";
    var variant = item.title && item.title !== "Default" && item.title !== name ? item.title : "";
    var image = FW.safeUrl(item.image);
    var note = lineNote(item);
    var quantity = Number(item.quantity_in_cart) || 0;
    var available = Number(item.quantity_available);
    var full = available !== -1 && quantity >= available;
    var label = FW.esc(name + (variant ? ", " + variant : ""));

    return '<li class="fw-line" data-id="' + FW.esc(item.id) + '">' +
      (image ? '<img class="fw-thumb" src="' + FW.esc(image) + '" alt="" loading="lazy">' : '<span class="fw-thumb" aria-hidden="true"></span>') +
      '<div><div class="fw-line-title">' + FW.esc(name) + "</div>" +
      (variant ? '<div class="fw-muted">' + FW.esc(variant) + "</div>" : "") +
      (quantity > 1 ? '<div class="fw-muted">' + FW.esc(FW.money(item.price_cents, item.currency || currency)) + " each</div>" : "") +
      (note ? '<div class="fw-warn">' + FW.esc(note) + "</div>" : "") + "</div>" +
      '<div class="fw-line-sum">' + (item.unavailable ? "" : FW.esc(FW.money(item.price_cents * quantity, item.currency || currency))) + "</div>" +
      '<div class="fw-line-actions">' +
      (item.unavailable ? "<span></span>" :
        '<div class="fw-qty" role="group" aria-label="Quantity of ' + label + '">' +
        '<button type="button" data-step="-1" aria-label="One less"' + (quantity <= 1 ? " disabled" : "") + ">&minus;</button>" +
        "<output>" + quantity + "</output>" +
        '<button type="button" data-step="1" aria-label="One more"' + (full ? " disabled" : "") + ">+</button></div>") +
      '<button type="button" class="fw-icon" data-remove aria-label="Remove ' + label + '">' + ICON_REMOVE + "</button>" +
      "</div></li>";
  }

  function render() {
    var items = cart.items || [];
    var blocked = items.filter(function (item) { return lineNote(item) !== ""; });

    parts.loading.hidden = true;
    parts.empty.hidden = items.length > 0;
    parts.foot.hidden = items.length === 0;
    parts.lines.innerHTML = items.map(function (item) { return lineHtml(item, cart.currency); }).join("");
    parts.total.textContent = FW.money(cart.total_cents, cart.currency);

    var shipping = cart.shipping || {};
    parts.note.textContent = (shipping.required ? "Shipping and tax calculated at checkout." : "Tax calculated at checkout.") +
      (cart.promotion_codes ? " You can enter a promo code there." : "");
    renderCountries(shipping);

    parts.checkout.disabled = blocked.length > 0;
    FW.say(parts.message, blocked.length ? "Some items are not available in this quantity. Change or remove them to continue." : "", true);
  }

  /** The country is only asked when it decides which rates apply. */
  function renderCountries(shipping) {
    var zones = shipping.zones || [];
    var codes = [];
    zones.forEach(function (zone) {
      (zone.countries || []).forEach(function (code) { if (codes.indexOf(code) < 0) codes.push(code); });
    });
    var ask = !!shipping.required && zones.length > 1 && codes.length > 0;
    parts.country.hidden = !ask;
    if (!ask) return;

    var wanted = parts.countrySelect.value || FW.local.get(COUNTRY_KEY) ||
      ((window.navigator.language || "").split("-")[1] || "").toUpperCase();
    var options = codes.map(function (code) { return { code: code, name: FW.countryName(code) }; });
    options.sort(function (a, b) { return a.name.localeCompare(b.name); });
    parts.countrySelect.innerHTML = '<option value="">Choose a country</option>' + options.map(function (o) {
      return '<option value="' + FW.esc(o.code) + '">' + FW.esc(o.name) + "</option>";
    }).join("");
    parts.countrySelect.value = codes.indexOf(wanted) >= 0 ? wanted : "";
  }

  /* ---------- changes ---------- */

  function onLineClick(event) {
    var button = event.target.closest("button");
    if (!button || working) return;
    var line = button.closest("[data-id]");
    var id = line.getAttribute("data-id");
    var item = (cart.items || []).filter(function (i) { return String(i.id) === id; })[0];
    if (!item) return;

    var step = Number(button.getAttribute("data-step"));
    var remove = button.hasAttribute("data-remove");
    var target = item.quantity_in_cart + step;
    // Going down from more than is left lands on what is left.
    var available = Number(item.quantity_available);
    if (step < 0 && available > 0 && target > available) target = available;

    var index = FW.all(".fw-line", drawer).indexOf(line);
    var request = remove
      ? FW.api("/cart/items/" + encodeURIComponent(id), { method: "DELETE" })
      : FW.api("/cart/items/" + encodeURIComponent(id), { method: "PATCH", body: { quantity: target } });

    working = true;
    parts.lines.setAttribute("aria-busy", "true");
    request.then(function (data) {
      accept(data);
      parts.live.textContent = (remove ? "Removed. " : "") + countText(FW.countItems(data.items)) + ". Subtotal " + FW.money(data.total_cents, data.currency) + ".";
      focusAfterChange(id, step, remove ? index : -1);
    }).catch(function (error) {
      return FW.refreshCart().catch(function () { /* keep what is shown */ }).then(function () {
        FW.say(parts.message, error.message, true);
      });
    }).then(function () {
      working = false;
      parts.lines.removeAttribute("aria-busy");
    });
  }

  /** Rendering replaced the pressed button, so put the focus back. */
  function focusAfterChange(id, step, removedIndex) {
    var target = null;
    if (removedIndex < 0) {
      var line = FW.all(".fw-line", drawer).filter(function (l) { return l.getAttribute("data-id") === id; })[0];
      target = line && (line.querySelector('[data-step="' + step + '"]:not(:disabled)') || line.querySelector("[data-step]:not(:disabled)"));
    } else {
      var lines = FW.all(".fw-line", drawer);
      var next = lines[Math.min(removedIndex, lines.length - 1)];
      target = next ? next.querySelector("[data-remove]") : parts.empty.querySelector("button");
    }
    (target || drawer).focus({ preventScroll: true });
  }

  /**
   * Adds {variant_id} or {product_id}. Rejects with the API error, so the
   * caller can send the buyer to the options of a product.
   */
  FW.addToCart = function (what, quantity) {
    var body = Object.assign({ quantity: quantity || 1 }, what);
    return FW.api("/cart/items", { method: "POST", body: body }).then(function (data) {
      accept(data);
      if (!FW.cartIsOpen()) {
        FW.toast("Added to cart", { action: { label: "View cart", run: function () { FW.openCart(); } } });
      }
      return data;
    });
  };

  /* ---------- checkout ---------- */

  function checkout(event) {
    event.preventDefault();
    if (parts.checkout.disabled) return;
    var email = parts.email.value.trim();
    var country = parts.country.hidden ? "" : parts.countrySelect.value;

    if (!parts.country.hidden && !country) {
      FW.say(parts.message, "Choose the country we should deliver to.", true);
      parts.countrySelect.focus();
      return;
    }
    if (email && !parts.email.checkValidity()) {
      FW.say(parts.message, "Enter a valid email address.", true);
      parts.email.focus();
      return;
    }

    FW.session.set(EMAIL_KEY, email || null);
    FW.say(parts.message, "");
    parts.checkout.disabled = true;
    parts.checkout.textContent = "Opening checkout...";
    var body = { return_path: window.location.pathname + window.location.search };
    if (email) body.email = email;
    if (country) body.country = country;

    FW.api("/checkout", { method: "POST", body: body }).then(function (data) {
      if (!/^https:\/\//.test(data.checkout_url || "")) throw new Error(FW.messageFor(500, {}));
      window.location.assign(data.checkout_url);
    }).catch(function (error) {
      resetCheckout();
      var refresh = /^(item_unavailable|insufficient_stock|cart_empty|country_)/.test(error.code || "")
        ? FW.refreshCart().catch(function () { /* keep what is shown */ })
        : Promise.resolve();
      refresh.then(function () { FW.say(parts.message, error.message, true); });
    });
  }

  function resetCheckout() {
    if (!drawer) return;
    parts.checkout.disabled = false;
    parts.checkout.textContent = "Checkout";
  }

  /* ---------- wiring ---------- */

  /** Clicks that open a new tab or window are left alone. */
  FW.plainClick = function (event) {
    return !event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
  };

  function isCartPath(path) {
    return /^\/(cart|checkout)\/?$/i.test(path) ||
      // Without accounts there is no account page to go to.
      (!FW.features.accounts && /^\/account\/?$/i.test(path));
  }

  FW.initCart = function () {
    showCount();

    // Capture phase, so that a dropdown of the theme does not open as well.
    document.addEventListener("click", function (event) {
      if (!FW.plainClick(event) || !event.target.closest) return;
      var link = event.target.closest("a[href]");
      var module = event.target.closest(".mw-cart-small, .btn-shopping-cart > a");
      if (!module && !(link && !link.target && link.origin === window.location.origin && isCartPath(link.pathname))) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      FW.openCart();
    }, true);

    // Coming back from the payment page can restore this page as it was left.
    window.addEventListener("pageshow", function (event) {
      if (!event.persisted) return;
      resetCheckout();
      if (FW.cartIsOpen()) FW.refreshCart().catch(function () { /* shown on the next action */ });
    });
    window.addEventListener("storage", function (event) {
      if (event.key === COUNT_KEY) showCount();
    });

    if (isCartPath(window.location.pathname) && !document.getElementById("fw-account")) FW.openCart();
  };
})();
