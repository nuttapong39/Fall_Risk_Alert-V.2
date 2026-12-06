<?php
/**
 * ส่งยอด Provincial Count ขึ้น Provincial Dashboard (ดู docs/adr/0008)
 * ค่าเริ่มต้นปิด: ไม่มี secrets/province_report.json หรือ enabled=false = ไม่ส่งอะไรออกจากเครื่องเลย
 * ส่งเฉพาะยอดรวมจาก province_aggregate() — ไม่มี hn/vn/ชื่อ/เลขบัตร
 * ฟังก์ชันในไฟล์นี้ไม่ require config.php (ผู้เรียกที่ต้องใช้ HOSxP ต้อง require เอง)
 */
require_once __DIR__ . '/province_report.php';

/** ปีงบ 2566 เริ่ม 1 ต.ค. 2565 — ใช้กับปุ่ม "ส่งย้อนหลังทั้งหมด" */
const PROVINCE_BACKFILL_FROM = '2022-10';
const PROVINCE_RETRY_AFTER = 3600;   // ส่งไม่สำเร็จ รอบเวลานี้ค่อยลองใหม่ (กัน worker ช้าทุกรอบ)

function province_cfg_file(): string { return __DIR__ . DIRECTORY_SEPARATOR . 'secrets' . DIRECTORY_SEPARATOR . 'province_report.json'; }
function province_state_file(): string { return __DIR__ . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'province_report.last'; }

function province_cfg(): array {
  $c = ['enabled' => false, 'endpoint' => '', 'report_key' => '', 'province' => '55'];
  $j = is_readable(province_cfg_file()) ? json_decode((string)@file_get_contents(province_cfg_file()), true) : null;
  if (is_array($j)) {
    $c['enabled']    = !empty($j['enabled']);
    $c['endpoint']   = trim((string)($j['endpoint'] ?? ''));
    $c['report_key'] = trim((string)($j['report_key'] ?? ''));
    if (preg_match('/^\d{2}$/', (string)($j['province'] ?? ''))) $c['province'] = (string)$j['province'];
  }
  return $c;
}

function province_cfg_save(array $c): bool {
  $dir = dirname(province_cfg_file());
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  return @file_put_contents(province_cfg_file(), json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}

/** https เท่านั้น (ยกเว้น localhost/127.0.0.1 สำหรับทดสอบในเครื่อง) และห้ามฝัง user:pass ใน URL */
function province_endpoint_ok(string $u): bool {
  $p = parse_url($u);
  if (!$p || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return false;
  $s = strtolower($p['scheme'] ?? ''); $h = strtolower($p['host']);
  return $s === 'https' || ($s === 'http' && in_array($h, ['localhost', '127.0.0.1'], true));
}

/** เดือนเริ่มของข้อมูลที่ส่งประจำวัน = 12 เดือนก่อนเดือนปัจจุบัน (รวม 13 เดือน) */
function province_from_ym(string $today): string { return date('Y-m', strtotime(substr($today, 0, 7) . '-01 -12 months')); }

function province_mask(string $k): string { return $k === '' ? '' : '••••••••' . substr($k, -4); }

function province_state(): array {
  $j = is_readable(province_state_file()) ? json_decode((string)@file_get_contents(province_state_file()), true) : null;
  return is_array($j) ? $j : [];
}
function province_state_save(array $s): void {
  $dir = dirname(province_state_file());
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  @file_put_contents(province_state_file(), json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/** ถึงเวลาส่งหรือยัง: ยังไม่สำเร็จวันนี้ และถ้าเพิ่งล้มเหลวต้องรอครบ PROVINCE_RETRY_AFTER */
function province_due(array $state, int $now, string $today): bool {
  if (!empty($state['ok']) && ($state['date'] ?? '') === $today) return false;
  if (isset($state['ok']) && !$state['ok'] && $now - (int)($state['at'] ?? 0) < PROVINCE_RETRY_AFTER) return false;
  return true;
}

/** สร้าง payload จาก HOSxP (ต้อง require config.php ก่อน) */
function province_build(string $fromYm, ?string $today = null): array {
  require_once __DIR__ . '/sources/province_source.php';
  $today = $today ?: date('Y-m-d');
  $rows = province_source_rows($fromYm . '-01', $today);
  $ver = is_readable(__DIR__ . '/VERSION') ? trim((string)file_get_contents(__DIR__ . '/VERSION')) : '0.0.0';
  return province_payload($rows, $fromYm, substr($today, 0, 7), province_cfg()['province'], province_own_hospcode(), $ver);
}

/** @return array{0:bool,1:string} [สำเร็จ, ข้อความ] */
function province_post(array $cfg, array $payload): array {
  if (!province_endpoint_ok($cfg['endpoint']) || $cfg['report_key'] === '') return [false, 'ยังตั้งค่า URL หรือ Report Key ไม่ครบ'];
  $ch = curl_init($cfg['endpoint']);
  curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $cfg['report_key']],
    CURLOPT_FOLLOWLOCATION => false,    // ไม่ตามไปโฮสต์อื่น (กันคีย์หลุดไปกับ redirect)
  ]);
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);
  if ($body === false) return [false, 'เชื่อมต่อไม่สำเร็จ: ' . $err];
  if ($code >= 200 && $code < 300) return [true, 'ส่งสำเร็จ (HTTP ' . $code . ')'];
  $m = json_decode((string)$body, true);
  return [false, 'ปลายทางตอบ HTTP ' . $code . (is_array($m) && !empty($m['error']) ? ': ' . mb_substr((string)$m['error'], 0, 160) : '')];
}

/** ส่งทันที แล้วบันทึกผล (ใช้กับปุ่มบนหน้าตั้งค่า) */
function province_send_now(string $fromYm): array {
  $cfg = province_cfg();
  $payload = province_build($fromYm);
  [$ok, $msg] = province_post($cfg, $payload);
  province_state_save(['ok' => $ok, 'date' => date('Y-m-d'), 'at' => time(), 'msg' => $msg, 'from' => $fromYm]);
  return [$ok, $msg];
}

/** เรียกท้าย Fracture Worker: ส่งวันละครั้งถ้าเปิดใช้งาน — ห้ามทำให้ worker ล้ม */
function province_daily(callable $log): void {
  try {
    $cfg = province_cfg();
    if (!$cfg['enabled'] || !province_due(province_state(), time(), date('Y-m-d'))) return;
    [$ok, $msg] = province_send_now(province_from_ym(date('Y-m-d')));
    $log('Province report: ' . ($ok ? 'OK ' : 'FAIL ') . $msg);
  } catch (Throwable $e) {
    province_state_save(['ok' => false, 'date' => date('Y-m-d'), 'at' => time(), 'msg' => $e->getMessage()]);
    $log('Province report: FAIL ' . $e->getMessage());
  }
}
