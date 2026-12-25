/*
 * FlareWeber storefront: pure variant logic, no document access.
 *
 * A product has options [{name, values[]}]; a variant has options[] with one
 * value per product option, in the same order. A selection is an array with
 * one value (or "") per option.
 */
(function () {
  "use strict";

  var FW = window.FWStore;

  /** -1 means unlimited; no stock row counts as sold out on the server. */
  FW.inStock = function (quantity) {
    return Number(quantity) === -1 || Number(quantity) > 0;
  };

  /** The options a buyer has to choose from; [] for a simple product. */
  FW.optionsOf = function (product) {
    var options = product && Array.isArray(product.options) ? product.options : [];
    return options.filter(function (o) { return o && o.name && Array.isArray(o.values) && o.values.length; });
  };

  /** The variant for a complete selection, or null. */
  FW.findVariant = function (variants, selection) {
    if (!selection.length) return variants[0] || null;
    if (selection.some(function (v) { return !v; })) return null;
    return variants.filter(function (v) { return startsWith(v, selection); })[0] || null;
  };

  function startsWith(variant, values) {
    var own = variant.options || [];
    return values.every(function (value, i) { return !value || own[i] === value; });
  }

  /**
   * State of one value: "ok", "sold_out" or "missing". Only the options above
   * it count, so the first one can always be changed freely.
   */
  FW.valueState = function (variants, selection, index, value) {
    var wanted = selection.slice(0, index).concat([value]);
    var found = variants.filter(function (v) { return startsWith(v, wanted); });
    if (!found.length) return "missing";
    return found.some(function (v) { return FW.inStock(v.quantity); }) ? "ok" : "sold_out";
  };

  /** Selects a value and clears choices below it that do not exist with it. */
  FW.selectValue = function (variants, selection, index, value) {
    var next = selection.slice();
    next[index] = value;
    for (var i = index + 1; i < next.length; i++) {
      if (next[i] && FW.valueState(variants, next, i, next[i]) === "missing") next[i] = "";
    }
    return next;
  };

  /** Preselects options that offer no choice. */
  FW.initialSelection = function (options) {
    return options.map(function (o) { return o.values.length === 1 ? o.values[0] : ""; });
  };

  /** {from, cents, currency}: the chosen price, or the lowest one. */
  FW.priceOf = function (product, variants, variant) {
    if (variant) return { from: false, cents: variant.price_cents, currency: variant.currency || product.currency };
    var prices = variants.map(function (v) { return v.price_cents; });
    if (!prices.length) return { from: false, cents: product.price_cents, currency: product.currency };
    var low = Math.min.apply(null, prices);
    return {
      from: low !== Math.max.apply(null, prices),
      cents: low,
      currency: variants[0].currency || product.currency
    };
  };

  /** "Choose size", "Choose size and color"; "" when all are chosen. */
  FW.missingOptions = function (options, selection) {
    var names = options.filter(function (o, i) { return !selection[i]; }).map(function (o) { return o.name.toLowerCase(); });
    if (!names.length) return "";
    var last = names.pop();
    return "Choose " + (names.length ? names.join(", ") + " and " + last : last);
  };

  /** What to say about stock: {text, out}. */
  FW.stockText = function (variant) {
    if (!variant) return { text: "", out: false };
    var quantity = Number(variant.quantity);
    if (!FW.inStock(quantity)) return { text: "Sold out", out: true };
    if (quantity > 0 && quantity <= 5) return { text: "Only " + quantity + " left", out: false };
    return { text: "In stock", out: false };
  };

  FW.parseQuantity = function (value) {
    var quantity = parseInt(value, 10);
    return quantity >= 1 && quantity <= 999 ? quantity : 1;
  };
})();
