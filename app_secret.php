<?php
/**
 * คีย์ลับประจำเครื่อง (ใช้เซ็นลิงก์ในการ์ด LINE) — สุ่มเองครั้งแรกที่ใช้
 * เก็บที่ secrets/app_secret.php: ไม่ขึ้น git และตัวอัปเดตไม่เขียนทับ
 * คืนค่าว่างถ้าอ่าน/สร้างไม่ได้ — ผู้เรียกต้องถือว่า "ตรวจลายเซ็นไม่ผ่าน"
 */
if (!function_exists('app_secret')) {
    function app_secret(): string {
        static $key = null;
        if ($key !== null) return $key;
        $file = __DIR__ . '/secrets/app_secret.php';
        if (!is_file($file) && ($h = @fopen($file, 'x'))) { // 'x' = สร้างเมื่อยังไม่มีเท่านั้น
            fwrite($h, "<?php return '" . bin2hex(random_bytes(32)) . "';\n");
            fclose($h);
        }
        $v = is_file($file) ? include $file : '';
        return $key = (is_string($v) && strlen($v) === 64) ? $v : '';
    }
}
