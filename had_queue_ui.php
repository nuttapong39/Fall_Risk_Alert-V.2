<?php
/**
 * had_queue_ui.php — คิวแจ้งเตือน HAD Alert (High Alert Drug)
 *  - รายการ (ซ้าย) + รายละเอียดและตัวอย่างข้อความ LINE (ขวา) · มุมมองตาราง (Excel/พิมพ์)
 *  - ?preview=ID คืน HTML ตัวอย่างการ์ด LINE ของแถวนั้น (ต้อง login)
 *  - อ่านจาก had_queue (MedAlert_DB)
 *  - เงื่อนไขดึงข้อมูล = icode (คั่น ,) แก้ผ่านปุ่ม "แก้ไขเงื่อนไขดึงข้อมูล"
 *  - ปุ่ม: แก้เงื่อนไข · Sync จาก HOSxP · ดูตัวอย่าง Flex · Dashboard · รายงานรายวัน
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/partials/filter_modal.php';
require_once __DIR__ . '/auth_guard.php';
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

if (!function_exists('to_utf8_had')) {
  function to_utf8_had($s) {
    if (!is_string($s)) return $s;
    if (mb_check_encoding($s, 'UTF-8')) return $s;
    foreach (['TIS-620','TIS620','Windows-874','CP874','ISO-8859-11','ISO-8859-1'] as $enc) {
      $t = @iconv($enc, 'UTF-8//IGNORE', $s); if ($t !== false && $t !== '') return $t;
      $t = @mb_convert_encoding($s, 'UTF-8', $enc); if ($t !== false && $t !== '') return $t;
    }
    return @iconv('UTF-8', 'UTF-8//IGNORE', $s);
  }
}

/* ---------- ตัวอย่างข้อความ LINE ของแถวเดียว (สร้างจาก builder ตัวจริง) ---------- */
if (isset($_GET['preview'])) {
  require_once __DIR__ . '/flex_builders.php';
  require_once __DIR__ . '/covid_lib.php';       // row_to_utf8()
  require_once __DIR__ . '/partials/flex_html.php';
  $st = $dbcon->prepare("SELECT * FROM had_queue WHERE id = :id");
  $st->execute([':id' => (int)$_GET['preview']]);
  $r = $st->fetch(PDO::FETCH_ASSOC);
  header('Content-Type: text/html; charset=utf-8');
  if (!$r) { http_response_code(404); exit('ไม่พบรายการ'); }
  echo flex_html(buildHadPayload(row_to_utf8($r))['messages'][0]['contents']['body']);
  exit;
}

/* ---------- Filters ---------- */
$start = isset($_GET['start']) && $_GET['start'] ? $_GET['start'] : date('Y-m-d', strtotime('-90 days'));
$end   = isset($_GET['end'])   && $_GET['end']   ? $_GET['end']   : date('Y-m-d');
$status = $_GET['status'] ?? 'all';
$icode  = isset($_GET['icode']) ? trim($_GET['icode']) : '';

if (!defined('HAD_UI_ACTION_TOKEN')) {
  define('HAD_UI_ACTION_TOKEN', UI_ACTION_TOKEN);
}

/* ---------- Query ---------- */
$w = ["vstdate BETWEEN :s AND :e"];
$p = [':s' => $start, ':e' => $end];
if ($status === '0' || $status === '1') { $w[] = "status = :st"; $p[':st'] = (int)$status; }
if ($icode !== '')                      { $w[] = "icode = :c"; $p[':c'] = $icode; }
$where = implode(' AND ', $w);

$rows = [];
try {
  $st = $dbcon->prepare("SELECT * FROM had_queue WHERE $where ORDER BY vstdate DESC, id DESC");
  $st->execute($p);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $queryError = $e->getMessage(); }

$icodes = [];
try {
  $icodes = $dbcon->query("SELECT DISTINCT icode FROM had_queue WHERE icode <> '' ORDER BY icode")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) { /* ตารางยังว่าง */ }

