<?php
/**
 * lab_hemato_queue_ui.php — คิวแจ้งเตือน Hematocrit Alert
 *  - อ่านจาก lab_hemato_queue (MedAlert_DB)
 *  - เงื่อนไขดึงข้อมูลแก้ผ่านปุ่ม "แก้ไขเงื่อนไขดึงข้อมูล" (field type labconds)
 *  - ปุ่ม: แก้เงื่อนไข · Sync จาก HOSxP · ดูตัวอย่าง Flex · Dashboard · รายงานรายวัน
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'lab_hemato_queue', fn($r) => buildLabHematoPayload($r));
require_once __DIR__ . '/partials/filter_modal.php';
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

if (!function_exists('to_utf8_lh')) {
  function to_utf8_lh($s) {
    if (!is_string($s)) return $s;
    if (mb_check_encoding($s, 'UTF-8')) return $s;
    foreach (['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc) {
      $t = @iconv($enc, 'UTF-8//IGNORE', $s); if ($t !== false && $t !== '') return $t;
      $t = @mb_convert_encoding($s, 'UTF-8', $enc); if ($t !== false && $t !== '') return $t;
    }
    return @iconv('UTF-8', 'UTF-8//IGNORE', $s);
  }
}

/* ---------- Filters ---------- */
$start  = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end    = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = $_GET['status'] ?? 'all';
$code   = isset($_GET['code']) ? trim($_GET['code']) : '';

/* token seed เดียวกับ action (วันเปลี่ยน = token เปลี่ยน → ต้อง refresh หน้า) */
if (!defined('LAB_HEMATO_UI_ACTION_TOKEN')) {
  define('LAB_HEMATO_UI_ACTION_TOKEN', hash('sha256', __FILE__ . php_uname() . date('Y-m-d')));
}

/* ---------- Query ---------- */
$w = ["lab_date BETWEEN :s AND :e"];
$p = [':s' => $start, ':e' => $end];
if ($status === '0' || $status === '1') { $w[] = "status = :st"; $p[':st'] = (int)$status; }
if ($code !== '')                       { $w[] = "lab_items_code = :c"; $p[':c'] = $code; }
$where = implode(' AND ', $w);

$rows = [];
try {
  $st = $dbcon->prepare("SELECT * FROM lab_hemato_queue WHERE $where ORDER BY lab_date DESC, id DESC");
  $st->execute($p);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  $queryError = $e->getMessage();
}

