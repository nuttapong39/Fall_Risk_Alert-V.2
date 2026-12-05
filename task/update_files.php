<?php
/**
 * ตัวอัปเดตไฟล์โค้ด เรียกจาก task/update.ps1 (CLI เท่านั้น)
 *   php update_files.php --backup=<โฟลเดอร์สำรอง> [--source=<โฟลเดอร์ที่แตก ZIP ไว้>]
 * exit: 0 สำเร็จ · 1 พังตอนวางไฟล์ (คืนค่าเดิมแล้ว/บอกไว้ใน failure) · 2 ดึงจาก GitHub ไม่ได้ ยังไม่แตะไฟล์ใด · 3 ปฏิเสธ
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
require_once __DIR__ . '/updater_lib.php';
date_default_timezone_set('Asia/Bangkok');
set_time_limit(0);

$app    = str_replace('\\', '/', dirname(__DIR__));
$opt    = getopt('', ['source:', 'backup:']);
$source = isset($opt['source']) ? str_replace('\\', '/', $opt['source']) : null;
$backup = str_replace('\\', '/', (string)($opt['backup'] ?? ''));
$status = "$app/logs/update_status.json";
if (!is_dir("$app/logs")) @mkdir("$app/logs", 0777, true);

function fail(int $code, string $msg, array $extra = []): void {
  global $status;
  upd_status_merge($status, ['failure' => $msg] + $extra);
  echo "$msg\n";
  exit($code);
}

if ($backup === '') fail(3, 'ไม่ได้ระบุโฟลเดอร์สำรอง');
if ($why = upd_branch_block($app)) fail(3, $why);

$oldVersion = trim((string)@file_get_contents("$app/VERSION"));
$staging = str_replace('\\', '/', sys_get_temp_dir()) . '/medalert_stage_' . getmypid();

try {
  upd_status_merge($status, ['step' => 1, 'percent' => 2, 'message' => 'กำลังตรวจรายการไฟล์ที่เปลี่ยน', 'oldVersion' => $oldVersion]);
  $remote  = $source === null ? upd_remote() : ['commit' => null, 'files' => upd_scan_dir($source)];
  if (empty($remote['files']['VERSION'])) throw new RuntimeException('ไม่พบไฟล์ VERSION ในเวอร์ชันใหม่');
  $changes = upd_plan($app, $remote['files'], upd_tracked($app));
  $bytes   = array_sum(array_column($changes, 'size'));
  if ($source === null && (count($changes) > UPD_MAX_FILES || $bytes > UPD_MAX_BYTES)) {
    throw new RuntimeException('มีไฟล์เปลี่ยนจำนวนมาก (' . count($changes) . ' ไฟล์) จะดาวน์โหลดเป็น ZIP แทน');
  }
} catch (Throwable $e) {
  fail(2, 'ตรวจรายการไฟล์ไม่ได้: ' . $e->getMessage());
}

$list = array_map(fn($c) => ['p' => $c['p'], 'k' => $c['k'], 's' => 0], $changes);   // s: 0 รอ · 1 ดาวน์โหลดแล้ว · 2 วางแล้ว
$total = count($changes);
echo "ไฟล์ที่เปลี่ยน: $total\n";

if ($source === null) {
  upd_status_merge($status, ['step' => 2, 'percent' => 5, 'message' => 'กำลังดาวน์โหลด', 'files' => $list, 'bytesTotal' => $bytes, 'bytesDone' => 0, 'failure' => null]);
  try {
    upd_mkdir($staging);
    $got = 0;
    upd_download($remote['commit'], $changes, $staging, function ($i, $c) use (&$list, &$got, $bytes, $status) {
      $list[$i]['s'] = 1;
      $got += $c['size'];
      echo "ดาวน์โหลด {$c['p']}\n";
      upd_status_merge($status, ['percent' => 5 + (int)(70 * $got / max(1, $bytes)), 'message' => "ดาวน์โหลด {$c['p']}", 'files' => $list, 'bytesDone' => $got]);
    });
  } catch (Throwable $e) {
    upd_rmtree($staging);
    fail(2, $e->getMessage());
  }
}

try {
  upd_status_merge($status, ['step' => 3, 'percent' => 75, 'message' => 'กำลังสำรองไฟล์เดิม', 'files' => $list, 'backup' => $backup, 'failure' => null]);
  upd_apply($app, $changes, $source ?? $staging, $backup, function ($i, $c) use (&$list, $total, $status) {
    $list[$i]['s'] = 2;
    echo ($c['k'] === 'del' ? 'ลบ ' : 'วาง ') . "{$c['p']}\n";
    upd_status_merge($status, ['percent' => 75 + (int)(15 * ($i + 1) / max(1, $total)), 'message' => "ติดตั้ง {$c['p']}", 'files' => $list]);
  });
} catch (UpdApplyError $e) {
  upd_rmtree($staging);
  fail(1, $e->getMessage(), ['rolledBack' => $e->rolledBack]);
} catch (Throwable $e) {
  upd_rmtree($staging);
  fail(1, $e->getMessage(), ['rolledBack' => true]);   // พังก่อนแตะไฟล์แรก
}
upd_rmtree($staging);

$newVersion = trim((string)@file_get_contents("$app/VERSION"));
@file_put_contents("$app/logs/update_last.json", json_encode(['from' => $oldVersion, 'to' => $newVersion, 'at' => date('c')]));
upd_status_merge($status, ['newVersion' => $newVersion]);

// เครื่องที่ใช้ git: เลื่อน HEAD/index ตามไฟล์ที่วางแล้ว (ไม่แตะไฟล์) — ทำไม่ได้ก็ไม่ถือว่าอัปเดตล้มเหลว
if (is_dir("$app/.git") && function_exists('exec')) {
  $git = 'git -C ' . escapeshellarg($app) . ' ';
  @exec($git . 'fetch --quiet origin 2>&1', $out, $rc);
  if ($rc === 0) @exec($git . 'reset --quiet --mixed ' . ($remote['commit'] ?? 'origin/master') . ' 2>&1', $out, $rc);
  if ($rc !== 0) echo "เลื่อนสถานะ git ไม่สำเร็จ (ไฟล์อัปเดตครบแล้ว)\n";
}

upd_prune_backups(dirname($backup), basename($app));
exit(0);
