<?php
/**
 * covid_queue_ui.php — คิวแจ้งเตือน COVID-19 (Lab Positive)
 *  - แสดง/จัดการ covid_queue  (send_now, requeue, clear_error)
 *  - Sync ข้อมูลจาก HOSxP ผ่าน AJAX (import_hosxp)
 *  - ใช้ partials/header.php + footer.php (HR-CENTER 4.0)
 *  - DataTables + SweetAlert2 + Bulk action bar
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'covid_queue', fn($r) => covid_buildMophPayload($r));
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');

/* ---------------- Filters ---------------- */
$start  = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end    = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'all'; // all | 0 | 1

$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s'=>$start.' 00:00:00', ':e'=>$end.' 23:59:59'];
if ($status==='0') { $w[] = "status=0"; }
if ($status==='1') { $w[] = "status=1"; }

/* ---------------- Query ---------------- */
$sql = "SELECT id, lab_order_number, hn, fullname, age,
               vstdate, doctor, pdx, lab_order_result,
               status, attempt, last_attempt_at, out_ref, last_error,
               created_at, sent_at, line_message_id
        FROM covid_queue
        WHERE ".implode(' AND ', $w)."
        ORDER BY vstdate DESC, id DESC
        LIMIT 2000";
try {
  $stmt = $dbcon->prepare($sql);
  $stmt->execute($p);
  $rows = $stmt->fetchAll();
} catch (Throwable $e) {
  $rows = [];
  $queryError = $e->getMessage();
}


