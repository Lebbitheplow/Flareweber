@verbatim
<script>
window.FW = (function () {
  "use strict";

  var boot = JSON.parse(document.getElementById("fw-bootstrap").textContent || "{}");
  var BASE = boot.base || "/flareweber";
  var API = boot.api || "/flareweber/api";
  var app = document.getElementById("app");
  var toastEl = document.getElementById("toast");
  var nav = document.getElementById("nav");
  var H = {};
  ["back", "avatar", "title", "chev", "sub", "pill", "pill-text", "right"].forEach(function (k) { H[k] = document.getElementById("hdr-" + k); });

  var FW = {
    boot: null, cfg: boot, routes: [], actions: {}, seq: 0,
    LOW_STOCK: 3, // same threshold as ProductRepository::LOW_STOCK_THRESHOLD
    state: { sites: [], site: null, cf: null, ready: false, from: null }
  };

  /* ---------- text helpers ---------- */

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function csrf() { return document.querySelector('meta[name="csrf-token"]').content; }
  function initials(name) {
    var parts = String(name || "").trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return "FW";
    return (parts[0][0] + (parts[1] ? parts[1][0] : (parts[0][1] || ""))).toUpperCase();
  }
  /* Dates arrive as ISO strings or as SQLite "YYYY-MM-DD HH:MM:SS" in UTC. */
  function date(v) {
    if (typeof v === "string" && /^\d{4}-\d\d-\d\d \d\d:\d\d/.test(v)) v = v.replace(" ", "T") + (/(Z|[+-]\d\d:?\d\d)$/.test(v) ? "" : "Z");
    return new Date(v);
  }
  function ago(iso) {
    if (!iso) return "never";
    var t = date(iso).getTime();
    if (isNaN(t)) return String(iso);
    var s = (Date.now() - t) / 1000;
    if (s < 45) return "just now";
    if (s < 90) return "1 min ago";
    if (s < 3600) return Math.round(s / 60) + " min ago";
    if (s < 7200) return "1 hour ago";
    if (s < 86400) return Math.round(s / 3600) + " hours ago";
    if (s < 172800) return "yesterday";
    if (s < 86400 * 14) return Math.round(s / 86400) + " days ago";
    return new Date(t).toLocaleDateString();
  }
  function when(iso) {
    if (!iso) return "";
    var d = date(iso);
    if (isNaN(d.getTime())) return String(iso);
    var pad = function (n) { return (n < 10 ? "0" : "") + n; };
    var time = pad(d.getHours()) + ":" + pad(d.getMinutes());
    var today = new Date(); today.setHours(0, 0, 0, 0);
    var diff = (today.getTime() - new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime()) / 86400000;
    if (diff === 0) return "Today " + time;
    if (diff === 1) return "Yesterday " + time;
    if (diff < 7) return ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"][d.getDay()] + " " + time;
    return d.toLocaleDateString() + " " + time;
  }
  function money(cents, currency) {
    var n = (Number(cents) || 0) / 100;
    return price(n, currency);
  }
  function price(n, currency) {
    n = Number(n) || 0;
    try { return new Intl.NumberFormat(undefined, { style: "currency", currency: currency || "USD" }).format(n); }
    catch (e) { return (currency || "") + " " + n.toFixed(2); }
  }
  function bytes(n) {
    n = Number(n) || 0;
    if (n < 1024) return n + " B";
    if (n < 1048576) return Math.round(n / 1024) + " KB";
    if (n < 1073741824) return (n / 1048576).toFixed(1) + " MB";
    return (n / 1073741824).toFixed(2) + " GB";
  }
  function hostOf(url) {
    try { return new URL(url).host; } catch (e) { return String(url || ""); }
  }

  /* ---------- toast ---------- */

  // Screen readers get the text through two always-present live regions; the
  // visible toast itself is hidden from them so nothing is read twice.
  function say(msg, urgent) {
    var el = document.getElementById(urgent ? "say-now" : "say");
    el.textContent = "";
    setTimeout(function () { el.textContent = msg; }, 30);
  }
  function toast(msg, isError) {
    say(msg, isError);
    toastEl.textContent = (isError ? "Problem: " : "") + msg;
    toastEl.className = "show" + (isError ? " error" : "");
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { toastEl.className = ""; }, isError ? 6000 : 3200);
  }

  /* ---------- API ---------- */

  function urlFor(path) { return path.indexOf("/api/") === 0 ? API + path.slice(4) : BASE + path; }
  var ERRORS = {
    connect_cloudflare_first: "Connect a Cloudflare account for this site first", stripe_not_connected: "Connect Stripe for this site first", not_found: "This item no longer exists",
    no_database: "The site has no database yet. Publish it first.", deployment_in_progress: "A build is already running", validation_failed: "Some of the values are not valid"
  };
  function errorFrom(status, data) {
    var msg = data.message || data.error || (status === 413 ? "That file is larger than this server accepts" : "Request failed (" + status + ")");
    if (status === 419) msg = "Your session expired. Reload the page and try again.";
    if (data.errors && typeof data.errors === "object") {
      var first = Object.keys(data.errors)[0];
      if (first && data.errors[first]) msg = Array.isArray(data.errors[first]) ? data.errors[first][0] : data.errors[first];
    }
    // Errors without a message only carry a code such as connect_cloudflare_first.
    if (/^[a-z]+(_[a-z]+)*$/.test(msg)) msg = ERRORS[msg] || msg.charAt(0).toUpperCase() + msg.slice(1).replace(/_/g, " ");
    var err = new Error(typeof msg === "string" ? msg : JSON.stringify(msg));
    err.status = status; err.data = data; err.code = data.error;
    return err;
  }
  function api(path, options) {
    options = options || {};
    var url = urlFor(path);
    var headers = { "Accept": "application/json", "X-CSRF-TOKEN": csrf(), "X-Requested-With": "XMLHttpRequest" };
    var body;
    if (options.form) { body = options.form; }
    else if (options.body !== undefined) { headers["Content-Type"] = "application/json"; body = JSON.stringify(options.body); }
    return fetch(url, { method: options.method || "GET", headers: headers, body: body, credentials: "same-origin" }).then(function (res) {
      if (res.status === 401) {
        window.location.href = "/admin/login";
        return new Promise(function () {});
      }
      // A login page served with status 200 must never look like a successful save.
      if (res.ok && (res.headers.get("Content-Type") || "").indexOf("text/html") === 0) throw new Error("The server sent an unexpected page. Reload and sign in again.");
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) {
          throw errorFrom(res.status, data);
        }
        if (data && typeof data === "object" && !Array.isArray(data)) data._status = res.status;
        return data;
      });
    });
  }

  /* Starts an OAuth round-trip that completes in the system browser, then
     polls the handoff token the backend parked the result under. */
  function oauthHandoff(startUrl, onDone, anchor) {
    document.querySelectorAll(".oauth-status").forEach(function (el) { el.remove(); });
    var statusLine = document.createElement("div");
    statusLine.className = "sub oauth-status";
    statusLine.style.marginTop = "8px";
    (anchor && anchor.parentNode ? anchor.parentNode : app).appendChild(statusLine);

    var finished = false, timer = null, token = null, unsubscribe = null;
    var deadline = Date.now() + 5 * 60 * 1000;
    function setStatus(html) { statusLine.innerHTML = html; }
    function finish(data, isError) {
      if (finished) return;
      finished = true;
      if (timer) clearInterval(timer);
      if (unsubscribe) unsubscribe();
      statusLine.remove();
      onDone(data, isError);
    }
    function poll() {
      if (finished) return;
      if (Date.now() > deadline) { finish({ status: "error", message: "Connection timed out. Try again." }, true); return; }
      fetch(BASE + "/handoff/" + encodeURIComponent(token) + "/status", {
        headers: { "Accept": "application/json", "X-CSRF-TOKEN": csrf() }, credentials: "same-origin"
      }).then(function (res) {
        if (res.status === 401) { window.location.href = "/admin/login"; return null; }
        return res.json().catch(function () { return {}; }).then(function (data) {
          if (res.status === 404 || data.status === "expired") { finish({ status: "error", message: "Connection timed out. Try again." }, true); return null; }
          if (data.status === "pending") return null;
          data.handoff = data.handoff || token;
          finish(data, data.status === "error");
        });
      }).catch(function () { /* transient network error: keep polling */ });
    }

    api(startUrl).then(function (r) {
      if (!r.url || !r.handoff) {
        if (r.url) { window.location.href = r.url; return null; }
        finish({ status: "error", message: "No connection URL was returned" }, true);
        return null;
      }
      token = r.handoff;
      setStatus("Waiting for your browser to finish connecting...");
      // The desktop shell pings us the moment the OS hands the OAuth callback back to the app.
      if (window.flareweber && window.flareweber.onOauthLink) unsubscribe = window.flareweber.onOauthLink(function () { poll(); });
      var win = window.open(r.url, "_blank");
      // In the desktop shell window.open is intercepted (returns null) because the system browser opens the link.
      if (!win && !(window.flareweber && window.flareweber.onOauthLink)) {
        setStatus('The connection window was blocked. <a href="' + esc(r.url) + '" target="_blank" rel="noopener">Open it here</a> to continue.');
      }
      timer = setInterval(poll, 1500);
    }).catch(function (e) {
      if (e && e.code === "oauth_not_configured") finish({ status: "error", message: "OAuth is not configured on this install. Use an API token instead." }, true);
      else finish({ status: "error", message: (e && e.message) || "Could not start the connection" }, true);
    });
  }

  /* ---------- view, header, nav ---------- */

  function view(html, actions) {
    FW.actions = actions || {};
    app.innerHTML = html;
    var tab = app.querySelector(".tabs .on");
    if (tab) tab.parentNode.scrollLeft = tab.offsetLeft - (tab.parentNode.clientWidth - tab.offsetWidth) / 2;
    window.scrollTo(0, 0);
    if (document.activeElement === document.body || !document.activeElement) app.focus({ preventScroll: true });
  }
  // Returns a check that turns false once the user moved to another screen.
  function alive() { var seq = FW.seq; return function () { return seq === FW.seq; }; }
  // Shows the spinner, then draws the screen unless the user already left it.
  function load(promise, draw, dark) {
    var here = alive();
    loading(dark);
    return promise.then(function (r) { if (here()) draw(r); }).catch(function (e) {
      if (!e || e.status === undefined) console.error(e);
      if (here()) errorView(e, location.hash);
    });
  }
  function loading(dark) {
    view(dark ? '<div class="dk"><div class="empty" style="color:#9ba9be"><span class="spin"></span></div></div>' : '<div class="empty"><span class="spin-dark"></span></div>');
  }
  function errorView(e, retryHash) {
    view('<div class="empty"><b>Something went wrong</b>' + esc(e && e.message ? e.message : e) +
      (retryHash ? '<br><a class="btn soft" href="' + esc(retryHash) + '" data-act="retry">Try again</a>' : "") + "</div>",
      { retry: function () { render(); } });
  }
  function screen(o) {
    o = o || {};
    document.body.className = (o.dark ? "dark" : "") + (o.nav === false || o.dark ? " no-nav" : "");
    nav.hidden = !!(o.dark || o.nav === false);
    var site = FW.state.site;
    H.back.hidden = !o.back;
    if (o.back) H.back.setAttribute("href", typeof o.back === "string" ? o.back : "#/home");
    H.avatar.hidden = !o.avatar;
    if (o.avatar) H.avatar.textContent = initials(site ? site.name : "FW");
    H.title.textContent = o.title || "FlareWeber";
    H.chev.hidden = !o.switcher;
    H.title.parentNode.className = "hdr-title-row" + (o.switcher ? " switcher" : "");
    H.title.parentNode.onclick = o.switcher ? function () { FW.state.from = location.hash; go("#/sites"); } : null;
    H.sub.hidden = !o.sub;
    H.sub.textContent = o.sub || "";
    H.right.innerHTML = o.right || "";
    document.getElementById("nav-shop").hidden = !(site && site.ecommerce);
    nav.querySelectorAll("a").forEach(function (a) { var on = a.getAttribute("data-nav") === o.tab; a.className = on ? "on" : ""; if (on) a.setAttribute("aria-current", "page"); else a.removeAttribute("aria-current"); });
    updatePill();
    setBadge(FW.state.unread || 0);
  }
  function setSub(text) { H.sub.hidden = !text; H.sub.textContent = text || ""; }
  function setBadge(n) {
    FW.state.unread = Number(n) || 0;
    var el = document.getElementById("nav-badge");
    el.hidden = !FW.state.unread;
    el.innerHTML = FW.state.unread ? (FW.state.unread > 99 ? "99+" : FW.state.unread) + '<span class="sr"> unread messages</span>' : "";
  }
  function updatePill() {
    var d = FW.deploy.current;
    H.pill.hidden = !d || document.body.classList.contains("dark");
    if (d) {
      H["pill-text"].textContent = d.dep.environment === "preview" ? "Preview build" : "Deploying";
      H.pill.setAttribute("href", "#/publish/build/" + d.dep.id);
    }
  }

  /* ---------- action delegation ---------- */

  function delegate(root, getMap) {
    root.addEventListener("click", function (e) {
      var el = e.target.closest("[data-act]");
      if (!el || !root.contains(el)) return;
      var fn = getMap()[el.getAttribute("data-act")];
      if (!fn) return;
      if (el.tagName === "A" && !el.hasAttribute("data-follow")) e.preventDefault();
      fn(el, e);
    });
    root.addEventListener("change", function (e) {
      var el = e.target.closest("[data-change]");
      if (!el) return;
      var fn = getMap()[el.getAttribute("data-change")];
      if (fn) fn(el, e);
    });
    root.addEventListener("input", function (e) {
      var el = e.target.closest("[data-input]");
      if (!el) return;
      var fn = getMap()[el.getAttribute("data-input")];
      if (fn) fn(el, e);
    });
    root.addEventListener("submit", function (e) {
      var el = e.target.closest("[data-form]");
      if (!el) return;
      e.preventDefault();
      var fn = getMap()[el.getAttribute("data-form")];
      if (fn) fn(el, e);
    });
  }
  function screenActions() { return FW.actions; }
  delegate(app, screenActions);
  delegate(H.right, screenActions);

  /* ---------- state ---------- */

  function loadSites() {
    return api("/sites").then(function (sites) {
      sites = Array.isArray(sites) ? sites : [];
      FW.state.sites = sites;
      var wanted = Number(localStorage.getItem("fw.site") || 0);
      var site = null;
      sites.forEach(function (s) { if (s.id === wanted) site = s; });
      FW.state.site = site || sites[0] || null;
      if (FW.state.site) localStorage.setItem("fw.site", FW.state.site.id);
      return sites;
    });
  }
  function loadCloudflare() {
    return api("/cloudflare/status").then(function (st) {
      st = st || {};
      if (st.oauth_available === undefined) st.oauth_available = !!boot.cloudflare_oauth_available;
      FW.state.cf = st;
      return st;
    }).catch(function () { FW.state.cf = { connected: false, oauth_available: !!boot.cloudflare_oauth_available }; return FW.state.cf; });
  }
  function selectSite(id) {
    var found = null;
    FW.state.sites.forEach(function (s) { if (String(s.id) === String(id)) found = s; });
    if (found) { FW.state.site = found; localStorage.setItem("fw.site", found.id); }
    return found;
  }
  function refreshSite() {
    var s = FW.state.site;
    if (!s) return Promise.resolve(null);
    return api("/sites/" + s.id).then(function (fresh) {
      FW.state.sites = FW.state.sites.map(function (x) { return x.id === fresh.id ? fresh : x; });
      FW.state.site = fresh;
      return fresh;
    });
  }

  /* ---------- router ---------- */

  function route(re, fn) { FW.routes.push([re, fn]); }
  function go(hash) { if (location.hash === hash) render(); else location.hash = hash; }
  function requireSite(fn) {
    return function (m) {
      if (FW.state.site) return fn(m, FW.state.site);
      go("#/new"); // building comes first, Cloudflare is asked for when publishing
    };
  }
  /* Screens with unsaved work set FW.guard = {dirty(), save() -> Promise, auto}.
     With auto the work is saved silently; the user is only asked when that fails. */
  var shown = "";
  function mayLeave() {
    var g = FW.guard;
    if (!g || !g.dirty()) return Promise.resolve(true);
    return (g.auto ? g.save().then(function () { return !g.dirty(); }, function () { return false; }) : Promise.resolve(false)).then(function (ok) {
      return ok || FW.askLeave(g);
    }).then(function (ok) { if (ok) FW.guard = null; return ok; });
  }
  function onHash() {
    var target = location.hash;
    if (FW.guard && FW.guard.dirty() && target !== shown) {
      history.replaceState(null, "", shown);
      mayLeave().then(function (ok) { if (ok) go(target); });
      return;
    }
    render();
  }
  function leaveTo(url) {
    url = FW.safeUrl(url);
    if (!url) { toast("This item has no editor link", true); return; }
    mayLeave().then(function (ok) { if (ok) window.location.href = url; });
  }
  window.addEventListener("beforeunload", function (e) { if (FW.guard && FW.guard.dirty()) { e.preventDefault(); e.returnValue = ""; } });

  function render() {
    if (!FW.state.ready) return;
    FW.seq++;
    FW.guard = null;
    shown = location.hash;
    FW.closeAll();
    document.querySelectorAll(".oauth-status").forEach(function (el) { el.remove(); });
    var hash = location.hash || "#/";
    if (hash === "#/" || hash === "#") { go(FW.state.site ? "#/home" : "#/new"); return; }
    for (var i = 0; i < FW.routes.length; i++) {
      var m = hash.match(FW.routes[i][0]);
      if (m) { FW.routes[i][1](m); return; }
    }
    go("#/");
  }
  window.addEventListener("hashchange", onHash);

  /* ---------- deployment watcher (survives navigation) ---------- */

  FW.deploy = {
    current: null, timer: null, listeners: [],
    start: function (siteId, dep) {
      var self = this;
      this.stop();
      this.current = { siteId: siteId, dep: dep, startedAt: Date.now() };
      updatePill();
      this.emit();
      if (dep.status === "running" || dep.status === "pending" || dep.status === "queued" || !dep.status) this.timer = setInterval(function () { self.poll(); }, 1500);
      else this.finish(dep);
    },
    poll: function () {
      var self = this, c = this.current;
      if (!c) return;
      api("/sites/" + c.siteId + "/deployments/" + c.dep.id).then(function (dep) {
        if (!self.current || self.current.dep.id !== dep.id) return;
        self.current.dep = dep;
        self.emit();
        if (dep.status === "success" || dep.status === "failed" || dep.status === "cancelled") self.finish(dep);
      }).catch(function () { /* keep polling on transient errors */ });
    },
    finish: function (dep) {
      if (this.timer) clearInterval(this.timer);
      this.timer = null;
      this.current = null;
      updatePill();
      if (dep.status === "success") toast(dep.environment === "preview" ? "Preview is ready" : "Published to " + (hostOf(dep.url) || "Cloudflare"));
      else if (dep.status === "cancelled") toast("Build cancelled");
      else toast((dep.environment === "preview" ? "Preview build" : "Deploy") + " failed", true);
      var self = this;
      refreshSite().catch(function () {}).then(function () { self.emit(dep, true); });
    },
    stop: function () { if (this.timer) clearInterval(this.timer); this.timer = null; this.current = null; updatePill(); },
    emit: function (dep, done) {
      var d = dep || (this.current && this.current.dep);
      this.listeners.slice().forEach(function (fn) { fn(d, !!done); });
    },
    onUpdate: function (fn) {
      var self = this;
      this.listeners.push(fn);
      return function () { self.listeners = self.listeners.filter(function (x) { return x !== fn; }); };
    }
  };

  /* ---------- boot ---------- */

  FW.boot = function () {
    Promise.all([loadSites(), loadCloudflare()]).then(function () {
      FW.state.ready = true;
      render();
    }).catch(function (e) {
      FW.state.ready = true;
      screen({ title: "FlareWeber", nav: false });
      errorView(e, location.hash || "#/");
    });
  };

  FW.esc = esc; FW.toast = toast; FW.api = api; FW.oauthHandoff = oauthHandoff;
  FW.ago = ago; FW.when = when; FW.money = money; FW.price = price; FW.bytes = bytes; FW.hostOf = hostOf; FW.initials = initials;
  FW.view = view; FW.loading = loading; FW.error = errorView; FW.screen = screen;
  FW.delegate = delegate; FW.date = date; FW.say = say; FW.urlFor = urlFor; FW.csrf = csrf; FW.errorFrom = errorFrom;
  FW.alive = alive; FW.load = load; FW.setSub = setSub; FW.setBadge = setBadge; FW.leaveTo = leaveTo; FW.mayLeave = mayLeave;
  FW.route = route; FW.go = go; FW.render = render; FW.requireSite = requireSite;
  FW.loadSites = loadSites; FW.loadCloudflare = loadCloudflare; FW.selectSite = selectSite; FW.refreshSite = refreshSite;
  FW.updatePill = updatePill;
  return FW;
})();
</script>
@endverbatim