/* ---------- Flash ---------- */
$flash = '';
if (isset($_GET['msg'])) {
  $aff = (int)($_GET['affected'] ?? 0);
  $ok  = (int)($_GET['ok'] ?? 0);
  $fa  = (int)($_GET['fail'] ?? 0);
  $flash = match ($_GET['msg']) {
    'sendnow'    => "success:ส่งสำเร็จ {$ok} รายการ" . ($fa > 0 ? " / ล้มเหลว {$fa} รายการ" : ''),
    'cleared'    => "success:ล้าง Error แล้ว {$aff} รายการ",
    'imported'   => "success:Sync จาก HOSxP สำเร็จ " . (int)($_GET['imported'] ?? 0) . " รายการ (ใหม่ " . (int)($_GET['new'] ?? 0) . " รายการ)",
    'no_ids'     => "warning:ยังไม่ได้เลือกรายการ",
    'bad_action' => "danger:คำสั่งไม่ถูกต้อง",
    'win_saved'  => "success:บันทึกช่วงเวลาแจ้งเตือนแล้ว — มีผลกับรอบส่งอัตโนมัติถัดไป",
    'win_off'    => "success:ปิดช่วงเวลาแจ้งเตือนแล้ว — กลับไปส่งอัตโนมัติตลอด 24 ชม.",
    'win_bad'    => "danger:เวลาไม่ถูกต้อง (ต้องเป็น HH:MM แบบ 24 ชม.) — ยังไม่บันทึก ใช้ค่าเดิมต่อไป",
    'win_err'    => "danger:บันทึกช่วงเวลาไม่สำเร็จ — ตรวจสิทธิ์เขียนโฟลเดอร์ secrets/",
    'err'        => "danger:เกิดข้อผิดพลาด: " . htmlspecialchars((string)($_GET['detail'] ?? '')),
    default      => '',
  };
}

$icodesNow = module_filter('had')['icodes'] ?? [];
$cfgSummary = $icodesNow ? implode(', ', $icodesNow) : '(ยังไม่ได้ตั้งเงื่อนไข)';

/* ช่วงเวลาแจ้งเตือน (Alert Window) — จำกัดเฉพาะการส่งอัตโนมัติของ worker (ดู docs/adr/0004, เดิม 0003) */
$win     = alert_window('had');
$winOpen = alert_window_is_open('had');
$winSum  = alert_window_summary('had');

/* ---------- สถานะต่อแถว ----------
 * ตัวเลข 8 ต้องตรงกับ $maxTry ของ had_send_pending() ใน HAD.php
 * manual = รอส่งที่ตัวส่งอัตโนมัติจะไม่หยิบ: นอกช่วงเวลาแจ้งเตือน (ตัดสินด้วย Rx Time, docs/adr/0005) หรือครบจำนวนครั้ง
 */
