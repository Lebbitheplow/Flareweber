/*
 * FlareWeber storefront: every way to add something to the cart.
 *
 * Pages only know Microweber product ids. The Worker picks the variant of a
 * simple product; for a product with options it answers `options_required`,
 * and the buyer is taken to where the options are. 35-product-page.js sets
 * FW.productPage when the current page belongs to a product.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var TRIGGERS = "[data-fw-add-to-cart], [data-fw-add-to-cart-id], .mw-add-to-cart[data-id], [data-add-to-cart][data-id]";
  var ID_INPUTS = 'input[name="content_id"], input[name="for_id"], input[name="product_id"]';

  FW.CART_TRIGGERS = TRIGGERS;
  FW.QUANTITY_INPUTS = 'input[name="qty"], input[name="quantity"]';

  /** The element holding the product id and quantity that belong to a button. */
  FW.cartScope = function (button) {
    var selector = button.getAttribute("data-fw-add-to-cart");
    return (selector && FW.first(selector)) ||
      button.closest("form, .mw-add-to-cart-holder, .module-shop-cart-add, .product-item-single, .product");
  };

  /** The product a button or form belongs to, or 0. */
  FW.productIdOf = function (button) {
    var own = button.getAttribute("data-fw-add-to-cart-id") || button.getAttribute("data-id");
    if (own) return Number(own) || 0;
    var scope = FW.cartScope(button);
    if (!scope) return 0;
    var input = scope.querySelector(ID_INPUTS);
    var marked = scope.querySelector("[data-content-id]");
    return Number(input ? input.value : marked && marked.getAttribute("data-content-id")) || 0;
  };

  function linkNear(start, slug) {
    var node = start;
    for (var depth = 0; node && node !== document.body && depth < 8; depth++) {
      var link = FW.all("a[href]", node).filter(function (a) {
        return a.origin === window.location.origin && FW.lastSegment(a.pathname) === slug;
      })[0];
      if (link) return link.href;
      node = node.parentElement;
    }
    return "";
  }

  /** The page of a product: a link next to the button, the search index, or /slug/. */
  function productUrl(start, slug) {
    var near = linkNear(start, slug);
    var fallback = "/" + encodeURIComponent(slug) + "/";
    if (near || !FW.features.search || !FW.loadSearchIndex) return Promise.resolve(near || fallback);
    return FW.loadSearchIndex().then(function (entries) {
      var entry = entries.filter(function (e) { return e.k === "product" && FW.lastSegment(e.u) === slug; })[0];
      return (entry && FW.safeUrl(entry.u)) || fallback;
    }, function () { return fallback; });
  }

  function buy(productId, quantity, button) {
    var page = FW.productPage;
    if (page && page.product.id === productId) {
      page.add(button);
      return;
    }
    FW.busy(button, FW.addToCart({ product_id: productId }, quantity)).catch(function (error) {
      var slug = error.code === "options_required" && error.data.product && error.data.product.slug;
      if (!slug) {
        FW.toastError(error);
        return;
      }
      // The product page may still be loading its options.
      return FW.productPageReady.then(function (current) {
        if (current && current.product.id === productId) return current.add(button);
        return productUrl(button, slug).then(function (url) { window.location.assign(url); });
      });
    });
  }

  function onClick(event) {
    if (!event.target.closest || event.defaultPrevented) return;
    var button = event.target.closest(TRIGGERS);
    if (!button || button.disabled) return;
    var form = button.closest("form");
    if (form && isCartForm(form) && !button.hasAttribute("data-fw-add-to-cart")) return; // handled on submit
    event.preventDefault();
    var productId = FW.productIdOf(button);
    if (!productId) {
      FW.toast("This product cannot be added from here. Open its page instead.", { error: true });
      return;
    }
    var scope = FW.cartScope(button);
    var quantity = scope && scope.querySelector(FW.QUANTITY_INPUTS);
    buy(productId, quantity ? FW.parseQuantity(quantity.value) : 1, button);
  }

  function isCartForm(form) {
    return !!form.querySelector('[name="add-to-cart"], [data-add-to-cart]') ||
      /add[-_]?to[-_]?cart/i.test(form.getAttribute("action") || "");
  }
  FW.isCartForm = isCartForm;

  function onSubmit(event) {
    var form = event.target;
    if (event.defaultPrevented || !form.matches || !form.matches("form") || !isCartForm(form)) return;
    var input = form.querySelector(ID_INPUTS + ', input[name="id"]');
    if (!input || !Number(input.value)) return;
    event.preventDefault();
    var quantity = form.querySelector(FW.QUANTITY_INPUTS);
    var button = event.submitter || form.querySelector('button, input[type="submit"]');
    buy(Number(input.value), quantity ? FW.parseQuantity(quantity.value) : 1, button);
  }

  FW.initAddToCart = function () {
    document.addEventListener("click", onClick);
    document.addEventListener("submit", onSubmit);
  };
})();
