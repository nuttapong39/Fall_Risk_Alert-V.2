<?php
/**
 * Source Query: Accident  (ดู docs/adr/0001 + CONTEXT.md "Source Query")
 *
 * อ่านจาก HOSxP ผ่าน hosxp_db() — รองรับ MySQL (V3) และ PostgreSQL (XE4)
 *
 * หมายเหตุ: accident มี Source Query ที่ "ต่างกันจริง" 2 แบบ (ไม่ใช่สำเนาซ้ำ) จึงเก็บไว้ทั้งคู่:
 *   - ipt  : ผู้ป่วยใน (admission) pttype 33/35/36/39 — ใช้โดย accident_worker.php (cron)
 *   - ovst : ผู้ป่วยนอก (visit)  — ใช้โดย accident_queue_action.php (ปุ่ม import) และ
 *            accident_worker.php (cron, เฉพาะ visit แรกในรอบ 30 วันที่ไม่ได้รับเป็นผู้ป่วยใน)
 * ทั้งสองคืน row shape เดียวกัน: an, hn, fullname, regdate, regtime, pttype, pttname
 * การกันซ้ำทำที่ฝั่งเขียน MedAlert_DB (ON DUPLICATE KEY / existence check)
 */

if (!function_exists('accident_source_ipt_rows')) {
  /** Worker: ผู้ป่วยในอุบัติเหตุ (default pttype 33/35/36/39) — query portable ทั้งสอง dialect */
  function accident_source_ipt_rows(string $start, string $end, ?array $pttypes = null): array {
    // null = ใช้เงื่อนไขจาก store (module_filter) — แก้ผ่าน modal ในหน้า queue_ui
    if ($pttypes === null) {
      $pttypes = function_exists('module_filter')
        ? (module_filter('accident')['pttypes'] ?? [])
        : ['33','35','36','39'];
    }
    $pttypes = array_values(array_filter($pttypes, fn($x) => $x !== ''));
    if (!$pttypes) return [];
    $db    = hosxp_db();
    $place = implode(',', array_fill(0, count($pttypes), '?'));
    $sql = "SELECT
              ipt.an,
              pt.hn,
              CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,'')) AS fullname,
              ipt.regdate,
              ipt.regtime,
              ipt.pttype,
              ptt.name AS pttname
            FROM ipt
              LEFT JOIN patient pt  ON pt.hn      = ipt.hn
              LEFT JOIN pttype  ptt ON ptt.pttype = ipt.pttype
            WHERE ipt.regdate BETWEEN ? AND ?
              AND ipt.pttype IN ($place)
            ORDER BY ipt.regdate DESC, ipt.regtime DESC, ipt.an DESC";
    $st = $db->prepare($sql);
    $st->execute(array_merge([$start, $end], $pttypes));
    return $st->fetchAll(PDO::FETCH_ASSOC);
  }
}

if (!function_exists('accident_source_ovst_rows')) {
  /**
   * ผู้ป่วยนอก ตาม pttype ที่ระบุ
   * $newOnly = ข้าม visit ที่มี AN (path ipt ดูแลแล้ว) และ visit ที่ผู้ป่วยคนเดิม
   *            มี visit สิทธิกลุ่มเดียวกันมาก่อนภายใน 30 วัน (นัดมาซ้ำ)
   */
  function accident_source_ovst_rows(string $start, string $end, array $pttypes, bool $newOnly = false): array {
    $pttypes = array_values(array_filter($pttypes, fn($x) => $x !== ''));
    if (!$pttypes) return [];
    $db     = hosxp_db();
    $driver = $GLOBALS['DB_HOSXP']['driver'] ?? 'mysql';

    // ── dialect: ดึงวันที่/เวลา จาก vstdate ──
    if ($driver === 'pgsql') {
      $dateExpr = "ov.vstdate::date";
      $timeExpr = "to_char(ov.vsttime,'HH24:MI')";
      $since30  = "ov.vstdate - 30";
    } else {
      $dateExpr = "DATE(ov.vstdate)";
      $timeExpr = "SUBSTRING(ov.vsttime,1,5)";
      $since30  = "DATE_SUB(ov.vstdate, INTERVAL 30 DAY)";
    }
    $place = implode(',', array_fill(0, count($pttypes), '?'));
    $newFilter = $newOnly ? "AND (ov.an IS NULL OR ov.an = '')
            AND NOT EXISTS (SELECT 1 FROM ovst p
                            WHERE p.hn = ov.hn AND p.pttype IN ($place) AND p.vstdate >= {$since30}
                              AND (p.vstdate < ov.vstdate OR (p.vstdate = ov.vstdate AND p.vn < ov.vn)))" : '';

    $sql = "SELECT
              ov.vn                                                      AS an,
              ov.hn,
              CONCAT(COALESCE(pt.pname,''), COALESCE(pt.fname,''), ' ', COALESCE(pt.lname,'')) AS fullname,
              {$dateExpr}                                                AS regdate,
              {$timeExpr}                                                AS regtime,
              ov.pttype,
              ptt.name                                                   AS pttname
            FROM   ovst ov
            LEFT JOIN patient pt  ON pt.hn      = ov.hn
            LEFT JOIN pttype  ptt ON ptt.pttype = ov.pttype
            WHERE  {$dateExpr} BETWEEN ? AND ?
            AND    ov.pttype IN ($place)
            AND    ov.hn IS NOT NULL AND ov.hn <> ''
            {$newFilter}
            ORDER  BY ov.vstdate DESC";
    $st = $db->prepare($sql);
    $st->execute(array_merge([$start, $end], $pttypes, $newOnly ? $pttypes : []));
    return $st->fetchAll(PDO::FETCH_ASSOC);
  }
}
