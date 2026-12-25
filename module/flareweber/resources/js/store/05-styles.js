/*
 * FlareWeber storefront: all styles, added once as <style id="fw-store-css">.
 *
 * Every rule sits under .fw-ui so that theme styles for plain elements do not
 * win. A theme can set --fw-accent and --fw-accent-text to match its colors.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var LINE = "rgba(127,127,127,.35)";

  FW.css = [
    ".fw-ui,.fw-ui *,.fw-ui *::before,.fw-ui *::after{box-sizing:border-box}",
    ".fw-ui{--fw-a:var(--fw-accent,#111827);--fw-at:var(--fw-accent-text,#fff);line-height:1.5;text-align:start;letter-spacing:normal}",
    ".fw-ui[hidden],.fw-ui [hidden]{display:none!important}",
    ".fw-ui .fw-sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0}",
    ".fw-ui a:focus-visible,.fw-ui button:focus-visible,.fw-ui input:focus-visible,.fw-ui select:focus-visible,.fw-ui summary:focus-visible,.fw-ui [tabindex]:focus-visible,button.fw-ui:focus-visible{outline:3px solid #2563eb;outline-offset:2px;box-shadow:none}",

    /* buttons */
    ".fw-ui .fw-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;width:auto;margin:0;padding:10px 20px;border:1px solid " + LINE + ";border-radius:8px;background:var(--fw-a);color:var(--fw-at);font:inherit;font-weight:600;line-height:1.25;letter-spacing:normal;text-transform:none;text-decoration:none;white-space:normal;cursor:pointer;transition:opacity .15s}",
    ".fw-ui .fw-btn:hover{opacity:.88}",
    ".fw-ui .fw-btn:disabled{opacity:.5;cursor:not-allowed}",
    ".fw-ui .fw-btn.fw-wide{width:100%}",
    ".fw-ui .fw-btn.fw-plain{background:transparent;color:inherit}",
    ".fw-ui .fw-link{display:inline-flex;align-items:center;min-height:44px;width:auto;margin:0;padding:0 4px;border:0;background:none;color:inherit;font:inherit;font-weight:500;letter-spacing:normal;text-transform:none;text-decoration:underline;text-underline-offset:3px;cursor:pointer}",

    /* fields */
    ".fw-ui .fw-field{display:block;margin:0 0 14px}",
    ".fw-ui .fw-label{display:block;margin:0 0 6px;color:inherit;font-size:14px;font-weight:600;line-height:1.4}",
    ".fw-ui .fw-input{display:block;width:100%;height:auto;min-height:44px;margin:0;padding:9px 12px;border:1px solid #8b929e;border-radius:8px;background-color:#fff;color:#111;font:inherit;font-size:16px;line-height:1.5;box-shadow:none}",
    ".fw-ui select.fw-input{appearance:none;padding-right:36px;background-image:url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' fill='none' stroke='%23444' stroke-width='2'%3E%3Cpath d='M1 1.5l5 5 5-5'/%3E%3C/svg%3E\");background-repeat:no-repeat;background-position:right 13px center}",
    ".fw-ui .fw-hint{margin:6px 0 0;font-size:14px;opacity:.75}",
    ".fw-ui .fw-muted{opacity:.72;font-size:14px}",
    ".fw-ui .fw-msg{margin:12px 0 0;padding:10px 14px;border-radius:8px;font-size:15px}",
    ".fw-ui .fw-msg:empty{display:none}",
    ".fw-ui .fw-msg.fw-ok{background:#e7f6ec;color:#14532d}",
    ".fw-ui .fw-msg.fw-error{background:#fdecea;color:#8c1d18}",

    /* quantity */
    ".fw-ui .fw-qty{display:inline-flex;align-items:center;border:1px solid #8b929e;border-radius:8px;background:#fff;color:#111;overflow:hidden}",
    ".fw-ui .fw-qty button{display:block;width:44px;height:42px;min-width:0;margin:0;padding:0;border:0;border-radius:0;background:transparent;color:#111;font:inherit;font-size:20px;line-height:1;cursor:pointer}",
    ".fw-ui .fw-qty button:hover:not(:disabled){background:rgba(127,127,127,.15)}",
    ".fw-ui .fw-qty button:disabled{opacity:.35;cursor:not-allowed}",
    ".fw-ui .fw-qty button:focus-visible{outline-offset:-3px}",
    ".fw-ui .fw-qty output,.fw-ui .fw-qty input{display:block;width:44px;min-width:0;height:42px;margin:0;padding:0;border:0;border-radius:0;background:transparent;color:#111;font:inherit;font-size:16px;line-height:42px;text-align:center;box-shadow:none;appearance:textfield;-moz-appearance:textfield}",
    ".fw-ui .fw-qty input::-webkit-inner-spin-button,.fw-ui .fw-qty input::-webkit-outer-spin-button{appearance:none;margin:0}",

    /* cart button */
    "button.fw-ui.fw-fab{position:fixed;right:16px;bottom:calc(16px + var(--fw-bar-h,0px) + env(safe-area-inset-bottom,0px));z-index:99990;display:flex;align-items:center;justify-content:center;width:56px;height:56px;min-width:0;margin:0;padding:0;border:1px solid rgba(255,255,255,.25);border-radius:50%;background:var(--fw-a);color:var(--fw-at);cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.28)}",
    ".fw-ui .fw-badge{position:absolute;top:-4px;right:-4px;min-width:22px;height:22px;padding:0 6px;border:2px solid #fff;border-radius:11px;background:#b3261e;color:#fff;font:700 12px/18px system-ui,sans-serif;text-align:center}",

    /* cart drawer */
    ".fw-ui.fw-overlay{position:fixed;inset:0;z-index:99994;background:rgba(0,0,0,.45);opacity:0;visibility:hidden;transition:opacity .2s,visibility .2s}",
    ".fw-ui.fw-overlay.fw-show{opacity:1;visibility:visible}",
    ".fw-ui.fw-drawer{position:fixed;top:0;right:0;bottom:0;z-index:99995;display:flex;flex-direction:column;width:min(430px,100vw);height:100dvh;background:#fff;color:#111;font-size:16px;box-shadow:-6px 0 28px rgba(0,0,0,.22);transform:translateX(100%);visibility:hidden;transition:transform .22s ease,visibility .22s}",
    ".fw-ui.fw-drawer:focus{outline:none}",
    ".fw-ui.fw-drawer.fw-show{transform:none;visibility:visible}",
    ".fw-ui .fw-drawer-head{display:flex;align-items:center;justify-content:space-between;padding:10px 10px 10px 20px;border-bottom:1px solid #e3e5e8}",
    ".fw-ui .fw-drawer-title{margin:0;padding:0;color:#111;font:inherit;font-size:19px;font-weight:700;line-height:1.3;text-transform:none}",
    ".fw-ui .fw-icon{display:flex;align-items:center;justify-content:center;width:44px;height:44px;min-width:0;margin:0;padding:0;border:0;border-radius:8px;background:none;color:inherit;cursor:pointer}",
    ".fw-ui .fw-icon:hover{background:rgba(127,127,127,.15)}",
    ".fw-ui .fw-drawer-body{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:0 20px}",
    ".fw-ui .fw-drawer-foot{max-height:62%;overflow-y:auto;padding:16px 20px calc(16px + env(safe-area-inset-bottom,0px));border-top:1px solid #e3e5e8}",
    ".fw-ui .fw-empty{padding:56px 0;text-align:center}",
    ".fw-ui .fw-empty p{margin:0 0 18px;font-size:16px}",
    ".fw-ui .fw-lines{margin:0;padding:0;list-style:none}",
    ".fw-ui .fw-line{display:grid;grid-template-columns:72px 1fr auto;gap:4px 14px;margin:0;padding:16px 0;border-bottom:1px solid #eceef0}",
    ".fw-ui .fw-line:last-child{border-bottom:0}",
    ".fw-ui .fw-thumb{grid-row:1 / span 2;display:block;width:72px;height:72px;margin:0;border-radius:8px;background:#f1f2f4;object-fit:cover}",
    ".fw-ui .fw-line-title{font-weight:600;line-height:1.35;overflow-wrap:anywhere}",
    ".fw-ui .fw-line-sum{font-weight:600;white-space:nowrap}",
    ".fw-ui .fw-line-actions{grid-column:2 / -1;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 12px;margin-top:4px}",
    ".fw-ui .fw-warn{color:#8c1d18;font-size:14px;font-weight:600}",
    ".fw-ui .fw-sum{display:flex;justify-content:space-between;gap:16px;margin:0;font-size:18px;font-weight:700}",
    ".fw-ui .fw-lines[aria-busy=true]{opacity:.6}",

    /* product page */
    ".fw-ui.fw-buy{margin:16px 0;clear:both;max-width:460px;font-size:16px;font-weight:400}",
    ".fw-ui .fw-buy-price{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 10px;margin:0 0 14px;font-size:22px;font-weight:700}",
    ".fw-ui del.fw-was,del.fw-ui.fw-was{font-size:.8em;font-weight:400;opacity:.65;text-decoration:line-through}",
    "del.fw-ui.fw-was{display:inline;margin:0 0 0 8px}",
    ".fw-ui .fw-stock{min-height:24px;margin:0;font-size:15px}",
    ".fw-ui .fw-stock.fw-out{color:#b3261e;font-weight:600}",
    ".fw-ui.fw-bar{position:fixed;left:0;right:0;bottom:0;z-index:99980;padding:10px 16px calc(10px + env(safe-area-inset-bottom,0px));background:#fff;color:#111;font-size:15px;border-top:1px solid #dcdfe3;box-shadow:0 -2px 14px rgba(0,0,0,.08)}",
    ".fw-ui .fw-bar-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;max-width:1140px;margin:0 auto}",
    ".fw-ui .fw-bar-name{flex:1 1 150px;min-width:0}",
    ".fw-ui .fw-bar-title{display:block;overflow:hidden;font-weight:600;text-overflow:ellipsis;white-space:nowrap}",
    ".fw-ui .fw-bar-row .fw-field{margin:0}",
    ".fw-ui .fw-bar-row .fw-input{width:auto;min-width:120px;max-width:200px}",

    /* pages: account, search, thank you */
    ".fw-ui.fw-page{max-width:760px;margin:16px 0 32px;font-size:16px}",
    ".fw-ui.fw-page p:not([class]){margin:0 0 16px}",
    ".fw-ui .fw-h2{margin:0 0 14px;padding:0;color:inherit;font:inherit;font-size:21px;font-weight:700;line-height:1.3;text-transform:none}",
    ".fw-ui .fw-card{margin:0 0 20px;padding:20px;border:1px solid " + LINE + ";border-radius:12px}",
    ".fw-ui .fw-narrow{max-width:440px}",
    ".fw-ui .fw-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 16px}",
    ".fw-ui .fw-tabs{display:flex;gap:4px;margin:0 0 20px;border-bottom:1px solid " + LINE + "}",
    ".fw-ui .fw-tab{min-height:44px;width:auto;margin:0 0 -1px;padding:8px 16px;border:0;border-bottom:3px solid transparent;border-radius:0;background:none;color:inherit;font:inherit;font-weight:600;letter-spacing:normal;text-transform:none;opacity:.7;cursor:pointer}",
    ".fw-ui .fw-tab[aria-selected=true]{border-bottom-color:currentColor;opacity:1}",
    ".fw-ui .fw-table{width:100%;margin:0;border:0;border-collapse:collapse;background:none;color:inherit;font-size:15px}",
    ".fw-ui .fw-table th,.fw-ui .fw-table td{padding:8px 0;border:0;border-bottom:1px solid " + LINE + ";background:none;color:inherit;font-weight:400;text-align:left;text-transform:none;vertical-align:top;overflow-wrap:anywhere}",
    ".fw-ui .fw-table th+td,.fw-ui .fw-table td+td{padding-left:16px;text-align:right;white-space:nowrap}",
    ".fw-ui .fw-table tfoot th,.fw-ui .fw-table tfoot td{padding:5px 0;border:0}",
    ".fw-ui .fw-table tfoot tr:first-child th,.fw-ui .fw-table tfoot tr:first-child td{padding-top:12px}",
    ".fw-ui .fw-table tfoot .fw-grand th,.fw-ui .fw-table tfoot .fw-grand td{font-size:18px;font-weight:700}",
    ".fw-ui .fw-pill{display:inline-block;padding:2px 10px;border-radius:999px;background:#e8eaed;color:#23272f;font-size:13px;font-weight:600;line-height:1.6}",
    ".fw-ui .fw-pill.fw-good{background:#dcf3e3;color:#14532d}",
    ".fw-ui .fw-pill.fw-bad{background:#fdecea;color:#8c1d18}",
    ".fw-ui .fw-address{margin:16px 0 0;font-style:normal;line-height:1.5}",
    ".fw-ui details.fw-order{margin:0;border-bottom:1px solid " + LINE + "}",
    ".fw-ui .fw-order summary{display:block;padding:14px 0;cursor:pointer}",
    ".fw-ui .fw-order summary::-webkit-details-marker{display:none}",
    ".fw-ui .fw-order summary::after{content:'Show details';display:block;font-size:14px;text-decoration:underline;text-underline-offset:3px;opacity:.75}",
    ".fw-ui .fw-order[open] summary::after{content:'Hide details'}",
    ".fw-ui details.fw-order:last-of-type{border-bottom:0}",
    ".fw-ui .fw-order-body{padding:0 0 18px}",
    ".fw-ui .fw-searchbar{display:flex;gap:10px;margin:0 0 20px}",
    ".fw-ui .fw-searchbar .fw-input{flex:1;min-width:0}",
    ".fw-ui .fw-results{margin:0;padding:0;list-style:none}",
    ".fw-ui .fw-results li{margin:0;padding:0;border-bottom:1px solid " + LINE + ";list-style:none}",
    ".fw-ui a.fw-result{display:flex;gap:16px;padding:16px 0;color:inherit;text-decoration:none}",
    ".fw-ui a.fw-result:hover .fw-result-title{text-decoration:underline}",
    ".fw-ui a.fw-result .fw-thumb{flex:none}",
    ".fw-ui .fw-result-title{display:block;font-weight:700}",
    ".fw-ui .fw-result-text{display:block;font-size:15px;opacity:.8;overflow-wrap:anywhere}",
    ".fw-ui mark{padding:0;background:rgba(250,204,21,.45);color:inherit}",

    /* toast */
    ".fw-ui.fw-toast{position:fixed;left:50%;bottom:calc(24px + var(--fw-bar-h,0px) + env(safe-area-inset-bottom,0px));z-index:99999;display:flex;align-items:center;gap:6px;width:max-content;max-width:calc(100vw - 32px);padding:4px 8px 4px 18px;min-height:48px;border-radius:10px;background:#14532d;color:#fff;font-size:15px;box-shadow:0 6px 22px rgba(0,0,0,.28);opacity:0;visibility:hidden;transform:translate(-50%,8px);transition:opacity .18s,transform .18s,visibility .18s}",
    ".fw-ui.fw-toast.fw-show{opacity:1;visibility:visible;transform:translate(-50%,0)}",
    ".fw-ui.fw-toast.fw-error{background:#8c1d18}",
    ".fw-ui.fw-toast span{padding:6px 10px 6px 0}",
    ".fw-ui.fw-toast button{min-height:44px;width:auto;margin:0;padding:0 12px;border:0;border-radius:6px;background:none;color:#fff;font:inherit;font-weight:700;letter-spacing:normal;text-transform:none;text-decoration:underline;text-underline-offset:3px;white-space:nowrap;cursor:pointer}",
    ".fw-ui.fw-toast button:focus-visible{outline-color:#fff;outline-offset:-3px}",

    "@media (max-width:480px){.fw-ui .fw-card{padding:16px}.fw-ui .fw-bar-row .fw-btn{flex:1}.fw-ui .fw-bar-row .fw-bar-name{flex-basis:100%}.fw-ui.fw-toast{bottom:calc(84px + var(--fw-bar-h,0px))}}",
    "@media (prefers-reduced-motion:reduce){.fw-ui,.fw-ui *{transition:none!important;animation:none!important}}"
  ].join("\n");

  FW.installStyles = function () {
    if (document.getElementById("fw-store-css")) return;
    var style = document.createElement("style");
    style.id = "fw-store-css";
    style.textContent = FW.css;
    document.head.appendChild(style);
  };
})();
