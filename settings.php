<?php
require_once __DIR__ . '/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user']) && empty($_SESSION['user_id'])) {
    header('Location: login.php'); exit;
}

require_once __DIR__ . '/config.php';   // โหลด HOSPITAL_SHORT/FULL + UI_ACTION_TOKEN

/* ── บันทึกชื่อโรงพยาบาล (server-side, PRG) ── */
$siteFile = __DIR__ . '/secrets/site_config.json';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_hospital') {
  if (($_POST['token'] ?? '') !== (defined('UI_ACTION_TOKEN') ? UI_ACTION_TOKEN : '')) {
    header('Location: settings.php?saved=err_token'); exit;
  }
  $short = trim($_POST['hospital_short'] ?? '');
  $full  = trim($_POST['hospital_full']  ?? '');
  if ($short === '' || $full === '') {
    header('Location: settings.php?saved=err_empty'); exit;
  }
  if (!is_dir(__DIR__ . '/secrets')) @mkdir(__DIR__ . '/secrets', 0775, true);
  $ok = @file_put_contents($siteFile, json_encode(
    ['hospital_short' => $short, 'hospital_full' => $full, 'updated_at' => date('Y-m-d H:i:s')],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
  header('Location: settings.php?saved=' . ($ok !== false ? 'ok' : 'err_write')); exit;
}
$savedFlag = $_GET['saved'] ?? '';
$curShort  = defined('HOSPITAL_SHORT') ? HOSPITAL_SHORT : 'รพ.เชียงกลาง';
$curFull   = defined('HOSPITAL_FULL')  ? HOSPITAL_FULL  : 'โรงพยาบาลเชียงกลาง · จ.น่าน';

$PAGE_TITLE = 'ตั้งค่าระบบ';
$PAGE_KEY   = 'settings';
$EXTRA_HEAD = <<<'CSS'
<style>
/* ========== Settings Page ========== */
.settings-section {
  background: var(--card-bg);
  border: 1px solid var(--card-border);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: var(--card-shadow);
  margin-bottom: 24px;
  transition: background .25s, border-color .25s;
}
.settings-section-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 18px 24px 14px;
  border-bottom: 1px solid var(--card-border);
}
.settings-section-icon {
  width: 36px; height: 36px;
  border-radius: 10px;
  display: grid; place-items: center;
  font-size: .95rem; color: #fff; flex-shrink: 0;
}
.settings-section-title  { font-weight: 700; font-size: 1rem; color: var(--text); }
.settings-section-desc   { font-size: .82rem; color: var(--muted); margin-top: 1px; }
.settings-section-body   { padding: 22px 24px 24px; }

/* ---- Font size picker ---- */
.fontsize-grid {
  display: flex; gap: 12px; flex-wrap: wrap;
}
.fontsize-btn {
  display: flex; flex-direction: column; align-items: center; gap: 6px;
  padding: 14px 20px;
  border-radius: 12px;
  border: 2px solid var(--card-border);
  background: var(--card-bg);
  cursor: pointer;
  transition: border-color .15s, background .15s, box-shadow .15s;
  min-width: 90px;
  color: var(--text);
}
.fontsize-btn:hover {
  border-color: var(--blue);
  background: var(--blue-50);
}
.fontsize-btn.active {
  border-color: var(--blue);
  background: var(--blue-50);
  box-shadow: 0 0 0 3px var(--blue-100);
}
.fontsize-btn .fs-preview {
  font-weight: 700;
  line-height: 1;
  color: var(--blue);
}
.fontsize-btn .fs-label {
  font-size: .78rem;
  color: var(--muted);
  font-weight: 500;
}
.fontsize-btn .fs-check {
  width: 18px; height: 18px;
  border-radius: 50%;
  background: var(--blue);
  color: #fff;
  display: none;
  place-items: center;
  font-size: .65rem;
}
.fontsize-btn.active .fs-check { display: grid; }

/* ---- Theme grid ---- */
.theme-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
}
@media (max-width: 768px) { .theme-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 480px) { .theme-grid { grid-template-columns: 1fr 1fr; } }

.theme-card {
  border: 2px solid var(--card-border);
  border-radius: 14px;
  overflow: hidden;
  cursor: pointer;
  transition: border-color .15s, box-shadow .15s;
  position: relative;
}
.theme-card:hover { border-color: var(--blue); }
.theme-card.active {
  border-color: var(--blue);
  box-shadow: 0 0 0 3px var(--blue-100);
}
.theme-check {
  position: absolute; top: 8px; right: 8px;
  width: 22px; height: 22px;
  border-radius: 50%;
  background: var(--blue);
  color: #fff;
  display: none;
  place-items: center;
  font-size: .7rem;
  z-index: 2;
  box-shadow: 0 2px 6px rgba(0,0,0,.2);
}
.theme-card.active .theme-check { display: grid; }

