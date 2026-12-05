<?php
/**
 * Case Trend (ดู CONTEXT.md + docs/adr/0006)
 * นับรายการที่เข้าเกณฑ์ Condition ของแต่ละ Alert Module จาก HOSxP (SELECT เท่านั้น ผ่าน sources/*)
 * แล้วเก็บเฉพาะ "จำนวนต่อวัน" เป็นรายเดือนใน MedAlert_DB.case_trend_cache
 * ต้อง require config.php ก่อน
 */

require_once __DIR__ . '/module_filters_loader.php';

/** เปลี่ยนเลขนี้เมื่อแก้วิธีนับ เพื่อให้ยอดเก่าถูกนับใหม่ */
const CASE_TREND_VERSION = 1;

const CASE_TREND_MODULES = [
  'accident'    => ['page' => 'accident_queue_ui.php',   'title' => 'พ.ร.บ.',            'unit' => '1 หน่วย = 1 visit สิทธิ พ.ร.บ.',            'word' => 'visit',  'color' => '#92400e'],
  'fracture'    => ['page' => 'fracture_queue_ui.php',   'title' => 'พลัดตกหกล้ม',        'unit' => '1 หน่วย = 1 visit หกล้ม/กระดูกหัก',          'word' => 'visit',  'color' => '#047857'],
  'patient'     => ['page' => 'patient.php',             'title' => 'กลุ่มเสี่ยงจิตเวช',   'unit' => '1 หน่วย = 1 visit',                          'word' => 'visit',  'color' => '#0369a1'],
  'drug'        => ['page' => 'drugitems01.php',         'title' => 'ยาอันตราย',          'unit' => '1 หน่วย = 1 visit ที่ได้รับยาเสี่ยง',        'word' => 'visit',  'color' => '#6d28d9'],
  'sexual'      => ['page' => 'sexual.php',              'title' => 'ผู้ถูกกระทำรุนแรง',   'unit' => '1 หน่วย = ผลแล็บ 1 รายการ',                  'word' => 'รายการ', 'color' => '#9d174d'],
  'covid'       => ['page' => 'covid_queue_ui.php',      'title' => 'Covid-19',           'unit' => '1 หน่วย = ผลแล็บ 1 ใบสั่งตรวจ',              'word' => 'ใบ',     'color' => '#c2410c'],
  'dengue'      => ['page' => 'dengue_queue_ui.php',     'title' => 'ไข้เลือดออก',         'unit' => '1 หน่วย = 1 visit วินิจฉัยไข้เลือดออก',      'word' => 'visit',  'color' => '#b91c1c'],
  'lepto'       => ['page' => 'Leptospira.php',          'title' => 'เลปโตสไปโรสิส',      'unit' => '1 หน่วย = 1 visit',                          'word' => 'visit',  'color' => '#0f766e'],
  'scrub'       => ['page' => 'scrubtyphus.php',         'title' => 'สครับไทฟัส',          'unit' => '1 หน่วย = 1 visit',                          'word' => 'visit',  'color' => '#78350f'],
  'pharm_lab'   => ['page' => 'pharm_lab_queue_ui.php',  'title' => 'Lab วิกฤต',          'unit' => '1 หน่วย = ผลแล็บวิกฤต 1 ชนิดต่อใบสั่งตรวจ',  'word' => 'รายการ', 'color' => '#0e7490'],
  'lab_hemato'  => ['page' => 'lab_hemato_queue_ui.php', 'title' => 'Hematocrit',         'unit' => '1 หน่วย = ผู้ป่วย + ใบสั่งตรวจ + รายการ',    'word' => 'รายการ', 'color' => '#9f1239'],
  'had'         => ['page' => 'had_queue_ui.php',        'title' => 'HAD Alert',          'unit' => '1 หน่วย = ผู้ป่วย + ยา + วัน',               'word' => 'รายการ', 'color' => '#155e75'],
  'drugs_alert' => ['page' => 'drugs_alert.php',         'title' => 'Drug Alert',         'unit' => '1 หน่วย = ผู้ป่วย + ยา + วัน',               'word' => 'รายการ', 'color' => '#4d7c0f'],
];

/** วันเริ่มปีงบประมาณ (1 ต.ค.) ของวันที่ระบุ */
function case_trend_fy_start(string $date): string {
  $y = (int)substr($date, 0, 4);
  return ((int)substr($date, 5, 2) >= 10 ? $y : $y - 1) . '-10-01';
}

