<?php
/**
 * drugs_alert.php — คิวแจ้งเตือน Drug Alert (ยาเฝ้าระวังที่เภสัชเลือกเอง)
 *  - อ่านจาก drugs_alert_queue (MedAlert_DB)
 *  - เงื่อนไขดึงข้อมูล = icode ที่เภสัชเลือกผ่าน tag-input picker (ค้นจาก drugitems, real-time)
 *    ไม่ต้องพิมพ์/จำรหัสยาเอง — แก้ได้ทั้งจากการ์ดเด่นด้านบนและปุ่ม "แก้ไขเงื่อนไขดึงข้อมูล"
 *  - ปุ่ม: แก้เงื่อนไข · Sync จาก HOSxP · ดูตัวอย่าง Flex · Ingest+Send · Backfill ประวัติ · Dashboard
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'drugs_alert_queue', fn($r) => buildDrugsAlertPayload($r));
require_once __DIR__ . '/partials/filter_modal.php';
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

if (!function_exists('to_utf8_da')) {
  function to_utf8_da($s) {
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
$icode  = isset($_GET['icode']) ? trim($_GET['icode']) : '';

if (!defined('DRUGS_ALERT_UI_ACTION_TOKEN')) {
  define('DRUGS_ALERT_UI_ACTION_TOKEN', hash('sha256', __DIR__ . '/drugs_alert.php' . php_uname() . date('Y-m-d')));
}

/* ---------- Query ---------- */
$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s' => $start, ':e' => $end];
if ($status === '0' || $status === '1') { $w[] = "status = :st"; $p[':st'] = (int)$status; }
if ($icode !== '')                      { $w[] = "icode = :c"; $p[':c'] = $icode; }
$where = implode(' AND ', $w);

$rows = [];
$queryError = null;
try {
  $st = $dbcon->prepare("SELECT * FROM drugs_alert_queue WHERE $where ORDER BY vstdate DESC, id DESC LIMIT 2000");
  $st->execute($p);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $queryError = $e->getMessage(); }

$icodes = [];
try {
  $icodes = $dbcon->query("SELECT DISTINCT icode FROM drugs_alert_queue WHERE icode <> '' ORDER BY icode")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) { /* ตารางยังว่าง/ยังไม่มี */ }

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

$icodesNow = module_filter('drugs_alert')['icodes'] ?? [];

$PAGE_TITLE = 'Drug Alert';
$PAGE_KEY   = 'drugs_alert';
$EXTRA_HEAD = queue_head('#65a30d');

/* การ์ดเลือกรายการยาที่เฝ้าระวัง (ค้นหา + tag) — พับไว้เพื่อให้คิวอยู่ในจอแรก */
ob_start(); ?>
<details class="card p-3 mb-3"<?= $icodesNow ? '' : ' open' ?>>
  <summary class="fw-semibold" style="cursor:pointer"><?= ic('pill-bottle', 15) ?> รายการยาที่เฝ้าระวัง (<?= count($icodesNow) ?> รายการ) — กดเพื่อแก้ไข</summary>
  <div class="q-sub my-2">ค้นหาชื่อยาหรือรหัสยาแล้วกดเพิ่มเป็น tag ทุก tag ที่เพิ่มใหม่จะแสดงจำนวนที่จ่ายเมื่อวาน+วันนี้ก่อนกดบันทึก</div>
  <form method="post" action="module_filter_action.php">
    <input type="hidden" name="module" value="drugs_alert">
    <input type="hidden" name="token" value="<?= htmlspecialchars(defined('UI_ACTION_TOKEN') ? UI_ACTION_TOKEN : '') ?>">
    <input type="hidden" name="back" value="drugs_alert.php">
    <input type="hidden" name="action" value="save">
    <?php dp_render_field('drugs_alert', 'icodes', $icodesNow, 'dp_hero_icodes'); ?>
    <button type="submit" class="btn btn-primary btn-sm mt-3">บันทึกรายการยา</button>
  </form>