/* Mini layout preview */
.theme-preview {
  width: 100%; aspect-ratio: 4/3;
  position: relative; overflow: hidden;
}
/* Light */
.tp-light { background: #f8fafc; }
.tp-light .tp-sidebar { background: #fff; border-right: 1px solid #e2e8f0; }
.tp-light .tp-topbar  { background: #fff; border-bottom: 1px solid #e2e8f0; }
.tp-light .tp-accent  { background: #1d4ed8; }
.tp-light .tp-line    { background: #e2e8f0; }
/* Dark */
.tp-dark { background: #0f172a; }
.tp-dark .tp-sidebar { background: #1e293b; border-right: 1px solid #334155; }
.tp-dark .tp-topbar  { background: #1e293b; border-bottom: 1px solid #334155; }
.tp-dark .tp-accent  { background: #60a5fa; }
.tp-dark .tp-line    { background: #334155; }
/* Pastel */
.tp-pastel { background: #faf5ff; }
.tp-pastel .tp-sidebar { background: #fdf4ff; border-right: 1px solid #e9d5ff; }
.tp-pastel .tp-topbar  { background: #fff; border-bottom: 1px solid #e9d5ff; }
.tp-pastel .tp-accent  { background: #7c3aed; }
.tp-pastel .tp-line    { background: #e9d5ff; }
/* Classic */
.tp-classic { background: #f0fdf4; }
.tp-classic .tp-sidebar { background: #fff; border-right: 1px solid #a7f3d0; }
.tp-classic .tp-topbar  { background: #fff; border-bottom: 1px solid #a7f3d0; }
.tp-classic .tp-accent  { background: #059669; }
.tp-classic .tp-line    { background: #a7f3d0; }

/* Shared preview structure */
.tp-sidebar {
  position: absolute; left: 0; top: 0; bottom: 0;
  width: 28%; display: flex; flex-direction: column; padding: 8px 5px; gap: 3px;
}
.tp-topbar {
  position: absolute; left: 28%; right: 0; top: 0;
  height: 18%; display: flex; align-items: center; padding: 0 8px; gap: 4px;
}
.tp-content {
  position: absolute; left: 28%; right: 0; top: 18%; bottom: 0;
  padding: 8px;
  display: flex; flex-direction: column; gap: 5px;
}
.tp-nav-item {
  height: 8px; border-radius: 3px; opacity: .5;
}
.tp-nav-item.accent { opacity: 1; }
.tp-tb-circle { width: 10px; height: 10px; border-radius: 50%; margin-left: auto; }
.tp-content-row {
  height: 12px; border-radius: 4px; opacity: .35;
}
.tp-content-row.wide { width: 80%; }
.tp-content-row.med  { width: 55%; }
.tp-content-row.sm   { width: 35%; }

.theme-label {
  padding: 10px 12px 12px;
  background: var(--card-bg);
  transition: background .25s;
}
.theme-name { font-weight: 700; font-size: .88rem; color: var(--text); }
.theme-desc { font-size: .75rem; color: var(--muted); }

/* ---- Selected info bar ---- */
.selected-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 18px;
  padding: 12px 16px;
  background: var(--blue-50);
  border: 1px solid var(--blue-100);
  border-radius: 10px;
  font-size: .88rem;
  color: var(--text);
}
.selected-bar .sel-text { display: flex; align-items: center; gap: 8px; }
.sel-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--blue); }

/* ---- Apply button ---- */
.btn-apply {
  background: var(--blue);
  color: #fff; border: none;
  padding: 9px 22px; border-radius: 10px;
  font-weight: 700; font-size: .92rem;
  font-family: inherit;
  cursor: pointer;
  transition: filter .15s, transform .1s;
  display: inline-flex; align-items: center; gap: 8px;
}
.btn-apply:hover  { filter: brightness(1.1); }
.btn-apply:active { transform: scale(.97); }

/* ---- Divider ---- */
.settings-divider {
  height: 1px; background: var(--card-border); margin: 8px 0 20px;
}

/* ========== Icon Color Picker ========== */
.ic-color-row {
  display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;
}
.ic-color-left {
  display: flex; align-items: center; gap: 14px; flex: 1; min-width: 0;
}
.ic-color-swatch {
  width: 52px; height: 52px; border-radius: 14px;
  border: 2px solid var(--card-border);
  flex-shrink: 0; transition: background .2s;
}
.ic-color-input-wrap {
  display: flex; flex-direction: column; gap: 4px;
}
.ic-color-input-wrap label {
  font-size: .78rem; font-weight: 600; color: var(--muted);
}
input[type="color"].ic-color-native {
  width: 52px; height: 36px;
  padding: 2px 3px;
  border: 2px solid var(--card-border);
  border-radius: 8px;
  cursor: pointer;
  background: var(--card-bg);
}
.ic-rgb-badge {
  font-size: .82rem; color: var(--muted); font-family: monospace;
  background: var(--nav-ic-bg); border-radius: 6px;
  padding: 5px 12px; white-space: nowrap;
  border: 1px solid var(--card-border);
}
.btn-ic-reset {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 9px 18px; border-radius: 10px;
  border: 1px solid var(--card-border);
  background: var(--card-bg); color: var(--text);
  font-family: inherit; font-size: .88rem;
  cursor: pointer; transition: border-color .15s, background .15s, color .15s;
  white-space: nowrap;
}
.btn-ic-reset:hover { border-color: var(--blue); background: var(--blue-50); color: var(--blue); }

/* Preset swatches */
.ic-presets-label { font-size: .82rem; font-weight: 600; color: var(--muted); margin-bottom: 10px; }
.ic-presets { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
.ic-preset {
  width: 34px; height: 34px; border-radius: 50%;
  cursor: pointer; border: 3px solid transparent;
  transition: transform .15s, border-color .15s, box-shadow .15s;
  flex-shrink: 0;
}
.ic-preset:hover { transform: scale(1.18); box-shadow: 0 3px 10px rgba(0,0,0,.2); }
.ic-preset.active {
  border-color: var(--text);
  transform: scale(1.1);
  box-shadow: 0 0 0 2px var(--card-bg), 0 0 0 4px var(--text);
}

/* Preview row */
.ic-preview-strip {
  display: flex; align-items: center; gap: 20px; flex-wrap: wrap;
  padding: 18px 20px; background: var(--nav-ic-bg);
  border-radius: 12px; border: 1px solid var(--card-border);
}
.ic-preview-item {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
}
.ic-preview-item .msi { font-size: 2rem !important; transition: color .25s; }
.ic-preview-item span:last-child { font-size: .65rem; color: var(--muted); }
/* ===== ปรับให้เข้าชุดกับโครงหน้าใหม่ ===== */
.settings-section { border-radius:12px; margin-bottom:14px; }
.settings-section-head { border-bottom:0; padding:18px 20px 0; }
.settings-section-body { padding:12px 20px 20px; }
.settings-section-body .btn-success { background:var(--blue); border-color:var(--blue); }
html[data-theme="dark"] .settings-section-body .btn-success { color:#0f172a; }
.fontsize-grid { gap:8px; }
.fontsize-btn { flex-direction:row; min-width:0; padding:8px 16px; border-width:1px; border-radius:10px; min-height:44px; }
.fontsize-btn .fs-preview { font-size:1.1rem !important; }
.fontsize-btn .fs-label { color:inherit; font-size:.84rem; }
.fontsize-btn .fs-check { display:none !important; }
.fontsize-btn.active { box-shadow:0 0 0 1px var(--blue); }
.theme-grid { grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
@media (max-width: 575.98px) { .theme-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
.theme-card { border-width:1px; border-radius:10px; }
.theme-card.active { box-shadow:0 0 0 2px var(--blue); }
.theme-label { padding:6px 10px 8px; }
.theme-desc { display:none; }
.selected-bar { margin-top:12px; padding:8px 12px; }
.ic-color-row, .ic-presets { margin-bottom:12px; }
.ic-preset { width:28px; height:28px; }
.ic-preview-strip { padding:10px 14px; gap:16px; }
.ic-preview-item .msi { font-size:1.4rem !important; }
</style>
CSS;

require_once __DIR__ . '/partials/header.php';
?>

<?php require_once __DIR__ . '/partials/settings_tabs.php';
settings_head('settings', 'ชื่อโรงพยาบาล การแสดงผล และเวอร์ชันระบบ',
  '<a class="btn btn-outline-secondary btn-sm" href="register.php">' . ic('users', 15) . ' เพิ่มบัญชีผู้ใช้</a>'); ?>

<div class="set-grid">
<div>
<!-- ========== HOSPITAL NAME (server-saved) ========== -->
<div class="settings-section">
  <div class="settings-section-head">
    <div>
      <div class="settings-section-title">ชื่อโรงพยาบาล</div>
      <div class="settings-section-desc">แสดงที่แถบ sidebar และหน้า login · บันทึกที่ server มีผลทุกเครื่อง</div>
    </div>
  </div>
  <div class="settings-section-body">
    <?php if ($savedFlag === 'ok'): ?>
      <div class="alert alert-success d-flex align-items-center gap-2" style="border-radius:10px;font-size:.9rem">
        <span class="msi">check_circle</span> บันทึกชื่อโรงพยาบาลแล้ว
      </div>
    <?php elseif ($savedFlag === 'err_write'): ?>
      <div class="alert alert-danger" style="border-radius:10px;font-size:.9rem">บันทึกไม่สำเร็จ — ตรวจสิทธิ์โฟลเดอร์ secrets/</div>
    <?php elseif ($savedFlag === 'err_empty'): ?>
      <div class="alert alert-danger" style="border-radius:10px;font-size:.9rem">กรุณากรอกทั้งชื่อย่อและชื่อเต็ม</div>
    <?php elseif ($savedFlag === 'err_token'): ?>
      <div class="alert alert-danger" style="border-radius:10px;font-size:.9rem">Token ไม่ถูกต้อง — refresh หน้าแล้วลองใหม่</div>
    <?php endif; ?>
    <form method="post" class="row g-3" autocomplete="off">
      <input type="hidden" name="action" value="save_hospital">
      <input type="hidden" name="token" value="<?= htmlspecialchars(defined('UI_ACTION_TOKEN') ? UI_ACTION_TOKEN : '') ?>">
      <div class="col-md-5">
        <label class="form-label fw-semibold" style="font-size:.85rem">
          <span class="msi me-1" style="font-size:1rem">badge</span>ชื่อย่อ — แถบ sidebar / แท็บเบราว์เซอร์
        </label>
        <input type="text" name="hospital_short" class="form-control" required
               value="<?= htmlspecialchars($curShort) ?>" placeholder="เช่น รพ.เชียงกลาง">
      </div>
      <div class="col-md-7">
        <label class="form-label fw-semibold" style="font-size:.85rem">
          <span class="msi me-1" style="font-size:1rem">local_hospital</span>ชื่อเต็ม + จังหวัด — หน้า login
        </label>
        <input type="text" name="hospital_full" class="form-control" required
               value="<?= htmlspecialchars($curFull) ?>" placeholder="เช่น โรงพยาบาลเชียงกลาง · จ.น่าน">
      </div>
      <div class="col-12">
        <button class="btn btn-success px-4"><span class="msi me-1">save</span>บันทึกชื่อโรงพยาบาล</button>
      </div>
    </form>
  </div>
</div>

<!-- ========== VERSION / UPDATE ========== -->
<div class="settings-section">
  <div class="settings-section-head">
    <div>
      <div class="settings-section-title">เวอร์ชันระบบ</div>
      <div class="settings-section-desc">ตรวจสอบและอัปเดตเวอร์ชันจาก GitHub — สำรองไฟล์ทั้งหมดอัตโนมัติก่อนอัปเดตทุกครั้ง</div>
    </div>
  </div>
  <div class="settings-section-body">
    <div class="d-flex align-items-center gap-3 flex-wrap">
      <div>
        <div style="font-size:.78rem; color:var(--muted)">เวอร์ชันปัจจุบัน</div>
        <div style="font-size:1.15rem; font-weight:700"><?= htmlspecialchars(defined('APP_VERSION') ? APP_VERSION : '0.0.0') ?></div>
      </div>
      <button type="button" class="btn btn-outline-primary btn-sm" id="verCheckBtn" onclick="verCheck()">
        <span class="msi me-1">refresh</span>ตรวจสอบอัปเดต
      </button>
      <span id="verCheckResult" class="small text-muted"></span>
    </div>

    <div id="verUpdateBox" style="display:none; margin-top:16px; padding-top:16px; border-top:1px solid var(--border)">
      <div class="alert alert-info py-2 d-flex align-items-start gap-2" style="border-radius:10px; font-size:.85rem">
        <span class="msi" style="font-size:1rem">info</span>
        <span>ระบบจะสำรองไฟล์ทั้งหมดไว้ก่อนเสมอ และ<b>ไม่แตะไฟล์ตั้งค่า/ข้อมูลของ รพ.</b> (secrets/, logs/) — ระหว่างอัปเดตห้ามปิดเครื่อง server</span>
      </div>
      <label class="form-label fw-semibold" style="font-size:.85rem">พิมพ์ <code>UPDATE</code> เพื่อยืนยัน</label>
      <div class="d-flex gap-2 flex-wrap">
        <input type="text" id="verConfirmText" class="form-control" style="max-width:200px" placeholder="UPDATE" autocomplete="off">
        <button type="button" class="btn btn-danger" id="verRunBtn" onclick="verRun()">
          <span class="msi me-1">system_update_alt</span>อัปเดตตอนนี้
        </button>
      </div>
      <div id="verRunResult" class="small mt-2"></div>
      <!-- display คุมที่ div ชั้นนอก เพราะ .alert+.d-flex ของ Bootstrap เป็น display:flex !important
           ซึ่งจะชนะ style="display:none" ที่เขียน inline บน element เดียวกัน -->
      <div id="verRunningBox" style="display:none; margin-top:12px">
        <div class="alert alert-warning py-2 d-flex align-items-start gap-2" style="border-radius:10px; font-size:.85rem; margin-bottom:0">
          <span class="msi" style="font-size:1rem">terminal</span>
          <span>กำลังอัปเดต — ดูความคืบหน้าได้ที่หน้าต่าง <b>Terminal</b> ที่เปิดขึ้นบนเครื่อง server
                (ห้ามปิดหน้าต่างจนกว่าจะขึ้นว่าเสร็จ) เมื่ออัปเดตเสร็จ หน้านี้จะรีเฟรชให้อัตโนมัติ</span>
        </div>
      </div>
    </div>
  </div>
</div>

</div>
<div>
<!-- ========== FONT SIZE ========== -->
<div class="settings-section">
  <div class="settings-section-head">
    <div>
      <div class="settings-section-title">ขนาดตัวอักษร</div>
      <div class="settings-section-desc">เลือกขนาดตัวอักษรที่เหมาะสมกับหน้าจอของคุณ</div>
    </div>
  </div>
  <div class="settings-section-body">
    <div class="fontsize-grid" id="fontsizeGrid">

      <button class="fontsize-btn" data-size="small" onclick="setFontSize('small')">
        <span class="fs-preview" style="font-size:1.1rem">ก</span>
        <span class="fs-label">เล็ก (14px)</span>
        <span class="fs-check"><span class="msi">check</span></span>
      </button>

      <button class="fontsize-btn" data-size="normal" onclick="setFontSize('normal')">
        <span class="fs-preview" style="font-size:1.4rem">ก</span>
        <span class="fs-label">ปกติ (16px)</span>
        <span class="fs-check"><span class="msi">check</span></span>
      </button>

      <button class="fontsize-btn" data-size="large" onclick="setFontSize('large')">
        <span class="fs-preview" style="font-size:1.7rem">ก</span>
        <span class="fs-label">ใหญ่ (18px)</span>
        <span class="fs-check"><span class="msi">check</span></span>
      </button>

      <button class="fontsize-btn" data-size="xlarge" onclick="setFontSize('xlarge')">
        <span class="fs-preview" style="font-size:2rem">ก</span>
        <span class="fs-label">ใหญ่มาก (20px)</span>
        <span class="fs-check"><span class="msi">check</span></span>
      </button>

    </div>

    <div style="margin-top:14px; font-size:.82rem; color:var(--muted)">
      <span class="msi me-1">info</span>
      ขนาดตัวอักษรที่เลือกจะมีผลทันทีและจดจำสำหรับเบราว์เซอร์นี้
    </div>
  </div>
</div>

<!-- ========== THEME ========== -->
<div class="settings-section">
  <div class="settings-section-head">
    <div>
      <div class="settings-section-title">ธีมระบบ</div>
      <div class="settings-section-desc">เลือกธีมสีที่ต้องการสำหรับการแสดงผลระบบ</div>
    </div>
  </div>
  <div class="settings-section-body">

    <div class="theme-grid" id="themeGrid">

      <!-- Light -->
      <div class="theme-card" data-theme="light" onclick="selectTheme('light')">
        <div class="theme-check"><span class="msi">check</span></div>
        <div class="theme-preview tp-light">
          <div class="tp-sidebar tp-sidebar">
            <div class="tp-nav-item tp-accent" style="background:#1d4ed8; width:70%"></div>
            <div class="tp-nav-item tp-line" style="background:#e2e8f0; width:55%"></div>
            <div class="tp-nav-item tp-line" style="background:#e2e8f0; width:65%"></div>
            <div class="tp-nav-item tp-line" style="background:#e2e8f0; width:50%"></div>
          </div>
          <div class="tp-topbar tp-topbar">
            <div style="font-size:5px; color:#334155; font-weight:700">Fall Risk Alert</div>
            <div class="tp-tb-circle" style="background:#1d4ed8; width:10px; height:10px; border-radius:50%"></div>
          </div>
          <div class="tp-content">
            <div class="tp-content-row wide" style="background:#1d4ed8; height:10px; border-radius:4px; opacity:.15"></div>
            <div class="tp-content-row med"  style="background:#64748b"></div>
            <div class="tp-content-row sm"   style="background:#64748b"></div>
          </div>
        </div>
        <div class="theme-label">
          <div class="theme-name">Light</div>
          <div class="theme-desc">สว่าง (มาตรฐาน)</div>
        </div>
      </div>

      <!-- Dark -->
      <div class="theme-card" data-theme="dark" onclick="selectTheme('dark')">
        <div class="theme-check"><span class="msi">check</span></div>
        <div class="theme-preview tp-dark">
          <div class="tp-sidebar" style="background:#1e293b; border-right:1px solid #334155">
            <div class="tp-nav-item" style="background:#60a5fa; width:70%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#334155; width:55%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#334155; width:65%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#334155; width:50%; height:8px; border-radius:3px"></div>
          </div>
          <div class="tp-topbar" style="background:#1e293b; border-bottom:1px solid #334155">
            <div style="font-size:5px; color:#94a3b8; font-weight:700">Fall Risk Alert</div>
            <div style="background:#60a5fa; width:10px; height:10px; border-radius:50%; margin-left:auto"></div>
          </div>
          <div class="tp-content">
            <div style="background:#60a5fa; height:10px; border-radius:4px; opacity:.2; width:80%"></div>
            <div style="background:#475569; height:8px; border-radius:4px; width:55%"></div>
            <div style="background:#475569; height:8px; border-radius:4px; width:35%"></div>
          </div>
        </div>
        <div class="theme-label">
          <div class="theme-name">Dark</div>
          <div class="theme-desc">มืด</div>
        </div>
      </div>

      <!-- Pastel -->
      <div class="theme-card" data-theme="pastel" onclick="selectTheme('pastel')">
        <div class="theme-check"><span class="msi">check</span></div>
        <div class="theme-preview tp-pastel">
          <div class="tp-sidebar" style="background:#fdf4ff; border-right:1px solid #e9d5ff">
            <div class="tp-nav-item" style="background:#7c3aed; width:70%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#e9d5ff; width:55%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#e9d5ff; width:65%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#e9d5ff; width:50%; height:8px; border-radius:3px"></div>
          </div>
          <div class="tp-topbar" style="background:#fff; border-bottom:1px solid #e9d5ff">
            <div style="font-size:5px; color:#6d28d9; font-weight:700">Fall Risk Alert</div>
            <div style="background:#7c3aed; width:10px; height:10px; border-radius:50%; margin-left:auto"></div>
          </div>
          <div class="tp-content">
            <div style="background:#7c3aed; height:10px; border-radius:4px; opacity:.15; width:80%"></div>
            <div style="background:#c4b5fd; height:8px; border-radius:4px; width:55%"></div>
            <div style="background:#c4b5fd; height:8px; border-radius:4px; width:35%"></div>
          </div>
        </div>
        <div class="theme-label">
          <div class="theme-name">Pastel</div>
          <div class="theme-desc">พาสเทล</div>
        </div>
      </div>

      <!-- Classic -->
      <div class="theme-card" data-theme="classic" onclick="selectTheme('classic')">
        <div class="theme-check"><span class="msi">check</span></div>
        <div class="theme-preview tp-classic">
          <div class="tp-sidebar" style="background:#fff; border-right:1px solid #a7f3d0">
            <div class="tp-nav-item" style="background:#059669; width:70%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#a7f3d0; width:55%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#a7f3d0; width:65%; height:8px; border-radius:3px"></div>
            <div class="tp-nav-item" style="background:#a7f3d0; width:50%; height:8px; border-radius:3px"></div>
          </div>
          <div class="tp-topbar" style="background:#fff; border-bottom:1px solid #a7f3d0">
            <div style="font-size:5px; color:#047857; font-weight:700">Fall Risk Alert</div>
            <div style="background:#059669; width:10px; height:10px; border-radius:50%; margin-left:auto"></div>
          </div>
          <div class="tp-content">
            <div style="background:#059669; height:10px; border-radius:4px; opacity:.15; width:80%"></div>
            <div style="background:#6ee7b7; height:8px; border-radius:4px; width:55%"></div>
            <div style="background:#6ee7b7; height:8px; border-radius:4px; width:35%"></div>
          </div>
        </div>
        <div class="theme-label">
          <div class="theme-name">Classic</div>
          <div class="theme-desc">คลาสสิก</div>
        </div>
      </div>

    </div><!-- /theme-grid -->

    <!-- Selected info + apply -->
    <div class="selected-bar" id="selectedBar">
      <div class="sel-text">
        <span class="sel-dot"></span>
        <span>ธีมที่เลือก: <strong id="selectedThemeLabel">Light (ธีมสว่างมาตรฐาน)</strong></span>
      </div>
      <button class="btn-apply" onclick="applyTheme()">
        <span class="msi">check</span> ใช้งานธีมนี้
      </button>
    </div>

  </div>
</div>

<!-- ========== ICON COLOR ========== -->
<div class="settings-section">
  <div class="settings-section-head">
    <div>
      <div class="settings-section-title">สีไอคอนระบบ</div>
      <div class="settings-section-desc">กำหนดสีของไอคอนทั้งระบบตามต้องการ · เลือก RGB ได้โดยตรง</div>
    </div>
  </div>
  <div class="settings-section-body">

    <!-- Picker row -->
    <div class="ic-color-row">
      <div class="ic-color-left">
        <div class="ic-color-swatch" id="icSwatch"></div>
        <div class="ic-color-input-wrap">
          <label for="icNative">เลือกสี (RGB)</label>
          <input type="color" class="ic-color-native" id="icNative" value="#64748b">
        </div>
        <div class="ic-rgb-badge" id="icRgb">R:100&nbsp; G:116&nbsp; B:139</div>
      </div>
      <button class="btn-ic-reset" onclick="clearIconColor()">
        <span class="msi">restart_alt</span> รีเซ็ตค่าเริ่มต้น
      </button>
    </div>

    <!-- Presets -->
    <div class="ic-presets-label">สีที่แนะนำ</div>
    <div class="ic-presets" id="icPresets"></div>

    <!-- Preview -->
    <div class="ic-preview-strip" id="icPreviewStrip">
      <div class="ic-preview-item"><span class="msi">home</span><span>หน้าหลัก</span></div>
      <div class="ic-preview-item"><span class="msi">notifications</span><span>แจ้งเตือน</span></div>
      <div class="ic-preview-item"><span class="msi">person</span><span>ผู้ใช้</span></div>
      <div class="ic-preview-item"><span class="msi">stethoscope</span><span>จิตเวช</span></div>
      <div class="ic-preview-item"><span class="msi">falling</span><span>หกล้ม</span></div>
      <div class="ic-preview-item"><span class="msi">medication</span><span>ยา</span></div>
      <div class="ic-preview-item"><span class="msi">car_crash</span><span>พ.ร.บ.</span></div>
      <div class="ic-preview-item"><span class="msi">search</span><span>ค้นหา</span></div>
      <div class="ic-preview-item"><span class="msi">tune</span><span>ตั้งค่า</span></div>
    </div>

    <div style="margin-top:14px; font-size:.82rem; color:var(--muted)">
      <span class="msi me-1" style="font-size:1em">info</span>
      สีที่เลือกจะมีผลกับไอคอนทั้งระบบทันที และจดจำสำหรับเบราว์เซอร์นี้
    </div>

  </div>
</div>

</div>
</div>

<script>
(function () {
  const VER_TOKEN = <?= json_encode(defined('UI_ACTION_TOKEN') ? UI_ACTION_TOKEN : '') ?>;
  let verPollTimer = null;

  // กุญแจใน sessionStorage — ตัวเดียวกันนี้ทำสองหน้าที่:
  //   DONE_KEY = updatedAt ของรอบที่ refresh ไปแล้ว (กัน reload วนไม่รู้จบ เพราะ
  //              verResumeFromStatus() จะเห็น status=done ที่ยัง fresh ทุกครั้งที่โหลดหน้า)
  //   MSG_KEY  = ข้อความผลลัพธ์ที่ต้องเอาไปเด้ง popup "หลัง" refresh (ใช้แล้วลบทิ้ง)
  const VER_DONE_KEY = 'ckh-upd-done';
  const VER_MSG_KEY  = 'ckh-upd-msg';

  function verSS(fn, dflt) { try { return fn(); } catch (e) { return dflt; } }

  window.verCheck = function () {
    const btn = document.getElementById('verCheckBtn');
    const out = document.getElementById('verCheckResult');
    const box = document.getElementById('verUpdateBox');
    btn.disabled = true;
    out.textContent = 'กำลังตรวจสอบ...';
    box.style.display = 'none';
    fetch('system_update_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=check',
    })
      .then(r => r.json())
      .then(j => {
        if (!j.ok) { out.textContent = 'ผิดพลาด: ' + (j.msg || 'ไม่ทราบสาเหตุ'); return; }
        if (j.updateAvailable) {
          out.innerHTML = 'มีเวอร์ชันใหม่: <b>' + j.latest + '</b> (ปัจจุบัน ' + j.current + ')';
          box.style.display = 'block';
        } else {
          out.textContent = 'ใช้เวอร์ชันล่าสุดแล้ว (' + j.current + ')';
        }
      })
      .catch(() => { out.textContent = 'เชื่อมต่อไม่สำเร็จ'; })
      .finally(() => { btn.disabled = false; });
  };

  window.verRun = function () {
    const confirmText = document.getElementById('verConfirmText').value.trim();
    const out = document.getElementById('verRunResult');
    if (confirmText !== 'UPDATE') {
      out.innerHTML = '<span class="text-danger">กรุณาพิมพ์ UPDATE ให้ตรงเพื่อยืนยัน</span>';
      return;
    }
    Swal.fire({
      icon: 'warning',
      title: 'ยืนยันอัปเดตระบบ?',
      html: 'ระบบจะสำรองไฟล์ทั้งหมดก่อน แล้วดึงโค้ดเวอร์ชันใหม่มาทับ<br>ห้ามปิดเครื่อง server ระหว่างนี้',
      showCancelButton: true,
      confirmButtonText: 'อัปเดตเลย',
      cancelButtonText: 'ยกเลิก',
      confirmButtonColor: '#dc3545',
    }).then(res => {
      if (!res.isConfirmed) return;
      const btn = document.getElementById('verRunBtn');
      btn.disabled = true;
      out.textContent = 'กำลังสั่งอัปเดต...';
      document.getElementById('verRunningBox').style.display = 'block';
      fetch('system_update_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=run&token=' + encodeURIComponent(VER_TOKEN) + '&confirm=' + encodeURIComponent(confirmText),
      })
        .then(r => r.json())
        .then(j => {
          if (!j.ok) {
            out.innerHTML = '<span class="text-danger">' + (j.msg || 'ผิดพลาด') + '</span>';
            btn.disabled = false;
            return;
          }
          out.textContent = j.msg || 'เริ่มอัปเดตแล้ว...';
          verPollStatus();
        })
        .catch(() => {
          out.innerHTML = '<span class="text-danger">เชื่อมต่อไม่สำเร็จ</span>';
          btn.disabled = false;
        });
    });
  };

  function applyStatus(j) {
    if (!j.ok) return;
    const out = document.getElementById('verRunResult');

    // idle = ยังไม่มีไฟล์สถานะ (update.ps1 ยังไม่ทันเขียนรอบแรก) — นับเป็น "กำลังเริ่ม"
    // ไม่ต้องเดา % อะไรอีกแล้ว ความคืบหน้าจริงผู้ใช้ดูจากหน้าต่าง Terminal ตรง ๆ
    if (j.status === 'idle' || j.status === 'running') {
      out.textContent = j.message || 'กำลังอัปเดต — ดูความคืบหน้าที่หน้าต่าง Terminal';
      return;
    }

    if (verPollTimer) { clearInterval(verPollTimer); verPollTimer = null; }
    document.getElementById('verRunBtn').disabled = false;

    if (j.status === 'done') {
      // refresh ครั้งเดียวต่อการอัปเดตหนึ่งรอบ — ใช้ updatedAt เป็นลายเซ็นของรอบนั้น
      // ถ้าไม่กันตรงนี้ verResumeFromStatus() จะเห็น done ที่ยัง fresh ทุกครั้งที่หน้าโหลด
      // แล้วสั่ง reload ซ้ำเป็นวงจรไม่รู้จบ
      if (verSS(function () { return sessionStorage.getItem(VER_DONE_KEY); }, null) === j.updatedAt) return;
      verSS(function () {
        sessionStorage.setItem(VER_DONE_KEY, j.updatedAt || '');
        sessionStorage.setItem(VER_MSG_KEY,  j.message   || 'อัปเดตระบบเสร็จสมบูรณ์');
      });
      out.innerHTML = '<span class="text-success">' + (j.message || '') + ' — กำลังรีเฟรชหน้า...</span>';
      location.reload();
    } else if (j.status === 'error') {
      document.getElementById('verRunningBox').style.display = 'none';
      out.innerHTML = '<span class="text-danger">' + (j.message || 'อัปเดตล้มเหลว') +
        '<br>ดูรายละเอียดได้ที่หน้าต่าง Terminal หรือไฟล์ <code>logs/update_*.log</code></span>';
    }
  }

  function verFetchStatus() {
    return fetch('system_update_status.php', { cache: 'no-store' }).then(r => r.json());
  }

  function verPollStatus() {
    if (verPollTimer) clearInterval(verPollTimer);
    const tick = () => { verFetchStatus().then(applyStatus); };
    tick();
    verPollTimer = setInterval(tick, 1500);
  }

  // หน้าโหลดใหม่หลังอัปเดตเสร็จ -> เด้ง popup แจ้งผล แล้วลบข้อความทิ้งเพื่อไม่ให้เด้งซ้ำ
  // (ข้อความจาก update.ps1 มีเลขเวอร์ชันใหม่อยู่แล้ว: "อัปเดตสำเร็จ — เวอร์ชัน X (สำรองไว้ที่ Y)")
  // ส่วน VER_DONE_KEY ไม่ลบ — ต้องคงไว้กัน reload ซ้ำของรอบเดียวกัน
  (function verPopupAfterReload() {
    const msg = verSS(function () { return sessionStorage.getItem(VER_MSG_KEY); }, null);
    if (!msg) return;
    verSS(function () { sessionStorage.removeItem(VER_MSG_KEY); });
    Swal.fire({ icon: 'success', title: 'อัปเดตสำเร็จ', text: msg, confirmButtonText: 'ตกลง' });
  })();

  // เช็คสถานะทันทีตอนโหลดหน้า เผื่อมีการอัปเดตค้างอยู่เบื้องหลัง (เช่น รีเฟรชหน้า/
  // เปิดแท็บใหม่ระหว่างรอ หรือแท็บเดิมโดน browser throttle ตอนไม่ได้โฟกัสนาน ๆ)
  // จำกัดด้วย freshness window กัน resurrect สถานะเก่าค้างจากวัน/สัปดาห์ก่อน
  const VER_STALE_MS = 30 * 60 * 1000; // 30 นาที

  function verIsFresh(updatedAt) {
    if (!updatedAt) return false;
    const t = new Date(updatedAt).getTime();
    return !isNaN(t) && (Date.now() - t) < VER_STALE_MS;
  }

  function verResumeFromStatus() {
    verFetchStatus().then(j => {
      if (!j.ok || !j.status || j.status === 'idle') return;
      if (!verIsFresh(j.updatedAt)) return;
      // รอบที่ refresh ไปแล้วถือว่าจบเรื่อง ไม่ต้องรื้อกล่องอะไรขึ้นมาอีก — ไม่งั้นหน้าที่เพิ่ง
      // reload หลังอัปเดตเสร็จจะค้างกล่อง "กำลังอัปเดต ดู Terminal" ทั้งที่จบไปแล้ว
      if (verSS(function () { return sessionStorage.getItem(VER_DONE_KEY); }, null) === j.updatedAt) return;
      document.getElementById('verUpdateBox').style.display = 'block';
      if (j.status === 'running') {
        document.getElementById('verRunningBox').style.display = 'block';
        document.getElementById('verRunBtn').disabled = true;
        verPollStatus();
      } else {
        applyStatus(j);
      }
    }).catch(() => {});
  }
  verResumeFromStatus();

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && verPollTimer) {
      verFetchStatus().then(applyStatus).catch(() => {});
    }
  });
})();
</script>

<script>
/* ================================================================
   Settings — Theme & Font Size
   ================================================================ */
const THEME_LABELS = {
  light:   'Light (ธีมสว่างมาตรฐาน)',
  dark:    'Dark (ธีมมืด)',
  pastel:  'Pastel (ธีมพาสเทล)',
  classic: 'Classic (ธีมคลาสสิก)',
};
const FONTSIZE_LABELS = {
  small:  'เล็ก (14px)',
  normal: 'ปกติ (16px)',
  large:  'ใหญ่ (18px)',
  xlarge: 'ใหญ่มาก (20px)',
};

let pendingTheme    = localStorage.getItem('ckh-theme')    || 'light';
let currentFontSize = localStorage.getItem('ckh-fontsize') || 'normal';

/* ---- Init ---- */
document.addEventListener('DOMContentLoaded', function () {
  highlightTheme(pendingTheme);
  highlightFont(currentFontSize);
  updateSelectedBar();
});

/* ---- Font Size ---- */
function setFontSize(size) {
  currentFontSize = size;
  localStorage.setItem('ckh-fontsize', size);
  document.documentElement.setAttribute('data-fontsize', size);
  highlightFont(size);
  showToast('ขนาดตัวอักษร: ' + FONTSIZE_LABELS[size]);
}
function highlightFont(size) {
  document.querySelectorAll('#fontsizeGrid .fontsize-btn').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.size === size);
  });
}

/* ---- Theme (select only, apply on button click) ---- */
function selectTheme(theme) {
  pendingTheme = theme;
  highlightTheme(theme);
  updateSelectedBar();
}
function highlightTheme(theme) {
  document.querySelectorAll('#themeGrid .theme-card').forEach(card => {
    card.classList.toggle('active', card.dataset.theme === theme);
  });
}
function updateSelectedBar() {
  document.getElementById('selectedThemeLabel').textContent = THEME_LABELS[pendingTheme] || pendingTheme;
}
function applyTheme() {
  localStorage.setItem('ckh-theme', pendingTheme);
  const h = document.documentElement;
  if (pendingTheme === 'light') {
    h.removeAttribute('data-theme');
  } else {
    h.setAttribute('data-theme', pendingTheme);
  }
  showToast('เปลี่ยนธีมเป็น ' + THEME_LABELS[pendingTheme], 'success');
}

/* ---- Toast ---- */
function showToast(msg, icon) {
  Swal.fire({
    toast: true,
    position: 'top-end',
    icon: icon || 'info',
    title: msg,
    showConfirmButton: false,
    timer: 2000,
    timerProgressBar: true,
    customClass: { popup: 'swal2-toast-custom' }
  });
}

/* ================================================================
   Icon Color Picker
   ================================================================ */
const IC_PRESETS = [
  { hex: '#1d4ed8', name: 'Blue' },
  { hex: '#2563eb', name: 'Blue 2' },
  { hex: '#059669', name: 'Green' },
  { hex: '#10b981', name: 'Emerald' },
  { hex: '#dc2626', name: 'Red' },
  { hex: '#d97706', name: 'Amber' },
  { hex: '#f59e0b', name: 'Yellow' },
  { hex: '#7c3aed', name: 'Purple' },
  { hex: '#6d28d9', name: 'Indigo' },
  { hex: '#0891b2', name: 'Teal' },
  { hex: '#db2777', name: 'Pink' },
  { hex: '#64748b', name: 'Slate' },
  { hex: '#334155', name: 'Dark Slate' },
  { hex: '#0f172a', name: 'Navy' },
  { hex: '#78350f', name: 'Brown' },
  { hex: '#065f46', name: 'Forest' },
];

function hexToRgbParts(hex) {
  return {
    r: parseInt(hex.slice(1,3), 16),
    g: parseInt(hex.slice(3,5), 16),
    b: parseInt(hex.slice(5,7), 16)
  };
}

function applyIconColor(hex, save) {
  const { r, g, b } = hexToRgbParts(hex);
  document.getElementById('icSwatch').style.background = hex;
  document.getElementById('icNative').value = hex;
  document.getElementById('icRgb').innerHTML =
    `R:<b>${r}</b>&nbsp; G:<b>${g}</b>&nbsp; B:<b>${b}</b>`;

  /* Apply preview icons color in strip only (not whole page icons yet) */
  document.querySelectorAll('#icPreviewStrip .msi').forEach(el => {
    el.style.color = hex;
  });

  /* Apply to whole page via CSS variable */
  document.documentElement.style.setProperty('--icon-color', hex);
  document.documentElement.setAttribute('data-iconcolor', '1');

  document.querySelectorAll('#icPresets .ic-preset').forEach(el => {
    el.classList.toggle('active', el.dataset.color === hex);
  });

  if (save !== false) {
    localStorage.setItem('ckh-icon-color', hex);
    showToast('ตั้งสีไอคอน · ' + hex.toUpperCase(), 'success');
  }
}

function clearIconColor() {
  localStorage.removeItem('ckh-icon-color');
  document.documentElement.style.removeProperty('--icon-color');
  document.documentElement.removeAttribute('data-iconcolor');
  document.getElementById('icSwatch').style.background = '#64748b';
  document.getElementById('icRgb').innerHTML = 'ค่าเริ่มต้น · R:100 G:116 B:139';
  document.querySelectorAll('#icPreviewStrip .msi').forEach(el => el.style.color = '');
  document.querySelectorAll('#icPresets .ic-preset').forEach(el => el.classList.remove('active'));
  showToast('รีเซ็ตสีไอคอนแล้ว', 'info');
}

/* Build preset swatches */
document.addEventListener('DOMContentLoaded', function () {
  const container = document.getElementById('icPresets');
  IC_PRESETS.forEach(p => {
    const el = document.createElement('div');
    el.className   = 'ic-preset';
    el.style.background = p.hex;
    el.dataset.color    = p.hex;
    el.title            = p.name;
    el.addEventListener('click', () => applyIconColor(p.hex));
    container.appendChild(el);
  });

  /* Init from localStorage */
  const saved = localStorage.getItem('ckh-icon-color');
  if (saved) {
    applyIconColor(saved, false);
  } else {
    /* Show default slate (R:100 G:116 B:139) in swatch/preview without saving */
    const def = '#64748b';
    document.getElementById('icSwatch').style.background = def;
    const { r, g, b } = hexToRgbParts(def);
    document.getElementById('icRgb').innerHTML =
      `R:<b>${r}</b>&nbsp; G:<b>${g}</b>&nbsp; B:<b>${b}</b> &nbsp;<span style="opacity:.6">(ค่าเริ่มต้น)</span>`;
  }
});

/* Live update on native color input change */
document.getElementById('icNative').addEventListener('input', function () {
  applyIconColor(this.value);
});
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
