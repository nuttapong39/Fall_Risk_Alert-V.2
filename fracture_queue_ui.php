<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'fracture_queue', fn($r) => buildFracturePayload($r));
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');

// ---------------- Filters ----------------
$start  = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end    = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'all'; // all | 0 | 1

$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s'=>$start.' 00:00:00', ':e'=>$end.' 23:59:59'];
if ($status==='0') { $w[] = "status=0"; }
if ($status==='1') { $w[] = "status=1"; }

/* ไม่กรอง age/pdx_code ซ้ำที่หน้านี้ — fracture_queue ถูกคัดกรองโดย fracture_source_rows() แล้ว
   ตามเงื่อนไขจาก store (แก้ผ่านปุ่ม "แก้ไขเงื่อนไขดึงข้อมูล") การกรองซ้ำด้วยค่าคงที่เดิม
   จะทำให้เคสที่ ingest ด้วยเกณฑ์ใหม่ (หลังแก้ modal) ไม่ขึ้นหน้าคิว */

// ---------------- Query ----------------
$sql = "SELECT id, visit_vn, hn, fullname, cid, hometel, age, sex, address,
               pdx_code, pdx_name, vstdate, mainstation,
               status, attempt, last_attempt_at, out_ref, last_error,
               created_at, sent_at, line_message_id
        FROM fracture_queue
        WHERE ".implode(' AND ', $w)."
        ORDER BY vstdate DESC, id DESC
        LIMIT 2000";
$stmt = $dbcon->prepare($sql);
$stmt->execute($p);
$rows = $stmt->fetchAll();


/* UTF-8 helper */
function to_utf8($s){
  if(!is_string($s)) return $s;
  if(mb_check_encoding($s,'UTF-8')) return $s;
  foreach(['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc){
    $t=@iconv($enc,'UTF-8//IGNORE',$s); if($t!==false && $t!=='') return $t;
    $t=@mb_convert_encoding($s,'UTF-8',$enc); if($t!==false && $t!=='') return $t;
  }
  return @iconv('UTF-8','UTF-8//IGNORE',$s);
}

if (!defined('FRACTURE_UI_ACTION_TOKEN')) {
  define('FRACTURE_UI_ACTION_TOKEN', hash('sha256', __DIR__ . '/fracture_queue_ui.php' . php_uname() . date('Y-m-d')));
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

$PAGE_TITLE = 'คิวแจ้งเตือนพลัดตก / หกล้ม';
$PAGE_ICON  = 'fa-person-falling';
$PAGE_KEY   = 'fracture';
$EXTRA_HEAD = queue_head('#059669');

$Q = [
  'self' => 'fracture_queue_ui.php', 'title' => $PAGE_TITLE, 'icon' => 'bone', 'filterKey' => 'fracture',
  'action' => 'fracture_queue_action.php', 'token' => FRACTURE_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#frcSyncModal',
  'links' => [
    'Dashboard' => 'dashboard.php?module=fracture',
    'ตัวอย่าง Flex' => 'fracture_flex_preview.php',
    'รายงานรายวัน' => 'fracture_report_daily.php',
  ],
  'search' => 'ค้นหา HN / ชื่อ / ICD-10', 'dateLabel' => 'วันรับบริการ',
  'fields' => ['อายุ', 'เพศ', 'ที่อยู่', 'ICD-10', 'การวินิจฉัย', 'สถานบริการหลัก'],
  /* เพดาน 8 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 8, fn($r) => [
    'date' => $r['vstdate'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . $r['pdx_code'] . ' · ' . $r['age'] . ' ปี',
    'sub'  => 'HN ' . $r['hn'] . ' · ' . ($r['sex'] ?: '-') . ' อายุ ' . $r['age'] . ' ปี',
    'values' => [$r['age'], $r['sex'], $r['address'], $r['pdx_code'], $r['pdx_name'], $r['mainstation']],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="frcSyncModal" tabindex="-1" aria-labelledby="frcSyncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header" style="background:linear-gradient(135deg,#059669,#065f46); color:#fff; border:none">
        <h5 class="modal-title" id="frcSyncModalLabel">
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
              <input type="date" id="frcSyncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="frcSyncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">
            <span class="msi me-1" style="font-size:1rem">elderly</span>อายุขั้นต่ำ (ปี)
          </label>
          <input type="number" id="frcSyncMinAge" class="form-control" min="0" max="120"
                 value="<?= (int)(module_filter('fracture')['min_age'] ?? 60) ?>">
          <div class="form-text">ค่าเริ่มต้น 60 ปี — กรอง ICD W00–W19 และ S-codes กระดูกหัก</div>
        </div>
        <div class="p-2 rounded" style="background:#d1fae5; border:1px solid #6ee7b7; font-size:.8rem; color:#065f46">
          <span class="msi me-1">info</span>
          ระบบจะ Query จาก <strong>vn_stat</strong> ใน HOSxP แล้ว Upsert เข้า <code>fracture_queue</code>
          รายการที่มีอยู่แล้วจะอัปเดตชื่อและสถานบริการ ไม่รีเซ็ตสถานะการส่ง
        </div>
        <div id="frcSyncResult"></div>
      </div>
      <div class="modal-footer" style="border:none; padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-success px-4" id="frcSyncBtn" onclick="doFrcSync()">
          <span class="msi me-1" id="frcSyncIcon">sync</span>
          <span id="frcSyncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('fracture'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function doFrcSync() {
  var btn     = document.getElementById("frcSyncBtn");
  var icon    = document.getElementById("frcSyncIcon");
  var btnText = document.getElementById("frcSyncBtnText");
  var result  = document.getElementById("frcSyncResult");
  var start   = document.getElementById("frcSyncStart").value;
  var end     = document.getElementById("frcSyncEnd").value;
  var minAge  = document.getElementById("frcSyncMinAge").value;

  btn.disabled = true;
  icon.textContent = "sync";
  icon.classList.add("msi-spin");
  btnText.textContent = "กำลัง Sync...";
  result.style.display = "none";

  var fd = new FormData();
  fd.append("action",  "import_hosxp");
  fd.append("start",   start);
  fd.append("end",     end);
  fd.append("min_age", minAge);

  fetch("fracture_queue_action.php", { method:"POST", body: fd })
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
          window.location.href = "fracture_queue_ui.php?msg=imported&imported="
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
