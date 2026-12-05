<?php
/**
 * pharm_lab_queue_ui.php — คิวแจ้งเตือน Lab วิกฤต / ต้องเฝ้าระวังห้องยา
 *  - อ่านข้อมูลจาก pharm_lab_queue
 *  - กรอง INR (≥5), Depakin (>150), Lithium (>1.2), Phenytoin (>20) ถูกคัดมาจาก ingest แล้ว
 *  - ใช้ partials/header.php + footer.php (AdminLTE + Bootstrap5)
 *  - ใช้ DataTables + SweetAlert + Bulk action bar
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'pharm_lab_queue', fn($r) => buildPharmPayload($r));
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');

/* UTF-8 helper (ต้องอยู่ก่อน auto-sync) */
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

/* ---------------- Filters ---------------- */
/**
 * ใช้ช่วงเวลาค่อนข้างกว้าง เพื่อให้ backfill / ประวัติเก่ายังมองเห็นได้เสมอ
 * (เทียบกับ patient.php ที่ default = 2025-06-01)
 */
$DEFAULT_PHARM_START = date('Y-m-d', strtotime('-90 days'));
$start  = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : $DEFAULT_PHARM_START;
$end    = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'all'; // all | 0 | 1
$lab    = isset($_GET['lab'])    ? trim($_GET['lab'])   : 'all'; // all | INR | Depakin | Lithium | Phenytoin

/* ---- Auto-sync จาก HOSxP เฉพาะเมื่อกดปุ่ม ค้นหา (มี GET start/end) ---- */
if (!empty($_GET['start']) && !empty($_GET['end'])):
try {
  require_once __DIR__ . '/sources/pharm_lab_source.php';   // pharm_classify_row() — canonical เพียงจุดเดียว
  $_syncRows = pharm_lab_source_rows($start, $end);

  $_ins = $dbcon->prepare(
    "INSERT INTO pharm_lab_queue
       (hn, fullname, age, lab_date, lab_time, doctor,
        lab_name, result, patient_type, lab_order_number, status)
     VALUES (:hn,:fn,:age,:ld,:lt,:dr,:ln,:res,:pt,:lon, 1)
     ON DUPLICATE KEY UPDATE
       fullname=VALUES(fullname), result=VALUES(result), doctor=VALUES(doctor)"
  );
  foreach ($_syncRows as $_hr) {
    $_hn  = trim((string)($_hr['hn'] ?? ''));
    $_lon = trim((string)($_hr['lab_order_number'] ?? ''));
    $_lab = pharm_classify_row((string)($_hr['lab_items_code'] ?? ''), (string)($_hr['result'] ?? ''));
    if ($_hn === '' || $_lon === '' || $_lab === null) continue;
    $_ins->execute([
      ':hn'  => $_hn,
      ':fn'  => to_utf8($_hr['fullname'] ?? ''),
      ':age' => is_numeric($_hr['age']) ? (int)$_hr['age'] : null,
      ':ld'  => $_hr['lab_date'] ?: null,
      ':lt'  => $_hr['lab_time'] ?? null,
      ':dr'  => to_utf8($_hr['doctor'] ?? ''),
      ':ln'  => $_lab,
      ':res' => (string)($_hr['result'] ?? ''),
      ':pt'  => $_hr['patient_type'] ?? 'OPD',
      ':lon' => $_lon,
    ]);
  }
  unset($_syncSql, $_s, $_syncRows, $_ins, $_hr);
} catch (Throwable $_e) {
  // silent — ไม่รบกวน UI หาก HOSxP ไม่ตอบ
}
endif;

$w = ["lab_date BETWEEN :s AND :e"];
$p = [':s'=>$start, ':e'=>$end];
if ($status==='0') { $w[] = "status=0"; }
if ($status==='1') { $w[] = "status=1"; }
if ($lab !== 'all' && $lab !== '') {
  $w[] = "lab_name LIKE :lab";
  $p[':lab'] = '%'.$lab.'%';
}

/* ---------------- Query ---------------- */
$sql = "SELECT id, hn, fullname, age, lab_date, lab_time, doctor,
               lab_name, result, patient_type, lab_order_number,
               reported_by_id, reported_by_name, reported_date, reported_time,
               status, attempt, last_attempt_at, out_ref, last_error,
               created_at, sent_at, line_message_id
        FROM pharm_lab_queue
        WHERE ".implode(' AND ', $w)."
        ORDER BY lab_date DESC, id DESC
        LIMIT 2000";
try {
  $stmt = $dbcon->prepare($sql);
  $stmt->execute($p);
  $rows = $stmt->fetchAll();
} catch (Throwable $e) {
  $rows = [];
  $queryError = $e->getMessage();
}



