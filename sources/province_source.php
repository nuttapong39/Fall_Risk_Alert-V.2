<?php
/**
 * Source Query: Provincial Count (ดู docs/adr/0008 + CONTEXT.md)
 * อ่านจาก HOSxP ผ่าน hosxp_db() (SELECT เท่านั้น) — รองรับ MySQL (V3) และ PostgreSQL (XE4)
 * นิยามกลางฝังไว้ใน province_report.php ไม่อ่าน module_filters.json
 * แถวที่คืนมี hn/vn เพื่อให้ province_aggregate() ตัดซ้ำในเครื่องเท่านั้น — ห้ามส่งแถวเหล่านี้ออกจากเครื่อง
 */
require_once __DIR__ . '/../province_report.php';

if (!function_exists('province_source_rows')) {
  function province_source_rows(string $start, string $end): array {
    $db = hosxp_db();
    $pg = (($GLOBALS['DB_HOSXP']['driver'] ?? 'mysql') === 'pgsql');
    $ageExpr = $pg ? 'EXTRACT(YEAR FROM age(vs.vstdate, pt.birthday))' : 'TIMESTAMPDIFF(YEAR, pt.birthday, vs.vstdate)';
    $like = implode(' OR ', array_fill(0, count(PROVINCE_ICD_PREFIXES), 'UPPER(vs.pdx) LIKE ?'));
    $sql = "SELECT vs.vn, vs.hn, vs.vstdate, {$ageExpr} AS age, pt.sex, vs.pdx,
                   pt.chwpart, pt.amppart, ovst.hospsub,
                   CASE WHEN EXISTS (SELECT 1 FROM referin ri WHERE ri.vn = vs.vn) THEN 1 ELSE 0 END AS is_referin
            FROM   vn_stat vs
            JOIN   patient pt   ON pt.hn  = vs.hn
            LEFT JOIN ovst ovst ON ovst.vn = vs.vn
            WHERE  vs.vstdate BETWEEN ? AND ?
            AND    {$ageExpr} >= ?
            AND    ({$like})
            AND    vs.hn IS NOT NULL AND vs.hn <> ''";
    $st = $db->prepare($sql);
    $st->execute(array_merge([$start, $end, PROVINCE_MIN_AGE], array_map(fn($p) => $p . '%', PROVINCE_ICD_PREFIXES)));
    return $st->fetchAll(PDO::FETCH_ASSOC);
  }

  /** รหัสสถานพยาบาล 5 หลักของ รพ. นี้ (HOSxP opdconfig) — ใช้ไม่นับ hospsub ที่เป็น รพ. เอง */
  function province_own_hospcode(): string {
    $r = hosxp_db()->query('SELECT hospitalcode FROM opdconfig LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    return trim((string)($r['hospitalcode'] ?? ''));
  }
}
