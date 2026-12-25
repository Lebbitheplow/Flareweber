@verbatim
<script>
(function (FW) {
  "use strict";
  var esc = FW.esc;

  /* Reorder controls for one item: buttons for everybody, a grip for pointers. */
  FW.sortButtons = function (id, name, index, count, icons) {
    var up = (icons && icons[0]) || "up", down = (icons && icons[1]) || "down";
    return '<span class="sort-ctl"><button type="button" class="btn icon" data-sort="-1" aria-label="Move ' + esc(name) + ' ' + up + '"' + (index === 0 ? " disabled" : "") + '><span class="arrow ' + up + '"></span></button>' +
      '<button type="button" class="btn icon" data-sort="1" aria-label="Move ' + esc(name) + ' ' + down + '"' + (index === count - 1 ? " disabled" : "") + '><span class="arrow ' + down + '"></span></button>' +
      '<span class="grip" data-grip aria-hidden="true" title="Drag to reorder"><i></i><i></i><i></i></span></span>';
  };

  /* Makes the direct [data-sort-id] children of every [data-sort-group] inside root sortable.
     Calls done(ids, group) after each move. Listens on root, so redrawing its contents is fine. */
  FW.sortable = function (root, done) {
    var drag = null;

    function items(group) { return Array.prototype.filter.call(group.children, function (c) { return c.hasAttribute("data-sort-id"); }); }
    function ids(group) { return items(group).map(function (c) { return c.getAttribute("data-sort-id"); }); }
    function own(item, sel) {
      return Array.prototype.filter.call(item.querySelectorAll(sel), function (x) { return x.closest("[data-sort-id]") === item; })[0] || null;
    }
    function refresh(group) {
      var list = items(group);
      list.forEach(function (it, i) {
        var a = own(it, '[data-sort="-1"]'), b = own(it, '[data-sort="1"]');
        if (a) a.disabled = i === 0;
        if (b) b.disabled = i === list.length - 1;
      });
    }
    function finish(group, item) {
      refresh(group);
      var list = items(group);
      FW.say((item.getAttribute("data-sort-name") || "Item") + " moved to position " + (list.indexOf(item) + 1) + " of " + list.length);
      done(ids(group), group);
    }

    root.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-sort]");
      if (!btn || !root.contains(btn)) return;
      e.stopPropagation();
      var item = btn.closest("[data-sort-id]"), group = item.parentNode, list = items(group);
      var step = Number(btn.getAttribute("data-sort")), other = list[list.indexOf(item) + step];
      if (!other) return;
      group.insertBefore(step < 0 ? item : other, step < 0 ? other : item);
      finish(group, item);
      (btn.disabled ? own(item, '[data-sort="' + (-step) + '"]') : btn).focus();
    });

    root.addEventListener("pointerdown", function (e) {
      var grip = e.target.closest("[data-grip]");
      if (!grip || e.button > 0) return;
      e.preventDefault();
      var item = grip.closest("[data-sort-id]");
      drag = { item: item, group: item.parentNode, before: ids(item.parentNode).join(), pointer: e.pointerId };
      item.classList.add("dragging");
      root.setPointerCapture(e.pointerId); // the grip itself moves in the DOM, which would drop its capture
    });
    root.addEventListener("pointermove", function (e) {
      if (!drag || e.pointerId !== drag.pointer) return;
      var edge = 70;
      if (e.clientY < edge) window.scrollBy(0, -12); else if (e.clientY > window.innerHeight - edge) window.scrollBy(0, 12);
      var over = document.elementFromPoint(e.clientX, e.clientY);
      while (over && over.parentNode !== drag.group) over = over.parentElement;
      if (!over || over === drag.item || !over.hasAttribute("data-sort-id")) return;
      var list = items(drag.group), forward = list.indexOf(over) > list.indexOf(drag.item), r = over.getBoundingClientRect();
      // Swap once the pointer passed the middle, so rows of different height do not flicker.
      var grid = getComputedStyle(drag.group).display === "grid";
      var past = grid ? true : (forward ? e.clientY > r.top + r.height / 2 : e.clientY < r.top + r.height / 2);
      if (past) drag.group.insertBefore(drag.item, forward ? over.nextSibling : over);
    });
    function end() {
      if (!drag) return;
      var d = drag;
      drag = null;
      d.item.classList.remove("dragging");
      if (ids(d.group).join() !== d.before) finish(d.group, d.item);
    }
    root.addEventListener("pointerup", end);
    root.addEventListener("pointercancel", end);
  };
})(window.FW);
</script>
@endverbatim