const HAD_UI_MAX_ATTEMPTS = 8;
$items  = [];
$count  = ['all' => 0, 'fail' => 0, 'wait' => 0, 'manual' => 0, 'sent' => 0];
$latest = '';
foreach ($rows as $r) {
  $err     = (string)to_utf8_had($r['last_error'] ?? '');
  $isRx    = !empty($r['rx_at']);
  $winTs   = strtotime($isRx ? (string)$r['rx_at'] : (string)$r['created_at']) ?: 0;
  /* วันที่รับยา: Rx Time ถ้ามี · ไม่มีใช้ vstdate + เวลาเข้าคิว — worker ตัดสินช่วงเวลาด้วยค่าเดียวกันนี้ */
  $time    = $winTs ? date('H:i', $winTs) : '';
  $date    = $isRx && $winTs ? date('Y-m-d', $winTs) : (string)$r['vstdate'];
  $stopped = (int)$r['attempt'] >= HAD_UI_MAX_ATTEMPTS;
  $outWin  = $win['enabled'] && $winTs && !alert_window_is_open('had', $winTs);
  $state   = (int)$r['status'] === 1 ? 'sent' : ($err !== '' ? 'fail' : (($stopped || $outWin) ? 'manual' : 'wait'));
  $count['all']++; $count[$state]++;
  $latest = max($latest, (string)$r['created_at']);
  $items[] = [
    'id' => (int)$r['id'], 'state' => $state, 'stopped' => $stopped, 'outWin' => (bool)$outWin, 'isRx' => $isRx,
    'hn' => (string)to_utf8_had($r['hn']), 'name' => (string)to_utf8_had($r['fullname']),
    'age' => $r['age'] !== null ? (int)$r['age'] : '', 'sex' => (string)to_utf8_had($r['sex'] ?? ''),
    'icode' => (string)to_utf8_had($r['icode']), 'drug' => (string)to_utf8_had($r['drug_name']),
    'qty' => $r['qty'] !== null ? number_format((float)$r['qty'], 2) : '',
    'date' => $date, 'time' => $time,
    'attempt' => (int)$r['attempt'], 'tried' => (string)$r['last_attempt_at'],
    'created' => (string)$r['created_at'], 'sent' => (string)$r['sent_at'],
    'ref' => (string)$r['out_ref'], 'error' => $err,
  ];
}
$LABELS = ['fail' => 'ส่งไม่ได้', 'wait' => 'รอส่ง', 'manual' => 'ต้องส่งเอง', 'sent' => 'ส่งแล้ว'];