/** วันเก่าสุดที่กราฟเลือกดูได้ = ต้นปีงบย้อนหลัง 3 ปี */
function case_trend_floor(string $today): string {
  return date('Y-m-d', strtotime(case_trend_fy_start($today) . ' -3 years'));
}

function case_trend_sexual_lab_code(): string {
  return (string)(module_filter('sexual')['lab_code'] ?? '2811');
}

/** ลายนิ้วมือของ Condition — แก้เงื่อนไขในหน้าโมดูลแล้วยอดเก่าจะถูกนับใหม่ */
function case_trend_hash(string $mod): string {
  return sha1(json_encode([CASE_TREND_VERSION, $mod, module_filter($mod)], JSON_UNESCAPED_UNICODE));
}

/** false = โมดูลยังตั้งค่าไม่ครบจนนับไม่ได้ */
function case_trend_ready(string $mod): bool {
  return $mod !== 'drugs_alert' || (bool)array_filter((array)(module_filter($mod)['icodes'] ?? []), fn($x) => $x !== '');
}

/**
 * นับจาก HOSxP ในช่วงวันที่ระบุ คืน ['Y-m-d' => จำนวน]
 * คีย์กันซ้ำตรงกับ UNIQUE KEY ของตารางคิวแต่ละโมดูล
 */
function case_trend_count(string $mod, string $start, string $end): array {
  $seen = [];   // คีย์ของรายการคิว => วันที่ทางคลินิก
  $add = function (array $rows, string $dateCol, array $keyCols, string $prefix = '') use (&$seen) {
    foreach ($rows as $r) {
      $d = substr((string)($r[$dateCol] ?? ''), 0, 10);
      if ($d === '') continue;
      $seen[$prefix . implode('|', array_map(fn($c) => (string)($r[$c] ?? ''), $keyCols))] = $d;
    }
  };
  $src = fn(string $f) => require_once __DIR__ . "/sources/{$f}_source.php";

  switch ($mod) {
    case 'accident':
      $src('accident');
      $add(accident_source_ipt_rows($start, $end), 'regdate', ['an'], 'I');
      $types = (array)(module_filter('accident')['pttypes'] ?? []);
      $add(accident_source_ovst_rows($start, $end, $types, true), 'regdate', ['an'], 'O');
      break;
    case 'fracture':    $src('fracture');    $add(fracture_source_rows($start, $end), 'vstdate', ['visit_vn']); break;
    case 'patient':     $src('patient');     $add(patient_source_rows($start, $end), 'vstdate', ['visit_vn']); break;
    case 'drug':        $src('drug');        $add(drug_source_rows($start, $end), 'vstdate', ['visit_vn']); break;
    case 'covid':       $src('covid');       $add(covid_source_rows($start, $end), 'vstdate', ['lab_order_number']); break;
    case 'dengue':      $src('dengue');      $add(dengue_source_rows($start, $end), 'vstdate', ['vn']); break;
    case 'lepto':       $src('lepto');       $add(lepto_source_rows($start, $end), 'vstdate', ['vn']); break;
    case 'scrub':       $src('scrub');       $add(scrub_source_rows($start, $end), 'vstdate', ['vn']); break;
    case 'sexual':      $src('sexual');      $add(sexual_source_rows($start, $end, case_trend_sexual_lab_code()), 'lab_date', ['vn', 'lab_order_number']); break;
    case 'lab_hemato':  $src('lab_hemato');  $add(lab_hemato_source_rows($start, $end), 'lab_date', ['hn', 'lab_order_number', 'lab_items_code']); break;
    case 'had':         $src('had');         $add(had_source_rows($start, $end), 'vstdate', ['hn', 'icode', 'vstdate']); break;
    case 'drugs_alert': $src('drugs_alert'); $add(drugs_alert_source_rows($start, $end), 'vstdate', ['hn', 'icode', 'vstdate']); break;
    case 'pharm_lab':
      // ใช้ query ชุดเดียวกับ worker (pharm_lab.php): OPD + IPD แล้วคัดเกณฑ์ใน PHP
      $src('pharm_lab');
      $codes = [];
      foreach ((array)(module_filter('pharm_lab')['rules'] ?? []) as $r) $codes = array_merge($codes, $r['codes'] ?? []);
      $codes = array_values(array_unique($codes));
      if (!$codes) break;
      $hx = hosxp_db();
      foreach (pharm_lab_worker_sqls(implode(',', array_fill(0, count($codes), '?'))) as $sql) {
        $st = $hx->prepare($sql);
        $st->execute(array_merge([$start, $end], $codes));
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
          $name = pharm_classify_row((string)$r['lab_items_code'], $r['result']);
          if ($name) $add([$r + ['lab_name' => $name]], 'lab_date', ['hn', 'lab_order_number', 'lab_name']);
        }
      }
      break;
    default:
      throw new InvalidArgumentException('unknown module');
  }
  $days = array_count_values($seen);
  ksort($days);
  return $days;
}

