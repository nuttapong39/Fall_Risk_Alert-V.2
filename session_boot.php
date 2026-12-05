<?php
// เริ่ม session โดยให้ cookie อ่านจาก JavaScript ไม่ได้ และไม่ถูกส่งไปกับ POST จากเว็บอื่น (SameSite=Lax)
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
