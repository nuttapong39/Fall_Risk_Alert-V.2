<?php
/**
 * system_update_status.php — คืนสถานะล่าสุดของการอัปเดต (อ่าน logs/update_status.json)
 * ให้หน้า settings.php poll หลังกด "อัปเดตตอนนี้" จนกว่าจะ done/error
 */
define('AUTH_ALLOW_STALE_VERSION', true);   // ต้อง poll ต่อได้หลังเลขเวอร์ชันเปลี่ยนกลางการอัปเดต
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/task/updater_lib.php';
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$file = __DIR__ . '/logs/update_status.json';
clearstatcache();
$j = upd_status_read($file);   // ตัด UTF-8 BOM ให้ด้วย (PowerShell รุ่นเก่าเขียนไฟล์นี้แบบมี BOM)
if (!$j) {
  echo json_encode(['ok'=>true,'status'=>'idle','message'=>'','updatedAt'=>null]);
  exit;
}
if (($j['status'] ?? '') === 'done' && function_exists('opcache_reset')) { @opcache_reset(); }

// age = ไฟล์สถานะไม่ขยับมากี่วินาที (หน้าเว็บใช้บอกว่าตัวอัปเดตหยุดหรือยังไม่เริ่ม)
echo json_encode(['ok'=>true, 'age'=>max(0, time() - (int)@filemtime($file))] + $j, JSON_INVALID_UTF8_SUBSTITUTE);