if (!defined('PHARM_LAB_UI_ACTION_TOKEN')) {
  define('PHARM_LAB_UI_ACTION_TOKEN', hash('sha256', __DIR__ . '/pharm_lab_queue_ui.php' . php_uname() . date('Y-m-d')));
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

/* Map lab_name → risk color class (UI preview เท่านั้น — payload จริงใช้ pharmRisk() ใน flex_pharm) */
function pharm_ui_chip($labName, $result){
  $ln = mb_strtolower((string)$labName, 'UTF-8');
  // ดึงเลขนำหน้าออกจากผลที่มี flag เช่น "10.10 R" → 10.10 (ให้ตรงกับ classifier ฝั่ง ingest)
  $x  = (preg_match('/^\d+(?:\.\d+)?/', trim((string)$result), $m)) ? (float)$m[0] : null;
  if (strpos($ln,'inr')!==false){
    if ($x!==null && $x>=5.0)  return ['วิกฤต','status-fail'];
  }
  if (strpos($ln,'depakin')!==false && $x!==null && $x>150)   return ['สูง','status-fail'];
  if (strpos($ln,'lithium')!==false && $x!==null && $x>1.2)   return ['สูง','status-fail'];
  if ((strpos($ln,'phenytoin')!==false||strpos($ln,'dilantin')!==false) && $x!==null && $x>20) return ['สูง','status-fail'];
  return ['เฝ้าระวัง','status-pending'];
}

$PAGE_TITLE = 'คิวแจ้งเตือน Lab ห้องยา';
$PAGE_ICON  = 'fa-file-prescription';
$PAGE_KEY   = 'pharm';
$EXTRA_HEAD = queue_head('#4f46e5');

$Q = [
  'self' => 'pharm_lab_queue_ui.php', 'title' => $PAGE_TITLE, 'icon' => 'flask-conical', 'filterKey' => 'pharm_lab',
  'action' => 'pharm_lab_queue_action.php', 'token' => PHARM_LAB_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#plSyncModal',
  'error' => $queryError ?? null,
  'errorHint' => 'ดู schema ได้ในไฟล์ <code>pharm_lab_queue.sql</code>',
  'links' => [
    'ตัวอย่าง Flex' => 'pharm_flex_preview.php',
    'ดึง + ส่งคิวที่ค้าง (7 วันล่าสุด)' => 'pharm_lab.php?mode=both',
    'ดึงย้อนหลังตั้งแต่ มิ.ย. 2568' => 'pharm_lab.php?mode=ingest&start=2025-06-01&end=' . date('Y-m-d'),
  ],
  'filters' => [['name' => 'lab', 'label' => 'Lab', 'value' => $lab, 'options' => ['all' => 'Lab: ทั้งหมด', 'INR' => 'INR', 'Depakin' => 'Depakin level', 'Lithium' => 'Lithium level', 'Phenytoin' => 'Phenytoin level']]],
  'search' => 'ค้นหา HN / ชื่อ / Lab', 'dateLabel' => 'วันที่ออกผล',
  'fields' => ['อายุ', 'Lab', 'ผลตรวจ', 'ระดับ', 'เวลา', 'แพทย์', 'ประเภท', 'ผู้รายงาน'],
  /* เพดาน 8 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 8, fn($r) => [
    'date' => $r['lab_date'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . $r['lab_name'] . ' ' . $r['result'] . ' · ' . pharm_ui_chip($r['lab_name'] ?? '', $r['result'] ?? null)[0],
    'sub'  => 'HN ' . $r['hn'] . ' · อายุ ' . $r['age'] . ' ปี · ' . $r['patient_type'],
    'values' => [$r['age'], $r['lab_name'], $r['result'], pharm_ui_chip($r['lab_name'] ?? '', $r['result'] ?? null)[0], substr((string)$r['lab_time'], 0, 5), $r['doctor'], $r['patient_type'], trim((string)($r['reported_by_name'] ?? '')) ?: 'ยังไม่รายงาน'],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="plSyncModal" tabindex="-1" aria-labelledby="plSyncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header" style="background:linear-gradient(135deg,#1d4ed8,#1e3a8a); color:#fff; border:none">
        <h5 class="modal-title" id="plSyncModalLabel">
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
              <input type="date" id="plSyncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="plSyncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">
            <span class="msi me-1" style="font-size:1rem">science</span>รหัส Lab (lab_items_code)
          </label>
          <input type="text" id="plSyncLabCodes" class="form-control font-monospace"
                 value="539,2368,697,2388,2370"
                 placeholder="คั่นด้วย , เช่น 539,2368,697,2388,2370">
          <div class="form-text">
            INR=<code>539</code>, Depakin=<code>2368</code>,
            Lithium=<code>697,2388</code>, Phenytoin=<code>2370</code>
          </div>
        </div>
        <div class="p-2 rounded" style="background:#fefce8; border:1px solid #fde68a; font-size:.8rem; color:#92400e">
          <span class="msi me-1">info</span>
          <strong>Recheck เท่านั้น — ไม่ส่ง LINE</strong><br>
          ดึงข้อมูลจาก <strong>lab_head + lab_order</strong> ใน HOSxP เฉพาะผลที่ถึงเกณฑ์วิกฤต
          (INR≥5, Depakin>150, Lithium>1.2, Phenytoin>20) แล้วแสดงในตาราง
          <u>โดยไม่ส่งการแจ้งเตือน</u>
        </div>
        <div id="plSyncResult"></div>
      </div>
      <div class="modal-footer" style="border:none; padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary px-4" id="plSyncBtn" onclick="doPlSync()">
          <span class="msi me-1" id="plSyncIcon">sync</span>
          <span id="plSyncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('pharm_lab'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function doPlSync() {
  var btn      = document.getElementById("plSyncBtn");
  var icon     = document.getElementById("plSyncIcon");
  var btnText  = document.getElementById("plSyncBtnText");
  var result   = document.getElementById("plSyncResult");
  var start    = document.getElementById("plSyncStart").value;
  var end      = document.getElementById("plSyncEnd").value;
  var labCodes = document.getElementById("plSyncLabCodes").value.trim();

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

  fetch("pharm_lab_queue_action.php", { method:"POST", body: fd })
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
          window.location.href = "pharm_lab_queue_ui.php?msg=imported&imported="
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
