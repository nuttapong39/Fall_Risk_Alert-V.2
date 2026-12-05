<?php
/**
 * drugitems01.php
 * คิวแจ้งเตือนผู้ป่วยกลุ่มเสี่ยงยาอันตราย (High-Alert Medications)
 * Features: เหมือน fracture_queue_ui.php ทุก feature
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'drug_queue', fn($r) => buildDrugPayload($r));
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
date_default_timezone_set('Asia/Bangkok');

// ─── Filters ─────────────────────────────────────────────────────────────────
$start  = (isset($_GET['start']) && $_GET['start']) ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end    = (isset($_GET['end'])   && $_GET['end'])   ? $_GET['end']   : date('Y-m-d');
$status = $_GET['status'] ?? 'all';
$drug   = trim($_GET['drug'] ?? '');

// ─── Query drug_queue ─────────────────────────────────────────────────────────
$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s' => $start.' 00:00:00', ':e' => $end.' 23:59:59'];
if ($status === '0') { $w[] = "status=0"; }
if ($status === '1') { $w[] = "status=1"; }
if ($drug !== '')    { $w[] = "drug_code=:drug"; $p[':drug'] = $drug; }

$rows      = [];
$tableError = null;
try {
  $sql  = "SELECT id, visit_vn, hn, fullname, cid, hometel, age, sex, address,
                  drug_code, drug_name, vstdate, department, mainstation,
                  status, attempt, last_attempt_at, out_ref, last_error,
                  created_at, sent_at, line_message_id
           FROM   drug_queue
           WHERE  ".implode(' AND ', $w)."
           ORDER  BY vstdate DESC, id DESC
           LIMIT  2000";
  $stmt = $dbcon->prepare($sql);
  $stmt->execute($p);
  $rows = $stmt->fetchAll();
} catch (Throwable $e) {
  $tableError = $e->getMessage();
}


// ─── Drug list for filter dropdown ───────────────────────────────────────────
$drugList = [];
try {
  $drugList = $dbcon->query(
    "SELECT DISTINCT drug_code, drug_name FROM drug_queue ORDER BY drug_name LIMIT 200"
  )->fetchAll();
} catch (Throwable) {}

// ─── Flash messages ───────────────────────────────────────────────────────────
$flash = '';
if (isset($_GET['msg'])) {
  $ok  = (int)($_GET['ok']       ?? 0);
  $fa  = (int)($_GET['fail']     ?? 0);
  $aff = (int)($_GET['affected'] ?? 0);
  $imp = (int)($_GET['imported'] ?? 0);
  $nw  = (int)($_GET['new']      ?? 0);
  $flash = match($_GET['msg']) {
    'sendnow'  => "success:ส่งสำเร็จ {$ok} รายการ".($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'requeued' => "info:Requeue สำเร็จ {$aff} รายการ",
    'cleared'  => "info:ล้าง error สำเร็จ {$aff} รายการ",
    'imported' => "success:Sync จาก HOSxP สำเร็จ {$imp} รายการ (ใหม่ {$nw} รายการ)",
    'no_ids'   => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action'=>"danger:คำสั่งไม่ถูกต้อง",
    'err'      => "danger:เกิดข้อผิดพลาด: ".htmlspecialchars($_GET['detail']??''),
    default    => '',
  };
}

// ─── UTF-8 helper ────────────────────────────────────────────────────────────
function to_utf8_dq($s){
  if(!is_string($s)) return $s;
  if(mb_check_encoding($s,'UTF-8')) return $s;
  foreach(['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc){
    $t=@iconv($enc,'UTF-8//IGNORE',$s); if($t!==false&&$t!=='') return $t;
    $t=@mb_convert_encoding($s,'UTF-8',$enc); if($t!==false&&$t!=='') return $t;
  }
  return @iconv('UTF-8','UTF-8//IGNORE',$s);
}

if (!defined('DRUG_UI_ACTION_TOKEN')) {
  define('DRUG_UI_ACTION_TOKEN', hash('sha256', __DIR__ . '/drugitems01.php' . php_uname() . date('Y-m-d')));
}

// ─── Page variables ───────────────────────────────────────────────────────────
$PAGE_TITLE = 'คิวแจ้งเตือนกลุ่มเสี่ยงยาอันตราย';
$PAGE_KEY   = 'drug';
$EXTRA_HEAD = queue_head('#ea580c');

$drugOptions = ['' => 'ยา: ทั้งหมด'];
foreach ($drugList as $d) $drugOptions[$d['drug_code']] = queue_text($d['drug_code'] . ' — ' . $d['drug_name']);
$Q = [
  'self' => 'drugitems01.php', 'title' => $PAGE_TITLE, 'icon' => 'pill', 'filterKey' => 'drug',
  'action' => 'drug_queue_action.php', 'token' => DRUG_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'sync' => '#syncModal',
  'error' => $tableError ?? null,
  'errorHint' => 'Import ไฟล์ <code>drug_queue.sql</code> · <a href="drug_queue.sql" download>ดาวน์โหลด</a>',
  'filters' => [['name' => 'drug', 'label' => 'ยา', 'value' => $drug, 'options' => $drugOptions]],
  'search' => 'ค้นหา HN / ชื่อ / ยา', 'dateLabel' => 'วันรับบริการ',
  'fields' => ['อายุ', 'เพศ', 'รหัสยา', 'ชื่อยา', 'แผนก / สถานะ', 'สถานบริการ'],
  /* เพดาน 8 ต้องตรงกับตัวส่งอัตโนมัติของโมดูลนี้ (0 = ไม่จำกัด) */
  'items' => queue_items($rows, 8, fn($r) => [
    'date' => $r['vstdate'],
    'meta' => 'HN ' . $r['hn'] . ' · ' . $r['drug_name'],
    'sub'  => 'HN ' . $r['hn'] . ' · ' . ($r['sex'] ?: '-') . ' อายุ ' . $r['age'] . ' ปี',
    'values' => [$r['age'], $r['sex'], $r['drug_code'], $r['drug_name'], $r['department'], $r['mainstation']],
  ]),
];

