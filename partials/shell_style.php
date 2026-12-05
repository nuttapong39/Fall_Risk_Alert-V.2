<?php /* ธีมใหม่ของโครงหน้า — โหลดต่อท้าย CSS เดิมใน header.php */ ?>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root { --sw: 232px; --page-bg: #f5f6f8; }
body { font-family: "IBM Plex Sans Thai", "Kanit", system-ui, sans-serif; font-weight: 400; }
.lu { flex: none; vertical-align: -0.2em; }
.card { color: var(--text); }
html[data-theme="dark"] .btn-outline-secondary { color: var(--text); border-color: var(--border); }
html[data-iconcolor] .nav-ic .lu { color: var(--icon-color); }

/* เมนูข้าง */
.brand-logo-ic { background: var(--blue); }
.nav-group-head, .nav-section-label { letter-spacing: 0; text-transform: none; font-size: .74rem; color: var(--muted); }
.nav-group-head { padding: 12px 10px 4px; }
a.nav-item { border-left: 0; padding: 7px 10px; font-size: .88rem; margin-bottom: 1px; }
.nav-ic { width: 20px; height: 20px; background: none; border-radius: 0; color: inherit; }
a.nav-item.active, a.nav-item.active:hover { background: var(--blue); color: #fff; }
a.nav-item.active .nav-ic, a.nav-item:hover .nav-ic { background: none; }
html[data-iconcolor] a.nav-item.active .nav-ic .lu { color: #fff; }
html[data-theme="dark"] a.nav-item.active { color: #0f172a; }
.nav-count { margin-left: auto; font-size: .74rem; font-weight: 700; color: var(--muted); }
.nav-count.has-fail { color: var(--red); }
a.nav-item.active .nav-count { color: inherit; }
a.nav-item.logout-item, a.nav-item.logout-item .nav-ic { color: var(--muted); background: none; }
a.nav-item.logout-item:hover, a.nav-item.logout-item:hover .nav-ic { color: #b91c1c; }

/* ชี้เมาส์แล้วเมนูนูนขึ้น ขอบและไอคอนใช้สีประจำโมดูล */
a.nav-item { border: 1px solid transparent; padding: 6px 9px; position: relative; transition: transform .15s ease, box-shadow .15s ease, background .15s, border-color .15s; }
a.nav-item:hover { z-index: 1; transform: translateY(-2px) scale(1.035); background: var(--card-bg); color: var(--text); font-weight: 600;
  border-color: var(--nav-accent, var(--blue)); box-shadow: 0 6px 14px -4px rgba(15,23,42,.28), 0 2px 4px rgba(15,23,42,.12); }
a.nav-item:hover .nav-ic .lu { color: var(--nav-accent, var(--blue)); }
a.nav-item.active:hover { border-color: var(--blue); color: #fff; }
a.nav-item.active:hover .nav-ic .lu { color: #fff; }
html[data-theme="dark"] a.nav-item.active:hover { color: #0f172a; }
html[data-theme="dark"] a.nav-item.active:hover .nav-ic .lu { color: #0f172a; }
html[data-theme="dark"] a.nav-item:hover { box-shadow: 0 6px 14px -4px rgba(0,0,0,.7); }
/* เว้นขอบให้เงาและส่วนที่ขยายไม่โดน overflow ของกลุ่มเมนูตัด */
.nav-group-items { margin: 0 -6px; padding: 0 6px; }
.nav-group:not(.collapsed) .nav-group-items { padding-block: 3px; }

/* โมดูลหลัก: พลัดตกหกล้ม — อยู่ใต้หน้าหลัก/แดชบอร์ด ใหญ่กว่าโมดูลอื่น */
a.nav-item.is-main { margin: 10px 0 4px; padding: 12px 10px; gap: 12px; border-radius: 12px; font-size: 1.08rem; font-weight: 700; line-height: 1.3;
  background: color-mix(in srgb, var(--nav-accent) 16%, var(--card-bg)); border: 2px solid var(--nav-accent);
  box-shadow: 0 6px 14px -5px color-mix(in srgb, var(--nav-accent) 65%, transparent); }
a.nav-item.is-main .nav-ic { width: 42px; height: 42px; border-radius: 11px; background: var(--nav-accent); }
html a.nav-item.is-main .nav-ic .lu { color: #fff; }
a.nav-item.is-main:hover { transform: translateY(-3px) scale(1.04); font-weight: 700; border-color: var(--nav-accent);
  background: color-mix(in srgb, var(--nav-accent) 24%, var(--card-bg));
  box-shadow: 0 12px 22px -6px color-mix(in srgb, var(--nav-accent) 70%, transparent); }
html a.nav-item.is-main.active, a.nav-item.is-main.active:hover, html[data-theme="dark"] a.nav-item.is-main.active:hover { background: #047857; border-color: #047857; color: #fff; }
a.nav-item.is-main.active .nav-ic { background: rgba(255,255,255,.2); }
.nav-main-tag { display: block; width: max-content; margin-top: 3px; font-size: .64rem; font-weight: 700; line-height: 1.6; padding: 0 8px; border-radius: 999px; background: #047857; color: #fff; }
a.nav-item.is-main.active .nav-main-tag { background: #fff; color: #047857; }
@media (prefers-reduced-motion: reduce) { a.nav-item, a.nav-item:hover { transition: none; transform: none; } }

/* ลายพื้นหลัง: SVG ลายน้ำเดิมของระบบ (assets/flex_icons) ใช้เป็น mask เพื่อเปลี่ยนสีได้ */
#ckh-content { position: relative; z-index: 0; }
/* ระหว่างเปิดโมดัลต้องเลิกสร้าง stacking context ไม่งั้นโมดัลในเนื้อหาจะอยู่ใต้ฉากหลังและกดไม่ได้ */
/* หัวหน้าเพจ: ไอคอนในกล่องสี (หน้าคิวและหน้าอื่นใช้ร่วมกัน) */
.q-tile { width:42px; height:42px; border-radius:11px; display:grid; place-items:center; background:var(--q-accent, var(--blue)); color:#fff; flex:none; }
.q-h1 { display: flex; align-items: center; gap: 12px; }
body.modal-open #ckh-content { z-index: auto; }
html[data-theme="dark"] .modal-content { background: var(--card-bg); color: var(--text); }
html[data-theme="dark"] .modal-content :is(.form-control,.form-select) { background-color: var(--input-bg); color: var(--text); border-color: var(--border); }
html[data-theme="dark"] .modal-content :is(.form-text,.text-muted) { color: var(--muted) !important; }
.page-art { position: fixed; inset: var(--th) 0 0 var(--sw); z-index: -1; pointer-events: none; overflow: hidden; }
.page-art i { position: absolute; -webkit-mask: var(--art) center / contain no-repeat; mask: var(--art) center / contain no-repeat; }
html[data-theme="dark"] .page-art { opacity: .6; }
html:not([data-theme="dark"]) .card, html:not([data-theme="dark"]) .kpi-card { background-color: rgba(255,255,255,.9); }
@media (max-width: 991.98px) { .page-art { left: 0; } }
@media print { .page-art { display: none; } }
</style>
