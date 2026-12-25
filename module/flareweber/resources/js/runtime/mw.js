/*
 * window.mw for published pages. Themes and modules call Microweber's admin
 * bundle from inline scripts; the compiler removes that bundle, adds the
 * library files it would have loaded as plain tags, and puts this in place.
 * Anything not defined here does nothing instead of stopping the script.
 */
(function () {
  "use strict";

  var nothing = new Proxy(function () {}, {
    get: function (target, key) {
      if (key === "toString" || key === "valueOf") return function () { return ""; };
      // Not a promise and not iterable.
      return typeof key === "symbol" || key === "then" ? undefined : nothing;
    },
    set: function () { return true; },
    apply: function () { return nothing; },
    construct: function () { return nothing; }
  });

  function withFallback(object) {
    return new Proxy(object, {
      get: function (target, key) {
        return key in target || typeof key === "symbol" || key === "then" ? target[key] : nothing;
      }
    });
  }

  function find(selector, scope) { return window.jQuery(selector, scope || document); }
  function listen(name, handler) {
    if (typeof name === "string" && typeof handler === "function") find(window).on(name, handler);
    return window.mw;
  }

  window.mw = withFallback({
    $: find,
    // Loaded as tags in the page.
    require: function () {},
    moduleCSS: function () {},
    moduleJS: function () {},
    lib: { require: function () {} },
    on: withFallback(listen),
    trigger: function (name, data) { find(window).trigger(name, data); return window.mw; },
    lang: function (text) { return text; },
    alert: function (text) { window.alert(text); },
    tools: withFallback({
      addClass: function (el, name) { find(el).addClass(name); },
      removeClass: function (el, name) { find(el).removeClass(name); },
      hasClass: function (el, name) { return find(el).hasClass(name); },
      classNamespaceDelete: function (el, prefix) {
        if (!el || !el.classList) return;
        Array.from(el.classList).forEach(function (name) {
          if (name.indexOf(prefix) === 0) el.classList.remove(name);
        });
      },
      firstParentWithClass: function (el, name) { return find(el).closest("." + name)[0] || false; }
    })
  });
})();
