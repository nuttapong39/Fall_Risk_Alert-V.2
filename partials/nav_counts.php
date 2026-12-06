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

if (!function_exists('ckh_nav_groups')) {
  /** กลุ่มเมนู: [key, หน้า, ไอคอน Lucide, ชื่อ, สีประจำโมดูล] — ใช้ทั้งเมนูข้างและหน้าหลัก */
  function ckh_nav_groups(): array {
    return [
      'patient' => ['กลุ่มผู้ป่วย', [
        ['accident','accident_queue_ui.php','car','พ.ร.บ.','#92400e'],
        ['fracture','fracture_queue_ui.php','bone','พลัดตกหกล้ม','#059669'],
        ['patient','patient.php','brain','กลุ่มเสี่ยงจิตเวช','#dc2626'],
        ['drug','drugitems01.php','pill','กลุ่มเสี่ยงยาอันตราย','#ea580c'],
        ['sexual','sexual.php','shield-alert','ผู้ถูกกระทำรุนแรง','#db2777'],
      ]],
      'disease' => ['โรคติดต่อ', [
        ['covid','covid_queue_ui.php','biohazard','Covid-19','#2563eb'],
        ['dengue','dengue_queue_ui.php','thermometer','ไข้เลือดออก','#d97706'],
        ['lepto','Leptospira.php','rat','เลปโตสไปโรสิส','#0f766e'],
        ['scrub','scrubtyphus.php','bug','สครับไทฟัส','#15803d'],
      ]],
      'support' => ['เภสัชและแล็บ', [
        ['pharm','pharm_lab_queue_ui.php','flask-conical','Lab วิกฤต','#4f46e5'],
        ['lab_hemato','lab_hemato_queue_ui.php','droplet','Hematocrit','#9f1239'],
        ['had','had_queue_ui.php','triangle-alert','HAD Alert','#0e7490'],
        ['drugs_alert','drugs_alert.php','pill-bottle','Drug Alert','#65a30d'],
      ]],
      'settings' => ['ตั้งค่าระบบ', [
        ['settings','settings.php','settings','ตั้งค่า &amp; Update Version'],
        ['db_config','db_config_admin.php','database','ฐานข้อมูล'],
        ['moph_keys','moph_keys_admin.php','key-round','MOPH Key และ Telegram'],
        ['flex_editor','flex_editor.php','palette','ข้อความ LINE'],
        ['province','province_report_admin.php','send','ส่งยอดจังหวัด'],
        ['about','about.php','info','เกี่ยวกับระบบ'],
      ]],
    ];
  }
}
