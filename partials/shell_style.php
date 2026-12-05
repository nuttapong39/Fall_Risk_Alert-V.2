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

/* ลายพื้นหลัง: SVG ลายน้ำเดิมของระบบ (assets/flex_icons) ใช้เป็น mask เพื่อเปลี่ยนสีได้ */
#ckh-content { position: relative; z-index: 0; }
.page-art { position: fixed; inset: var(--th) 0 0 var(--sw); z-index: -1; pointer-events: none; overflow: hidden; }
.page-art i { position: absolute; -webkit-mask: var(--art) center / contain no-repeat; mask: var(--art) center / contain no-repeat; }
html[data-theme="dark"] .page-art { opacity: .6; }
html:not([data-theme="dark"]) .card, html:not([data-theme="dark"]) .kpi-card { background-color: rgba(255,255,255,.9); }
@media (max-width: 991.98px) { .page-art { left: 0; } }
@media print { .page-art { display: none; } }
</style>