$PAGE_TITLE = 'HAD Alert';
$PAGE_KEY   = 'had';
$EXTRA_HEAD = '
<link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
<link href="assets/css/queue.css?v=' . (int)@filemtime(__DIR__ . '/assets/css/queue.css') . '" rel="stylesheet">
<style>
  .q-tile { --q-accent:#0e7490; }
  .q-win { display:flex; gap:8px; align-items:flex-start; border:1px solid var(--card-border); background:var(--card-bg); border-radius:10px; padding:8px 12px; font-size:.82rem; margin-bottom:12px; }
  .q-win.closed { background:#fffbeb; border-color:#fde68a; color:#78350f; }
  .q-win .lu { margin-top:3px; }
  .q-win details summary { cursor:pointer; color:var(--muted); }
  .q-win code { overflow-wrap:anywhere; }
  #hadSyncResult{display:none;border-radius:8px;padding:10px 14px;font-size:.85rem;margin-top:10px}
  #hadSyncResult.ok{background:#dcfce7;color:#166534} #hadSyncResult.err{background:#fee2e2;color:#991b1b}
  .msi-spin{animation:hadspin 1s linear infinite} @keyframes hadspin{to{transform:rotate(360deg)}}
</style>';

require_once __DIR__ . '/partials/header.php';
?>

<div class="q-head">
  <span class="q-tile"><?= ic('triangle-alert', 22) ?></span>
  <div>
    <h1>HAD Alert — ยาที่ต้องเฝ้าระวังสูง</h1>
    <div class="q-sub">
      <?= $latest ? 'เข้าคิวล่าสุด ' . htmlspecialchars(substr($latest, 0, 16)) . ' · ' : '' ?>
      <a href="dashboard.php?module=had" target="_blank" rel="noopener">Dashboard</a> ·
      <a href="had_flex_preview.php" target="_blank" rel="noopener">ตัวอย่าง Flex</a> ·
      <a href="report_daily.php?date=<?= date('Y-m-d') ?>" target="_blank" rel="noopener">รายงานรายวัน</a>
    </div>
  </div>
  <div class="q-actions">
    <?= filter_edit_button('had') ?>
    <button type="button" data-bs-toggle="modal" data-bs-target="#hadWindowModal"
            class="btn btn-sm <?= !$win['enabled'] ? 'btn-outline-secondary' : ($winOpen ? 'btn-outline-success' : 'btn-outline-danger') ?>"
            title="จำกัดเวลาส่งอัตโนมัติ (ไม่กระทบปุ่มส่งเดี๋ยวนี้)">
      <?= ic('clock', 15) ?> ช่วงเวลาแจ้งเตือน
    </button>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="qViewBtn" aria-pressed="false">
      <?= ic('table', 15) ?> <span>มุมมองตาราง</span>
    </button>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#hadSyncModal">
      <?= ic('download', 15) ?> ดึงข้อมูลจาก HOSxP
    </button>
  </div>
</div>

<?php require_once __DIR__ . '/partials/trend_card.php'; trend_card(); ?>
<?= filter_flash_html() ?>
<?php if ($flash): [$cls, $txt] = explode(':', $flash, 2); ?>
  <div class="alert alert-<?= $cls ?> alert-dismissible fade show" style="border-radius:10px;font-size:.9rem">
    <?= $txt ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>
<?php if (!empty($queryError)): ?>
  <div class="alert alert-danger" style="border-radius:10px;font-size:.9rem">
    อ่านตาราง <code>had_queue</code> ไม่ได้: <?= htmlspecialchars($queryError) ?><br>
    ถ้ายังไม่มีตาราง ให้รัน <code>php db_migrate.php</code> หรือเปิดหน้า <code>db_config_admin.php</code>
  </div>
<?php endif; ?>

<div class="q-win<?= ($win['enabled'] && !$winOpen) ? ' closed' : '' ?>">
  <?= ic('clock', 15) ?>
  <div>
    ช่วงเวลาส่งอัตโนมัติ: <b><?= htmlspecialchars($winSum) ?></b>
    <?php if ($win['enabled']): ?>
      — ขณะนี้<b><?= $winOpen ? 'อยู่ในช่วง' : 'อยู่นอกช่วง' ?></b>
      · ส่งอัตโนมัติเฉพาะรายการที่สั่งยาในช่วงเวลา รายการอื่นอยู่ในแท็บ “ต้องส่งเอง”
    <?php endif; ?>
    · เวลาเซิร์ฟเวอร์ <?= date('H:i') ?> น.
    <details><summary>รหัสยาที่ดึงข้อมูล (<?= count($icodesNow) ?> รหัส)</summary><code><?= htmlspecialchars($cfgSummary) ?></code></details>
  </div>
</div>

<div class="q-toolbar">
  <div class="q-tabs" id="qTabs">
    <?php foreach (['all' => 'ทั้งหมด'] + $LABELS as $k => $label): ?>
      <button type="button" data-tab="<?= $k ?>" aria-pressed="<?= $k === 'all' ? 'true' : 'false' ?>"><?= $label ?> <?= $count[$k] ?></button>
    <?php endforeach; ?>
  </div>
  <form class="q-filter" method="get">
    <input type="date" class="form-control form-control-sm" name="start" value="<?= htmlspecialchars($start) ?>" aria-label="ตั้งแต่วันที่">
    <span class="q-meta">ถึง</span>
    <input type="date" class="form-control form-control-sm" name="end" value="<?= htmlspecialchars($end) ?>" aria-label="ถึงวันที่">
    <select name="icode" class="form-select form-select-sm" style="width:auto" aria-label="รหัสยา">
      <option value="">รหัสยา: ทั้งหมด</option>
      <?php foreach ($icodes as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= $icode === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-outline-primary btn-sm q-btn"><?= ic('filter', 14) ?> แสดง</button>
    <a class="btn btn-outline-secondary btn-sm q-btn" href="had_queue_ui.php" title="รีเซ็ตตัวกรอง" aria-label="รีเซ็ตตัวกรอง"><?= ic('rotate-ccw', 15) ?></a>
    <input type="search" class="form-control form-control-sm" id="qSearch" placeholder="ค้นหา HN / ชื่อ / ยา" aria-label="ค้นหา">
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
    <table id="tblHad" class="table table-hover align-middle nowrap mb-0" style="width:100%">
      <thead><tr>
        <th>ID</th><th>สถานะ</th><th>HN</th><th>ชื่อ-สกุล</th><th>อายุ</th><th>รหัสยา</th><th>ชื่อยา</th><th>จำนวน</th>
        <th>วันที่รับยา</th><th>เวลา</th><th>Attempt</th><th>Error</th><th>Sent</th>
      </tr></thead>
      <tbody>
        <?php foreach ($items as $r): ?>
        <tr>
          <td><?= $r['id'] ?></td>
          <td><span class="q-chip <?= $r['state'] ?>"><?= $LABELS[$r['state']] ?></span></td>
          <?php foreach (['hn','name','age','icode','drug','qty','date','time','attempt','error','sent'] as $k): ?>
          <td<?= $k === 'error' ? ' style="max-width:220px;white-space:normal;color:#b91c1c"' : '' ?>><?= htmlspecialchars((string)$r[$k]) ?></td>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="bulkForm" method="post" action="had_queue_action.php" hidden>
  <input type="hidden" name="token"  value="<?= htmlspecialchars(HAD_UI_ACTION_TOKEN) ?>">
  <input type="hidden" name="action" id="qAction" value="">
  <div id="qIds"></div>
</form>

<template id="qIcons">
  <span data-i="fail"><?= ic('circle-x', 13) ?></span><span data-i="wait"><?= ic('clock', 13) ?></span><span data-i="sent"><?= ic('circle-check', 13) ?></span>
  <span data-i="manual"><?= ic('send', 13) ?></span>
  <span data-i="send"><?= ic('send', 15) ?></span><span data-i="requeue"><?= ic('clock', 15) ?></span><span data-i="clear"><?= ic('eraser', 15) ?></span>
  <span data-i="history"><?= ic('history', 15) ?></span><span data-i="chat"><?= ic('message-circle', 15) ?></span>
</template>

<!-- Sync modal -->
<div class="modal fade" id="hadSyncModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><span class="msi me-2">sync</span>Sync จาก HOSxP</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="alert alert-info py-2" style="font-size:.83rem;border-radius:10px">
          ใช้รหัสยา (icode) ที่บันทึกไว้: <b><?= htmlspecialchars($cfgSummary) ?></b>
        </div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ตั้งแต่</label>
            <input type="date" id="hadSyncStart" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('-7 days')) ?>"></div>
          <div class="col-6"><label class="form-label" style="font-size:.8rem">ถึง</label>
            <input type="date" id="hadSyncEnd" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div id="hadSyncResult"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
        <button type="button" class="btn btn-primary btn-sm" id="hadSyncBtn" onclick="hadSync()">
          <span class="msi me-1" id="hadSyncIcon">sync</span><span id="hadSyncText">เริ่ม Sync</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Alert Window modal — ตั้งช่วงเวลาที่อนุญาตให้ worker ส่งอัตโนมัติ (ดู docs/adr/0004, เดิม 0003) -->
<div class="modal fade" id="hadWindowModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" action="had_queue_action.php" autocomplete="off">
        <input type="hidden" name="token"  value="<?= htmlspecialchars(HAD_UI_ACTION_TOKEN) ?>">
        <input type="hidden" name="action" value="save_window">
        <div class="modal-header">
          <h5 class="modal-title"><span class="msi me-2" style="color:#0E7490">schedule</span>ช่วงเวลาแจ้งเตือน</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info py-2 d-flex align-items-start gap-2" style="font-size:.83rem;border-radius:10px">
            <span class="msi" style="font-size:1rem">info</span>
            <span>จำกัดเฉพาะ<b>การส่งอัตโนมัติ</b>เท่านั้น · การดึงข้อมูลจาก HOSxP ยังทำงานทั้งวัน
              แต่ <b>auto-send เฉพาะรายการที่เวลาสั่งยาใน HOSxP อยู่ในช่วงเวลานี้เท่านั้น</b> —
              รายการที่สั่งนอกช่วงจะค้าง "รอส่ง" ตลอดไป ไม่ไหลออกเองแม้หน้าต่างจะเปิดรอบถัดไป ·
              ต้องกดปุ่ม "<b>ส่งเดี๋ยวนี้</b>" เองเท่านั้น (<b>ใช้ได้ตลอดเวลา</b> ไม่ถูกจำกัด)</span>
          </div>

          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" value="1"
                   id="hadWinEnabled" name="win_enabled" <?= $win['enabled'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="hadWinEnabled">เปิดใช้ช่วงเวลาแจ้งเตือน
              <span class="text-muted" style="font-size:.82rem">(ปิด = ส่งตลอด 24 ชม. เหมือนเดิม)</span>
            </label>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label" style="font-size:.8rem">เริ่มส่ง (รวมนาทีนี้)</label>
              <input type="time" id="hadWinStart" name="win_start" class="form-control form-control-sm"
                     value="<?= htmlspecialchars($win['start']) ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label" style="font-size:.8rem">หยุดส่ง (ไม่รวมนาทีนี้)</label>
              <input type="time" id="hadWinEnd" name="win_end" class="form-control form-control-sm"
                     value="<?= htmlspecialchars($win['end']) ?>" required>
            </div>
          </div>
          <div class="form-text" style="font-size:.75rem">
            ตั้งเวลาเริ่มช้ากว่าเวลาหยุดได้ = ข้ามเที่ยงคืน (เช่น 16:30 → 08:00) ·
            ตั้งเริ่ม = หยุด คือเปิดตลอด 24 ชม. ·
            เวลาเริ่มส่งจริงอาจช้ากว่าที่ตั้งได้ถึง <?= AW_CRON_MIN ?> นาที เพราะระบบวิ่งรอบละ <?= AW_CRON_MIN ?> นาที
          </div>

          <div id="hadWinCalc" class="alert py-2 mt-3" style="font-size:.83rem;border-radius:10px"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-primary btn-sm"><span class="msi me-1">save</span>บันทึก</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php render_filter_modal('had'); ?>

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
/* ค่าจากฝั่ง PHP — ต้องเป็นตัวเลขชุดเดียวกับที่ worker ใช้จริง (ดู alert_window_loader.php) */
var HAD_WIN_LIMIT = ' . AW_SEND_LIMIT . ', HAD_WIN_CRON = ' . AW_CRON_MIN . ';
var HAD_WIN_ON    = ' . ($win['enabled'] ? 'true' : 'false') . ';
var HAD_WIN_SMIN  = ' . aw_minutes($win['start']) . ', HAD_WIN_EMIN = ' . aw_minutes($win['end']) . ';
var HAD_WIN_TXT   = ' . json_encode($winSum, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) . ';

/* ไม่มี requeue โดยตั้งใจ (เฉพาะโมดูลนี้) — ดู had_queue_action.php */
window.QUEUE = { table: "#tblHad", exportName: "had_queue", orderCol: 8, preview: "had_queue_ui.php?preview=",
  actions: ["send_now", "clear_error"],
  tab: ' . json_encode($status === '1' ? 'sent' : 'all') . ',
  rows: ' . json_encode($items, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ' };
QUEUE.meta = r => "HN " + r.hn + " · " + r.drug;
QUEUE.sub = r => "HN " + r.hn + (r.age !== "" ? " · อายุ " + r.age + " ปี" : "") + (r.sex ? " · " + r.sex : "");
QUEUE.search = r => r.hn + " " + r.name + " " + r.drug + " " + r.icode;
QUEUE.fields = (r, thDate) => [["ชื่อยา", r.drug], ["รหัสยา (icode)", r.icode], ["จำนวน", r.qty],
  [r.isRx ? "เวลาสั่งยา" : "วันที่รับยา (เวลาเข้าคิว)", thDate(r.date) + (r.time ? " " + r.time + " น." : "")]];
QUEUE.note = r => {
  if (r.state === "sent") return null;
  const why = r.stopped ? "ครบจำนวนครั้งหรือถูกพักไว้ (" + r.attempt + " ครั้ง) ตัวส่งอัตโนมัติจะไม่หยิบรายการนี้"
    : r.outWin ? "สั่งยานอกช่วงเวลาแจ้งเตือน ตัวส่งอัตโนมัติจะไม่หยิบรายการนี้" : "";
  if (r.state === "fail") return (why || "ลองแล้ว " + r.attempt + " ครั้ง ระบบจะลองใหม่ในรอบอัตโนมัติถัดไป") + (why ? " — ต้องกด “ส่งเดี๋ยวนี้” เอง" : "");
  return why ? why + " — ถ้าต้องการแจ้งเตือนให้กด “ส่งเดี๋ยวนี้”" : null;
};
/* เตือนเฉพาะ send_now ตอนอยู่นอกช่วง — คำนวณจากนาฬิกาเบราว์เซอร์ตอนคลิก */
QUEUE.warn = action => (action === "send_now" && !hadWinOpenNow())
  ? "ขณะนี้อยู่นอกช่วงเวลาแจ้งเตือน (" + HAD_WIN_TXT + ") ข้อความจะเข้า LINE ทันที ไม่รอถึงเวลาที่ตั้งไว้" : "";

/* คำนวณใหม่จากนาฬิกา "เบราว์เซอร์" ตอนคลิก ไม่ใช้ค่าที่ PHP คำนวณไว้ตอน render
   เพราะห้องยามักเปิดหน้านี้ค้างไว้ข้ามเวลา 16:30 พอดี (เป็นกะที่ฟีเจอร์นี้ออกแบบมาเพื่อ) */
function hadWinOpenNow() {
  if (!HAD_WIN_ON) return true;
  if (HAD_WIN_SMIN === HAD_WIN_EMIN) return true;
  var d = new Date(), n = d.getHours() * 60 + d.getMinutes();
  return (HAD_WIN_SMIN < HAD_WIN_EMIN)
    ? (n >= HAD_WIN_SMIN && n < HAD_WIN_EMIN)
    : (n >= HAD_WIN_SMIN || n < HAD_WIN_EMIN);
}

/* ตัวคำนวณความจุสดในโมดัลช่วงเวลา — ความจุ = (ความยาวช่วง ÷ รอบ Cron) × LIMIT ต่อรอบ
   โดยเลขทั้งสองตัวมาจาก AW_CRON_MIN / AW_SEND_LIMIT ที่ worker ใช้จริง (ฝังมาข้างบน)
   กับดักที่ต้องกัน: ตั้งช่วงสั้นเกินไปแล้วคิวล้นจะไม่มี error ให้เห็นเลย
   เพราะแถวส่วนเกินไม่เคยถูก SELECT ออกมา ช่อง attempt จึงไม่ขยับ */
function hadWinCalc() {
  var box = document.getElementById("hadWinCalc");
  if (!box) return;
  var on = document.getElementById("hadWinEnabled").checked;
  var s  = document.getElementById("hadWinStart").value;
  var e  = document.getElementById("hadWinEnd").value;
  if (!on) {
    box.className = "alert alert-secondary py-2 mt-3";
    box.innerHTML = "ปิดอยู่ — ระบบส่งอัตโนมัติ<b>ตลอด 24 ชม.</b> (พฤติกรรมเดิม)";
    return;
  }
  if (!s || !e) {
    box.className = "alert alert-secondary py-2 mt-3";
    box.innerHTML = "กรอกเวลาให้ครบทั้งสองช่อง";
    return;
  }
  var sm = +s.slice(0, 2) * 60 + +s.slice(3, 5);
  var em = +e.slice(0, 2) * 60 + +e.slice(3, 5);
  var mins = (sm === em) ? 1440 : (em > sm ? em - sm : 1440 - sm + em);
  var runs = Math.floor(mins / HAD_WIN_CRON);
  var cap  = runs * HAD_WIN_LIMIT;
  var note = (sm === em) ? " <b>(= เปิดตลอด 24 ชม.)</b>" : (sm > em ? " (ข้ามเที่ยงคืน)" : "");

  var html = "ช่วงนี้ยาว <b>" + (mins / 60).toFixed(1) + " ชม.</b>" + note
           + " ≈ <b>" + runs.toLocaleString("en-US") + " รอบ</b> (รอบละ " + HAD_WIN_CRON + " นาที)"
           + " ≈ ส่งได้ <b>~" + cap.toLocaleString("en-US") + " รายการ/วัน</b>";

  if (mins < HAD_WIN_CRON) {
    box.className = "alert alert-danger py-2 mt-3";
    html += "<div class=\'mt-1\'>⚠ ช่วงสั้นกว่ารอบการทำงาน (" + HAD_WIN_CRON + " นาที) — "
          + "<b>อาจไม่มีรอบไหนตกอยู่ในช่วงนี้เลย = ไม่ส่งอะไรทั้งวัน</b></div>";
  } else if (mins < 30) {
    box.className = "alert alert-warning py-2 mt-3";
    html += "<div class=\'mt-1\'>⚠ ช่วงสั้นกว่า 30 นาที — ถ้ามีคิวเกิน " + cap.toLocaleString("en-US")
          + " รายการ/วัน คิวจะสะสมข้ามวันไปเรื่อยๆ และ<b>จะไม่เห็น error</b> "
          + "เพราะรายการส่วนเกินไม่เคยถูกหยิบมาส่ง</div>";
  } else {
    box.className = "alert alert-success py-2 mt-3";
  }
  box.innerHTML = html;
}
["hadWinStart", "hadWinEnd", "hadWinEnabled"].forEach(function (id) {
  var el = document.getElementById(id);
  if (!el) return;
  el.addEventListener("input", hadWinCalc);
  el.addEventListener("change", hadWinCalc);
});
document.getElementById("hadWindowModal").addEventListener("shown.bs.modal", hadWinCalc);
hadWinCalc();

function hadSync() {
  var btn = document.getElementById("hadSyncBtn"), ic = document.getElementById("hadSyncIcon"),
      tx = document.getElementById("hadSyncText"), out = document.getElementById("hadSyncResult");
  btn.disabled = true; ic.classList.add("msi-spin"); tx.textContent = "กำลัง Sync..."; out.style.display = "none";
  var fd = new FormData();
  fd.append("action", "import_hosxp");
  fd.append("start", document.getElementById("hadSyncStart").value);
  fd.append("end",   document.getElementById("hadSyncEnd").value);
  fetch("had_queue_action.php", { method: "POST", body: fd })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      out.style.display = "block"; out.className = j.ok ? "ok" : "err"; out.textContent = j.msg;
      if (j.ok) setTimeout(function () {
        window.location.href = "had_queue_ui.php?msg=imported&imported=" + (j.imported || 0) + "&new=" + (j.new || 0);
      }, 1200);
    })
    .catch(function (e) { out.style.display = "block"; out.className = "err"; out.textContent = "เชื่อมต่อไม่สำเร็จ: " + e; })
    .finally(function () { btn.disabled = false; ic.classList.remove("msi-spin"); tx.textContent = "เริ่ม Sync"; });
}
</script>
<script src="assets/js/queue_list.js?v=' . (int)@filemtime(__DIR__ . '/assets/js/queue_list.js') . '"></script>';
require_once __DIR__ . '/partials/footer.php';
