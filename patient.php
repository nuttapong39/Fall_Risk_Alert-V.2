<?php
/**
 * patient.php — คิวแจ้งเตือนผู้ป่วยกลุ่มเสี่ยงจิตเวช / ทำร้ายตนเอง
 *  - อ่านข้อมูลจากตาราง patient_queue (โครงสร้างเดียวกับ fracture_queue)
 *  - กรองตาม ICD-10: T71 / X60–X69 / X70 / X84
 *  - ใช้ partials/header.php + footer.php (AdminLTE + Bootstrap5)
 *  - ใช้ DataTables + SweetAlert + Bulk action bar
 */
// ต้อง login ก่อน (ต้องอยู่ก่อนโค้ดที่อ่าน/ส่งข้อมูลผู้ป่วย)
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/queue_page.php';
queue_preview($dbcon, 'patient_queue', fn($r) => buildPatientPayload($r));
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
date_default_timezone_set('Asia/Bangkok');

// ---------------- Filters ----------------
// default start = 2025-06-01 เพื่อให้เห็นผู้ป่วยเก่าตั้งแต่ พ.ศ. 2568 (ปี 2568–2569)
// ตรงตามเจตนาเดิมของ patient.php เวอร์ชันก่อน update
// *หมายเหตุ*: filter นี้ใช้กับ patient_queue.created_at (วันที่ถูกเพิ่มเข้าคิว) ไม่ใช่ vstdate
$DEFAULT_PATIENT_START = date('Y-m-d', strtotime('-90 days'));
$start  = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : $DEFAULT_PATIENT_START;
$end    = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'all'; // all | 0 | 1

$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s'=>$start.' 00:00:00', ':e'=>$end.' 23:59:59'];
if ($status==='0') { $w[] = "status=0"; }
if ($status==='1') { $w[] = "status=1"; }

/* ไม่กรอง pdx_code ที่หน้านี้ — patient_queue ถูกคัดกรอง ICD-10 โดย patient_ingest.php แล้ว
   (การกรองซ้ำด้วย whitelist แคบ T71/X60–X69/X70/X84 ทำให้เคสที่ ingest+ส่งแล้ว
   เช่น T399/T50x/T60x ไม่ขึ้นหน้าคิว) */

// ---------------- Query ----------------
$sql = "SELECT id, visit_vn, hn, fullname, cid, hometel, age, sex, address,
               pdx_code, pdx_name, vstdate, mainstation,
               status, attempt, last_attempt_at, out_ref, last_error,
               created_at, sent_at, line_message_id
        FROM patient_queue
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

if (!defined('PATIENT_UI_ACTION_TOKEN')) {
  define('PATIENT_UI_ACTION_TOKEN', UI_ACTION_TOKEN);
}

/* ---------- Flash message ---------- */
$flash = '';
if (isset($_GET['msg'])) {
  $ok  = (int)($_GET['ok']       ?? 0);
  $fa  = (int)($_GET['fail']     ?? 0);
  $aff = (int)($_GET['affected'] ?? 0);
  $flash = match($_GET['msg']) {
    'sendnow'    => "success:ส่งสำเร็จ {$ok} รายการ" . ($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'requeued'   => "info:ตั้งกลับเป็นรอส่งแล้ว {$aff} รายการ",
    'cleared'    => "info:ล้าง error สำเร็จ {$aff} รายการ",
    'no_ids'     => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action' => "danger:คำสั่งไม่ถูกต้อง",
    'err'        => "danger:เกิดข้อผิดพลาด: " . htmlspecialchars((string)($_GET['detail'] ?? '')),
    default      => '',
  };
}

$PAGE_TITLE = 'คิวแจ้งเตือนจิตเวช / ทำร้ายตนเอง';
$PAGE_ICON  = 'fa-brain';
$PAGE_KEY   = 'patient';
$EXTRA_HEAD = queue_head('#dc2626');

$Q = [
  'self' => 'patient.php', 'title' => $PAGE_TITLE, 'icon' => 'brain', 'filterKey' => 'patient',
  'action' => 'patient_action.php', 'token' => PATIENT_UI_ACTION_TOKEN, 'actions' => ['send_now', 'requeue', 'clear_error'],
  'start' => $start, 'end' => $end, 'flash' => $flash,
  'error' => $queryError ?? null,
  'errorHint' => 'ดู schema ได้ในไฟล์ <code>sql/patient_queue.sql</code>',
  'links' => [
    'ตัวอย่าง Flex' => 'patient_flex_preview.php',
    'ดึง + ส่งคิวที่ค้าง (7 วันล่าสุด)' => 'patient_ingest.php',
    'ดึงย้อนหลังตั้งแต่ มิ.ย. 2568' => 'patient_ingest.php?start=2025-06-01&end=' . date('Y-m-d'),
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

<?php render_filter_modal('patient'); ?>

<?php
$EXTRA_FOOTER = queue_footer($Q);
require_once __DIR__ . '/partials/footer.php';
