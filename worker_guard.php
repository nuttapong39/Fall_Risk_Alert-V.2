<?php
/**
 * ใช้หัวไฟล์ worker (สคริปต์ที่ดึงข้อมูลแล้วส่ง LINE)
 * CLI (Task Scheduler) ผ่านเลย · เปิดผ่านเว็บต้อง login และกดยืนยันก่อนรัน
 * เพื่อไม่ให้การคลิกลิงก์เฉยๆ สั่งส่งแจ้งเตือนได้
 */
if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/auth_guard.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(UI_ACTION_TOKEN, (string)($_POST['token'] ?? ''))) {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><title>ยืนยันการรัน</title>'
           . '<body style="font-family:system-ui;max-width:480px;margin:15vh auto;padding:0 16px">'
           . '<h3>รัน ' . htmlspecialchars(basename($_SERVER['SCRIPT_NAME'])) . ' ตอนนี้?</h3>'
           . '<p>สคริปต์นี้ดึงข้อมูลจาก HOSxP และอาจส่งแจ้งเตือน LINE จริง</p>'
           . '<form method="post"><input type="hidden" name="token" value="' . htmlspecialchars(UI_ACTION_TOKEN) . '">'
           . '<button style="padding:8px 20px">ยืนยันรัน</button> <a href="index.php">ยกเลิก</a></form>';
        exit;
    }
    session_write_close();
}