/** เดือนล่าสุดข้อมูลยังเปลี่ยนได้ (ลงรหัสโรค/ผลแล็บย้อนหลัง) จึงนับใหม่ถี่กว่าเดือนเก่า */
function case_trend_is_fresh(string $ym, string $countedAt, int $now): bool {
  $counted = strtotime($countedAt);
  $settled = $counted >= strtotime("$ym-01 +1 month +60 days");
  return $now - $counted < ($settled ? 30 * 86400 : 3 * 3600);
}

/**
 * คืนยอดรายวันของช่วง $from..$to โดยนับเดือนที่ยังไม่มี/เก่าเกินจาก HOSxP ภายในเวลา $budget วินาที
 * pending = เดือนที่ยังไม่มียอดเลย, stale = เดือนที่มียอดเก่ารอนับใหม่ (หน้าเว็บเรียกซ้ำจนเป็น 0)
 */
function case_trend_series(PDO $db, string $mod, string $from, string $to, float $budget = 12.0): array {
  $hash = case_trend_hash($mod);
  $load = function () use ($db, $mod, $hash, $from, $to): array {
    $st = $db->prepare("SELECT ym, days, counted_at FROM case_trend_cache
                        WHERE module = ? AND cond_hash = ? AND ym BETWEEN ? AND ?");
    $st->execute([$mod, $hash, substr($from, 0, 7), substr($to, 0, 7)]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[$r['ym']] = $r;
    return $out;
  };

  $months = [];
  for ($t = strtotime(substr($from, 0, 7) . '-01'); date('Y-m', $t) <= substr($to, 0, 7); $t = strtotime('+1 month', $t)) $months[] = date('Y-m', $t);

  $cache = $load();
  $todo = fn(array $cache) => array_values(array_filter(array_reverse($months),
    fn($ym) => !isset($cache[$ym]) || !case_trend_is_fresh($ym, $cache[$ym]['counted_at'], time())));

  $hosxpError = false;
  $busy = false;
  if ($todo($cache)) {
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute(["case_trend_$mod"]);
    if ((int)$lock->fetchColumn() === 1) {
      try {
        $save = $db->prepare("REPLACE INTO case_trend_cache (module, ym, cond_hash, days, counted_at) VALUES (?, ?, ?, ?, ?)");
        $began = microtime(true);
        foreach ($todo($load()) as $ym) {
          try {
            $days = case_trend_count($mod, "$ym-01", date('Y-m-t', strtotime("$ym-01")));
          } catch (Throwable $e) {
            error_log("case_trend $mod $ym: " . $e->getMessage());
            $hosxpError = true;
            break;
          }
          $save->execute([$mod, $ym, $hash, json_encode((object)$days), date('Y-m-d H:i:s')]);
          if (microtime(true) - $began > $budget) break;
        }
      } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute(["case_trend_$mod"]);
      }
    } else {
      $busy = true;
    }
    $cache = $load();
  }

  $days = [];
  foreach ($cache as $row) {
    foreach ((array)json_decode($row['days'], true) as $d => $n) $days[$d] = ($days[$d] ?? 0) + (int)$n;
  }
  $pending = count(array_diff($months, array_keys($cache)));
  $latest = $cache ? $cache[max(array_keys($cache))]['counted_at'] : null;
  return [
    'days' => (object)$days, 'pending' => $pending, 'stale' => count($todo($cache)) - $pending,
    'countedAt' => $latest ? substr($latest, 0, 16) : null, 'hosxpError' => $hosxpError, 'busy' => $busy,
  ];
}
