@verbatim
<style>
/* ---------- the editor ---------- */
body.fwb-on #hdr, body.fwb-on #nav { display: none; }
body.fwb-on { padding: 0; }
body.fwb-on main { max-width: none; padding: 0; }
.fwb { position: fixed; inset: 0 0 var(--kb); z-index: 5; display: flex; flex-direction: column; background: #dfe6ee; }
.fwb svg.s-svg, .sheet svg.s-svg, .fwb-hello svg.s-svg { width: 18px; height: 18px; flex: none; }
.fwb-top { display: flex; align-items: center; gap: 8px; padding: 8px 12px; padding-top: max(8px, env(safe-area-inset-top)); background: var(--card); border-bottom: 1px solid var(--border); }
.fwb-top .btn { height: 40px; padding: 0 14px; font-size: 13.5px; }
.fwb-top .btn.icon { padding: 0; }
.fwb-title { display: flex; align-items: center; gap: 9px; min-width: 0; height: 40px; padding: 0 10px; border: 0; border-radius: 10px; background: none; color: var(--text); font: 600 14.5px/1 var(--font); }
.fwb-title b { font-weight: 600; line-height: 1.4; }
.fwb-title .chev-down { flex: none; }
b.fwb-title { display: block; line-height: 40px; }
button.fwb-title:hover { background: var(--bg); }
.fwb-state { font: 500 12px/1.3 var(--font); color: var(--muted); white-space: nowrap; }
.fwb-state.bad { color: var(--red-tx); }
.fwb-state button { border: 0; background: none; color: inherit; text-decoration: underline; padding: 12px 2px; }
.fwb-devices { display: flex; gap: 2px; padding: 2px; border-radius: 12px; background: var(--bg); margin: 0 4px; }
.fwb-devices .btn { height: 36px; border-color: transparent; background: none; }
.fwb-devices .btn[aria-pressed=true] { background: var(--card); color: var(--link); box-shadow: 0 1px 3px rgba(15,23,42,.16); }
.fwb-mid { flex: 1; min-height: 0; display: flex; position: relative; }
.fwb-stage { flex: 1; min-width: 0; overflow: hidden; position: relative; }
.fwb-stage iframe { display: block; border: 0; background: #fff; transform-origin: 0 0; }
.fwb-stage.phone { display: flex; justify-content: center; }
.fwb-stage.phone iframe { flex: none; box-shadow: 0 0 0 1px var(--border), 0 12px 40px rgba(15,23,42,.14); }
.fwb-peek { overflow: auto; background: #fff; }
.fwb-low { display: none; }

.fwb-side { width: 372px; flex: none; display: flex; flex-direction: column; background: var(--card); border-left: 1px solid var(--border); min-height: 0; }
.fwb-sidehead { display: flex; align-items: center; gap: 8px; min-height: 56px; padding: 8px 16px; border-bottom: 1px solid var(--border); }
.fwb-sidehead h2 { font: 600 15px/1.35 var(--font); }
.fwb-sidehead .btn.icon:first-child { margin-left: -6px; }
.fwb-close { border-color: transparent; }
.fwb-sidebody { flex: 1; overflow: auto; overscroll-behavior: contain; padding: 16px 16px max(28px, env(safe-area-inset-bottom)); }
@media (min-width: 900px) { .fwb-side:not(.fixed) .fwb-close { display: none; } }
@media (max-width: 899px) {
  .fwb-hide, .fwb-devices { display: none; }
  .fwb-top { gap: 5px; padding-left: 8px; padding-right: 8px; }
  .fwb-top .btn.primary { margin-left: 4px; }
  .fwb-low { display: flex; background: var(--card); border-top: 1px solid var(--border); padding: 4px 4px max(4px, env(safe-area-inset-bottom)); }
  .fwb-low button { flex: 1; min-height: 50px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; border: 0; border-radius: 12px; background: none; color: var(--text-2); font: 500 11px/1 var(--font); }
  .fwb-low button:first-child { color: var(--link); font-weight: 600; }
  .fwb-side:not(.fixed) { position: absolute; inset: auto 0 0; width: auto; height: 62%; border: 0; border-radius: 18px 18px 0 0; box-shadow: 0 -10px 40px rgba(15,23,42,.24); transform: translateY(105%); visibility: hidden; transition: transform .2s ease-out, visibility 0s .2s; z-index: 3; }
  .fwb-side.open { transform: none; visibility: visible; transition: transform .2s ease-out; }
  .fwb-mid:has(.fwb-side.fixed) { flex-direction: column; }
  .fwb-side.fixed { width: auto; max-height: 42%; border-left: 0; border-top: 1px solid var(--border); }
}
@media (max-width: 430px) { .fwb-state:not(.bad) { display: none; } }
@media (prefers-reduced-motion: reduce) { .fwb-side { transition: none !important; } }
.fwb-undo { position: absolute; left: 50%; bottom: 78px; transform: translateX(-50%); display: flex; align-items: center; gap: 6px; padding: 4px 6px 4px 16px; border-radius: 12px; background: var(--navy); color: #fff; font: 500 13.5px/1.3 var(--font); box-shadow: 0 8px 24px rgba(15,23,42,.3); z-index: 4; white-space: nowrap; }
.fwb-undo button { height: 44px; padding: 0 12px; border: 0; background: none; color: #8ec7ff; font-weight: 600; }
.fwb-real { position: absolute; inset: 0; z-index: 9; display: flex; flex-direction: column; background: #dfe6ee; }

/* ---------- panel ---------- */
.fwb-tips { padding: 14px 16px; margin-bottom: 14px; border-radius: 14px; background: #edf6ff; font: 400 13px/1.55 var(--font); color: var(--text-2); }
.fwb-tips b { color: var(--text); font-weight: 600; font-size: 14px; }
.fwb-tips ol { margin: 6px 0 12px; padding-left: 19px; }
.fwb-list { border: 1px solid var(--border); border-radius: 14px; overflow: hidden; }
.fwb-row { display: flex; align-items: center; gap: 4px; padding: 6px 8px 6px 14px; background: var(--card); border-bottom: 1px solid var(--line); }
.fwb-row:last-child { border-bottom: 0; }
.fwb-row .t, .fwb-row .s { display: block; }
.fwb-row .plain-btn { min-height: 44px; }
.fwb-row .t { font: 600 13.5px/1.35 var(--font); } .fwb-row .s { font: 400 12px/1.35 var(--font); color: var(--muted); }
.fwb-check { margin-top: 18px; padding: 12px 14px; border-radius: 14px; background: var(--orange-bg); border: 1px solid var(--orange-bd); font: 400 13px/1.4 var(--font); }
.fwb-check b { font-weight: 600; }
.fwb-check button { display: flex; gap: 9px; align-items: center; width: 100%; min-height: 44px; padding: 6px 0; border: 0; border-top: 1px solid var(--orange-bd); background: none; color: var(--orange-tx); text-align: left; font: inherit; }
.fwb-check b + button { margin-top: 8px; }
.fwb-list-plain { margin: 0 0 16px 18px; padding: 0; font: 400 13.5px/1.6 var(--font); color: var(--text-2); }
.fwb-tabs, .fwb-seg { display: flex; gap: 3px; padding: 3px; border-radius: 12px; background: var(--bg); }
.fwb-tabs { margin-bottom: 16px; }
.fwb-tabs button, .fwb-seg button { flex: 1 1 auto; min-height: 40px; padding: 4px 7px; border: 0; border-radius: 10px; background: none; color: var(--text-2); font: 500 12.5px/1.2 var(--font); }
.fwb-seg { flex-wrap: wrap; }
.fwb-tabs button[aria-selected=true], .fwb-seg button[aria-pressed=true] { background: var(--card); color: var(--text); font-weight: 600; box-shadow: 0 1px 3px rgba(15,23,42,.18); }
.fwb-img { display: flex; gap: 12px; align-items: center; }
.fwb-img > div { display: flex; flex-wrap: wrap; gap: 6px; }
.fwb-imgbtn { width: 88px; height: 66px; flex: none; padding: 0; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; background: var(--bg); color: var(--dim); display: grid; place-items: center; }
.fwb-imgbtn img { width: 100%; height: 100%; object-fit: cover; }
.fwb-more { margin-top: 8px; } .field > .fwb-more + * { margin-top: 10px; }
.fwb-more summary { display: inline-block; padding: 11px 0; font: 500 13px/1.3 var(--font); color: var(--link); cursor: pointer; }
.fwb-more[open] summary { margin-bottom: 6px; }
.fwb-spots { display: grid; grid-template-columns: repeat(3, 44px); gap: 4px; }
.fwb-spots button { height: 34px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg); position: relative; }
.fwb-spots button::after { content: ""; position: absolute; inset: 0; margin: auto; width: 8px; height: 8px; border-radius: 9px; background: var(--dim); }
.fwb-spots button[aria-pressed=true] { background: var(--primary); border-color: var(--primary); }
.fwb-spots button[aria-pressed=true]::after { background: #fff; }
.fwb-items { display: flex; flex-direction: column; gap: 7px; margin-bottom: 9px; }
.fwb-item { border: 1px solid var(--border); border-radius: 12px; background: var(--card); }
.fwb-item > summary { display: flex; align-items: center; gap: 10px; min-height: 46px; padding: 4px 13px; cursor: pointer; list-style: none; font: 500 13.5px/1.35 var(--font); }
.fwb-item > summary::-webkit-details-marker { display: none; }
.fwb-item > summary::after { content: ""; width: 7px; height: 7px; flex: none; border-right: 1.5px solid var(--dim); border-bottom: 1.5px solid var(--dim); transform: rotate(45deg); margin-top: -3px; }
.fwb-item[open] > summary::after { transform: rotate(225deg); margin-top: 3px; }
.fwb-item > summary img { width: 34px; height: 34px; border-radius: 8px; object-fit: cover; flex: none; }
.fwb-item > div { padding: 12px 13px; border-top: 1px solid var(--line); }
.fwb-itemend { display: flex; align-items: center; justify-content: space-between; margin-top: 14px; padding-top: 10px; border-top: 1px solid var(--line); }
.fwb-goes { display: flex; align-items: center; gap: 9px; width: 100%; min-height: 44px; padding: 8px 13px; border: 1px dashed #cbd5e1; border-radius: 12px; background: none; color: var(--text-2); font: 500 13px/1.35 var(--font); text-align: left; overflow-wrap: anywhere; }
.fwb-goes.lost { border-color: var(--orange); color: var(--orange-tx); background: var(--orange-bg); }
.fwb-link input + .fwb-goes { margin-top: 7px; }
.fwb-iconbtn { width: 100%; justify-content: flex-start; font-weight: 500; }
.fwb-rich { border: 1px solid var(--border); border-radius: 12px; }
.fwb-richbar { display: flex; gap: 1px; padding: 3px; border-bottom: 1px solid var(--border); }
.fwb-richbar button { width: 40px; height: 40px; display: grid; place-items: center; border: 0; border-radius: 9px; background: none; color: var(--text-2); }
.fwb-richbar button:hover { background: var(--bg); }
.fwb-richarea { padding: 12px 14px; min-height: 110px; outline: 0; font: 400 14px/1.6 var(--font); overflow-wrap: anywhere; }
.fwb-rich:focus-within { border-color: var(--primary); }
.fwb-richarea > * + * { margin-top: .7em; } .fwb-richarea ul, .fwb-richarea ol { padding-left: 1.4em; } .fwb-richarea h3, .fwb-richarea h2 { font: 600 1.1em/1.35 var(--font); }
.fwb-tones { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
.fwb-tones button { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 0; border: 0; background: none; font: 500 11.5px/1.2 var(--font); color: var(--text-2); }
.fwb-tones i { display: grid; place-items: center; width: 100%; height: 44px; border: 1px solid var(--border); border-radius: 11px; font: 600 14px/1 var(--font); }
.fwb-tones button[aria-pressed=true] i { box-shadow: 0 0 0 2px var(--card), 0 0 0 4px var(--primary); }

/* ---------- design ---------- */
.fwb-mood { margin: 16px 0 8px; font: 500 12.5px/1 var(--font); color: var(--muted); }
.fwb-pals { display: grid; grid-template-columns: repeat(auto-fill, minmax(74px, 1fr)); gap: 10px 8px; }
.fwb-pals button { padding: 0; border: 0; background: none; font: 500 11.5px/1.3 var(--font); color: var(--text-2); }
.fwb-pals i { display: flex; align-items: center; justify-content: center; height: 46px; margin-bottom: 5px; border: 1px solid var(--border); border-radius: 11px; }
.fwb-pals u { width: 20px; height: 20px; border-radius: 99px; margin: 0 -2.5px; }
.fwb-pals button[aria-pressed=true] i { box-shadow: 0 0 0 2px var(--card), 0 0 0 4px var(--primary); }
.fwb-pals button[aria-pressed=true] { color: var(--text); font-weight: 600; }
.fwb-colors { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 9px; }
.fwb-colors label { display: flex; align-items: center; gap: 10px; padding: 8px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; font: 400 12.5px/1.3 var(--font); min-width: 0; }
.fwb-colors b { display: block; font-weight: 600; } .fwb-colors small { font-size: 11px; color: var(--muted); }
.fwb-colors input { appearance: none; width: 34px; height: 34px; padding: 0; border: 1px solid var(--border); border-radius: 9px; background: none; flex: none; overflow: hidden; cursor: pointer; }
.fwb-colors input::-webkit-color-swatch-wrapper { padding: 0; } .fwb-colors input::-webkit-color-swatch { border: 0; } .fwb-colors input::-moz-color-swatch { border: 0; }
.fwb-fonts { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 16px; }
.fwb-fonts button { padding: 12px; border: 1px solid var(--border); border-radius: 12px; background: var(--card); color: var(--text); text-align: left; min-width: 0; overflow: hidden; }
.fwb-fonts b { display: block; font-size: 17px; line-height: 1.2; } .fwb-fonts span { display: block; margin-top: 5px; font-size: 12px; line-height: 1.35; color: var(--text-2); }
.fwb-fonts button[aria-pressed=true] { border-color: var(--primary); box-shadow: 0 0 0 1px var(--primary); }
.fwb-net { display: flex; align-items: center; gap: 11px; margin-bottom: 8px; color: var(--text-2); }
.fwb-side input[type=range] { width: 100%; height: 44px; accent-color: var(--primary); }

/* ---------- pickers and galleries ---------- */
.sheet.full { max-width: 1120px; height: 92vh; height: 92dvh; max-height: none; }
.sheet.full .sheet-x { position: sticky; top: -2px; right: auto; display: block; margin: -14px -8px -30px auto; z-index: 4; }
.fwb-hid { margin-top: 12px; } .fwb-hid summary { padding: 12px 2px; font: 500 13px/1.3 var(--font); color: var(--text-2); cursor: pointer; }
.chips.scroll { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; margin-inline: -16px; padding-inline: 16px; padding-block: 5px; margin-block: -5px 9px; }
.chips.scroll::-webkit-scrollbar { display: none; }
.chips.scroll .chip { flex: none; }
.fwb-photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(136px, 1fr)); gap: 8px; }
@media (min-width: 760px) { .fwb-photos { grid-template-columns: repeat(auto-fill, minmax(176px, 1fr)); } }
.fwb-photo { position: relative; padding: 0; border: 0; border-radius: 12px; overflow: hidden; background: var(--bg); aspect-ratio: 4/3; }
.fwb-photo img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .25s; }
@media (hover: hover) { .fwb-photo:hover img { transform: scale(1.04); } }
.fwb-photo.busy img { opacity: .35; }
.fwb-photo.on { box-shadow: 0 0 0 3px var(--primary); }
.fwb-photo i { position: absolute; top: 7px; right: 7px; width: 26px; height: 26px; border-radius: 99px; background: var(--primary); color: #fff; display: grid; place-items: center; }
.fwb-photo i svg.s-svg { width: 15px; height: 15px; }
.fwb-pickend { position: sticky; bottom: -20px; padding: 12px 0; margin-bottom: -20px; background: var(--card); }
.fwb-icons { display: grid; grid-template-columns: repeat(auto-fill, minmax(52px, 1fr)); gap: 6px; }
.fwb-icons button { aspect-ratio: 1; display: grid; place-items: center; border: 1px solid transparent; border-radius: 12px; background: var(--bg); color: var(--text); }
.sheet .fwb-icons svg.s-svg { width: 24px; height: 24px; }
.fwb-icons button:hover { background: #e3f1ff; } .fwb-icons button[aria-pressed=true] { border-color: var(--primary); background: #e3f1ff; }
.fwb-own { margin: 8px 0 18px; } .fwb-own .tools { margin: 0; } .fwb-own input { flex: 1; width: auto; min-width: 0; }
.li .icon-box + .grow .t, .li .icon-box + .grow .s { display: block; }
.fwb-galhead { position: sticky; top: -8px; z-index: 3; margin: 0 -16px 14px; padding: 6px 16px 1px; background: var(--card); box-shadow: 0 1px 0 var(--border); }
.fwb-galhead input { margin: 6px 0 12px; }
.fwb-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 18px 16px; align-items: start; }
.fwb-cards.tall { grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr)); }
.fwb-card { padding: 0; border: 0; background: none; text-align: left; color: var(--text); min-width: 0; }
.fwb-card b { display: block; margin-top: 9px; font: 600 14px/1.35 var(--font); } .fwb-card small { display: block; margin-top: 2px; font: 400 12.5px/1.45 var(--font); color: var(--muted); }
.fwb-thumb { display: block; width: 100%; min-height: 90px; overflow: hidden; border: 1px solid var(--border); border-radius: 14px; background: var(--bg); transition: border-color .15s, box-shadow .15s; }
.tall .fwb-thumb { height: 300px; background: #fff; }
.fwb-card:hover .fwb-thumb, .fwb-card:focus-visible .fwb-thumb { border-color: var(--primary); box-shadow: 0 0 0 1px var(--primary), 0 10px 26px rgba(15,23,42,.12); }

@media (max-width: 519px) { .tall:not(.sites) .fwb-thumb { height: 200px; } }

/* ---------- starting a site ---------- */
body.roomy main, body.roomy #hdr { max-width: 1240px; }
.fwb-hello { max-width: 620px; margin: 14px 0 22px; }
.fwb-hello h1 { font: 600 26px/1.25 var(--font); letter-spacing: -.4px; margin-bottom: 12px; }
.fwb-hello h2 { font: 600 19px/1.3 var(--font); } .fwb-hello h1 ~ h2 { margin-top: 30px; }
.fwb-hello p { margin-top: 5px; font: 400 14px/1.55 var(--font); color: var(--text-2); }
.fwb-hello input { height: 54px; font-size: 17px; }
.sites .fwb-thumb { height: 380px; }
.fwb-cards.sites { grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 24px 18px; }
</style>
@endverbatim
