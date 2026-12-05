<?php
/** JSON ยอดรายวันของกราฟแนวโน้ม: ?module=fracture&from=Y-m-d&to=Y-m-d (ต้อง login) */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/case_trend.php';
session_write_close();   // การนับอาจใช้เวลา — ไม่ล็อก session ของหน้าอื่น
date_default_timezone_set('Asia/Bangkok');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$mod = (string)($_GET['module'] ?? '');
if (!isset(CASE_TREND_MODULES[$mod])) { http_response_code(400); exit('{"ok":false}'); }

$today = date('Y-m-d');
// เผื่อย้อนอีก 1 ปี (+7 วันสำหรับรายสัปดาห์) ไว้เทียบปีก่อน
$min = date('Y-m-d', strtotime(case_trend_floor($today) . ' -1 year -7 days'));
$date = fn($v, $def) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : $def;
$from = min(max($date($_GET['from'] ?? '', $min), $min), $today);
$to   = max(min($date($_GET['to'] ?? '', $today), $today), $from);

try {
  if (!case_trend_ready($mod)) exit('{"ok":true,"nosetup":true}');
  set_time_limit(120);
  echo json_encode(['ok' => true] + case_trend_series($dbcon, $mod, $from, $to));
} catch (Throwable $e) {
  error_log("case_trend_data $mod: " . $e->getMessage());
  echo json_encode(['ok' => false, 'message' => 'อ่านตารางยอดแนวโน้มไม่ได้ — กด Setup MedAlert_DB ในหน้าตั้งค่าฐานข้อมูล'], JSON_UNESCAPED_UNICODE);
}
