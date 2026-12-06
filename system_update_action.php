<?php
/**
 * system_update_action.php — endpoint สำหรับการ์ด "เวอร์ชันระบบ" ในหน้า settings.php (ดู docs/adr/0007)
 *   action=check : (read-only) เวอร์ชันบน GitHub + สรุปก่อนอัปเดต (เรื่องใหม่ / ไฟล์ที่จะเปลี่ยน)
 *   action=run   : สั่ง task\update.bat ทำงานเบื้องหลัง (ไม่มีหน้าต่าง) ต้องผ่าน UI_ACTION_TOKEN
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/task/updater_lib.php';
header('Content-Type: application/json; charset=utf-8');

// บังคับ PHP ให้คอมไพล์โค้ดใหม่จากดิสก์ (เลี่ยง opcache เก่าค้างหลังอัปเดตทับไฟล์) —
// เรียกแค่ตอน action=check/run เท่านั้น (ผู้ใช้กดเอง ไม่ใช่ทุก poll) กัน perf กระทบหน้าอื่น
if (function_exists('opcache_reset')) { @opcache_reset(); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

function upd_reply(array $a): void {
  echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}

$action  = trim($_POST['action'] ?? '');
$current = defined('APP_VERSION') ? APP_VERSION : '0.0.0';
$blocked = upd_branch_block(__DIR__);

/* ══ action=check — read-only ═══════════════════════════════════════════════ */
if ($action === 'check') {
  session_write_close();
  set_time_limit(90);
  $deadline = microtime(true) + 60;   // ตรวจไฟล์เกิน 60 วินาที = ข้ามไปตรวจตอนอัปเดต (รันนอกเว็บ ไม่ถูกตัดเวลา)
  $latest = null; $plan = null; $notes = []; $planError = null; $planBudget = false;
  try {
    $remote = upd_remote();
    $latest = trim(upd_http(upd_raw_url($remote['commit'], 'VERSION')));
    // เทียบแบบ string พอ เพราะ VERSION เป็น YYYY.MM.DD.HHMM ที่ zero-pad สม่ำเสมอ
    if ($latest > $current) {
      $changes = upd_plan_for(__DIR__, $remote, $deadline);
      $plan = [
        'files' => array_map(fn($c) => ['p' => $c['p'], 'k' => $c['k'], 'size' => $c['size']], $changes),
        'bytes' => array_sum(array_column($changes, 'size')),
      ];
      if (isset($remote['files']['docs/release-notes.html'])) {
        try {
          $all = release_notes_parse(upd_http(upd_raw_url($remote['commit'], 'docs/release-notes.html')));
          $notes = array_values(array_filter($all, fn($r) => $r['version'] > $current && $r['version'] <= $latest));
        } catch (Throwable $e) { /* ไม่มีสรุปก็ยังอัปเดตได้ */ }
      }
    }
  } catch (Throwable $e) {
    // อ่านรายการไฟล์ไม่ได้ (rate limit / proxy / ใบรับรอง) -> ยังรู้เลขเวอร์ชันจาก raw ได้ และตัวอัปเดตมีทาง ZIP
    $planError = $e->getMessage();
    $planBudget = $e instanceof UpdBudgetError;
    if ($latest === null) {
      try { $latest = trim(upd_http(UPD_RAW_BASE . '/master/VERSION', [], 10)); }
      catch (Throwable $e2) { upd_reply(['ok' => false, 'msg' => 'เชื่อมต่อ GitHub ไม่สำเร็จ (' . $e2->getMessage() . ')']); }
    }
  }
  upd_reply([
    'ok' => true, 'current' => $current, 'latest' => $latest,
    // "ใหม่กว่า" จริง ไม่ใช่แค่ "ต่างกัน" — กัน false positive ตอนเครื่องล้ำหน้า GitHub
    'updateAvailable' => $latest > $current,
    'blocked' => $blocked, 'plan' => $plan, 'notes' => $notes, 'planError' => $planError, 'planBudget' => $planBudget,
  ]);
}

/* ══ action=run — ต้องผ่าน auth + token ═════════════════════════════════════ */
if ($action === 'run') {
  if (!hash_equals((string)UI_ACTION_TOKEN, (string)($_POST['token'] ?? ''))) {
    upd_reply(['ok'=>false,'msg'=>'Token ไม่ถูกต้อง — refresh หน้าแล้วลองใหม่']);
  }
  if ($blocked) upd_reply(['ok'=>false,'msg'=>$blocked]);

  // กันสั่งอัปเดตซ้อน: status 'running' ที่ยังขยับภายใน 10 นาที ถือว่ากำลังทำงานจริง
  $logDir     = __DIR__ . '/logs';
  $statusPath = $logDir . '/update_status.json';
  if ((upd_status_read($statusPath)['status'] ?? '') === 'running' && time() - (int)@filemtime($statusPath) < 600) {
    upd_reply(['ok'=>false,'running'=>true,'msg'=>'มีการอัปเดตกำลังทำงานอยู่แล้ว']);
  }

  $batPath = __DIR__ . '\\task\\update.bat';
  $vbsPath = __DIR__ . '\\task\\launch_detached.vbs';
  if (!is_file($batPath) || !is_file($vbsPath)) {
    upd_reply(['ok'=>false,'msg'=>'ไม่พบ task\\update.bat หรือ task\\launch_detached.vbs']);
  }
  $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
  if (!function_exists('exec') || in_array('exec', $disabled, true)) {
    upd_reply(['ok'=>false,'msg'=>'เซิร์ฟเวอร์นี้ปิดฟังก์ชันรันโปรแกรมภายนอกไว้ (exec) — กรุณาไปที่เครื่อง server แล้วดับเบิลคลิก task\\update.bat']);
  }

  // เขียนสถานะรอบใหม่ทันทีก่อนสั่งรัน — กันหน้าเว็บ poll เจอ 'done' ค้างจากรอบก่อน
  if (!is_dir($logDir)) { @mkdir($logDir, 0777, true); }
  if (@file_put_contents($statusPath, json_encode([
    'status' => 'running', 'message' => 'กำลังเริ่มอัปเดต...', 'step' => 0, 'totalSteps' => 5, 'percent' => 0,
    'oldVersion' => $current, 'updatedAt' => date('Y-m-d\TH:i:s'),
  ], JSON_UNESCAPED_UNICODE)) === false) {
    upd_reply(['ok'=>false,'msg'=>'เขียนไฟล์สถานะใน logs\\ ไม่ได้ — ตรวจสิทธิ์โฟลเดอร์']);
  }

  // ต้องผ่าน wscript.exe: exec() ตรงๆ จะรอจนอัปเดตจบ และ proc_open() บน Windows ฆ่า child เมื่อ request จบ
  exec('wscript.exe //B ' . escapeshellarg($vbsPath) . ' ' . escapeshellarg($batPath), $out, $rc);
  if ($rc !== 0) {
    @unlink($statusPath);
    upd_reply(['ok'=>false,'msg'=>'สั่งรันตัวอัปเดตไม่สำเร็จ — กรุณาดับเบิลคลิก task\\update.bat ที่เครื่อง server']);
  }
  upd_reply(['ok'=>true]);
}

upd_reply(['ok'=>false,'msg'=>'action ไม่ถูกต้อง']);
