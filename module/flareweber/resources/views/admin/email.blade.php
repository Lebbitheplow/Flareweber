@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc, api = FW.api, toast = FW.toast;

  /* "Shop <orders@example.com>" or a bare address. */
  function addressOf(from) { var m = String(from || "").match(/<([^<>]+)>\s*$/); return (m ? m[1] : String(from || "")).trim(); }

  FW.route(/^#\/email$/, FW.requireSite(function (m, site) {
    var st = site.settings || {}, mail = site.email || {}, provider = mail.provider || "none";
    FW.screen({ title: "Email", back: "#/more", nav: false });
    var saved = { provider: provider, from: mail.from || "", reply_to: mail.reply_to || "", contact_email: st.contact_email || "", resend_api_key: "" };

    function choice(id, title, sub) { return '<label class="choice"><input type="radio" name="provider" value="' + id + '" data-change="provider"' + (provider === id ? " checked" : "") + "><span><b>" + title + "</b><span>" + sub + "</span></span></label>"; }
    function sends() {
      return [site.ecommerce ? "order confirmations and shipping notices to customers" : "", site.ecommerce && st.accounts !== false ? "password reset links" : "", site.ecommerce || st.forms ? "notices about new " + [site.ecommerce ? "orders" : "", st.forms ? "messages" : ""].filter(Boolean).join(" and ") + " to you" : ""].filter(Boolean).join(", ") || "notices";
    }

    FW.view('<form data-form="save" id="mail-form" novalidate><div class="cols two"><div class="stack">' +
      '<div id="mail-state">' + stateNote() + "</div>" +
      '<div class="card"><h2 class="mb10">How email is sent</h2>' +
        choice("none", "Do not send email", "Orders and messages are still stored. You find them in this app.") +
        choice("resend", "Resend", "A separate email service with a free plan. You verify your domain there and paste an API key here.") +
        choice("cloudflare", "Cloudflare Email Service", "Sends from your own Cloudflare account. No extra key.") + "</div>" +
      '<div id="mail-resend" class="card"' + (provider === "resend" ? "" : " hidden") + ">" +
        FW.field({ id: "e-key", label: "Resend API key", type: "password", autocomplete: "off", placeholder: mail.has_key ? "Saved. Paste a new key to replace it" : "re_", help: "Create one at resend.com under API keys with sending access. The domain of the sender has to be verified there." }) + "</div>" +
      '<div id="mail-cloudflare"' + (provider === "cloudflare" ? "" : " hidden") + ">" + FW.note("warn", "Three things are needed first", "<ul><li>The domain of the sender is onboarded for Email Sending in the Cloudflare dashboard.</li><li>The API token used by FlareWeber has the permission Email Sending Edit.</li><li>The account is on the Workers Paid plan. Without it Cloudflare only delivers to addresses you verified yourself, so customers get nothing.</li></ul>") + "</div>" +
      '</div><div class="stack">' +
      '<div class="card" id="mail-sender"' + (provider === "none" ? " hidden" : "") + '><h2 class="mb10">Sender</h2>' +
        FW.field({ id: "e-from", label: "From", value: saved.from, placeholder: site.name.replace(/[<>",]/g, "") + " <orders@" + (site.domain || "example.com") + ">", autocapitalize: "none", spellcheck: "false", help: "A name with an address in angle brackets, or just the address." }) +
        FW.field({ id: "e-reply", label: "Reply-to", type: "email", value: saved.reply_to, placeholder: "Optional", autocapitalize: "none", help: "Where answers from customers go. Empty uses the sender." }) + "</div>" +
      '<div class="card">' + FW.field({ id: "e-contact", label: "Your address for notices", type: "email", value: saved.contact_email, placeholder: "you@example.com", autocapitalize: "none" }) + '<div class="help" id="mail-contact-help">' + contactHelp() + "</div></div>" +
      '<div class="card" id="mail-test"' + (mail.ready ? "" : " hidden") + '><h2 class="mb10">Send a test</h2>' + FW.field({ id: "e-to", label: "To", type: "email", value: saved.contact_email, autocapitalize: "none" }) + '<button type="button" class="btn block" data-act="test">Send test email</button><div id="mail-result" class="mt12" aria-live="polite"></div></div>' +
      "</div></div>" + FW.saveBar("Save email settings") + "</form>", {
      provider: function (el) {
        provider = el.value;
        document.getElementById("mail-resend").hidden = provider !== "resend"; document.getElementById("mail-cloudflare").hidden = provider !== "cloudflare"; document.getElementById("mail-sender").hidden = provider === "none";
      },
      save: function () { form.save(); },
      test: function (btn) {
        var to = FW.val("e-to"), out = document.getElementById("mail-result");
        if (form.dirty()) { toast("Save your changes first", true); return; }
        if (!FW.isEmail(to)) { toast("Enter the address for the test", true); return; }
        var restore = FW.busy(btn, "Sending");
        out.innerHTML = "";
        api("/sites/" + site.id + "/email/test", { method: "POST", body: { to: to } }).then(function () { out.innerHTML = FW.note("info", "Sent to " + to, "If it does not arrive within a few minutes, check the spam folder."); })
          .catch(function (e) { out.innerHTML = FW.note("error", "The test was not sent", esc(e.message)); }).then(restore);
      }
    });

    function stateNote() {
      if (mail.ready) return FW.note("info", "Email is ready", "This site sends " + esc(sends()) + ". Changes here apply after the next publish.");
      if ((mail.provider || "none") === "none") return FW.note("warn", "This site does not send email", "Customers get no order confirmation from the shop, and nobody is told about new orders or messages.");
      return FW.note("warn", "Email is not ready yet", "Something is missing: " + esc(!mail.from ? "the sender address" : (mail.provider === "resend" && !mail.has_key ? "the Resend API key" : "the setup at the email service")) + ". Nothing is sent until then.");
    }
    function contactHelp() {
      return mail.ready ? (site.ecommerce && st.forms ? "Form entries and order notices are sent here." : (st.forms ? "Form entries are sent here." : (site.ecommerce ? "Order notices are sent here." : "Used for notices about this site."))) : "Used for notices once email is set up. Until then nothing is sent to this address.";
    }

    var form = FW.trackForm(document.getElementById("mail-form"), {
      read: function () { return { provider: provider, from: FW.val("e-from"), reply_to: FW.val("e-reply"), resend_api_key: FW.val("e-key"), contact_email: FW.val("e-contact") }; },
      check: function (v) {
        if (v.contact_email && !FW.isEmail(v.contact_email)) return "Check your address for notices";
        if (v.provider === "none") return "";
        if (!FW.isEmail(addressOf(v.from))) return "Enter the sender address, for example Shop <orders@example.com>";
        if (v.reply_to && !FW.isEmail(v.reply_to)) return "Check the reply-to address";
        if (v.provider === "resend" && v.resend_api_key && !/^re_[A-Za-z0-9_]+$/.test(v.resend_api_key)) return "A Resend API key starts with re_";
        return v.provider === "resend" && !mail.has_key && !v.resend_api_key ? "Paste the Resend API key" : "";
      },
      send: function (patch, v) {
        var chain = Promise.resolve();
        if (patch.contact_email !== undefined) chain = api("/sites/" + site.id, { method: "PUT", body: { settings: { contact_email: v.contact_email || null } } });
        if (Object.keys(patch).some(function (k) { return k !== "contact_email"; })) {
          chain = chain.then(function () {
            var body = { provider: v.provider, from: v.from, reply_to: v.reply_to };
            if (v.provider === "resend" && v.resend_api_key) body.resend_api_key = v.resend_api_key;
            return api("/sites/" + site.id + "/email", { method: "PUT", body: body });
          });
        }
        return chain.then(FW.refreshSite);
      },
      after: function () {
        site = FW.state.site; mail = site.email || {}; st = site.settings || {};
        document.getElementById("e-key").value = "";
        if (mail.has_key) document.getElementById("e-key").placeholder = "Saved. Paste a new key to replace it";
        document.getElementById("mail-state").innerHTML = stateNote();
        document.getElementById("mail-contact-help").textContent = contactHelp();
        document.getElementById("mail-test").hidden = !mail.ready;
        if (mail.ready && !FW.val("e-to")) document.getElementById("e-to").value = st.contact_email || "";
        form.rebase();
        toast("Saved. Publish to apply it to the live site.");
      }
    });
  }));
})(window.FW);
</script>
@endverbatim
