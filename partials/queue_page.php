<?php
/**
 * โครงหน้าคิวแบบรายการ + รายละเอียด — ใช้ร่วมกันทุกหน้าคิว
 * (คู่กับ assets/css/queue.css และ assets/js/queue_list.js)
 *
 *  queue_preview() : ?preview=ID คืน HTML ตัวอย่างการ์ด LINE ของแถวนั้น (ต้อง login)
 *  queue_items()   : แปลงแถวในตารางคิวเป็นข้อมูลหน้าจอ + สถานะ fail|wait|sent|manual
 *  queue_head() / queue_body() / queue_footer() : ส่วนประกอบหน้า
 */

require_once __DIR__ . '/icons.php';

const QUEUE_LABELS = ['fail' => 'ส่งไม่ได้', 'wait' => 'รอส่ง', 'manual' => 'ต้องส่งเอง', 'sent' => 'ส่งแล้ว'];

if (!function_exists('queue_text')) {
  /** ข้อความจากฐานข้อมูล (UTF-8 หรือ TIS-620) -> string UTF-8 */
  function queue_text($s): string {
    $s = (string)$s;
    if ($s === '' || mb_check_encoding($s, 'UTF-8')) return $s;
    foreach (['TIS-620', 'Windows-874', 'CP874', 'ISO-8859-11'] as $enc) {
      $t = @iconv($enc, 'UTF-8//IGNORE', $s);
      if ($t !== false && $t !== '') return $t;
    }
    return (string)@iconv('UTF-8', 'UTF-8//IGNORE', $s);
  }
}

