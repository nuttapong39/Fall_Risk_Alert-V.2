<?php
// auth_guard.php
require_once __DIR__ . '/session_boot.php';

// ถ้าไม่มี user_id แสดงว่ายังไม่ได้ login → ส่งกลับไปหน้า login
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// ระบบถูกอัปเดตหลังจากที่ session นี้ล็อกอิน → ให้ล็อกอินใหม่ (แล้วจะเห็นการ์ด What's New)
// หน้าที่ต้องทำงานต่อระหว่างอัปเดต (สถานะการอัปเดต) กำหนด AUTH_ALLOW_STALE_VERSION ก่อน require
require_once __DIR__ . '/version_loader.php';
if (!defined('AUTH_ALLOW_STALE_VERSION') && APP_VERSION !== '0.0.0'
    && ($_SESSION['app_version'] ?? '') !== APP_VERSION) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php?updated=1');
    exit;
}

// token กัน CSRF: สุ่มใหม่ต่อ session (ทุกหน้า/ทุก action ของโมดูลใช้ค่านี้)
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
if (!defined('UI_ACTION_TOKEN')) {
    define('UI_ACTION_TOKEN', $_SESSION['csrf']);
}

// สามารถใช้ตัวแปรเหล่านี้ในหน้าอื่นได้
$currentUserId       = $_SESSION['user_id'];
$currentUsername     = $_SESSION['username']  ?? '';
$currentUserFullname = $_SESSION['full_name'] ?? '';
$currentUserPosition = $_SESSION['position']  ?? '';
