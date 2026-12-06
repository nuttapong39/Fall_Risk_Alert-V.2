<?php
/** รัน: C:\xampp\php\php.exe tests\province_sender_test.php  (ไม่แตะฐานข้อมูล ไม่ส่งข้อมูลออก) */
require_once __DIR__ . '/../province_sender.php';
$fail = 0;
function check(string $n, $got, $want): void { global $fail; if ($got === $want) { echo "ok   $n\n"; return; } $fail++; echo "FAIL $n\n  got:  ".json_encode($got)."\n  want: ".json_encode($want)."\n"; }

check('endpoint https ผ่าน', province_endpoint_ok('https://x.vercel.app/api/report'), true);
check('endpoint http นอกเครื่องไม่ผ่าน', province_endpoint_ok('http://x.vercel.app/api/report'), false);
check('endpoint http localhost ผ่าน (ทดสอบ)', province_endpoint_ok('http://127.0.0.1:8099/api/report'), true);
check('endpoint ว่างไม่ผ่าน', province_endpoint_ok(''), false);
check('endpoint มี user:pass ไม่ผ่าน', province_endpoint_ok('https://u:p@x.app/api/report'), false);
check('endpoint localhost ปลอมไม่ผ่าน', province_endpoint_ok('http://localhost.evil.com/x'), false);

check('เดือนเริ่ม 13 เดือน', province_from_ym('2026-12-06'), '2025-12');
check('เดือนเริ่ม ข้ามปี', province_from_ym('2026-03-31'), '2025-03');
check('ย้อนหลังทั้งหมดเริ่ม 2565-10', PROVINCE_BACKFILL_FROM, '2022-10');

$now = strtotime('2026-12-06 10:00:00'); $today = '2026-12-06';
check('ยังไม่เคยส่ง = ถึงเวลา', province_due([], $now, $today), true);
check('ส่งสำเร็จวันนี้แล้ว = ไม่ส่ง', province_due(['ok' => true, 'date' => $today, 'at' => $now - 3600], $now, $today), false);
check('ส่งสำเร็จเมื่อวาน = ส่ง', province_due(['ok' => true, 'date' => '2026-12-05', 'at' => $now - 86400], $now, $today), true);
check('ล้มเหลวเมื่อ 10 นาทีก่อน = รอ', province_due(['ok' => false, 'date' => $today, 'at' => $now - 600], $now, $today), false);
check('ล้มเหลวเมื่อ 2 ชม.ก่อน = ลองใหม่', province_due(['ok' => false, 'date' => $today, 'at' => $now - 7200], $now, $today), true);

check('mask คีย์', province_mask('abcdef1234567890'), '••••••••7890');
check('mask คีย์ว่าง', province_mask(''), '');
exit($fail ? 1 : 0);
