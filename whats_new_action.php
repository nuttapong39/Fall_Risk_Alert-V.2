<?php
/** ปิดการ์ด What's New (POST token, hide=1 = ไม่ต้องแสดงอีกจนกว่าจะมีเวอร์ชันใหม่) */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/whats_new_lib.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(UI_ACTION_TOKEN, (string)($_POST['token'] ?? ''))) {
  http_response_code(400); exit('{"ok":false}');
}
unset($_SESSION['show_whats_new']);
$ok = true;
if (($_POST['hide'] ?? '') === '1') {
  try { whats_new_hide($dbcon, (int)$_SESSION['user_id'], APP_VERSION); }
  catch (Throwable $e) { error_log('whats_new_hide: ' . $e->getMessage()); $ok = false; }
}
echo json_encode(['ok' => $ok]);
