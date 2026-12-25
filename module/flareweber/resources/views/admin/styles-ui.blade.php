@verbatim
<style>
.sr { position: absolute !important; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0; }
.stack.tight { gap: 9px; }
.help { margin-top: 6px; font: 400 12px/1.45 var(--font); color: var(--muted); overflow-wrap: anywhere; }
.err { color: var(--red-tx); font: 500 13px/1.4 var(--font); }
.err:not(:empty) { margin: 0 0 12px; }
.err:not(:empty)::before { content: "Problem: "; font-weight: 600; }
textarea.plain { font: 400 14px/1.5 var(--font); min-height: 84px; }
.field:last-child { margin-bottom: 0; }
.btn-row.wrap { flex-wrap: wrap; } .btn-row.wrap .btn { flex: 1 1 130px; }
.btn.danger-fill { background: var(--red-tx); border-color: var(--red-tx); color: #fff; }
.btn.green { background: #24804f; border-color: #24804f; color: #fff; }
.btn.auto { flex: 0 0 auto; }
.spin-dark.sm { width: 14px; height: 14px; }
.plain-btn { border: 0; background: none; padding: 0; font: inherit; color: inherit; text-align: left; min-width: 0; }
.li .plain-btn { min-height: 44px; }
.li .t.wrap2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
.li.unread { background: #f5faff; }
.li.unread .t { font-weight: 700; }
.pill.navy .sr { position: static !important; }

.note { padding: 13px 14px; border-radius: 14px; border: 1px solid #b9dcff; background: #f3f9ff; font: 400 12.5px/1.55 var(--font); color: var(--text-2); }
.note b { display: block; font-weight: 600; font-size: 13px; color: var(--text); }
.note.warn { border-color: var(--orange-bd); background: var(--orange-bg); }
.note.error { border-color: var(--red-bd); background: var(--red-bg); }
.note ul { margin: 6px 0 0 18px; padding: 0; }
.note.strong { border-width: 2px; }

.check { display: flex; align-items: flex-start; gap: 11px; padding: 11px 0; min-height: 44px; font: 500 14px/1.4 var(--font); cursor: pointer; }
.check input { width: 20px; height: 20px; margin: 1px 0 0; accent-color: var(--link); flex: none; }
.check small { display: block; font: 400 12px/1.45 var(--font); color: var(--muted); }
.check input:disabled ~ span { color: var(--muted); }
.choice { display: flex; align-items: flex-start; gap: 11px; padding: 13px 14px; border: 1px solid var(--border); border-radius: 14px; background: var(--card); cursor: pointer; }
.choice + .choice { margin-top: 9px; }
.choice:has(input:checked) { border-color: var(--link); box-shadow: 0 0 0 1px var(--link); }
.choice input { width: 20px; height: 20px; margin: 0; accent-color: var(--link); flex: none; }
.choice b { display: block; font: 600 14px/1.4 var(--font); }
.choice span span { display: block; font: 400 12px/1.5 var(--font); color: var(--muted); }

/* search and sort above lists */
.tools { display: flex; gap: 9px; margin-bottom: 12px; flex-wrap: wrap; }
.tools input[type=search] { flex: 1 1 190px; width: auto; min-width: 0; }
.tools select { flex: 1 1 120px; width: auto; min-width: 0; text-overflow: ellipsis; }
@media (max-width: 519px) { .tools.stacked input[type=search] { flex: 1 1 100%; } .tools.stacked .btn { flex: 1 1 0; } }
body.dark #toast { background: #24324a; border: 1px solid var(--d-border); }
body.dark #toast.error { background: var(--red-tx); }
.tpl .name { line-height: 1.35; }
.tpl-mark:not(:empty) { margin-left: 6px; font: 500 11px/1 var(--font); color: #0f56b3; }
.lbl.mt16 { margin-top: 16px; }
.pick-list { max-height: 46vh; overflow: auto; border: 1px solid var(--border); border-radius: 14px; padding: 2px 14px; margin: 12px 0; }
.pick-list .check + .check { border-top: 1px solid var(--line); }

/* reorder */
.sort-ctl { display: inline-flex; align-items: center; gap: 5px; flex: none; }
.arrow { width: 8px; height: 8px; border-top: 2px solid currentColor; border-left: 2px solid currentColor; display: inline-block; }
.arrow.up { transform: translateY(2px) rotate(45deg); } .arrow.down { transform: translateY(-2px) rotate(225deg); }
.arrow.earlier { transform: translateX(2px) rotate(-45deg); } .arrow.later { transform: translateX(-2px) rotate(135deg); }
.grip { width: 32px; height: 44px; display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; touch-action: none; cursor: grab; }
.grip i { width: 14px; height: 2px; border-radius: 2px; background: var(--dim); }
.dragging { opacity: .65; outline: 2px solid var(--primary); outline-offset: -2px; border-radius: 12px; position: relative; z-index: 2; }
.sort-group .sort-group { margin-left: 14px; border-left: 2px solid var(--border); }
.sort-group .sort-group:empty { display: none; }
.sort-row .t { font: 600 13.5px/1.3 var(--font); } .sort-row .s { font: 400 11.5px/1.4 var(--mono); color: var(--muted); }
.sort-row .t.wrap2 { overflow-wrap: anywhere; }
.sort-row { display: flex; align-items: center; gap: 8px; padding: 8px 12px 8px 15px; min-height: 58px; border-bottom: 1px solid var(--line); }
.card.list > .sort-group > :last-child > .sort-row:last-child { border-bottom: 0; }

/* rich text */
.rt { border: 1px solid var(--border); border-radius: var(--r-sm); background: #fff; }
.rt:focus-within { border-color: var(--primary); }
.rt-bar { position: sticky; top: 58px; z-index: 5; display: flex; gap: 1px; padding: 3px; background: var(--card); border-bottom: 1px solid var(--border); border-radius: 12px 12px 0 0; overflow-x: auto; scrollbar-width: none; }
.rt-bar::-webkit-scrollbar { display: none; }
.rt-bar button { flex: 0 0 auto; min-width: 42px; height: 44px; border: 0; border-radius: 10px; background: none; color: var(--text-2); font: 600 13.5px/1 var(--font); display: inline-flex; align-items: center; justify-content: center; }
.rt-bar button b { font-size: 16px; } .rt-bar button i { font-family: Georgia, serif; font-size: 17px; }
.rt-bar button[aria-pressed=true] { background: #e3f1ff; color: #0f56b3; box-shadow: inset 0 -2px 0 #0f56b3; }
.rt-bar button:focus-visible { outline-offset: -2px; }
.rt-area { min-height: 160px; padding: 14px; font: 400 15px/1.65 var(--font); outline: none; overflow-wrap: anywhere; }
.rt-area.blank::before { content: attr(data-placeholder); color: var(--muted); float: left; height: 0; pointer-events: none; }
.rt-area > * + * { margin-top: .8em; }
.rt-area h2 { font: 600 1.35em/1.3 var(--font); } .rt-area h3 { font: 600 1.13em/1.35 var(--font); }
.rt-area ul, .rt-area ol { padding-left: 1.5em; }
.rt-area blockquote { margin-left: 0; margin-right: 0; border-left: 3px solid var(--primary); padding-left: 14px; color: var(--text-2); }
.rt-area img { max-width: 100%; height: auto; border-radius: 10px; cursor: pointer; }
.rt-area a { text-decoration: underline; }

/* distraction-free post editor */
.writer { max-width: 680px; margin: 0 auto; padding-bottom: 70px; }
.writer-title { width: 100%; border: 0 !important; outline: 0 !important; background: none; padding: 4px 0 12px; min-height: 0; height: auto; font: 600 26px/1.25 var(--font) !important; letter-spacing: -.4px; resize: none; overflow: hidden; color: var(--text); display: block; }
.rt.full { border: 0; background: none; }
.rt.full .rt-area { padding: 8px 0; min-height: 50vh; font-size: 16px; }
.rt.full .rt-bar { position: fixed; top: auto; left: 0; right: 0; bottom: var(--kb); border-top: 1px solid var(--border); border-bottom: 0; border-radius: 0; padding: 5px 10px max(5px, env(safe-area-inset-bottom)); justify-content: safe center; }
@media (min-width: 760px) { .rt.full .rt-bar { left: 50%; right: auto; transform: translateX(-50%); bottom: calc(14px + var(--kb)); border: 1px solid var(--border); border-radius: 14px; padding: 5px; box-shadow: 0 8px 24px rgba(15,23,42,.12); } }
body.writing { background: #fff; }
.cover { position: relative; border-radius: 14px; overflow: hidden; background: var(--bg); }
.cover img { width: 100%; max-height: 260px; object-fit: cover; display: block; }

/* photo grid in the product editor */
.photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(136px, 1fr)); gap: 10px; }
/* soft buttons sit directly on the page here, where their own grey would vanish */
.empty .btn.soft, .tools .btn.soft { background: #fff; border-color: var(--border); }
.two-up + .field, .two-up + .two-up { margin-top: 14px; }

/* at the top while a dialog or a full screen task is open: its buttons stay free */
body.locked #toast, body.dark #toast { bottom: auto; top: calc(12px + env(safe-area-inset-top)); }
.sheet h3 + form, .sheet h3 + .chips { margin-top: 12px; }
#mi-page-box, #mi-url-box, #save-problem:not(:empty), .slug-warn:not(:empty) { margin-bottom: 14px; }

.photo { position: relative; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; background: #fff; }
.photo img { width: 100%; aspect-ratio: 1; object-fit: cover; display: block; background: var(--bg); }
.photo .bar { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px; padding: 4px; }
.photo .bar .btn.icon { width: 100%; }
.photo .grip { grid-column: 1 / -1; order: 1; width: 100%; height: 26px; }
.photo .sort-ctl { display: contents; }
.photo .main-tag { position: absolute; margin: 8px; }

/* variants: cards on phones, table on wide screens */
.vtable { width: 100%; border-collapse: collapse; font-size: 13px; }
.vtable th { text-align: left; font: 500 11px/1.2 var(--font); color: var(--muted); padding: 0 8px 8px 0; text-transform: uppercase; letter-spacing: .04em; }
.vtable td { padding: 6px 8px 6px 0; vertical-align: middle; }
.vtable input { height: 44px; }
.vtable td:first-child, .vtable th[scope=row] { font: 600 13.5px/1.3 var(--font); color: var(--text); text-transform: none; letter-spacing: 0; padding-bottom: 6px; }
@media (max-width: 700px) {
  .vtable thead { display: none; }
  .vtable tr { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; padding: 12px 0; border-top: 1px solid var(--border); }
  .vtable th[scope=row] { grid-column: 1 / -1; padding: 0; } .vtable td { padding: 0; }
  .vtable td::before { content: attr(data-label); display: block; font: 500 11px/1 var(--font); color: var(--muted); margin-bottom: 5px; }
  .vtable td.span2 { grid-column: 1 / -1; }
}
.tags { display: flex; flex-wrap: wrap; gap: 7px; }
.tag { display: inline-flex; align-items: center; background: var(--bg); border-radius: 10px; padding-left: 11px; font: 500 13px/1.2 var(--font); overflow-wrap: anywhere; }
.tag button { width: 40px; height: 44px; border: 0; background: none; color: var(--text-2); font-size: 17px; border-radius: 10px; }

/* save bar pinned under long forms */
.savebar { position: sticky; bottom: 0; z-index: 8; margin: 0 -16px -16px; padding: 12px 16px max(12px, env(safe-area-inset-bottom)); background: var(--bg); border-top: 1px solid var(--border); display: flex; gap: 10px; align-items: center; }
.savebar .state { flex: 1; min-width: 0; font: 500 12.5px/1.35 var(--font); color: var(--muted); }
body:not(.no-nav) .savebar { bottom: calc(var(--nav-h) - 1px); }

/* media picker and upload queue */
.media-tile.on { box-shadow: 0 0 0 2px var(--link); border-color: var(--link); }
.media-tile { position: relative; }
.media-tile .flag { position: absolute; top: 6px; left: 6px; }
.queue-row { padding: 11px 15px; border-bottom: 1px solid var(--line); }
.queue-row:last-child { border-bottom: 0; }
.bar-track { height: 5px; border-radius: 99px; background: var(--bg); margin: 7px 0; overflow: hidden; }
.bar-track i { display: block; height: 5px; width: 0; background: var(--primary); border-radius: 99px; transition: width .2s; }

/* order totals, addresses */
.totals { background: #f8fafc; padding: 12px 15px; font-size: 13px; }
.totals div { display: flex; justify-content: space-between; gap: 12px; padding: 3px 0; color: var(--text-2); }
.totals .sum { font: 600 15px/1.4 var(--font); color: var(--text); padding-top: 7px; }
.address { font: 400 14px/1.6 var(--font); color: var(--text-2); white-space: pre-line; overflow-wrap: anywhere; }
.message { white-space: pre-wrap; overflow-wrap: anywhere; font: 400 14px/1.6 var(--font); }

.tpl .art.shot { padding: 0; height: 120px; }
.tpl .art.shot img { width: 100%; height: 100%; object-fit: cover; object-position: top; }
.tpl { width: 100%; }
.nav-badge { position: absolute; top: 2px; left: calc(50% + 6px); min-width: 17px; height: 17px; padding: 0 5px; border-radius: 99px; background: var(--red-tx); color: #fff; font: 600 10px/17px var(--font); text-align: center; }
#nav a { position: relative; min-height: 48px; }
.dk-card ol.dk-how { margin: 0 0 16px 18px; padding: 0; font: 400 13.5px/1.6 var(--font); color: var(--d-text); }
.dk-card ol.dk-how a { color: #8ec7ff; text-decoration: underline; }
.doors { display: grid; grid-template-columns: repeat(4, 1fr); gap: 9px; }
.door { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 9px; min-height: 84px; padding: 12px 4px; border: 1px solid var(--border); border-radius: 14px; background: var(--card); color: var(--text); font: 600 12.5px/1.2 var(--font); text-align: center; }
.door svg { width: 22px; height: 22px; color: var(--link); }
@media (hover: hover) { .door:hover { border-color: var(--primary); } }
.crumb-err { color: var(--red-tx); font: 500 12px/1.4 var(--font); margin-top: 6px; }
</style>
@endverbatim
