<?php
/** รัน: C:\xampp\php\php.exe tests\province_aggregate_test.php  (ไม่แตะฐานข้อมูล) */
require_once __DIR__ . '/../province_report.php';

$fail = 0;
function check(string $name, $got, $want): void {
  global $fail;
  if ($got === $want) { echo "ok   $name\n"; return; }
  $fail++; echo "FAIL $name\n  got:  " . json_encode($got) . "\n  want: " . json_encode($want) . "\n";
}
$row = fn(array $o) => $o + ['vn' => 'v', 'hn' => 'h1', 'vstdate' => '2026-11-10', 'age' => 70, 'sex' => '2',
  'pdx' => 'S720', 'chwpart' => '55', 'amppart' => '05', 'hospsub' => '', 'is_referin' => false];
$rowsOf = fn(array $p, string $k) => $p[$k];
$OWN = '10716'; $PROV = '55';

// 1) คนเดียวหลาย visit ในเดือนเดียวกัน = 1 คน ใช้ visit แรกของเดือน
$p = province_aggregate([
  $row(['vn' => 'b', 'hn' => 'h1', 'vstdate' => '2026-11-20', 'pdx' => 'S525', 'age' => 71]),
  $row(['vn' => 'a', 'hn' => 'h1', 'vstdate' => '2026-11-05', 'pdx' => 'S720', 'age' => 70]),
], $PROV, $OWN);
check('1 visit แรกในเดือนเป็นตัวแทน (site)', $p['site'], [['2026-11', 'S72', 1]]);
check('1 icd 4 ตัวอักษรจาก visit แรก', $p['icd'], [['2026-11', 'S720', 1]]);

// 2) ตารางย่อยทุกตารางรวมเท่ากับยอดรวม
$p = province_aggregate([
  $row(['hn' => 'h1', 'pdx' => 'S720', 'age' => 62, 'sex' => '2']),
  $row(['hn' => 'h2', 'pdx' => 'S525', 'age' => 75, 'sex' => '1', 'amppart' => '03']),
  $row(['hn' => 'h3', 'pdx' => 'S422', 'age' => 85, 'sex' => '2', 'chwpart' => '57']),
], $PROV, $OWN);
$sum = fn(array $t) => array_sum(array_column($t, 2));
check('2 area รวม', $sum($p['area']), 3);
check('2 sex รวม', $sum($p['sex']), 3);
check('2 age รวม', $sum($p['age']), 3);
check('2 site รวม', $sum($p['site']), 3);
check('2 icd รวม', $sum($p['icd']), 3);

// 3) พื้นที่: อำเภอ 4 หลัก, นอกจังหวัด = OUT
$areas = array_column($p['area'], 2, 1);
check('3 อำเภอ 5505', $areas['5505'] ?? null, 1);
check('3 อำเภอ 5503', $areas['5503'] ?? null, 1);
check('3 นอกจังหวัด OUT', $areas['OUT'] ?? null, 1);

// 4) ช่วงอายุและเพศ
$ages = array_column($p['age'], 2, 1);
check('4 age 60-69', $ages['60-69'] ?? null, 1);
check('4 age 70-79', $ages['70-79'] ?? null, 1);
check('4 age 80+', $ages['80+'] ?? null, 1);
$sex = array_column($p['sex'], 2, 1);
check('4 เพศ', [$sex['F'] ?? 0, $sex['M'] ?? 0], [2, 1]);

// 5) นิยามกลาง: อายุ <60 และ W-code และ pdx ที่ไม่ใช่กระดูกหักไม่นับ
$p = province_aggregate([
  $row(['hn' => 'y', 'age' => 59]),
  $row(['hn' => 'w', 'pdx' => 'W010']),
  $row(['hn' => 'x', 'pdx' => 'S7211']),   // S721 prefix ต้องนับ (S721 อยู่ในชุด)
  $row(['hn' => 'z', 'pdx' => 'S800']),    // ไม่อยู่ในชุด
], $PROV, $OWN);
check('5 นับเฉพาะที่เข้านิยาม', $sum($p['area']), 1);

// 6) รับส่งต่อเข้า: ไม่นับใน area แต่นับใน referin
$p = province_aggregate([
  $row(['hn' => 'h1', 'is_referin' => true]),
  $row(['hn' => 'h2']),
], $PROV, $OWN);
check('6 area ไม่รวมรับส่งต่อ', $sum($p['area']), 1);
check('6 referin', $p['referin'], [['2026-11', 1]]);

// 7) รพ.สต.: ใช้ hospsub; ว่าง/เป็น รพ. ตัวเองไม่นับ
$p = province_aggregate([
  $row(['hn' => 'h1', 'hospsub' => '03456']),
  $row(['hn' => 'h2', 'hospsub' => '03456']),
  $row(['hn' => 'h3', 'hospsub' => $OWN]),
  $row(['hn' => 'h4', 'hospsub' => '']),
], $PROV, $OWN);
check('7 pcu', $p['pcu'], [['2026-11', '03456', 2]]);

// 8) ผลต่างเดือนแยกกัน และเรียงผลลัพธ์คงที่
$p = province_aggregate([
  $row(['hn' => 'h1', 'vstdate' => '2026-10-31']),
  $row(['hn' => 'h1', 'vstdate' => '2026-11-01']),   // คนเดียวกัน คนละเดือน = นับทั้งสองเดือน
], $PROV, $OWN);
check('8 คนละเดือนนับแยก', array_column($p['area'], 0), ['2026-10', '2026-11']);

// 9) ข้อมูลว่าง
$p = province_aggregate([], $PROV, $OWN);
check('9 ว่าง', [$p['area'], $p['referin']], [[], []]);

// 10) ไม่มีฟิลด์ระบุตัวบุคคลหลุดไปใน payload
$p = province_aggregate([$row(['hn' => 'SECRETHN', 'vn' => 'SECRETVN'])], $PROV, $OWN);
check('10 ไม่มี hn/vn ใน payload', strpos(json_encode($p), 'SECRET') === false, true);

exit($fail ? 1 : 0);