/* รายการรหัส lab ที่มีอยู่จริงในคิว — ใช้ทำ dropdown กรอง */
$codes = [];
try {
  $codes = $dbcon->query("SELECT DISTINCT lab_items_code FROM lab_hemato_queue
                          WHERE lab_items_code <> '' ORDER BY lab_items_code")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) { /* ตารางยังว่าง = ไม่ต้องมี dropdown */ }

/* ---------- Flash ---------- */
$flash = '';
if (isset($_GET['msg'])) {
  $aff = (int)($_GET['affected'] ?? 0);
  $ok  = (int)($_GET['ok'] ?? 0);
  $fa  = (int)($_GET['fail'] ?? 0);
  $flash = match ($_GET['msg']) {
    'sendnow'    => "success:ส่งสำเร็จ {$ok} รายการ" . ($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'requeued'   => "success:Requeue แล้ว {$aff} รายการ (รอ worker รอบถัดไป หรือกดส่งซ้ำทันที)",
    'cleared'    => "success:ล้าง Error แล้ว {$aff} รายการ",
    'imported'   => "success:Sync จาก HOSxP สำเร็จ " . (int)($_GET['imported'] ?? 0) . " รายการ (ใหม่ " . (int)($_GET['new'] ?? 0) . " รายการ)",
    'no_ids'     => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action' => "danger:คำสั่งไม่ถูกต้อง",
    'err'        => "danger:เกิดข้อผิดพลาด: " . htmlspecialchars((string)($_GET['detail'] ?? '')),
    default      => '',
  };
}

$cfgSummary = mf_labconds_summary(module_filter('lab_hemato')['groups'] ?? []);

$PAGE_TITLE = 'Hematocrit Alert';
$PAGE_KEY   = 'lab_hemato';
$EXTRA_HEAD = queue_head('#9f1239');

$Q = [
  'self' => 'lab_hemato_queue_ui.php', 'title' => $PAGE_TITLE, 'icon' => 'droplet', 'filterKey' => 'lab_hemato',
  'action' => 'lab_hemato_queue_action.php', 'token' => LAB_HEMATO_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#lhSyncModal',
  'error' => $queryError ?? null,
  'errorHint' => 'ถ้ายังไม่มีตาราง ให้รัน <code>php db_migrate.php</code> หรือเปิดหน้า <a href="db_config_admin.php">ฐานข้อมูล</a>',
  'links' => [
    'Dashboard' => 'dashboard.php?module=lab_hemato',
    'ตัวอย่าง Flex' => 'lab_hemato_flex_preview.php',
    'รายงานรายวัน' => 'report_daily.php?date=' . date('Y-m-d'),
  ],
  'filters' => [['name' => 'code', 'label' => 'รหัส Lab', 'value' => $code, 'options' => ['' => 'รหัส Lab: ทั้งหมด'] + array_combine($codes, $codes)]],
  'above' => '<div class="q-win">' . ic('info', 15) . '<div>เงื่อนไขที่ใช้ดึงข้อมูลตอนนี้: <b>' . htmlspecialchars($cfgSummary) . '</b></div></div>',
  'search' => 'ค้นหา HN / ชื่อ / ผล', 'dateLabel' => 'วันที่ตรวจ',
  'fields' => ['อายุ', 'รหัส Lab', 'ผล', 'แพทย์'],
  /* เพดาน 8 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 8, fn($r) => [
    'date' => $r['lab_date'],
    'meta' => 'HN ' . $r['hn'] . ' · ผล ' . $r['result'],
    'sub'  => 'HN ' . $r['hn'] . ' · อายุ ' . ($r['age'] ?? '-') . ' ปี',
    'values' => [$r['age'] ?? '', $r['lab_items_code'], $r['result'], $r['doctor'] ?? ''],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="lhSyncModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><span class="msi me-2">sync</span>Sync จาก HOSxP</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="alert alert-info py-2" style="font-size:.83rem;border-radius:10px">
          ใช้เงื่อนไขที่บันทึกไว้: <b><?= htmlspecialchars($cfgSummary) ?></b>
        </div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ตั้งแต่</label>
            <input type="date" id="lhSyncStart" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('-7 days')) ?>"></div>
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ถึง</label>
            <input type="date" id="lhSyncEnd" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div id="lhSyncResult"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
        <button type="button" class="btn btn-primary btn-sm" id="lhSyncBtn" onclick="lhSync()">
          <span class="msi me-1" id="lhSyncIcon">sync</span><span id="lhSyncText">เริ่ม Sync</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('lab_hemato'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function lhSync() {
  var btn = document.getElementById("lhSyncBtn"), ic = document.getElementById("lhSyncIcon"),
      tx = document.getElementById("lhSyncText"), out = document.getElementById("lhSyncResult");
  btn.disabled = true; ic.classList.add("msi-spin"); tx.textContent = "กำลัง Sync..."; out.style.display = "none";
  var fd = new FormData();
  fd.append("action", "import_hosxp");
  fd.append("start", document.getElementById("lhSyncStart").value);
  fd.append("end",   document.getElementById("lhSyncEnd").value);
  fetch("lab_hemato_queue_action.php", { method: "POST", body: fd })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      out.style.display = "block"; out.className = j.ok ? "ok" : "err"; out.textContent = j.msg;
      if (j.ok) setTimeout(function () {
        window.location.href = "lab_hemato_queue_ui.php?msg=imported&imported=" + (j.imported || 0) + "&new=" + (j.new || 0);
      }, 1200);
    })
    .catch(function (e) { out.style.display = "block"; out.className = "err"; out.textContent = "เชื่อมต่อไม่สำเร็จ: " + e; })
    .finally(function () { btn.disabled = false; ic.classList.remove("msi-spin"); tx.textContent = "เริ่ม Sync"; });
}
</script>';
require_once __DIR__ . '/partials/footer.php';
