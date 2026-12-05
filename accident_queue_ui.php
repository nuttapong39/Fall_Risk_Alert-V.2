<?php
/**
 * accident_queue_ui.php
 * คิวแจ้งเตือน พ.ร.บ. — รายการ (ซ้าย) + รายละเอียดและตัวอย่างข้อความ LINE (ขวา)
 * — แท็บสถานะ ทั้งหมด / ส่งไม่ได้ / รอส่ง / ส่งแล้ว
 * — ส่งเดี๋ยวนี้ / ให้ส่งรอบถัดไป / ล้างข้อความผิดพลาด ทั้งรายตัวและหลายรายการ (ยืนยันก่อนเสมอ)
 * — มุมมองตาราง: DataTable พร้อม Export Excel + Print
 * — ?preview=ID คืน HTML ตัวอย่างการ์ด LINE ของแถวนั้น (ต้อง login)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/filter_modal.php';   // ปุ่ม+modal แก้เงื่อนไขดึงข้อมูล
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

/* ---------- ตัวอย่างข้อความ LINE ของแถวเดียว (สร้างจาก builder ตัวจริง) ---------- */
if (isset($_GET['preview'])) {
    require_once __DIR__ . '/flex_accident.php';
    require_once __DIR__ . '/partials/flex_html.php';
    $st = $dbcon->prepare("SELECT * FROM accident_queue WHERE id = :id");
    $st->execute([':id' => (int)$_GET['preview']]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: text/html; charset=utf-8');
    if (!$r) { http_response_code(404); exit('ไม่พบรายการ'); }
    echo flex_html(buildAccidentPayload(row_to_utf8($r))['messages'][0]['contents']['body']);
    exit;
}

/* ---------- Filters ---------- */
$start   = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end     = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status  = isset($_GET['status']) ? $_GET['status'] : 'all';
$pttypes = isset($_GET['pttypes']) ? trim($_GET['pttypes']) : '';

if (!defined('ACCIDENT_UI_ACTION_TOKEN')) {
    define('ACCIDENT_UI_ACTION_TOKEN', hash('sha256', __FILE__ . php_uname() . date('Y-m-d')));
}

function to_utf8_acc($s) {
    if (!is_string($s)) return $s;
    if (mb_check_encoding($s, 'UTF-8')) return $s;
    foreach (['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc) {
        $t = @iconv($enc, 'UTF-8//IGNORE', $s);
        if ($t !== false && $t !== '') return $t;
        $t = @mb_convert_encoding($s, 'UTF-8', $enc);
        if ($t !== false && $t !== '') return $t;
    }
    return @iconv('UTF-8', 'UTF-8//IGNORE', $s);
}

/* ---------- Query conditions ---------- */
$w = ["regdate BETWEEN :s AND :e"];
$p = [':s' => $start . ' 00:00:00', ':e' => $end . ' 23:59:59'];

if ($status === '0') { $w[] = "status=0"; }
if ($status === '1') { $w[] = "status=1"; }

$ptList = [];
if ($pttypes !== '') {
    $ptList = array_values(array_filter(array_map('trim', explode(',', $pttypes)), fn($x) => $x !== ''));
    $ptList = array_map(fn($x) => preg_replace('/[^A-Z0-9]/i', '', $x), $ptList);
    $ptList = array_values(array_unique($ptList));
}
if ($ptList) {
    $ph = [];
    foreach ($ptList as $i => $code) {
        $k = ":pt{$i}"; $ph[] = $k; $p[$k] = $code;
    }
    $w[] = "pttype IN (" . implode(',', $ph) . ")";
}

$sql = "SELECT id, hn, an, regdate, regtime, pttype, pttname, fullname,
               status, attempt, last_attempt_at, out_ref, last_error,
               created_at, sent_at, line_message_id
        FROM accident_queue
        WHERE " . implode(' AND ', $w) . "
        ORDER BY regdate DESC, id DESC LIMIT 2000";
$stmt = $dbcon->prepare($sql);
$stmt->execute($p);
$rows = $stmt->fetchAll() ?: [];

/* ---------- สถานะต่อแถว ----------
 * ตัวเลข 8 ต้องตรงกับ ACCIDENT_MAX_ATTEMPTS ใน accident_worker.php (ครบแล้ว worker หยุดลอง)
 */
const ACC_UI_MAX_ATTEMPTS = 8;
$items  = [];
$count  = ['all' => 0, 'fail' => 0, 'wait' => 0, 'sent' => 0];
$latest = '';
foreach ($rows as $r) {
    $err     = (string)to_utf8_acc($r['last_error'] ?? '');
    $stopped = (int)$r['status'] !== 1 && (int)$r['attempt'] >= ACC_UI_MAX_ATTEMPTS;
    $state   = (int)$r['status'] === 1 ? 'sent' : (($stopped || $err !== '') ? 'fail' : 'wait');
    $count['all']++; $count[$state]++;
    $latest = max($latest, (string)$r['created_at']);
    $items[] = [
        'id' => (int)$r['id'], 'state' => $state, 'stopped' => $stopped,
        'hn' => (string)$r['hn'], 'an' => (string)$r['an'],
        'name' => (string)to_utf8_acc($r['fullname']),
        'date' => (string)$r['regdate'], 'time' => (string)$r['regtime'],
        'pttype' => (string)$r['pttype'], 'pttname' => (string)to_utf8_acc($r['pttname']),
        'attempt' => (int)$r['attempt'], 'tried' => (string)$r['last_attempt_at'],
        'created' => (string)$r['created_at'], 'sent' => (string)$r['sent_at'],
        'ref' => (string)$r['out_ref'], 'error' => $err,
    ];
}
$defaultCodes = implode(', ', module_filter('accident')['pttypes']);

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

/* ---------- Page setup ---------- */
$PAGE_TITLE = 'คิวแจ้งเตือน พ.ร.บ.';
$PAGE_KEY   = 'accident';
$EXTRA_HEAD = '
<link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
<style>
  .q-head { display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
  .q-tile { width:42px; height:42px; border-radius:11px; display:grid; place-items:center; background:#92400e; color:#fff; flex:none; }
  .q-head h1 { font-size:1.3rem; margin:0; }
  .q-sub { font-size:.8rem; color:var(--muted); }
  .q-actions { margin-left:auto; display:flex; gap:8px; flex-wrap:wrap; }
  .q-actions .btn, .q-btn { display:inline-flex; align-items:center; gap:6px; }
  .q-toolbar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:12px; }
  .q-tabs { display:flex; gap:4px; background:var(--nav-ic-bg); padding:4px; border-radius:10px; }
  .q-tabs button { border:0; background:none; border-radius:7px; padding:5px 12px; font:inherit; font-size:.85rem; font-weight:600; color:var(--text); }
  .q-tabs button[aria-pressed=true] { background:var(--card-bg); box-shadow:var(--card-shadow); }
  .q-filter { margin-left:auto; display:flex; gap:6px; flex-wrap:wrap; align-items:center; }
  .q-filter input { width:auto; max-width:180px; }
  .q-filter .flatpickr-input { width:150px; }
  .q-split { display:grid; grid-template-columns:minmax(280px,340px) minmax(0,1fr); gap:12px; align-items:start; }
  .q-split[hidden], .q-tabs[hidden], .q-bulk[hidden] { display:none; }
  .q-list-head { display:flex; align-items:center; gap:8px; padding:8px 12px; border-bottom:1px solid var(--card-border); font-size:.8rem; color:var(--muted); min-height:46px; flex-wrap:wrap; }
  .q-bulk { display:flex; gap:4px; flex-wrap:wrap; width:100%; }
  .q-scroll { max-height:calc(100vh - 290px); min-height:300px; overflow-y:auto; }
  .q-row { display:flex; gap:10px; align-items:flex-start; padding:10px 12px; border-bottom:1px solid var(--card-border); border-left:3px solid transparent; cursor:pointer; }
  .q-row.on { background:var(--blue-50); border-left-color:var(--blue); }
  .q-row input { margin-top:5px; flex:none; }
  .q-row-main { display:block; flex:1; min-width:0; background:none; border:0; padding:0; text-align:left; font:inherit; color:var(--text); }
  .q-line { display:flex; justify-content:space-between; gap:8px; align-items:center; }
  .q-line + .q-line { margin-top:4px; }
  .q-meta { font-size:.76rem; color:var(--muted); }
  .q-chip { display:inline-flex; align-items:center; gap:4px; border-radius:999px; padding:1px 9px; font-size:.74rem; font-weight:700; white-space:nowrap; flex:none; }
  .q-chip.fail { background:#fee2e2; color:#991b1b; }
  .q-chip.wait { background:#fef3c7; color:#92400e; }
  .q-chip.sent { background:#dcfce7; color:#166534; }
  .q-detail { padding:18px; }
  .q-detail h2 { font-size:1.2rem; margin:0; }
  .q-error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; border-radius:10px; padding:10px 14px; font-size:.85rem; margin-top:12px; }
  .q-error pre { white-space:pre-wrap; overflow-wrap:anywhere; font-size:.75rem; margin:6px 0 0; }
  .q-cols { display:grid; grid-template-columns:minmax(0,1fr) 300px; gap:18px; margin-top:14px; }
  .q-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; margin:0; }
  .q-fields dt { font-size:.74rem; color:var(--muted); font-weight:400; }
  .q-fields dd { margin:0; font-weight:600; font-size:.9rem; overflow-wrap:anywhere; }
  .q-history { font-size:.84rem; padding-left:1.2rem; margin:6px 0 0; }
  .q-preview { background:#fff; border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; color:#111827; line-height:1.4; min-height:120px; }
  .q-foot { display:flex; gap:8px; flex-wrap:wrap; border-top:1px solid var(--card-border); margin-top:16px; padding-top:14px; }
  .q-empty { padding:40px 16px; text-align:center; color:var(--muted); font-size:.88rem; }
  @media (max-width: 1399.98px) { .q-cols { grid-template-columns:minmax(0,1fr); } .q-preview { max-width:340px; } }
  @media (max-width: 767.98px) { .q-split { grid-template-columns:minmax(0,1fr); } .q-filter { margin-left:0; } }

  #accSyncResult { display:none; border-radius:8px; padding:10px 14px; font-size:.85rem; font-weight:500; margin-top:10px }
  #accSyncResult.ok  { background:#dcfce7; color:#166534 }
  #accSyncResult.err { background:#fee2e2; color:#991b1b }
</style>
';

require_once __DIR__ . '/partials/header.php';
?>

<?php if ($flash):
  [$ft, $fm] = explode(':', $flash, 2) + ['info',''];
  $ftMap  = ['success'=>'alert-success','info'=>'alert-info','warning'=>'alert-warning','danger'=>'alert-danger'];
  $ftIcon = ['success'=>'check_circle','info'=>'info','warning'=>'warning','danger'=>'error'];
?>
<div class="alert <?= $ftMap[$ft]??'alert-info' ?> d-flex align-items-center gap-2 mb-3"
     style="border-radius:10px; font-size:.9rem">
  <span class="msi"><?= $ftIcon[$ft]??'info' ?></span> <?= $fm ?>
</div>
<?php endif; ?>

<div class="q-head">
  <span class="q-tile"><?= ic('car', 22) ?></span>
  <div>
    <h1>พ.ร.บ. และประกันสังคมต่างจังหวัด</h1>
    <div class="q-sub">รหัสสิทธิที่ดึง <?= htmlspecialchars($defaultCodes) ?><?= $latest ? ' · เข้าคิวล่าสุด ' . htmlspecialchars(substr($latest, 0, 16)) : '' ?></div>
  </div>
  <div class="q-actions">
    <?= filter_edit_button('accident') ?>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="qViewBtn" aria-pressed="false">
      <?= ic('table', 15) ?> <span>มุมมองตาราง</span>
    </button>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#accSyncModal">
      <?= ic('download', 15) ?> ดึงข้อมูลจาก HOSxP
    </button>
  </div>
</div>
<?= filter_flash_html() ?>

<div class="q-toolbar">
  <div class="q-tabs" id="qTabs">
    <?php foreach (['all'=>'ทั้งหมด','fail'=>'ส่งไม่ได้','wait'=>'รอส่ง','sent'=>'ส่งแล้ว'] as $k => $label): ?>
      <button type="button" data-tab="<?= $k ?>" aria-pressed="<?= $k === 'all' ? 'true' : 'false' ?>"><?= $label ?> <?= $count[$k] ?></button>
    <?php endforeach; ?>
  </div>
  <form class="q-filter" method="get">
    <input type="date" class="form-control form-control-sm" name="start" value="<?= htmlspecialchars($start) ?>" aria-label="ตั้งแต่วันที่">
    <span class="q-meta">ถึง</span>
    <input type="date" class="form-control form-control-sm" name="end" value="<?= htmlspecialchars($end) ?>" aria-label="ถึงวันที่">
    <input type="text" class="form-control form-control-sm" name="pttypes" value="<?= htmlspecialchars($pttypes) ?>" placeholder="สิทธิ: ทั้งหมด" aria-label="รหัสสิทธิ คั่นด้วย ,">
    <button class="btn btn-outline-primary btn-sm q-btn"><?= ic('filter', 14) ?> แสดง</button>
    <a class="btn btn-outline-secondary btn-sm q-btn" href="accident_queue_ui.php" title="รีเซ็ตตัวกรอง" aria-label="รีเซ็ตตัวกรอง"><?= ic('rotate-ccw', 15) ?></a>
    <input type="search" class="form-control form-control-sm" id="qSearch" placeholder="ค้นหา HN / AN / ชื่อ" aria-label="ค้นหา">
  </form>
</div>

<!-- รายการ + รายละเอียด -->
<div class="q-split" id="qSplit">
  <div class="card">
    <div class="q-list-head">
      <input class="form-check-input mt-0" type="checkbox" id="qAll" aria-label="เลือกทุกรายการที่แสดง">
      <span id="qInfo"></span>
      <div class="q-bulk" id="qBulk" hidden>
        <button type="button" class="btn btn-primary btn-sm q-btn" data-bulk="send_now"><?= ic('send', 14) ?> ส่งเดี๋ยวนี้</button>
        <button type="button" class="btn btn-outline-secondary btn-sm q-btn" data-bulk="requeue"><?= ic('clock', 14) ?> ส่งรอบถัดไป</button>
        <button type="button" class="btn btn-outline-secondary btn-sm q-btn" data-bulk="clear_error"><?= ic('eraser', 14) ?> ล้างข้อผิดพลาด</button>
      </div>
    </div>
    <div class="q-scroll">
      <div id="qList"></div>
      <div class="p-2 text-center" id="qMoreWrap" hidden><button type="button" class="btn btn-link btn-sm" id="qMore">แสดงเพิ่ม</button></div>
    </div>
  </div>
  <div class="card q-detail" id="qDetail" aria-live="polite"></div>
</div>

<!-- มุมมองตาราง (ส่งออก Excel / พิมพ์) -->
<div class="card p-3" id="qTable" hidden>
  <div class="table-responsive">
    <table id="tblAcc" class="table table-hover align-middle nowrap mb-0" style="width:100%">
      <thead><tr>
        <th>ID</th><th>สถานะ</th><th>HN</th><th>AN</th><th>ชื่อ-สกุล</th><th>วันที่ Reg</th><th>เวลา</th>
        <th>pttype</th><th>สิทธิ</th><th>Attempt</th><th>Last Attempt</th><th>Out Ref</th><th>Error</th><th>Created</th><th>Sent</th>
      </tr></thead>
      <tbody>
        <?php foreach ($items as $r): ?>
        <tr>
          <td><?= $r['id'] ?></td>
          <td><span class="q-chip <?= $r['state'] ?>"><?= ['fail'=>'ส่งไม่ได้','wait'=>'รอส่ง','sent'=>'ส่งแล้ว'][$r['state']] ?></span></td>
          <?php foreach (['hn','an','name','date','time','pttype','pttname','attempt','tried','ref','error','created','sent'] as $k): ?>
          <td<?= $k === 'error' ? ' style="max-width:220px;white-space:normal;color:#b91c1c"' : '' ?>><?= htmlspecialchars((string)$r[$k]) ?></td>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="bulkForm" method="post" action="accident_queue_action.php" hidden>
  <input type="hidden" name="token"  value="<?= htmlspecialchars(ACCIDENT_UI_ACTION_TOKEN) ?>">
  <input type="hidden" name="action" id="accAction" value="">
  <div id="qIds"></div>
</form>

<template id="qIcons">
  <span data-i="fail"><?= ic('circle-x', 13) ?></span><span data-i="wait"><?= ic('clock', 13) ?></span><span data-i="sent"><?= ic('circle-check', 13) ?></span>
  <span data-i="send"><?= ic('send', 15) ?></span><span data-i="requeue"><?= ic('clock', 15) ?></span><span data-i="clear"><?= ic('eraser', 15) ?></span>
  <span data-i="history"><?= ic('history', 15) ?></span><span data-i="chat"><?= ic('message-circle', 15) ?></span>
</template>

<!-- ═══ Sync from HOSxP Modal ═══ -->
<div class="modal fade" id="accSyncModal" tabindex="-1" aria-labelledby="accSyncModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:14px; overflow:hidden">
      <div class="modal-header" style="background:linear-gradient(135deg,#d97706,#92400e); color:#fff; border:none">
        <h5 class="modal-title" id="accSyncModalLabel">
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
              <input type="date" id="accSyncStart" class="form-control"
                     value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
            </div>
            <div class="col-auto d-flex align-items-center text-muted">ถึง</div>
            <div class="col">
              <input type="date" id="accSyncEnd" class="form-control"
                     value="<?= date('Y-m-d') ?>">
            </div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">
            <span class="msi me-1" style="font-size:1rem">badge</span>รหัสสิทธิ (pttype)
          </label>
          <input type="text" id="accSyncPttypes" class="form-control font-monospace"
                 value="<?= htmlspecialchars(implode(',', module_filter('accident')['pttypes'])) ?>"
                 placeholder="เช่น 33,35,36,39">
          <div class="form-text">คั่นด้วย <code>,</code> — ดูรหัสสิทธิ พ.ร.บ./ประกันสังคมจากระบบ HOSxP</div>
        </div>
        <div class="p-2 rounded" style="background:#fef3c7; border:1px solid #fde68a; font-size:.8rem; color:#92400e">
          <span class="msi me-1">info</span>
          ระบบจะ Query จาก <strong>ovst</strong> ใน HOSxP แล้ว Upsert เข้า <code>accident_queue</code>
          รายการที่มีอยู่แล้วจะอัปเดตชื่อและสิทธิ โดยไม่รีเซ็ตสถานะการส่ง
        </div>
        <div id="accSyncResult"></div>
      </div>
      <div class="modal-footer" style="border:none; padding-top:0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-warning px-4" id="accSyncBtn" onclick="doAccSync()">
          <span class="msi me-1" id="accSyncIcon">sync</span>
          <span id="accSyncBtnText">Sync ข้อมูล</span>
        </button>
      </div>
    </div>
  </div>
</div>

<?php render_filter_modal('accident'); ?>

<?php
$EXTRA_FOOTER = '
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script>
window.ACC_ROWS = ' . json_encode($items, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';
window.ACC_TAB = ' . json_encode(['0' => 'wait', '1' => 'sent'][$status] ?? 'all') . ';
</script>
<script src="assets/js/accident_queue.js?v=' . (int)@filemtime(__DIR__ . '/assets/js/accident_queue.js') . '"></script>
<script>
// ── Sync from HOSxP (AJAX) ────────────────────────────────────────────────
function doAccSync() {
  var btn     = document.getElementById("accSyncBtn");
  var icon    = document.getElementById("accSyncIcon");
  var btnText = document.getElementById("accSyncBtnText");
  var result  = document.getElementById("accSyncResult");
  var start   = document.getElementById("accSyncStart").value;
  var end     = document.getElementById("accSyncEnd").value;
  var pttypes = document.getElementById("accSyncPttypes").value.trim();

  if (!pttypes) {
    result.style.display = "block";
    result.className = "err";
    result.textContent = "กรุณาระบุรหัสสิทธิ (pttype)";
    return;
  }

  btn.disabled = true;
  icon.textContent = "sync";
  icon.classList.add("msi-spin");
  btnText.textContent = "กำลัง Sync...";
  result.style.display = "none";

  var fd = new FormData();
  fd.append("action",  "import_hosxp");
  fd.append("start",   start);
  fd.append("end",     end);
  fd.append("pttypes", pttypes);

  fetch("accident_queue_action.php", { method:"POST", body: fd })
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
          window.location.href = "accident_queue_ui.php?msg=imported&imported="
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
</script>
';
require_once __DIR__ . '/partials/footer.php';
?>
