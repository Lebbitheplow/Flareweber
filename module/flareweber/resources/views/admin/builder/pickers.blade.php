@verbatim
<script>
/* Choosing a photo, an icon or where a link goes. */
(function (FW) {
  "use strict";
  var B = FW.builder, esc = FW.esc, api = FW.api, uid = 0;

  function local(url) { try { var u = new URL(url, location.origin); return u.origin === location.origin ? u.pathname + u.search : u.href; } catch (e) { return url; } }
  function wordsIn(text, q) { text = " " + text.toLowerCase(); return q.split(/\s+/).every(function (w) { return text.indexOf(w) >= 0; }); }

  /* ---------- photos: your own files, the free ones that come along, and a search online ----------
     Resolves {src, alt}, an array with {multiple}, or null. With {library: true} free photos are
     copied into the media library and media rows are returned, for products and posts. */

  var CATS = [["all", "All"], ["food", "Food"], ["cafe", "Café"], ["products", "Products"], ["fashion", "Fashion"], ["beauty", "Beauty"], ["home", "Home"], ["office", "Office"], ["tech", "Tech"], ["trades", "Trades"], ["events", "Events"], ["fitness", "Sports"], ["health", "Health"], ["nature", "Nature"], ["travel", "Travel"], ["pets", "Pets"], ["education", "Learning"], ["textures", "Backgrounds"]];

  B.pickPhoto = function (o) {
    o = o || {};
    return B.load().then(function () { return new Promise(function (resolve) {
      var n = ++uid, tab = o.tab || (o.library ? "mine" : "free"), cat = "all", q = "", mine = null, web = { q: "", list: [], more: false, page: 0, state: "" }, picked = [], timer = null, photos = B.lib().photos;
      var box = function () { return document.getElementById("pp-" + n); };

      FW.sheet('<h3>' + (o.multiple ? "Choose photos" : "Choose a photo") + '</h3><div class="fwb-pick"><div class="tools"><input type="search" data-input="q" placeholder="Search, for example coffee" aria-label="Search photos"><button type="button" class="btn navy" data-act="upload">' + B.icon("upload") + "Upload</button></div>" +
        '<div class="fwb-tabs" role="tablist"><button type="button" role="tab" data-act="tab" data-id="free">Free photos</button><button type="button" role="tab" data-act="tab" data-id="mine">Your photos</button></div></div><div id="pp-up-' + n + '"></div><div id="pp-' + n + '"></div>' +
        (o.multiple ? '<div class="fwb-pickend"><button type="button" class="btn primary block" id="pp-add-' + n + '" data-act="add" disabled>Add</button></div>' : ""), {
        q: function (el) { q = el.value.trim().toLowerCase(); clearTimeout(timer); draw(); if (q.length > 1) timer = setTimeout(function () { search(1); }, 600); },
        tab: function (el) { tab = el.getAttribute("data-id"); draw(); },
        cat: function (el) { cat = el.getAttribute("data-id"); draw(); },
        more: function () { search(web.page + 1); },
        upload: function () {
          FW.media.choose({ images: true, multiple: o.multiple }).then(function (files) {
            if (!files.length) return;
            FW.uploadQueue(files, document.getElementById("pp-up-" + n)).then(function (up) {
              if (!up.length || !box()) return;
              if (!o.multiple) { finish(own(up[0])); return; }
              up.forEach(function (f) { picked.push({ key: "m" + f.id, value: own(f) }); });
              mine = null; tab = "mine"; draw();
            });
          });
        },
        pick: function (el) { choose(el); },
        add: function () { finish(picked.map(function (p) { return p.value; })); }
      }, { stack: true, wide: true, full: true, onClose: function () { clearTimeout(timer); resolve(null); } });

      function finish(v) { resolve(v); FW.closeSheet(); }
      function own(f) { return o.library ? f : { src: local(f.url), alt: "" }; }
      function choose(el) {
        var kind = el.getAttribute("data-kind"), id = el.getAttribute("data-id"), key = kind + id, at = picked.map(function (p) { return p.key; }).indexOf(key);
        if (at >= 0) { picked.splice(at, 1); draw(); return; }
        var value;
        if (kind === "m") value = Promise.resolve(own(mine.filter(function (f) { return String(f.id) === id; })[0]));
        else if (kind === "b" && !o.library) { var p = photos.filter(function (x) { return x.id === id; })[0]; value = Promise.resolve({ src: B.lib().base + "/photos/" + id + ".webp", alt: p.name }); }
        else {
          el.classList.add("busy"); el.disabled = true;
          value = api("/api/builder/photos", { method: "POST", body: kind === "b" ? { bundled: id } : { found: id } }).then(function (f) { return o.library ? f : { src: local(f.url), alt: f.alt || "" }; });
        }
        value.then(function (v) {
          if (!box()) return;
          if (!o.multiple) { finish(v); return; }
          picked.push({ key: key, value: v }); draw();
        }).catch(function (e) { el.classList.remove("busy"); el.disabled = false; FW.toast(e.message, true); });
      }
      function search(page) {
        if (tab !== "free" || !q) return;
        var asked = q;
        if (page === 1) web = { q: q, list: [], more: false, page: 0, state: "" };
        web.state = "busy"; draw();
        api("/api/builder/photos?q=" + encodeURIComponent(asked) + "&page=" + page).then(function (r) {
          if (asked !== q) return;
          web.list = web.list.concat(r.results); web.more = r.more; web.page = page; web.state = ""; draw();
        }).catch(function (e) { if (asked === q) { web.state = e.message; draw(); } });
      }
      function tile(kind, id, src, name) {
        var on = picked.some(function (p) { return p.key === kind + id; });
        return '<button type="button" class="fwb-photo' + (on ? " on" : "") + '" data-act="pick" data-kind="' + kind + '" data-id="' + esc(id) + '" aria-label="' + esc(name) + '" title="' + esc(name) + '"' + (o.multiple ? ' aria-pressed="' + on + '"' : "") + '><img src="' + esc(src) + '" alt="" loading="lazy">' + (on ? "<i>" + B.icon("check") + "</i>" : "") + "</button>";
      }
      function grid(html) { return '<div class="fwb-photos">' + html + "</div>"; }
      function draw() {
        if (!box()) return;
        var sheet = box().closest(".sheet"), focus = document.activeElement && box().contains(document.activeElement) ? document.activeElement.getAttribute("data-id") : null, html;
        sheet.querySelectorAll(".fwb-tabs button").forEach(function (b) { b.setAttribute("aria-selected", b.getAttribute("data-id") === tab ? "true" : "false"); });
        if (tab === "mine") {
          if (!mine) {
            box().innerHTML = '<div class="empty"><span class="spin-dark"></span></div>';
            FW.media.list().then(function (r) { mine = r.filter(FW.media.isImage); if (!mine.length && !o.tab && !picked.length) tab = "free"; draw(); }).catch(function (e) { if (box()) box().innerHTML = FW.empty("Your photos did not load", e.message); });
            return;
          }
          var hits = mine.filter(function (f) { return !q || wordsIn(FW.media.nameOf(f), q); });
          html = hits.length ? grid(hits.slice(0, 200).map(function (f) { return tile("m", f.id, FW.safeUrl(f.url), FW.media.nameOf(f)); }).join("")) : FW.empty(q ? "Nothing matches" : "No photos yet", q ? "Try the free photos, or another word." : "Upload your own, or take one of the free photos.");
        } else {
          var free = photos.filter(function (p) { return q ? wordsIn(p.name + " " + p.category + " " + p.tags.join(" "), q) : cat === "all" || p.category === cat; });
          html = (q ? "" : '<div class="chips scroll">' + CATS.map(function (c) { return '<button type="button" class="chip' + (cat === c[0] ? " on" : "") + '" data-act="cat" data-id="' + c[0] + '" aria-pressed="' + (cat === c[0]) + '">' + c[1] + "</button>"; }).join("") + "</div>") +
            (free.length ? grid(free.map(function (p) { return tile("b", p.id, B.lib().base + "/photos/thumbs/" + p.id + ".webp", p.name); }).join("")) : "");
          if (q) html += '<div class="h3 mt16">More from the internet</div>' + (web.q === q && web.list.length ? grid(web.list.map(function (p) { return tile("w", p.id, p.thumb, p.name); }).join("")) : "") +
            (web.q !== q || web.state === "busy" ? '<div class="empty"><span class="spin-dark"></span></div>' : (web.state ? FW.empty("The search did not work", web.state) : (web.more ? '<button type="button" class="btn soft block mt12" data-act="more">Show more</button>' : (web.list.length ? "" : FW.empty("No photos found", "Try another word, in English."))))) ;
          html += '<div class="help mt12">Free to use on any website, also for business. No credit needed.</div>';
        }
        box().innerHTML = html;
        if (focus !== null) { var again = box().querySelector('[data-id="' + CSS.escape(focus) + '"]'); if (again) again.focus({ preventScroll: true }); }
        var add = document.getElementById("pp-add-" + n);
        if (add) { add.disabled = !picked.length; add.textContent = picked.length ? "Add " + FW.plural(picked.length, "photo") : "Add"; }
      }
      draw();
    }); });
  };

  /* ---------- icons ---------- */

  var USUAL = "star heart check circle-check sparkles sun moon leaf flower-2 trees sprout mountain waves flame droplets snowflake coffee croissant utensils wine cake pizza carrot shopping-bag shopping-cart truck package gift tag credit-card shield-check lock award trophy thumbs-up handshake users user-round baby paw-print dog cat house building-2 store map-pin map compass globe plane car bike clock calendar phone mail message-circle camera image music mic headphones video book-open graduation-cap pencil palette brush scissors hammer wrench paint-roller lightbulb zap rocket target chart-line code laptop smartphone wifi settings search eye smile hand-heart stethoscope dumbbell bed sofa key recycle".split(" ");
  var tags = null;
  B.pickIcon = function (current) {
    return new Promise(function (resolve) {
      var n = ++uid, q = "", icons = B.lib().icons, max = 180;
      FW.sheet('<h3>Choose an icon</h3><div class="tools"><input type="search" data-input="q" placeholder="Search, for example delivery" aria-label="Search icons">' + (current ? '<button type="button" class="btn" data-act="none">No icon</button>' : "") + '</div><div id="pi-' + n + '"></div>', {
        q: function (el) { q = el.value.trim().toLowerCase(); max = 180; draw(); },
        more: function () { max += 300; draw(); },
        none: function () { resolve(""); FW.closeSheet(); },
        pick: function (el) { resolve(el.getAttribute("data-id")); FW.closeSheet(); }
      }, { stack: true, wide: true, onClose: function () { resolve(null); } });
      function draw() {
        var box = document.getElementById("pi-" + n);
        if (!box) return;
        var hits = q ? Object.keys(icons).filter(function (k) { return wordsIn(k.replace(/-/g, " ") + " " + ((tags || {})[k] || ""), q); }).sort(function (a, b) { return (b.indexOf(q) >= 0) - (a.indexOf(q) >= 0) || a.length - b.length; })
          : USUAL.filter(function (k) { return icons[k]; }).concat(Object.keys(icons).filter(function (k) { return USUAL.indexOf(k) < 0; }));
        box.innerHTML = hits.length ? '<div class="fwb-icons">' + hits.slice(0, max).map(function (k) { return '<button type="button" data-act="pick" data-id="' + esc(k) + '" title="' + esc(k.replace(/-/g, " ")) + '" aria-label="' + esc(k.replace(/-/g, " ")) + '"' + (k === current ? ' aria-pressed="true"' : "") + ">" + B.icon(k) + "</button>"; }).join("") + "</div>" + (hits.length > max ? '<button type="button" class="btn soft block mt12" data-act="more">Show more</button>' : "") : FW.empty("Nothing matches", "Try another word, in English.");
      }
      draw();
      if (!tags) fetch(FW.cfg.builder + "/icon-tags.json").then(function (r) { return r.json(); }).then(function (t) { tags = t; if (q) draw(); }).catch(function () { tags = null; });
    });
  };

  /* ---------- links ---------- */

  function flat(tree, depth, out) { (tree || []).forEach(function (p) { out.push({ p: p, depth: depth }); flat(p.children, depth + 1, out); }); return out; }
  B.pages = function () { return FW.content.tree("pages").then(function (t) { return flat(t, 0, []); }); };
  function titleOfPage(slug) { var hit = (B.pageList || []).filter(function (x) { return x.p.slug === slug; })[0]; return hit ? hit.p.title : slug; }
  function nameOf(s) { var d = B.lib().defs[s.type]; return String(s.props.heading || (d && d.name) || "Section"); }

  /* What a link means, in words. */
  B.linkText = function (href) {
    var m = /^page:([\w\/-]*)(#(.+))?$/.exec(href || "");
    if (m) return titleOfPage(m[1]) + (m[3] ? ", " + m[3] : "");
    if (/^#./.test(href)) { var ed = B.ed(), s = ed && ed.doc.sections.filter(function (x) { return "#" + (x.style.anchor || x.id) === href; })[0]; return s ? "“" + nameOf(s) + "” on this page" : href; }
    return String(href || "").replace(/^mailto:/, "").replace(/^tel:/, "").replace(/^https?:\/\//, "").replace(/\/$/, "");
  };
  /* Resolves the address as it is stored, "" for none, null when closed. */
  B.pickLink = function (current, o) {
    o = o || {};
    current = current || "";
    return B.pages().then(function (list) {
      B.pageList = list;
      return new Promise(function (resolve) {
        var ed = B.ed(), sections = ed ? ed.doc.sections.filter(function (s) { return !s.style.hidden; }) : [], shop = B.lib().feeds.products.length;
        var outside = /^(https?:|mailto:|tel:|\/)/.test(current) ? current.replace(/^(mailto|tel):/, "") : "";
        function row(value, icon, title, sub) { return '<button type="button" class="li tap" data-act="pick" data-id="' + esc(value) + '"' + (value === current ? ' aria-current="true"' : "") + "><span class=\"icon-box" + (value === current ? " blue" : "") + '">' + B.icon(icon) + '</span><span class="grow"><span class="t ellip">' + esc(title) + '</span>' + (sub ? '<span class="s ellip">' + esc(sub) + "</span>" : "") + "</span></button>"; }
        FW.sheet('<h3>Where should it go?</h3><form data-form="own" class="fwb-own"><label class="lbl" for="pl-url">Web address, email or phone number</label><div class="tools"><input type="text" id="pl-url" value="' + esc(outside) + '" placeholder="example.com, you@example.com or +1 555 0100" autocapitalize="none" autocomplete="off" spellcheck="false"><button class="btn navy">Use</button></div><div class="err" id="pl-error" role="alert"></div></form>' +
          '<div class="h3">A page of this site</div><div class="card list">' + list.map(function (x) { return row("page:" + x.p.slug, x.p.is_home ? "house" : "file-text", new Array(x.depth + 1).join("  ") + x.p.title, x.p.is_active === false ? "Hidden from visitors" : ""); }).join("") + (shop ? row("/cart/", "shopping-cart", "Shopping cart") : "") + "</div>" +
          (sections.length ? '<div class="h3 mt16">A part of this page</div><div class="card list">' + sections.map(function (s) { return row("#" + (s.style.anchor || s.id), "panel-top", nameOf(s), B.lib().defs[s.type].name); }).join("") + "</div>" : "") +
          (current || o.clear ? '<button type="button" class="btn danger block mt16" data-act="none">Remove the link</button>' : ""), {
          pick: function (el) { resolve(el.getAttribute("data-id")); FW.closeSheet(); },
          none: function () { resolve(""); FW.closeSheet(); },
          own: function () {
            var v = FW.val("pl-url"), phone = v.replace(/[\s().\/-]/g, ""), url = /^\+?\d{5,15}$/.test(phone) ? "tel:" + phone : FW.richText.normalUrl(v);
            if (!v || FWB.safeHref(url, { links: {} }) === "#") { document.getElementById("pl-error").textContent = "That does not look like an address. Try example.com, an email address or a phone number."; return; }
            resolve(url); FW.closeSheet();
          }
        }, { stack: true, onClose: function () { resolve(null); } });
      });
    }).catch(function (e) { FW.toast(e.message, true); return null; });
  };
})(window.FW);
</script>
@endverbatim
