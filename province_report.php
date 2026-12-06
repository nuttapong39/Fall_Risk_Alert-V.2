<?php
/**
 * Provincial Count (ดู CONTEXT.md + docs/adr/0008)
 * รวมยอดผู้ป่วยกระดูกหักอายุ >=60 เป็นรายเดือนในเครื่อง — ผลลัพธ์มีแต่ยอดนับ ไม่มี hn/vn/ชื่อ/เลขบัตร
 * ไฟล์นี้เป็นฟังก์ชันล้วน (ไม่แตะฐานข้อมูล ไม่ส่งข้อมูลออก) เพื่อทดสอบได้: tests/province_aggregate_test.php
 */

/** เปลี่ยนเมื่อแก้นิยาม Provincial Count (ฝั่งรับใช้แยกข้อมูลต่างรุ่น) */
const PROVINCE_DEFINITION = 'pc-1';
const PROVINCE_MIN_AGE = 60;
/** นิยามกลาง: pdx กระดูกหักตามชุดของ Fracture (ไม่รวม W00–W19) — รพ. แก้เองไม่ได้ */
const PROVINCE_ICD_PREFIXES = ['S720', 'S721', 'S722', 'S525', 'S526', 'S422', 'S220', 'S221', 'S320', 'S327'];

function province_is_case(array $r): bool {
  if ((int)($r['age'] ?? 0) < PROVINCE_MIN_AGE) return false;
  $pdx = strtoupper((string)($r['pdx'] ?? ''));
  foreach (PROVINCE_ICD_PREFIXES as $p) if (strncmp($pdx, $p, strlen($p)) === 0) return true;
  return false;
}

function province_age_band(int $age): string {
  return $age >= 80 ? '80+' : ($age >= 70 ? '70-79' : '60-69');
}

/** @return array{0:string,1:string} [ym, hn] ลำดับ visit แรกของเดือน: วันที่ แล้วค่อย vn */
function province_first_visits(array $rows): array {
  $first = [];
  foreach ($rows as $r) {
    $k = substr((string)$r['vstdate'], 0, 7) . '|' . $r['hn'];
    $cur = $first[$k] ?? null;
    if ($cur === null || [$r['vstdate'], (string)$r['vn']] < [$cur['vstdate'], (string)$cur['vn']]) $first[$k] = $r;
  }
  return $first;
}

/**
 * @param array[] $rows แถวจาก province_source_rows(): vn, hn, vstdate, age, sex, pdx, chwpart, amppart, hospsub, is_referin
 * @param string $provinceCode รหัสจังหวัด 2 หลัก (น่าน = 55)  @param string $ownHospcode รหัสสถานพยาบาลของ รพ. นี้
 * @return array{area:array,pcu:array,sex:array,age:array,site:array,icd:array,referin:array}
 *   แต่ละแถว [เดือน, ค่า, จำนวนคน] (referin: [เดือน, จำนวน])
 */
function province_aggregate(array $rows, string $provinceCode, string $ownHospcode): array {
  $cases = array_values(array_filter($rows, 'province_is_case'));
  $own   = array_filter($cases, fn($r) => empty($r['is_referin']));
  $in    = array_filter($cases, fn($r) => !empty($r['is_referin']));

  $t = ['area' => [], 'pcu' => [], 'sex' => [], 'age' => [], 'site' => [], 'icd' => []];
  $bump = function (string $dim, string $ym, string $v) use (&$t) { $t[$dim][$ym . "\t" . $v] = ($t[$dim][$ym . "\t" . $v] ?? 0) + 1; };

  foreach (province_first_visits($own) as $r) {
    $ym = substr((string)$r['vstdate'], 0, 7);
    $chw = (string)($r['chwpart'] ?? ''); $amp = (string)($r['amppart'] ?? '');
    $bump('area', $ym, ($chw === $provinceCode && $amp !== '') ? $chw . $amp : 'OUT');
    $hs = trim((string)($r['hospsub'] ?? ''));
    if ($hs !== '' && $hs !== $ownHospcode) $bump('pcu', $ym, $hs);
    $bump('sex', $ym, ((string)$r['sex'] === '1') ? 'M' : 'F');
    $bump('age', $ym, province_age_band((int)$r['age']));
    $pdx = strtoupper((string)$r['pdx']);
    $bump('site', $ym, substr($pdx, 0, 3));
    $bump('icd', $ym, substr($pdx, 0, 4));
  }

  $flat = function (array $m): array {
    ksort($m);
    $o = [];
    foreach ($m as $k => $n) { [$ym, $v] = explode("\t", $k, 2); $o[] = [$ym, $v, $n]; }
    return $o;
  };
  $ref = [];
  foreach (province_first_visits($in) as $r) { $ym = substr((string)$r['vstdate'], 0, 7); $ref[$ym] = ($ref[$ym] ?? 0) + 1; }
  ksort($ref);

  $out = [];
  foreach ($t as $dim => $m) $out[$dim] = $flat($m);
  $out['referin'] = array_map(fn($ym, $n) => [$ym, $n], array_keys($ref), $ref);
  return $out;
}

/** ข้อมูลที่จะส่งขึ้น Provincial Dashboard (ดู docs/adr/0008) — $from/$to = 'YYYY-MM' */
function province_payload(array $rows, string $from, string $to, string $provinceCode, string $ownHospcode, string $version): array {
  return ['schema' => 1, 'definition' => PROVINCE_DEFINITION, 'medalert_version' => $version, 'from' => $from, 'to' => $to]
    + province_aggregate($rows, $provinceCode, $ownHospcode);
}
