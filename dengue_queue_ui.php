<?php
/**
 * dengue_queue_ui.php — คิวแจ้งเตือนผู้ป่วยไข้เลือดออก (Dengue Fever)
 *  - อ่านข้อมูลจาก dengue_queue (local queue)
 *  - Sync จาก HOSxP ผ่าน Modal → dengue_queue_action.php (import_hosxp)
 *  - ส่ง LINE Flex ทีละราย หรือ Bulk (send_now) ผ่าน dengue_queue_action.php
 *  - Bulk: requeue, clear_error
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'dengue_queue', function ($r) {
  require_once __DIR__ . '/flex_disease.php';
  return buildDiseasePayload(['disease' => $r['icd10_name'] ?? '-', 'icd10' => $r['pdx'] ?? '-', 'result' => $r['lab_order_result'] ?? '-'] + $r, 'dengue');
});
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
date_default_timezone_set('Asia/Bangkok');

/* ── UI Action Token ─────────────────────────────────────────── */
if (!defined('DENGUE_Q_UI_TOKEN')) {
  define('DENGUE_Q_UI_TOKEN', hash('sha256', __DIR__ . '/dengue_queue_ui.php' . php_uname() . date('Y-m-d')));
}

/* ── Filters ─────────────────────────────────────────────────── */
$start  = (isset($_GET['start']) && $_GET['start']) ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end    = (isset($_GET['end'])   && $_GET['end'])   ? $_GET['end']   : date('Y-m-d');
$status = isset($_GET['status'])                    ? $_GET['status'] : 'all';

$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s' => $start, ':e' => $end];
if ($status === '0') { $w[] = 'status = 0'; }
if ($status === '1') { $w[] = 'status = 1'; }

/* ── Query dengue_queue ──────────────────────────────────────── */
$rows       = [];
$queryError = null;
try {
  $sql = "SELECT id, vn, lab_order_number, hn, fullname, age, sex, cid, hometel,
                 vstdate, doctor, pdx, icd10_name, lab_order_result,
                 status, attempt, last_attempt_at, out_ref, last_error,
                 created_at, sent_at, line_message_id
          FROM   dengue_queue
          WHERE  " . implode(' AND ', $w) . "
          ORDER  BY vstdate DESC, id DESC
          LIMIT  2000";
  $stmt = $dbcon->prepare($sql);
  $stmt->execute($p);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  $queryError = $e->getMessage();
}


