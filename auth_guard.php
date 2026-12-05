<?php
// auth_guard.php
require_once __DIR__ . '/session_boot.php';

// ถ้าไม่มี user_id แสดงว่ายังไม่ได้ login → ส่งกลับไปหน้า login
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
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