require_once __DIR__ . '/partials/header.php';
queue_body($Q);
?>

<div class="modal fade" id="syncModal" tabindex="-1" aria-labelledby="syncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header" style="background:linear-gradient(135deg,#ea580c,#d97706); color:#fff; border:none">
        <h5 class="modal-title" id="syncModalLabel">
          <span class="msi me-2">sync</span>Sync ข้อมูลจาก HOSxP
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold" for="syncStart">
            <span class="msi me-1" style="font-size:1rem">calendar_today</span>ช่วงวันที่ดึงข้อมูล
          </label>
          <div class="row g-2">
            <div class="col">
              <input type="date" id="syncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-30 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="syncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold" for="syncIcodes">
            <span class="msi me-1" style="font-size:1rem">medication</span>รหัสยา (icode)
          </label>
          <input type="text" id="syncIcodes" class="form-control font-monospace"
                 value="<?= htmlspecialchars(implode(',', module_filter('drug')['icodes'])) ?>"
                 placeholder="ระบุ icode คั่นด้วย , เช่น 1483860,2234567">
          <div class="form-text">
            คั่นหลาย icode ด้วยเครื่องหมาย <code>,</code> หรือช่องว่าง
          </div>
        </div>
        <div class="p-2 rounded" style="background:#fef3c7; border:1px solid #fde68a; font-size:.8rem; color:#92400e">
          <span class="msi me-1" style="font-size:1rem">info</span>
          ระบบจะ Query จาก <strong>opitemrece</strong> ใน HOSxP แล้ว Upsert เข้า <code>drug_queue</code>
          รายการที่มีอยู่แล้วจะอัปเดตเฉพาะชื่อยาและแผนก ไม่รีเซ็ตสถานะการส่ง
        </div>
        <div id="syncResult"></div>
      </div>
      <div class="modal-footer" style="border:none; padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-warning px-4" id="syncBtn" onclick="doSync()">
          <span class="msi me-1" id="syncIcon">sync</span>
          <span id="syncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('drug'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q) . '
<script>
function doSync() {
  const btn      = document.getElementById("syncBtn");
  const icon     = document.getElementById("syncIcon");
  const btnText  = document.getElementById("syncBtnText");
  const result   = document.getElementById("syncResult");
  const start    = document.getElementById("syncStart").value;
  const end      = document.getElementById("syncEnd").value;
  const icodes   = document.getElementById("syncIcodes").value.trim();

  if (!icodes) {
    result.style.display = "block";
    result.className = "err";
    result.textContent = "กรุณาระบุรหัสยา (icode) อย่างน้อย 1 รายการ";
    return;
  }

  btn.disabled   = true;
  icon.textContent = "sync";
  icon.classList.add("msi-spin");
  btnText.textContent = "กำลัง Sync...";
  result.style.display = "none";

  const fd = new FormData();
  fd.append("action", "import_hosxp");
  fd.append("start",  start);
  fd.append("end",    end);
  fd.append("icodes", icodes);

  fetch("drug_queue_action.php", { method:"POST", body: fd })
    .then(r => r.json())
    .then(data => {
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
        // รีโหลดหน้าหลังจาก 1.5 วินาที
        setTimeout(() => {
          window.location.href = "drugitems01.php?msg=imported&imported="
            + (data.imported||0) + "&new=" + (data.new||0);
        }, 1500);
      }
    })
    .catch(err => {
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
