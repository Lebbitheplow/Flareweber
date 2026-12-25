/*
 * FlareWeber storefront: shared helpers.
 *
 * The compiler joins every file in this folder, in name order, into
 * /fw/store.js. Each file is its own function and shares window.FWStore.
 * Nothing here touches the document while loading, so the pure parts can be
 * tested outside a browser.
 */
(function () {
  "use strict";

  var FW = window.FWStore = window.FWStore || {};
  var API = "/api";

  FW.features = Object.assign(
    { ecommerce: false, forms: false, accounts: false, search: false, currency: "USD" },
    window.FW_FEATURES || { ecommerce: true, forms: true }
  );

  var ENTITIES = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" };

  /** Every value that goes into innerHTML passes through here. */
  FW.esc = function (value) {
    return String(value == null ? "" : value).replace(/[&<>"']/g, function (c) { return ENTITIES[c]; });
  };

  /** Returns the URL when it is safe in href or src, else "". */
  FW.safeUrl = function (value) {
    var text = String(value == null ? "" : value).trim();
    if (!text) return "";
    try {
      var url = new URL(text, window.location.href);
      return url.protocol === "http:" || url.protocol === "https:" ? text : "";
    } catch (e) {
      return "";
    }
  };

  /** Amounts are always price x 100, whatever the currency. "$", like themes print it. */
  FW.money = function (cents, currency) {
    var code = String(currency || FW.features.currency || "USD").toUpperCase();
    var amount = (Number(cents) || 0) / 100;
    try {
      return amount.toLocaleString(undefined, { style: "currency", currency: code, currencyDisplay: "narrowSymbol" });
    } catch (e) {
      return amount.toFixed(2) + " " + code;
    }
  };

  var regions = null;
  FW.countryName = function (code) {
    try {
      regions = regions || new Intl.DisplayNames(undefined, { type: "region" });
      return regions.of(code) || code;
    } catch (e) {
      return code;
    }
  };

  var MESSAGES = {
    account_not_configured: "Accounts are not available on this site yet.",
    cart_empty: "Your cart is empty.",
    cart_full: "Your cart is full. Remove something before adding more.",
    cart_not_configured: "The shop is not available yet. Please try again later.",
    country_not_served: "We do not deliver to this country.",
    country_required: "Choose the country we should deliver to.",
    currency_mismatch: "This item uses a different currency than your cart.",
    email_not_configured: "This site cannot send email yet. Please contact us to reset your password.",
    email_taken: "There is already an account with this email. Sign in instead.",
    invalid_credentials: "The email or password is not correct.",
    invalid_email: "Enter a valid email address.",
    invalid_password: "Use a password between 8 and 200 characters.",
    invalid_quantity: "Enter a quantity between 1 and 999.",
    invalid_token: "This link has expired or was already used. Request a new one.",
    item_unavailable: "An item in your cart is no longer available. Remove it to continue.",
    not_found: "We could not find that.",
    not_in_cart: "This item is no longer in your cart.",
    options_required: "Choose an option first.",
    rate_limited: "Too many attempts. Please wait a few minutes and try again.",
    stripe_error: "Checkout is not available right now. Please try again in a moment.",
    stripe_not_configured: "Checkout is not available yet. Please try again later.",
    unauthenticated: "Please sign in again.",
    variant_not_found: "This item is no longer available."
  };

  FW.messageFor = function (status, data) {
    var code = data && data.error;
    if (code === "insufficient_stock") {
      if (data.available > 0) return "Only " + data.available + " more available.";
      return data.available === 0 ? "No more of this item is available." : "There is not enough stock.";
    }
    if (code && Object.prototype.hasOwnProperty.call(MESSAGES, code)) return MESSAGES[code];
    if (status === 429) return MESSAGES.rate_limited;
    return "Something went wrong. Please try again.";
  };

  FW.api = function (path, options) {
    var init = { method: (options && options.method) || "GET", credentials: "same-origin", headers: { Accept: "application/json" } };
    if (options && options.body !== undefined) {
      init.body = JSON.stringify(options.body);
      init.headers["Content-Type"] = "application/json";
    }
    return window.fetch(API + path, init).catch(function () {
      var error = new Error("We could not reach the site. Check your connection and try again.");
      error.code = "network";
      error.status = 0;
      error.data = {};
      throw error;
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (response.ok) return data;
        var error = new Error(FW.messageFor(response.status, data));
        error.code = (data && data.error) || "";
        error.status = response.status;
        error.data = data || {};
        throw error;
      });
    });
  };

  /* Storage can be blocked by the browser; the shop works without it. */
  function storage(kind) {
    return {
      get: function (key) { try { return window[kind].getItem(key); } catch (e) { return null; } },
      set: function (key, value) {
        try {
          if (value == null) window[kind].removeItem(key);
          else window[kind].setItem(key, String(value));
        } catch (e) { /* not available */ }
      }
    };
  }
  FW.local = storage("localStorage");
  FW.session = storage("sessionStorage");

  FW.param = function (name) {
    return new URLSearchParams(window.location.search).get(name);
  };

  FW.lastSegment = function (path) {
    var segment = String(path || "").replace(/\/+$/, "").split("/").pop() || "";
    try { return decodeURIComponent(segment); } catch (e) { return segment; }
  };

  /** Builds one element from trusted markup; values inside must be escaped. */
  FW.element = function (html) {
    var holder = document.createElement("div");
    holder.innerHTML = html;
    return holder.firstElementChild;
  };

  FW.all = function (selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  };

  FW.first = function (selector, root) {
    try { return (root || document).querySelector(selector); } catch (e) { return null; }
  };

  /** A control the visitor can see: laid out and not of type hidden. */
  FW.isVisible = function (el) {
    return el.type !== "hidden" && !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
  };

  var toastEl = null;
  var toastTimer = 0;

  /** Short message at the bottom. `action` is an optional {label, run}. */
  FW.toast = function (message, options) {
    options = options || {};
    if (!toastEl) {
      toastEl = FW.element('<div class="fw-ui fw-toast" role="status" aria-live="polite"></div>');
      document.body.appendChild(toastEl);
    }
    toastEl.textContent = "";
    var text = document.createElement("span");
    text.textContent = message;
    toastEl.appendChild(text);
    if (options.action) {
      var button = document.createElement("button");
      button.type = "button";
      button.textContent = options.action.label;
      button.addEventListener("click", function () {
        toastEl.classList.remove("fw-show");
        options.action.run();
      });
      toastEl.appendChild(button);
    }
    toastEl.classList.toggle("fw-error", !!options.error);
    toastEl.classList.add("fw-show");
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () { toastEl.classList.remove("fw-show"); }, options.error ? 7000 : 5000);
  };

  FW.hideToast = function () {
    if (toastEl) toastEl.classList.remove("fw-show");
  };

  FW.toastError = function (error) {
    FW.toast(error.message, { error: true });
  };

  /** Puts a message into a .fw-msg element, or clears it. */
  FW.say = function (el, message, isError) {
    el.textContent = message || "";
    el.classList.toggle("fw-error", !!isError);
    el.classList.toggle("fw-ok", !!message && !isError);
  };

  /** Disables a button while the promise runs, so nothing is sent twice. */
  FW.busy = function (button, promise) {
    if (button) {
      button.disabled = true;
      button.setAttribute("aria-busy", "true");
    }
    function done() {
      if (!button) return;
      button.disabled = false;
      button.removeAttribute("aria-busy");
    }
    return promise.then(function (value) { done(); return value; }, function (error) { done(); throw error; });
  };

  var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex="0"]';

  /** Keeps Tab inside `container` and calls `onEscape` for Escape. */
  FW.trapFocus = function (container, onEscape) {
    function onKey(event) {
      if (event.key === "Escape") {
        event.preventDefault();
        onEscape();
        return;
      }
      if (event.key !== "Tab") return;
      var items = FW.all(FOCUSABLE, container).filter(FW.isVisible);
      if (!items.length) return;
      var first = items[0];
      var last = items[items.length - 1];
      var inside = container.contains(document.activeElement);
      if (event.shiftKey && (!inside || document.activeElement === first || document.activeElement === container)) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (!inside || document.activeElement === last)) {
        event.preventDefault();
        first.focus();
      }
    }
    document.addEventListener("keydown", onKey, true);
    return function () { document.removeEventListener("keydown", onKey, true); };
  };
})();
