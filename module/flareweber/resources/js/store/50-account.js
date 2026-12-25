/*
 * FlareWeber storefront: account page (/account/).
 *
 * Sign in, register, forgot and reset password, order history with tracking,
 * and changing name or password.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var KNOWN_KEY = "fw_signed_in";
  var root = null;

  /** Only a hint to avoid asking the server on every page; the cookie decides. */
  FW.knownAccount = function () {
    return FW.features.accounts && FW.local.get(KNOWN_KEY) === "1";
  };

  function remember(signedIn) {
    FW.local.set(KNOWN_KEY, signedIn ? "1" : null);
  }

  function field(name, label, type, autocomplete, extra) {
    var id = "fw-account-" + name.replace(/_/g, "-");
    return '<div class="fw-field"><label class="fw-label" for="' + id + '">' + FW.esc(label) + "</label>" +
      '<input class="fw-input" id="' + id + '" name="' + name + '" type="' + type + '" autocomplete="' + autocomplete + '" ' + (extra || "") + "></div>";
  }

  var NEW_PASSWORD = 'required minlength="8" maxlength="200" aria-describedby="fw-account-password-hint"';
  var PASSWORD_HINT = '<p class="fw-hint" id="fw-account-password-hint" style="margin:-6px 0 14px">At least 8 characters.</p>';

  function form(name, fields, button, after) {
    return '<form data-form="' + name + '">' + fields + '<button type="submit" class="fw-btn">' + button + "</button>" +
      (after || "") + '<p class="fw-msg" role="alert"></p></form>';
  }

  function show(html, focus) {
    root.innerHTML = html;
    if (focus) {
      var target = root.querySelector(focus);
      if (target) target.focus();
    }
  }

  /** Runs `send(values)` on submit; errors appear under the button. */
  function onSubmit(name, send) {
    var el = root.querySelector('[data-form="' + name + '"]');
    if (!el) return;
    var message = el.querySelector(".fw-msg");
    el.addEventListener("submit", function (event) {
      event.preventDefault();
      var button = el.querySelector('[type="submit"]');
      if (button.disabled) return;
      var values = {};
      FW.all("input[name]", el).forEach(function (input) { values[input.name] = input.value; });
      FW.say(message, "");
      FW.busy(button, send(values, function (text) { FW.say(message, text); }, el)).catch(function (error) {
        if (error.status === 401 && error.code === "unauthenticated") {
          remember(false);
          signIn("login", error.message);
          return;
        }
        FW.say(message, error.message, true);
      });
    });
  }

  /* ---------- signed out ---------- */

  function signIn(tab, note, isGood) {
    var register = tab === "register";
    show('<div class="fw-narrow"><div class="fw-tabs" role="tablist" aria-label="Account">' +
      ["login", "register"].map(function (name) {
        return '<button type="button" class="fw-tab" role="tab" id="fw-tab-' + name + '" data-tab="' + name + '" aria-controls="fw-account-panel" aria-selected="' + (name === tab) +
          '" tabindex="' + (name === tab ? 0 : -1) + '">' + (name === "login" ? "Sign in" : "Create account") + "</button>";
      }).join("") + "</div>" +
      '<div role="tabpanel" id="fw-account-panel" aria-labelledby="fw-tab-' + tab + '">' +
      (note ? '<p class="fw-msg ' + (isGood ? "fw-ok" : "fw-error") + '" role="status" style="margin:0 0 16px">' + FW.esc(note) + "</p>" : "") +
      (register
        ? form("register", field("name", "Name", "text", "name", 'maxlength="200"') +
            field("email", "Email", "email", "email", "required") +
            field("password", "Password", "password", "new-password", NEW_PASSWORD) + PASSWORD_HINT, "Create account")
        : form("login", field("email", "Email", "email", "email", "required") +
            field("password", "Password", "password", "current-password", "required"), "Sign in",
            ' <button type="button" class="fw-link" data-forgot style="margin-left:12px">Forgot password?</button>')) +
      "</div></div>");

    var tabs = FW.all("[data-tab]", root);
    tabs.forEach(function (button, i) {
      button.addEventListener("click", function () { select(button); });
      button.addEventListener("keydown", function (event) {
        if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
          event.preventDefault();
          select(tabs[1 - i]);
        }
      });
    });
    function select(button) {
      var name = button.getAttribute("data-tab");
      signIn(name);
      root.querySelector('[data-tab="' + name + '"]').focus();
    }

    var forgotLink = root.querySelector("[data-forgot]");
    if (forgotLink) {
      forgotLink.addEventListener("click", function () { forgot(root.querySelector("#fw-account-email").value); });
    }
    onSubmit("login", function (values) {
      return FW.api("/customers/login", { method: "POST", body: { email: values.email, password: values.password } }).then(signedIn);
    });
    onSubmit("register", function (values) {
      return FW.api("/customers/register", { method: "POST", body: { email: values.email, password: values.password, name: values.name } }).then(signedIn);
    });
  }

  function forgot(email) {
    show('<div class="fw-narrow"><h2 class="fw-h2">Reset your password</h2><p>Enter your email address and we will send you a link to choose a new password.</p>' +
      form("forgot", field("email", "Email", "email", "email", "required"), "Send link",
        ' <button type="button" class="fw-link" data-back style="margin-left:12px">Back to sign in</button>') + "</div>", "#fw-account-email");
    root.querySelector("#fw-account-email").value = email || "";
    root.querySelector("[data-back]").addEventListener("click", function () { signIn("login"); });
    onSubmit("forgot", function (values, say) {
      return FW.api("/customers/forgot", { method: "POST", body: { email: values.email } }).then(function () {
        say("If there is an account for this address, a link is on its way. Check your spam folder too.");
      });
    });
  }

  function reset(token) {
    show('<div class="fw-narrow"><h2 class="fw-h2">Choose a new password</h2>' +
      form("reset", field("password", "New password", "password", "new-password", NEW_PASSWORD) + PASSWORD_HINT, "Save password",
        ' <button type="button" class="fw-link" data-again style="margin-left:12px">Request a new link</button>') + "</div>", "#fw-account-password");
    root.querySelector("[data-again]").addEventListener("click", function () { forgot(""); });
    onSubmit("reset", function (values) {
      return FW.api("/customers/reset", { method: "POST", body: { token: token, password: values.password } }).then(function (me) {
        signedIn(me);
        FW.toast("Your password was changed.");
      });
    });
  }

  /* ---------- signed in ---------- */

  function orderRow(order) {
    var date = new Date(String(order.created_at || "").replace(" ", "T").replace(/(\d)$/, "$1Z"));
    var day = isNaN(date) ? "" : date.toLocaleDateString(undefined, { year: "numeric", month: "long", day: "numeric" });
    return '<details class="fw-order"><summary><span class="fw-row"><strong>Order #' + FW.esc(order.id) + "</strong><strong>" +
      FW.esc(FW.money(order.total_cents, order.currency)) + '</strong></span><span class="fw-row"><span class="fw-muted">' + FW.esc(day) + "</span><span>" +
      FW.orderPills(order) + '</span></span></summary><div class="fw-order-body">' + FW.orderHtml(order) + "</div></details>";
  }

  /** The link that sets a password also proves who owns the address. */
  function wireConfirm(list, email) {
    var button = list.querySelector("[data-confirm]");
    if (!button) return;
    var message = list.querySelector("[data-confirm] + .fw-msg");
    button.addEventListener("click", function () {
      FW.busy(button, FW.api("/customers/forgot", { method: "POST", body: { email: email } })).then(function () {
        FW.say(message, "We sent a link to " + email + ". Opening it lets you choose a new password and confirms your address.");
      }).catch(function (error) { FW.say(message, error.message, true); });
    });
  }

  function loadOrders(me) {
    var list = root.querySelector("[data-orders]");
    if (!list) return;
    FW.api("/customers/orders").then(function (data) {
      var orders = data.orders || [];
      list.innerHTML = (orders.length ? orders.map(orderRow).join("") : '<p style="margin:0">You have no orders yet.</p>') +
        (data.email_verified === false ? '<p class="fw-hint" style="margin-top:14px">Did you order before without signing in? Confirm your email address to see those orders here.</p>' +
          '<button type="button" class="fw-link" data-confirm>Send a confirmation link</button><p class="fw-msg" role="status"></p>' : "");
      wireConfirm(list, me.email);
    }).catch(function (error) {
      list.innerHTML = '<p class="fw-msg fw-error" style="margin:0">' + FW.esc(error.message) + "</p>";
    });
  }

  function signedIn(me) {
    remember(true);
    show('<div class="fw-row" style="margin:0 0 20px"><div style="min-width:0;overflow-wrap:anywhere"><strong data-name></strong><div class="fw-muted">' + FW.esc(me.email) + "</div></div>" +
      '<button type="button" class="fw-btn fw-plain" data-logout>Sign out</button></div>' +
      (FW.features.ecommerce ? '<section class="fw-card"><h2 class="fw-h2">Your orders</h2><div data-orders><p class="fw-muted" style="margin:0">Loading your orders...</p></div></section>' : "") +
      '<section class="fw-card"><h2 class="fw-h2">Your details</h2><div class="fw-narrow">' +
      form("profile", field("name", "Name", "text", "name", 'maxlength="200"'), "Save name") + "</div></section>" +
      '<section class="fw-card"><h2 class="fw-h2">Change password</h2><div class="fw-narrow">' +
      form("password", field("current_password", "Current password", "password", "current-password", "required") +
        field("new_password", "New password", "password", "new-password", NEW_PASSWORD) + PASSWORD_HINT, "Change password") + "</div></section>");

    var heading = root.querySelector("[data-name]");
    heading.textContent = me.name || "Signed in";
    root.querySelector("#fw-account-name").value = me.name || "";
    root.querySelector("[data-logout]").addEventListener("click", function (event) {
      FW.busy(event.target, FW.api("/customers/logout", { method: "POST", body: {} })).then(function () {
        remember(false);
        FW.session.set("fw_email", null);
        signIn("login", "You are signed out.", true);
      }).catch(FW.toastError);
    });

    onSubmit("profile", function (values, say) {
      return FW.api("/customers/me", { method: "PATCH", body: { name: values.name } }).then(function (updated) {
        heading.textContent = updated.name || "Signed in";
        say("Saved.");
      });
    });
    onSubmit("password", function (values, say, el) {
      return FW.api("/customers/password", {
        method: "POST", body: { current_password: values.current_password, new_password: values.new_password }
      }).then(function () {
        el.reset();
        say("Your password was changed.");
      }).catch(function (error) {
        if (error.code === "invalid_credentials") error.message = "The current password is not correct.";
        throw error;
      });
    });
    loadOrders(me);
  }

  FW.initAccount = function () {
    var holder = document.getElementById("fw-account");
    if (!holder) return;
    root = FW.element('<div class="fw-ui fw-page"><p class="fw-muted">Loading...</p></div>');
    holder.textContent = "";
    holder.appendChild(root);

    var token = FW.param("reset");
    if (token) {
      // Keep the token out of the history and out of referrers.
      window.history.replaceState(null, "", window.location.pathname);
      reset(token);
      return;
    }
    FW.api("/customers/me").then(signedIn, function (error) {
      if (error.status !== 401) {
        signIn("login", error.message);
        return;
      }
      remember(false);
      signIn("login");
    });
  };
})();
