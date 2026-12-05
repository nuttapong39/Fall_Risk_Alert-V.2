<?php
/**
 * covid_queue_action.php — Action handler สำหรับ covid_queue_ui.php
 *  - import_hosxp  : AJAX, ไม่ต้องใช้ CSRF token
 *  - send_now      : ส่งซ้ำทันที (ใช้ send_one_by_id() จาก covid_lib.php)
 *  - requeue       : ตั้งสถานะเป็น 0
 *  - clear_error   : ล้าง last_error
 */
// ต้อง login ก่อน (ต้องอยู่ก่อนโค้ดที่อ่าน/ส่งข้อมูลผู้ป่วย)
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/covid_lib.php'; // to_utf8(), row_to_utf8(), send_one_by_id(), extract_moph_message_id()
date_default_timezone_set('Asia/Bangkok');

// ให้ action สร้าง COVID_UI_ACTION_TOKEN แบบเดียวกับหน้า UI
if (!defined('COVID_UI_ACTION_TOKEN')) {
  define('COVID_UI_ACTION_TOKEN', UI_ACTION_TOKEN);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }

$action = trim($_POST['action'] ?? '');

/* ══ AJAX ── import_hosxp (no CSRF required) ═══════════════════════════════ */
if ($action === 'import_hosxp') {
  header('Content-Type: application/json; charset=utf-8');

  $impStart    = trim($_POST['start']     ?? date('Y-m-d', strtotime('-7 days')));
  $impEnd      = trim($_POST['end']       ?? date('Y-m-d'));
  // default = เงื่อนไขจาก store (แก้ผ่าน modal ในหน้า queue_ui) — ส่ง lab_codes มา override ต่อครั้งได้
  $labCodesRaw = trim($_POST['lab_codes'] ?? implode(',', module_filter('covid')['lab_codes']));

  // Validate — เก็บเฉพาะ alphanumeric (กัน SQL injection ใน IN clause)
  $labCodes = mf_codes(preg_split('/[\s,]+/', $labCodesRaw));

  if (empty($labCodes)) {
    echo json_encode(['ok'=>false, 'msg'=>'รหัส lab_items_code ไม่ถูกต้อง']);
    exit;
  }

  try {
    require_once __DIR__ . '/sources/covid_source.php';
    $hosxpRows = covid_source_rows($impStart, $impEnd, $labCodes, true);

    /* ── Upsert into covid_queue ── */
    $ins = $dbcon->prepare(
      "INSERT INTO covid_queue
         (lab_order_number, hn, fullname, age, cid, informaddr, hometel,
          vstdate, doctor, pdx, lab_order_result, status, attempt, created_at)
       VALUES
         (:lon, :hn, :fn, :age, :cid, :ia, :ht,
          :vd, :dr, :pdx, :lor, 0, 0, NOW())
       ON DUPLICATE KEY UPDATE
         fullname   = VALUES(fullname),
         informaddr = VALUES(informaddr),
         hometel    = VALUES(hometel)"
    );

    $existStmt = $dbcon->prepare(
      "SELECT id FROM covid_queue WHERE lab_order_number = ? LIMIT 1"
    );

    $imported = 0; $newRows = 0; $skipped = 0;

    foreach ($hosxpRows as $hr) {
      $hr  = row_to_utf8($hr);
      $lon = trim((string)($hr['lab_order_number'] ?? ''));
      $hn  = trim((string)($hr['hn']               ?? ''));
      if ($lon === '' || $hn === '') { $skipped++; continue; }

      $existStmt->execute([$lon]);
      $isNew = !$existStmt->fetch();

      $ins->execute([
        ':lon' => $lon,
        ':hn'  => $hn,
        ':fn'  => $hr['fullname']         ?? '',
        ':age' => is_numeric($hr['age']) ? (int)$hr['age'] : null,
        ':cid' => $hr['cid']              ?? '',
        ':ia'  => $hr['informaddr']       ?? '',
        ':ht'  => $hr['hometel']          ?? '',
        ':vd'  => $hr['vstdate']          ?: null,
        ':dr'  => $hr['doctor']           ?? '',
        ':pdx' => $hr['pdx']              ?? '',
        ':lor' => $hr['lab_order_result'] ?? '',
      ]);

      $imported++;
      if ($isNew) $newRows++;
    }

    $skipNote = $skipped > 0 ? " (ข้าม {$skipped} แถว ไม่มี lab_order_number/HN)" : '';
    echo json_encode([
      'ok'       => true,
      'imported' => $imported,
      'new'      => $newRows,
      'skipped'  => $skipped,
      'msg'      => "นำเข้าสำเร็จ {$imported} รายการ (ใหม่ {$newRows} รายการ){$skipNote}",
    ]);

  } catch (Throwable $e) {
    echo json_encode(['ok'=>false, 'msg'=>'เกิดข้อผิดพลาด: '.$e->getMessage()]);
  }
  exit;
}

/* ── CSRF check (สำหรับ bulk actions จาก form) ─────────────────────────── */
if (!isset($_POST['token']) || !defined('COVID_UI_ACTION_TOKEN') || $_POST['token'] !== COVID_UI_ACTION_TOKEN) {
  http_response_code(403); exit('Forbidden');
}

$ids = isset($_POST['ids']) ? (array)$_POST['ids'] : [];
$ids = array_values(array_filter($ids, fn($x)=>ctype_digit((string)$x)));
if (!$ids) { header('Location: covid_queue_ui.php?msg=no_ids'); exit; }

/* ── Execute bulk action ────────────────────────────────────────────────── */
try {
  if ($action === 'requeue') {
    $place = implode(',', array_fill(0, count($ids), '?'));
    $stmt  = $dbcon->prepare(
      "UPDATE covid_queue
       SET status=0, attempt=0, last_attempt_at=NULL,
           last_error=NULL, out_ref=NULL, line_message_id=NULL
       WHERE id IN ($place)"
    );
    $stmt->execute($ids);
    header('Location: covid_queue_ui.php?msg=requeued&affected='.$stmt->rowCount()); exit;

  } elseif ($action === 'clear_error') {
    $place = implode(',', array_fill(0, count($ids), '?'));
    $stmt  = $dbcon->prepare("UPDATE covid_queue SET last_error=NULL WHERE id IN ($place)");
    $stmt->execute($ids);
    header('Location: covid_queue_ui.php?msg=cleared&affected='.$stmt->rowCount()); exit;

  } elseif ($action === 'send_now') {
    $ok = 0; $fail = 0;
    foreach ($ids as $id) {
      [$o, $r, $e] = send_one_by_id($dbcon, (int)$id);
      if ($o) $ok++; else $fail++;
    }
    header('Location: covid_queue_ui.php?msg=sendnow&ok='.$ok.'&fail='.$fail); exit;

  } else {
    header('Location: covid_queue_ui.php?msg=bad_action'); exit;
  }
} catch (Throwable $e) {
  header('Location: covid_queue_ui.php?msg=err&detail='.urlencode($e->getMessage()));
}
