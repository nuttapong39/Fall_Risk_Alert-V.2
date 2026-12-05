<?php
/** การ์ด What's New หลังล็อกอิน: ตั้งธงตอนล็อกอิน / จำว่าบัญชีไหนสั่งซ่อนของเวอร์ชันไหน */

function whats_new_should_show(PDO $db, int $userId, string $version): bool {
  try {
    $st = $db->prepare('SELECT version FROM whats_new_seen WHERE user_id = ?');
    $st->execute([$userId]);
    return (string)$st->fetchColumn() !== $version;
  } catch (Throwable $e) {
    return true;   // ยังไม่ได้สร้างตาราง -> แสดงไว้ก่อน
  }
}

function whats_new_hide(PDO $db, int $userId, string $version): void {
  $db->prepare('INSERT INTO whats_new_seen (user_id, version) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE version = VALUES(version)')->execute([$userId, $version]);
}

/** เวอร์ชันก่อนการอัปเดตรอบล่าสุด (จาก logs/update_last.json) — คืน null ถ้าไม่ตรงกับเวอร์ชันปัจจุบัน */
function whats_new_updated_from(string $current): ?string {
  $j = json_decode((string)@file_get_contents(__DIR__ . '/logs/update_last.json'), true);
  return is_array($j) && ($j['to'] ?? '') === $current && !empty($j['from']) ? (string)$j['from'] : null;
}
