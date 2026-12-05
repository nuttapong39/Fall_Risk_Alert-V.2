<?php
/**
 * ตัวนับงานค้างต่อโมดูลบนเมนูข้าง (MedAlert_DB เท่านั้น)
 * นับแถวที่ยังไม่ส่ง (status=0) ที่เข้าคิวใน 30 วันล่าสุด · failed = มี last_error
 * ตารางไหนอ่านไม่ได้ ข้ามเงียบๆ — เมนูต้องไม่ทำให้หน้าพัง
 */
if (!function_exists('nav_queue_counts')) {
  function nav_queue_counts($db): array {
    if (!($db instanceof PDO)) return [];
    $tables = [
      'accident'=>'accident_queue', 'fracture'=>'fracture_queue', 'patient'=>'patient_queue',
      'drug'=>'drug_queue', 'sexual'=>'sexual_alert_queue', 'covid'=>'covid_queue',
      'dengue'=>'dengue_queue', 'lepto'=>'lepto_queue', 'scrub'=>'scrub_queue',
      'pharm'=>'pharm_lab_queue', 'lab_hemato'=>'lab_hemato_queue', 'had'=>'had_queue',
      'drugs_alert'=>'drugs_alert_queue',
    ];
    $since = date('Y-m-d H:i:s', strtotime('-30 days'));
    $out = [];
    foreach ($tables as $key => $table) {
      try {
        $st = $db->prepare("SELECT COUNT(*) AS n,
            SUM(CASE WHEN last_error IS NOT NULL AND last_error <> '' THEN 1 ELSE 0 END) AS failed
          FROM {$table} WHERE status = 0 AND created_at >= ?");
        $st->execute([$since]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r && (int)$r['n'] > 0) $out[$key] = ['n'=>(int)$r['n'], 'failed'=>(int)$r['failed']];
      } catch (Throwable $e) { /* ข้าม */ }
    }
    return $out;
  }
}
