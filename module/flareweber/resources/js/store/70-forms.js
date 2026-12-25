/*
 * FlareWeber storefront: contact and newsletter forms go to /api/forms.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var SKIP_FIELDS = /^(_hp|_token|_method|for|for_id|module_name|captcha|csrf.*)$/i;
  var CAPTCHA = ".captcha-holder, .mw-captcha, [name='captcha']";

  /** The name the message is stored under: letters, digits, - and _. */
  FW.formName = function (form) {
    var own = form.getAttribute("data-fw-form");
    var id = form.getAttribute("data-form-id") || "";
    var newsletter = /^newsletters-form/.test(form.id || "");
    var action = (form.getAttribute("action") || "").split(/[?#]/)[0].replace(/\/+$/, "").split("/").pop();
    var name = own || id.replace(/^mw_contact_form_(module-)?/, "") || (newsletter ? "newsletter" : action) || "contact";
    return name.replace(/[^A-Za-z0-9_-]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 100) || "contact";
  };

  /** Only forms that Microweber would have received; everything else is left alone. */
  FW.isMessageForm = function (form) {
    if (form.hasAttribute("data-fw-form")) return true;
    if (form.closest(".fw-ui, .module-comments, [data-type='comments'], #comments, .mw-search, .module-search")) return false;
    if (form.querySelector("input[type='password']") || FW.isCartForm(form)) return false;
    if (Array.prototype.some.call(form.attributes, function (a) { return a.name.indexOf("wire:") === 0; })) return false;
    if (form.classList.contains("mw_form") || form.hasAttribute("data-form-id") || /^newsletters-form/.test(form.id || "")) return true;

    var action = form.getAttribute("action") || "";
    if (/^(https?:)?\/\//i.test(action) && new URL(action, window.location.href).origin !== window.location.origin) return false;
    if ((form.getAttribute("method") || "get").toLowerCase() !== "post") return false;
    return /\/(proc|api\/v2|api|mw)(\/|$)/i.test(action) || /contact/i.test(action + " " + form.className + " " + form.id);
  };

  /** FormData to plain strings; several values of one field are joined. */
  FW.formValues = function (entries) {
    var data = {};
    entries.forEach(function (pair) {
      var name = pair[0].replace(/\[\]$/, "");
      var value = pair[1];
      if (typeof value !== "string" || !name || SKIP_FIELDS.test(name)) return;
      if (value === "" && data[name]) return;
      data[name] = data[name] ? data[name] + ", " + value : value;
    });
    return data;
  };

  function visibleFields(root) {
    return FW.all("input:not([type=hidden]), select, textarea, button", root);
  }

  /** The Worker has its own spam protection, so the picture code goes away. */
  function removeCaptcha(form) {
    FW.all(CAPTCHA, form).forEach(function (el) {
      var block = el;
      while (block.parentElement && block.parentElement !== form && visibleFields(block.parentElement).every(function (f) {
        return f.name === "captcha" || block.contains(f);
      })) {
        block = block.parentElement;
      }
      block.style.display = "none";
      FW.all("[name='captcha']", form).forEach(function (input) {
        input.required = false;
        input.disabled = true;
      });
    });
  }

  function bind(form) {
    removeCaptcha(form);

    // Real visitors never see this field; simple bots fill in everything.
    var trap = FW.element('<div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><input type="text" name="_hp" tabindex="-1" autocomplete="off"></div>');
    var note = FW.element('<div class="fw-ui"><p class="fw-msg" role="status"></p></div>');
    var message = note.firstElementChild;
    form.appendChild(trap);
    form.appendChild(note);

    FW.all("input[type='file']", form).forEach(function (input) {
      input.disabled = true;
      input.insertAdjacentElement("afterend", FW.element('<div class="fw-ui"><p class="fw-hint">Files cannot be sent with this form.</p></div>'));
    });

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      var button = event.submitter || form.querySelector("[type='submit'], button:not([type])");
      if (button && button.disabled) return;
      if (!form.checkValidity()) {
        form.reportValidity();
        return;
      }
      var entries = [];
      new FormData(form).forEach(function (value, name) { entries.push([name, value]); });
      var data = FW.formValues(entries);
      if (!Object.keys(data).some(function (name) { return data[name].trim() !== ""; })) {
        FW.say(message, "Fill in the form before sending it.", true);
        return;
      }
      data._hp = trap.firstElementChild.value;
      FW.say(message, "");
      FW.busy(button, FW.api("/forms", { method: "POST", body: { form: FW.formName(form), data: data } })).then(function () {
        form.reset();
        FW.say(message, FW.formName(form) === "newsletter" ? "Thank you. You are on the list." : "Thank you. Your message was sent.");
      }).catch(function (error) {
        FW.say(message, error.code === "rate_limited" ? "You have sent several messages already. Please try again later." : error.message, true);
      }).then(function () {
        message.scrollIntoView({ block: "nearest" });
      });
    });
  }

  FW.initForms = function () {
    FW.all("form").filter(FW.isMessageForm).forEach(bind);
  };
})();
