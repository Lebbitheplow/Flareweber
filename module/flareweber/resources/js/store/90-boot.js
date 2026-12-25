/*
 * FlareWeber storefront: starts the parts this site uses.
 */
(function () {
  "use strict";

  var FW = window.FWStore;

  /** One broken part must not take the others down. */
  function start(init) {
    try { init(); } catch (error) { window.console.error("FlareWeber storefront:", error); }
  }

  FW.boot = function () {
    if (FW.booted) return;
    FW.booted = true;
    FW.installStyles();
    if (FW.features.ecommerce) {
      start(FW.initCart);
      start(FW.initAddToCart);
      start(FW.initProductPage);
      start(FW.initThankYou);
    }
    if (FW.features.accounts) start(FW.initAccount);
    if (FW.features.search) {
      start(FW.initSearchPage);
      start(FW.initSearchBoxes);
    }
    if (FW.features.forms) start(FW.initForms);
  };

  if (!window.document) return; // tests load the files without a page
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", FW.boot);
  else FW.boot();
})();