</details>
<?php $above = ob_get_clean();
$Q = [
  'self' => 'drugs_alert.php', 'title' => $PAGE_TITLE, 'icon' => 'pill-bottle', 'filterKey' => 'drugs_alert',
  'action' => 'drugs_alert_queue_action.php', 'token' => DRUGS_ALERT_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#daSyncModal',
  'error' => $queryError ?? null,
  'errorHint' => 'ถ้ายังไม่มีตาราง ให้รัน <code>php db_migrate.php</code> หรือเปิดหน้า <a href="db_config_admin.php">ฐานข้อมูล</a>',
  'links' => [
    'Dashboard' => 'dashboard.php?module=drugs_alert',
    'ตัวอย่าง Flex' => 'drugs_alert_flex_preview.php',
    'ดึง + ส่งคิวที่ค้าง (เมื่อวาน+วันนี้)' => 'drugs_alert_worker.php?mode=both',
    'ดึงย้อนหลังเป็นประวัติ (ไม่ส่ง LINE)' => 'drugs_alert_worker.php?mode=backfill&start=2025-06-01&end=' . date('Y-m-d'),
  ],
  'filters' => [['name' => 'icode', 'label' => 'รหัสยา', 'value' => $icode, 'options' => ['' => 'รหัสยา: ทั้งหมด'] + array_combine($icodes, $icodes)]],
  'above' => $above,
  'search' => 'ค้นหา HN / ชื่อ / ยา', 'dateLabel' => 'วันที่รับยา',
  'fields' => ['อายุ', 'รหัสยา', 'ชื่อยา', 'ความแรง/หน่วย'],
  /* เพดาน 8 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 8, fn($r) => [
    'date' => $r['vstdate'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . $r['drug_name'],
    'sub'  => 'HN ' . $r['hn'] . ' · อายุ ' . ($r['age'] ?? '-') . ' ปี',
    'values' => [$r['age'] ?? '', $r['icode'], $r['drug_name'], trim(($r['strength'] ?? '') . ' ' . ($r['units'] ?? ''))],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="daSyncModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><span class="msi me-2">sync</span>Sync จาก HOSxP</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="alert alert-info py-2" style="font-size:.83rem;border-radius:10px">
          ใช้รหัสยาที่บันทึกไว้ในรายการเฝ้าระวังตอนนี้ (ด้านบนของหน้า) — Sync นี้เป็น recheck
          เท่านั้น ไม่ยิง LINE
        </div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ตั้งแต่</label>
            <input type="date" id="daSyncStart" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('-7 days')) ?>"></div>
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ถึง</label>
            <input type="date" id="daSyncEnd" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div id="daSyncResult"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
        <button type="button" class="btn btn-success btn-sm" id="daSyncBtn" onclick="daSync()">
          <span class="msi me-1" id="daSyncIcon">sync</span><span id="daSyncText">เริ่ม Sync</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('drugs_alert'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function daSync() {
  var btn = document.getElementById("daSyncBtn"), ic = document.getElementById("daSyncIcon"),
      tx = document.getElementById("daSyncText"), out = document.getElementById("daSyncResult");
  btn.disabled = true; ic.classList.add("msi-spin"); tx.textContent = "กำลัง Sync..."; out.style.display = "none";
  var fd = new FormData();
  fd.append("action", "import_hosxp");
  fd.append("start", document.getElementById("daSyncStart").value);
  fd.append("end",   document.getElementById("daSyncEnd").value);
  fetch("drugs_alert_queue_action.php", { method: "POST", body: fd })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      out.style.display = "block"; out.className = j.ok ? "ok" : "err"; out.textContent = j.msg;
      if (j.ok) setTimeout(function () {
        window.location.href = "drugs_alert.php?msg=imported&imported=" + (j.imported || 0) + "&new=" + (j.new || 0);
      }, 1200);
    })
    .catch(function (e) { out.style.display = "block"; out.className = "err"; out.textContent = "เชื่อมต่อไม่สำเร็จ: " + e; })
    .finally(function () { btn.disabled = false; ic.classList.remove("msi-spin"); tx.textContent = "เริ่ม Sync"; });
}
</script>';
require_once __DIR__ . '/partials/footer.php';