/* ── Flash message ───────────────────────────────────────────── */
$flash = '';
if (isset($_GET['msg'])) {
  $ok  = (int)($_GET['ok']       ?? 0);
  $fa  = (int)($_GET['fail']     ?? 0);
  $aff = (int)($_GET['affected'] ?? 0);
  $imp = (int)($_GET['imported'] ?? 0);
  $nw  = (int)($_GET['new']      ?? 0);
  $flash = match($_GET['msg']) {
    'sendnow'    => "success:ส่งสำเร็จ {$ok} รายการ" . ($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'requeued'   => "info:Requeue สำเร็จ {$aff} รายการ",
    'cleared'    => "info:ล้าง error สำเร็จ {$aff} รายการ",
    'imported'   => "success:Sync จาก HOSxP สำเร็จ {$imp} รายการ (ใหม่ {$nw} รายการ)",
    'no_ids'     => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action' => "danger:คำสั่งไม่ถูกต้อง",
    'err'        => "danger:เกิดข้อผิดพลาด: " . htmlspecialchars($_GET['detail'] ?? ''),
    default      => '',
  };
}

/* ── UTF-8 helper (guarded) ──────────────────────────────────── */
if (!function_exists('to_utf8')) {
  function to_utf8($s) {
    if (!is_string($s)) return $s;
    if (mb_check_encoding($s, 'UTF-8')) return $s;
    foreach (['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc) {
      $t = @iconv($enc, 'UTF-8//IGNORE', $s); if ($t !== false && $t !== '') return $t;
      $t = @mb_convert_encoding($s, 'UTF-8', $enc); if ($t !== false && $t !== '') return $t;
    }
    return @iconv('UTF-8', 'UTF-8//IGNORE', $s);
  }
}

/* ── Page setup ──────────────────────────────────────────────── */
$PAGE_TITLE = 'คิวแจ้งเตือน ไข้เลือดออก';
$PAGE_KEY   = 'dengue';
$EXTRA_HEAD = queue_head('#d97706');

$Q = [
  'self' => 'dengue_queue_ui.php', 'title' => $PAGE_TITLE, 'icon' => 'thermometer', 'filterKey' => 'dengue',
  'action' => 'dengue_queue_action.php', 'token' => DENGUE_Q_UI_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#dqSyncModal',
  'error' => $queryError ?? null,
  'note' => 'Lab code ' . (module_filter('dengue')['lab_code'] ?? '-') . ' · ICD-10 A90–A99',
  'search' => 'ค้นหา HN / ชื่อ / ผลตรวจ', 'dateLabel' => 'วันรับบริการ',
  'fields' => ['VN', 'อายุ', 'เพศ', 'แพทย์', 'ICD-10', 'ชื่อโรค', 'ผลตรวจ'],
  /* เพดาน 3 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 3, fn($r) => [
    'date' => $r['vstdate'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . ($r['lab_order_result'] ?: '-'),
    'sub'  => 'HN ' . $r['hn'] . ' · ' . ($r['sex'] ?: '-') . ' อายุ ' . ($r['age'] ?: '-') . ' ปี',
    'values' => [$r['vn'] ?? '', $r['age'] ?? '', $r['sex'] ?? '', $r['doctor'] ?? '', $r['pdx'] ?? '', $r['icd10_name'] ?? '', $r['lab_order_result'] ?? ''],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="dqSyncModal" tabindex="-1" aria-labelledby="dqSyncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header border-0"
           style="background:linear-gradient(135deg,#f59e0b,#92400e); color:#fff">
        <h5 class="modal-title" id="dqSyncModalLabel">
          <span class="msi me-2">sync</span>Sync ข้อมูลจาก HOSxP
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">
            <span class="msi me-1" style="font-size:1rem">calendar_today</span>ช่วงวันที่ดึงข้อมูล
          </label>
          <div class="row g-2">
            <div class="col">
              <input type="date" id="dqSyncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="dqSyncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="p-2 rounded mb-2"
             style="background:#fffbeb; border:1px solid #fde68a; font-size:.82rem; color:#92400e">
          <span class="msi me-1">info</span>
          Query จาก <strong>vn_stat + lab_head + lab_order</strong> ใน HOSxP
          เฉพาะ <code>lab_items_code = <?= htmlspecialchars(module_filter('dengue')['lab_code'] ?? '2891') ?></code> และผล <strong>Positive / Weakly Positive IgM</strong>
          แล้ว Upsert เข้า <code>dengue_queue</code>
          — ไม่ส่ง LINE ทันที ต้องกด "ส่งแจ้งเตือน" หลัง Sync เสร็จ
        </div>
        <div id="dqSyncResult"></div>
      </div>
      <div class="modal-footer border-0" style="padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-sm px-4" id="dqSyncBtn"
                style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;border-radius:8px"
                onclick="doDqSync()">
          <span class="msi me-1" id="dqSyncIcon">sync</span>
          <span id="dqSyncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('dengue'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function doDqSync() {
  const btn     = document.getElementById("dqSyncBtn");
  const icon    = document.getElementById("dqSyncIcon");
  const btnText = document.getElementById("dqSyncBtnText");
  const result  = document.getElementById("dqSyncResult");
  const start   = document.getElementById("dqSyncStart").value;
  const end     = document.getElementById("dqSyncEnd").value;

  btn.disabled        = true;
  icon.classList.add("msi-spin");
  btnText.textContent = "กำลัง Sync...";
  result.style.display = "none";

  const fd = new FormData();
  fd.append("action", "import_hosxp");
  fd.append("start",  start);
  fd.append("end",    end);

  fetch("dengue_queue_action.php", { method:"POST", body:fd })
    .then(r => r.json())
    .then(data => {
      btn.disabled = false;
      icon.classList.remove("msi-spin");
      btnText.textContent  = "Sync ข้อมูล";
      result.style.display = "block";
      result.className     = data.ok ? "ok" : "err";
      result.innerHTML     = (data.ok
        ? "<span class=\"msi me-1\">check_circle<\/span>"
        : "<span class=\"msi me-1\">error<\/span>") + data.msg;
      if (data.ok) {
        setTimeout(() => {
          window.location.href = "dengue_queue_ui.php?msg=imported&imported="
            + (data.imported || 0) + "&new=" + (data.new || 0);
        }, 1600);
      }
    })
    .catch(err => {
      btn.disabled = false;
      icon.classList.remove("msi-spin");
      btnText.textContent  = "Sync ข้อมูล";
      result.style.display = "block";
      result.className     = "err";
      result.innerHTML     = "<span class=\"msi me-1\">error<\/span>เกิดข้อผิดพลาด: " + err;
    });
}
</script>';
require_once __DIR__ . '/partials/footer.php';