/* UTF-8 helper */
if (!function_exists('to_utf8')) {
  function to_utf8($s){
    if(!is_string($s)) return $s;
    if(mb_check_encoding($s,'UTF-8')) return $s;
    foreach(['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc){
      $t=@iconv($enc,'UTF-8//IGNORE',$s); if($t!==false && $t!=='') return $t;
      $t=@mb_convert_encoding($s,'UTF-8',$enc); if($t!==false && $t!=='') return $t;
    }
    return @iconv('UTF-8','UTF-8//IGNORE',$s);
  }
}

if (!defined('COVID_UI_ACTION_TOKEN')) {
  define('COVID_UI_ACTION_TOKEN', hash('sha256', __DIR__ . '/covid_queue_ui.php' . php_uname() . date('Y-m-d')));
}

/* ---------- Flash message ---------- */
$flash = '';
if (isset($_GET['msg'])) {
  $ok  = (int)($_GET['ok']       ?? 0);
  $fa  = (int)($_GET['fail']     ?? 0);
  $aff = (int)($_GET['affected'] ?? 0);
  $imp = (int)($_GET['imported'] ?? 0);
  $nw  = (int)($_GET['new']      ?? 0);
  $flash = match($_GET['msg']) {
    'sendnow'   => "success:ส่งสำเร็จ {$ok} รายการ".($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'requeued'  => "info:Requeue สำเร็จ {$aff} รายการ",
    'cleared'   => "info:ล้าง error สำเร็จ {$aff} รายการ",
    'imported'  => "success:Sync จาก HOSxP สำเร็จ {$imp} รายการ (ใหม่ {$nw} รายการ)",
    'no_ids'    => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action'=> "danger:คำสั่งไม่ถูกต้อง",
    'err'       => "danger:เกิดข้อผิดพลาด: ".htmlspecialchars($_GET['detail']??''),
    default     => '',
  };
}

$PAGE_TITLE = 'คิวแจ้งเตือน COVID-19';
$PAGE_ICON  = 'fa-virus';
$PAGE_KEY   = 'covid';
$EXTRA_HEAD = queue_head('#2563eb');

$Q = [
  'self' => 'covid_queue_ui.php', 'title' => $PAGE_TITLE, 'icon' => 'biohazard', 'filterKey' => 'covid',
  'action' => 'covid_queue_action.php', 'token' => COVID_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#covSyncModal',
  'error' => $queryError ?? null,
  'errorHint' => 'ดู schema ได้ในไฟล์ <code>covid_queue.sql</code>',
  'search' => 'ค้นหา HN / ชื่อ / ผลตรวจ', 'dateLabel' => 'วันรับบริการ',
  'fields' => ['อายุ', 'แพทย์', 'ICD-10', 'ผลตรวจ', 'Lab No.'],
  /* เพดาน 0 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 0, fn($r) => [
    'date' => $r['vstdate'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . ($r['lab_order_result'] ?: '-'),
    'sub'  => 'HN ' . $r['hn'] . ' · อายุ ' . $r['age'] . ' ปี',
    'values' => [$r['age'], $r['doctor'], $r['pdx'], $r['lab_order_result'], $r['lab_order_number']],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="covSyncModal" tabindex="-1" aria-labelledby="covSyncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header" style="background:linear-gradient(135deg,#4F46E5,#3730A3); color:#fff; border:none">
        <h5 class="modal-title" id="covSyncModalLabel">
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
              <input type="date" id="covSyncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="covSyncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">
            <span class="msi me-1" style="font-size:1rem">science</span>รหัส Lab (lab_items_code)
          </label>
          <input type="text" id="covSyncLabCodes" class="form-control font-monospace"
                 value="<?= htmlspecialchars(implode(',', module_filter('covid')['lab_codes'])) ?>"
                 placeholder="คั่นด้วย , เช่น 3066,3082,3084,3088">
          <div class="form-text">
            COVID RT-PCR = <code>3066, 3082, 3084, 3088</code>
          </div>
        </div>
        <div class="p-2 rounded" style="background:#eef2ff; border:1px solid #c7d2fe; font-size:.8rem; color:#3730a3">
          <span class="msi me-1">info</span>
          ระบบจะ Query จาก <strong>lab_order + lab_head + vn_stat</strong> ใน HOSxP
          เฉพาะผล <strong>Positive</strong> แล้ว Upsert เข้า <code>covid_queue</code>
          รายการที่มีอยู่แล้วจะอัปเดตชื่อและที่อยู่ ไม่รีเซ็ตสถานะการส่ง
        </div>
        <div id="covSyncResult"></div>
      </div>
      <div class="modal-footer" style="border:none; padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary px-4" id="covSyncBtn" onclick="doCovSync()">
          <span class="msi me-1" id="covSyncIcon">sync</span>
          <span id="covSyncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('covid'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function doCovSync() {
  var btn      = document.getElementById("covSyncBtn");
  var icon     = document.getElementById("covSyncIcon");
  var btnText  = document.getElementById("covSyncBtnText");
  var result   = document.getElementById("covSyncResult");
  var start    = document.getElementById("covSyncStart").value;
  var end      = document.getElementById("covSyncEnd").value;
  var labCodes = document.getElementById("covSyncLabCodes").value.trim();

  if (!labCodes) {
    result.style.display = "block";
    result.className = "err";
    result.textContent = "กรุณาระบุรหัส lab_items_code";
    return;
  }

  btn.disabled = true;
  icon.textContent = "sync";
  icon.classList.add("msi-spin");
  btnText.textContent = "กำลัง Sync...";
  result.style.display = "none";

  var fd = new FormData();
  fd.append("action",    "import_hosxp");
  fd.append("start",     start);
  fd.append("end",       end);
  fd.append("lab_codes", labCodes);

  fetch("covid_queue_action.php", { method:"POST", body: fd })
    .then(function(r){ return r.json(); })
    .then(function(data){
      btn.disabled = false;
      icon.classList.remove("msi-spin");
      icon.textContent = "sync";
      btnText.textContent = "Sync ข้อมูล";
      result.style.display = "block";
      result.className = data.ok ? "ok" : "err";
      result.innerHTML = (data.ok
        ? "<span class=\"msi me-1\">check_circle<\/span>"
        : "<span class=\"msi me-1\">error<\/span>") + data.msg;
      if (data.ok) {
        setTimeout(function(){
          window.location.href = "covid_queue_ui.php?msg=imported&imported="
            + (data.imported||0) + "&new=" + (data.new||0);
        }, 1500);
      }
    })
    .catch(function(err){
      btn.disabled = false;
      icon.classList.remove("msi-spin");
      icon.textContent = "sync";
      btnText.textContent = "Sync ข้อมูล";
      result.style.display = "block";
      result.className = "err";
      result.innerHTML = "<span class=\"msi me-1\">error<\/span>เกิดข้อผิดพลาด: " + err;
    });
}
</script>';
require_once __DIR__ . '/partials/footer.php';
