/*
 * FlareWeber storefront: search page (/search/) and the theme's search boxes.
 *
 * /fw/search.json holds {t: title, u: path, d: excerpt, x: text, k: kind,
 * p: price in cents, i: image}. Matching runs in the browser.
 */
(function () {
  "use strict";

  var FW = window.FWStore;
  var LIMIT = 50;
  var indexRequest = null;

  /** Lower case without accents, same length as the input so offsets still fit. */
  FW.fold = function (value) {
    var text = String(value == null ? "" : value).normalize("NFC");
    if (/^[\x00-\x7f]*$/.test(text)) return text.toLowerCase();
    var out = "";
    for (var i = 0; i < text.length; i++) out += text.charAt(i).normalize("NFD").charAt(0).toLowerCase().charAt(0);
    return out;
  };

  FW.searchWords = function (query) {
    return FW.fold(query).split(/[\s,.;:!?"()]+/).filter(function (word, i, all) { return word && all.indexOf(word) === i; });
  };

  function startsWord(text, at) {
    return at === 0 || !/[a-z0-9\u00c0-\uffff]/.test(text.charAt(at - 1));
  }

  /** Best score of a word in a text: whole word, start of a word, inside a word. */
  function wordScore(text, word, whole, start, inside) {
    var best = 0;
    for (var at = text.indexOf(word); at >= 0; at = text.indexOf(word, at + 1)) {
      if (startsWord(text, at)) {
        var end = at + word.length;
        if (end === text.length || !/[a-z0-9\u00c0-\uffff]/.test(text.charAt(end))) return whole;
        best = start;
      } else if (!best) {
        best = inside;
      }
    }
    return best;
  }

  /** Entries that contain every word, best match first. */
  FW.rankSearch = function (entries, query) {
    var words = FW.searchWords(query);
    if (!words.length) return [];
    var phrase = words.join(" ");
    var found = [];
    entries.forEach(function (entry, order) {
      var folded = entry._f || (entry._f = { t: FW.fold(entry.t), d: FW.fold(entry.d), x: FW.fold(entry.x) });
      var score = 0;
      for (var i = 0; i < words.length; i++) {
        var hit = wordScore(folded.t, words[i], 30, 20, 8) + wordScore(folded.d, words[i], 6, 4, 2) + wordScore(folded.x, words[i], 3, 2, 1);
        if (!hit) return;
        score += hit;
      }
      if (folded.t === phrase) score += 60;
      else if (folded.t.indexOf(phrase) === 0) score += words.length > 1 ? 30 : 8;
      else if (words.length > 1 && folded.t.indexOf(phrase) > 0) score += 20;
      else if (words.length > 1 && (folded.d + " " + folded.x).indexOf(phrase) >= 0) score += 5;
      found.push({ entry: entry, score: score, order: order });
    });
    found.sort(function (a, b) { return b.score - a.score || a.order - b.order; });
    return found.map(function (f) { return f.entry; });
  };

  /** Part of the text around the first match, when the excerpt has none. */
  FW.searchSnippet = function (entry, words) {
    var excerpt = String(entry.d || "").normalize("NFC");
    var folded = FW.fold(excerpt);
    if (words.some(function (w) { return folded.indexOf(w) >= 0; })) return excerpt;
    var text = String(entry.x || "").normalize("NFC");
    var foldedText = FW.fold(text);
    var at = words.map(function (w) { return foldedText.indexOf(w); }).filter(function (i) { return i >= 0; }).sort(function (a, b) { return a - b; })[0];
    if (at === undefined) return excerpt;
    var from = at < 60 ? 0 : text.indexOf(" ", at - 60) + 1;
    if (from > at) from = at;
    var to = text.length <= from + 160 ? text.length : text.lastIndexOf(" ", from + 160);
    if (to <= at) to = Math.min(text.length, from + 160);
    return (from > 0 ? "... " : "") + text.slice(from, to) + (to < text.length ? " ..." : "");
  };

  /** Escaped HTML with the words marked. */
  FW.highlight = function (value, words) {
    var text = String(value || "").normalize("NFC");
    var folded = FW.fold(text);
    var html = "";
    var at = 0;
    while (at < text.length) {
      var next = -1;
      var length = 0;
      for (var i = 0; i < words.length; i++) {
        var found = folded.indexOf(words[i], at);
        if (found >= 0 && (next < 0 || found < next || (found === next && words[i].length > length))) {
          next = found;
          length = words[i].length;
        }
      }
      if (next < 0) break;
      html += FW.esc(text.slice(at, next)) + "<mark>" + FW.esc(text.slice(next, next + length)) + "</mark>";
      at = next + length;
    }
    return html + FW.esc(text.slice(at));
  };

  FW.loadSearchIndex = function () {
    if (!indexRequest) {
      indexRequest = window.fetch("/fw/search.json", { credentials: "same-origin" }).then(function (response) {
        if (!response.ok) throw new Error("search index: " + response.status);
        return response.json();
      }).then(function (entries) { return Array.isArray(entries) ? entries : []; });
      indexRequest.catch(function () { indexRequest = null; });
    }
    return indexRequest;
  };

  /* ---------- page ---------- */

  function resultHtml(entry, words) {
    var url = FW.safeUrl(entry.u);
    if (!url) return "";
    var image = FW.safeUrl(entry.i);
    var price = entry.k === "product" && entry.p != null ? FW.money(entry.p) : "";
    return '<li><a class="fw-result" href="' + FW.esc(url) + '">' +
      (image ? '<img class="fw-thumb" src="' + FW.esc(image) + '" alt="" loading="lazy">' : "") +
      '<span style="min-width:0"><span class="fw-result-title">' + FW.highlight(entry.t || entry.u, words) + "</span>" +
      (price ? "<span>" + FW.esc(price) + "</span>" : "") +
      '<span class="fw-result-text">' + FW.highlight(FW.searchSnippet(entry, words), words) + "</span></span></a></li>";
  }

  FW.initSearchPage = function () {
    var holder = document.getElementById("fw-search");
    if (!holder) return;
    var root = FW.element('<div class="fw-ui fw-page"><form class="fw-searchbar" role="search">' +
      '<label class="fw-sr" for="fw-search-input">Search this site</label>' +
      '<input class="fw-input" id="fw-search-input" type="search" name="q" autocomplete="off" enterkeyhint="search" maxlength="200" placeholder="Search">' +
      '<button type="submit" class="fw-btn">Search</button></form>' +
      '<p class="fw-muted" role="status" data-status></p><ul class="fw-results" data-results></ul></div>');
    holder.textContent = "";
    holder.appendChild(root);
    var input = root.querySelector("#fw-search-input");
    var status = root.querySelector("[data-status]");
    var results = root.querySelector("[data-results]");
    var timer = 0;

    function run() {
      window.clearTimeout(timer);
      var query = input.value.trim();
      var words = FW.searchWords(query);
      window.history.replaceState(null, "", window.location.pathname + (query ? "?q=" + encodeURIComponent(query) : ""));
      if (!words.length) {
        status.textContent = "";
        results.innerHTML = "";
        return;
      }
      FW.loadSearchIndex().then(function (entries) {
        if (input.value.trim() !== query) return;
        var found = FW.rankSearch(entries, query);
        status.textContent = !found.length ? "Nothing found for \u201c" + query + "\u201d. Try fewer or different words."
          : found.length > LIMIT ? "Showing the first " + LIMIT + " of " + found.length + " results."
          : found.length + (found.length === 1 ? " result" : " results");
        results.innerHTML = found.slice(0, LIMIT).map(function (entry) { return resultHtml(entry, words); }).join("");
      }).catch(function () {
        status.textContent = "Search is not available right now. Please try again later.";
      });
    }

    root.querySelector("form").addEventListener("submit", function (event) {
      event.preventDefault();
      run();
    });
    input.addEventListener("input", function () {
      window.clearTimeout(timer);
      timer = window.setTimeout(run, 200);
    });
    input.value = FW.param("q") || FW.param("keywords") || "";
    if (input.value) run();
    else input.focus();
  };

  /* ---------- search boxes of the theme ---------- */

  function go(value) {
    var query = String(value || "").trim();
    window.location.assign("/search/" + (query ? "?q=" + encodeURIComponent(query) : ""));
  }

  FW.initSearchBoxes = function () {
    FW.all(".mw-search, .module-search, [data-type='search']").forEach(function (box) {
      if (box.parentElement.closest(".mw-search, .module-search, [data-type='search']")) return;
      var input = box.querySelector("input[type='text'], input[type='search'], input:not([type])");
      if (!input) return;
      // The inline handlers call Microweber's own script, which is not published.
      ["oninput", "onkeyup", "onkeydown", "onpaste", "onchange", "onfocus", "onblur"].forEach(function (name) {
        input.removeAttribute(name);
        input[name] = null;
      });
      input.setAttribute("enterkeyhint", "search");
      if (!input.getAttribute("aria-label") && !(input.labels && input.labels.length)) input.setAttribute("aria-label", "Search");
      input.addEventListener("keydown", function (event) {
        if (event.key !== "Enter" || event.isComposing) return;
        event.preventDefault();
        go(input.value);
      });
      box.addEventListener("click", function (event) {
        var button = event.target.closest("button, a, input[type='submit'], input[type='button']");
        if (!button || !box.contains(button)) return;
        event.preventDefault();
        go(input.value);
      });
    });

    document.addEventListener("submit", function (event) {
      var form = event.target;
      if (event.defaultPrevented || !form.matches || !form.matches("form[action]")) return;
      var target = new URL(form.getAttribute("action"), window.location.href);
      if (target.origin !== window.location.origin || !/^\/search\/?$/.test(target.pathname)) return;
      var input = form.querySelector("[name='q'], [name='keywords'], input[type='search'], input[type='text']");
      if (!input) return;
      event.preventDefault();
      go(input.value);
    });
  };
})();