if (!function_exists('queue_preview')) {
  /** $build(array $row): array — ต้องเป็น builder ตัวจริงที่ใช้ส่ง เพื่อให้ตัวอย่างตรงกับข้อความใน LINE */
  function queue_preview(PDO $db, string $table, callable $build): void {
    if (!isset($_GET['preview'])) return;
    require_once __DIR__ . '/../auth_guard.php';
    require_once __DIR__ . '/../flex_builders.php';
    require_once __DIR__ . '/flex_html.php';
    $st = $db->prepare("SELECT * FROM `$table` WHERE id = :id");
    $st->execute([':id' => (int)$_GET['preview']]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    header('Content-Type: text/html; charset=utf-8');
    if (!$r) { http_response_code(404); exit('ไม่พบรายการ'); }
    $r = array_map(fn($v) => is_string($v) ? queue_text($v) : $v, $r);
    echo flex_html($build($r)['messages'][0]['contents']['body']);
    exit;
  }

  /**
   * $maxTry ต้องตรงกับเพดานของตัวส่งอัตโนมัติของโมดูลนั้น (0 = ไม่จำกัด)
   * $map(array $row): ['date'=>'Y-m-d', 'meta'=>บรรทัดในรายการ, 'sub'=>บรรทัดใต้ชื่อ, 'values'=>ค่าตามลำดับ 'fields' ของหน้า]
   */
  function queue_items(array $rows, int $maxTry, callable $map): array {
    $items = [];
    $count = ['all' => 0, 'fail' => 0, 'wait' => 0, 'manual' => 0, 'sent' => 0];
    $latest = '';
    foreach ($rows as $row) {
      $r = array_map(fn($v) => is_string($v) ? queue_text($v) : $v, $row);
      $err     = (string)($r['last_error'] ?? '');
      $attempt = (int)($r['attempt'] ?? 0);
      $stopped = $maxTry > 0 && $attempt >= $maxTry;
      $state   = (int)$r['status'] === 1 ? 'sent' : ($err !== '' ? 'fail' : ($stopped ? 'manual' : 'wait'));
      $count['all']++; $count[$state]++;
      $latest = max($latest, (string)($r['created_at'] ?? ''));
      $m = $map($r);
      $items[] = [
        'id' => (int)$r['id'], 'state' => $state, 'stopped' => $stopped,
        'hn' => (string)($r['hn'] ?? ''), 'name' => (string)($r['fullname'] ?? ''),
        'date' => substr((string)($m['date'] ?? ''), 0, 10),
        'meta' => (string)$m['meta'], 'sub' => (string)$m['sub'],
        'values' => array_map('strval', $m['values']),
        'attempt' => $attempt, 'tried' => (string)($r['last_attempt_at'] ?? ''),
        'created' => (string)($r['created_at'] ?? ''), 'sent' => (string)($r['sent_at'] ?? ''),
        'ref' => (string)($r['out_ref'] ?? ''), 'error' => $err,
      ];
    }
    return ['items' => $items, 'count' => $count, 'latest' => $latest, 'maxTry' => $maxTry];
  }

  function queue_head(string $accent): string {
    $v = (int)@filemtime(__DIR__ . '/../assets/css/queue.css');
    return '
<link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
<link href="assets/css/queue.css?v=' . $v . '" rel="stylesheet">
<style>.q-tile { --q-accent:' . $accent . '; }</style>';
  }

  /**
   * $c: self, title, icon, items(ผลจาก queue_items), dateLabel, fields[], actions[], action(ไฟล์), token,
   *     start, end และที่ไม่บังคับ: filterKey, sync(selector โมดัล), links[label=>href], note, flash("class:ข้อความ"),
   *     error, errorHint(HTML), filters[[name,label,value,options[val=>text]]], above(HTML), search(placeholder)
   */
  function queue_body(array $c): void {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    ['items' => $items, 'count' => $count, 'latest' => $latest] = $c['items'];
    $tabs = ['all' => 'ทั้งหมด'] + QUEUE_LABELS;
    if (!$count['manual']) unset($tabs['manual']);
    $tab = queue_tab();
    $btn = ['send_now' => ['btn-primary', 'send', 'ส่งเดี๋ยวนี้'],
            'requeue' => ['btn-outline-secondary', 'clock', 'ให้ส่งรอบถัดไป'],
            'clear_error' => ['btn-outline-secondary', 'eraser', 'ล้างข้อผิดพลาด']];
?>
<div class="q-head">
  <span class="q-tile"><?= ic($c['icon'], 22) ?></span>
  <div>
    <h1><?= $h($c['title']) ?></h1>
    <div class="q-sub">
      <?php
        $parts = [];
        if ($latest) $parts[] = 'เข้าคิวล่าสุด ' . $h(substr($latest, 0, 16));
        if (!empty($c['note'])) $parts[] = $h($c['note']);
        foreach ($c['links'] ?? [] as $label => $href) $parts[] = '<a href="' . $h($href) . '" target="_blank" rel="noopener">' . $h($label) . '</a>';
        echo implode(' · ', $parts);
      ?>
    </div>
  </div>
  <div class="q-actions">
    <?php if (!empty($c['filterKey'])) echo filter_edit_button($c['filterKey']); ?>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="qViewBtn" aria-pressed="false">
      <?= ic('table', 15) ?> <span>มุมมองตาราง</span>
    </button>
    <?php if (!empty($c['sync'])): ?>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="<?= $h($c['sync']) ?>">
      <?= ic('download', 15) ?> ดึงข้อมูลจาก HOSxP
    </button>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/trend_card.php'; trend_card(); ?>
<?php if (!empty($c['filterKey'])) echo filter_flash_html(); ?>
<?php if (!empty($c['flash'])): [$cls, $txt] = explode(':', $c['flash'], 2); ?>
  <div class="alert alert-<?= $cls ?> alert-dismissible fade show" style="border-radius:10px;font-size:.9rem">
    <?= $txt /* ข้อความจากหน้าเรียก — escape ค่าจาก URL แล้ว */ ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>
<?php if (!empty($c['error'])): ?>
  <div class="alert alert-danger" style="border-radius:10px;font-size:.9rem">
    อ่านตารางคิวไม่ได้: <?= $h($c['error']) ?><br><?= $c['errorHint'] ?? 'ตรวจที่หน้า <a href="db_config_admin.php">ตั้งค่าฐานข้อมูล</a>' ?>
  </div>
<?php endif; ?>
<?= $c['above'] ?? '' ?>

<div class="q-toolbar">
  <div class="q-tabs" id="qTabs">
    <?php foreach ($tabs as $k => $label): ?>
      <button type="button" data-tab="<?= $k ?>" aria-pressed="<?= $k === $tab ? 'true' : 'false' ?>"><?= $label ?> <?= $count[$k] ?></button>
    <?php endforeach; ?>
  </div>
  <form class="q-filter" method="get">
    <input type="date" class="form-control form-control-sm" name="start" value="<?= $h($c['start']) ?>" aria-label="ตั้งแต่วันที่">
    <span class="q-meta">ถึง</span>
    <input type="date" class="form-control form-control-sm" name="end" value="<?= $h($c['end']) ?>" aria-label="ถึงวันที่">
    <?php foreach ($c['filters'] ?? [] as $f): ?>
    <select name="<?= $h($f['name']) ?>" class="form-select form-select-sm" style="width:auto;max-width:220px" aria-label="<?= $h($f['label']) ?>">
      <?php foreach ($f['options'] as $val => $text): ?>
        <option value="<?= $h($val) ?>" <?= (string)$f['value'] === (string)$val ? 'selected' : '' ?>><?= $h($text) ?></option>
      <?php endforeach; ?>
    </select>
    <?php endforeach; ?>
    <button class="btn btn-outline-primary btn-sm q-btn"><?= ic('filter', 14) ?> แสดง</button>
    <a class="btn btn-outline-secondary btn-sm q-btn" href="<?= $h($c['self']) ?>" title="รีเซ็ตตัวกรอง" aria-label="รีเซ็ตตัวกรอง"><?= ic('rotate-ccw', 15) ?></a>
    <input type="search" class="form-control form-control-sm" id="qSearch" placeholder="<?= $h($c['search'] ?? 'ค้นหา HN / ชื่อ') ?>" aria-label="ค้นหา">
  </form>
</div>

<!-- รายการ + รายละเอียด -->
<div class="q-split" id="qSplit">
  <div class="card">
    <div class="q-list-head">
      <input class="form-check-input mt-0" type="checkbox" id="qAll" aria-label="เลือกทุกรายการที่แสดง">
      <span id="qInfo"></span>
      <div class="q-bulk" id="qBulk" hidden>
        <?php foreach ($c['actions'] as $a): ?>
        <button type="button" class="btn <?= $btn[$a][0] ?> btn-sm q-btn" data-bulk="<?= $a ?>"><?= ic($btn[$a][1], 14) ?> <?= $btn[$a][2] ?></button>
        <?php endforeach; ?>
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
    <table id="tblQueue" class="table table-hover align-middle nowrap mb-0" style="width:100%">
      <thead><tr>
        <?php foreach (array_merge(['ID', 'สถานะ', 'HN', 'ชื่อ-สกุล', $c['dateLabel']], $c['fields'], ['Attempt', 'Last Attempt', 'Out Ref', 'Error', 'Created', 'Sent']) as $th): ?>
        <th><?= $h($th) ?></th>
        <?php endforeach; ?>
      </tr></thead>
      <tbody>
        <?php foreach ($items as $r): ?>
        <tr>
          <td><?= $r['id'] ?></td>
          <td><span class="q-chip <?= $r['state'] ?>"><?= QUEUE_LABELS[$r['state']] ?></span></td>
          <?php foreach (array_merge([$r['hn'], $r['name'], $r['date']], $r['values'], [$r['attempt'], $r['tried'], $r['ref']]) as $v): ?>
          <td><?= $h($v) ?></td>
          <?php endforeach; ?>
          <td style="max-width:220px;white-space:normal;color:#b91c1c"><?= $h($r['error']) ?></td>
          <td><?= $h($r['created']) ?></td>
          <td><?= $h($r['sent']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form id="bulkForm" method="post" action="<?= $h($c['action']) ?>" hidden>
  <input type="hidden" name="token"  value="<?= $h($c['token']) ?>">
  <input type="hidden" name="action" id="qAction" value="">
  <div id="qIds"></div>
</form>

<template id="qIcons">
  <span data-i="fail"><?= ic('circle-x', 13) ?></span><span data-i="wait"><?= ic('clock', 13) ?></span><span data-i="sent"><?= ic('circle-check', 13) ?></span>
  <span data-i="manual"><?= ic('send', 13) ?></span>
  <span data-i="send"><?= ic('send', 15) ?></span><span data-i="requeue"><?= ic('clock', 15) ?></span><span data-i="clear"><?= ic('eraser', 15) ?></span>
  <span data-i="history"><?= ic('history', 15) ?></span><span data-i="chat"><?= ic('message-circle', 15) ?></span>
</template>
<?php
  }

  /** แท็บเริ่มต้น — ลิงก์เก่าที่มี ?status=1 ยังเปิดมาที่ "ส่งแล้ว" */
  function queue_tab(): string {
    return ($_GET['status'] ?? '') === '1' ? 'sent' : 'all';
  }

  function queue_footer(array $c): string {
    $js = (int)@filemtime(__DIR__ . '/../assets/js/queue_list.js');
    $data = json_encode([
      'rows' => $c['items']['items'], 'tab' => queue_tab(), 'table' => '#tblQueue',
      'exportName' => pathinfo($c['self'], PATHINFO_FILENAME), 'orderCol' => 4,
      'preview' => $c['self'] . '?preview=', 'actions' => $c['actions'],
      'dateLabel' => $c['dateLabel'], 'fieldLabels' => $c['fields'], 'maxTry' => $c['items']['maxTry'],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    return '
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script>
window.QUEUE = Object.assign(' . $data . ', {
  meta: r => r.meta,
  sub: r => r.sub,
  search: r => [r.hn, r.name, r.meta, r.sub].concat(r.values).join(" "),
  fields(r, thDate) {
    return [[this.dateLabel, thDate(r.date)]].concat(this.fieldLabels.map((label, i) => [label, r.values[i]]));
  },
  note(r) {
    const max = this.maxTry;
    if (r.state === "fail") {
      if (r.stopped) return "พยายามส่งครบ " + max + " ครั้ง หยุดส่งอัตโนมัติแล้ว";
      return "จะลองใหม่ในรอบอัตโนมัติถัดไป (ลองแล้ว " + r.attempt + (max ? "/" + max : "") + " ครั้ง)";
    }
    if (r.state === "manual") return "ครบ " + max + " ครั้งแล้ว ตัวส่งอัตโนมัติจะไม่หยิบรายการนี้";
    if (r.state === "sent" && !r.sent) return "บันทึกเป็นประวัติในคิว — ไม่มีเวลาส่งเข้า LINE ในระบบ";
    return null;
  },
});
</script>
<script src="assets/js/queue_list.js?v=' . $js . '"></script>';
  }
}
