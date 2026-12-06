<?php
/**
 * ตรรกะอัปเดตแบบรายไฟล์ — ใช้ร่วมโดย system_update_action.php (สรุปก่อนอัปเดต)
 * และ task/update_files.php (ตัวทำงานจริง) · ดู docs/adr/0007
 */
if (!defined('UPD_API_BASE')) define('UPD_API_BASE', 'https://api.github.com/repos/nuttapong39/Fall_Risk_Alert-V.2');
if (!defined('UPD_RAW_BASE')) define('UPD_RAW_BASE', 'https://raw.githubusercontent.com/nuttapong39/Fall_Risk_Alert-V.2');
const UPD_MAX_FILES    = 400;                 // เกินนี้โหลด ZIP ก้อนเดียวคุ้มกว่าโหลดทีละไฟล์
const UPD_MAX_BYTES    = 60 * 1024 * 1024;
const UPD_KEEP_BACKUPS = 5;

/** พาธที่ตัวอัปเดตห้ามแตะ: ข้อมูลของ รพ. (secrets/ logs/) .git และพาธที่หลุดออกนอกโฟลเดอร์ */
function upd_excluded(string $p): bool {
  if ($p === '' || $p[0] === '/' || strpbrk($p, "\\:\0") !== false) return true;
  if (preg_match('#[. ](/|$)#', $p)) return true;      // ".", "..", และชื่อที่ Windows ตัดจุด/ช่องว่างท้าย
  return (bool)preg_match('#^(secrets|logs|\.git)(/|$)#i', $p);
}

/** เครื่องที่ใช้ git และไม่ได้อยู่กิ่ง master = เครื่องพัฒนา ห้ามอัปเดตทับ — คืนข้อความเหตุผล หรือ null */
function upd_branch_block(string $app): ?string {
  if (!file_exists("$app/.git")) return null;
  $head = trim((string)@file_get_contents("$app/.git/HEAD"));
  if ($head === 'ref: refs/heads/master') return null;
  $branch = preg_match('#^ref: refs/heads/(.+)$#', $head, $m) ? $m[1] : 'ไม่ทราบ';
  return "เครื่องนี้ใช้ git และอยู่กิ่ง \"$branch\" ไม่ใช่ master — ไม่อัปเดตเพื่อกันทับงานที่กำลังพัฒนา";
}

/** ตรวจไฟล์เกินเวลาที่กำหนด (ใช้กับปุ่มบนหน้าเว็บที่ถูกตัดเวลา) */
class UpdBudgetError extends RuntimeException {}

function upd_curl() {
  static $ch = null;                          // ใช้ handle เดิมเพื่อ keep-alive ตอนโหลดหลายไฟล์
  if ($ch === null) $ch = curl_init();
  return $ch;
}

function upd_http(string $url, array $headers = [], int $timeout = 30): string {
  $ch = upd_curl();
  curl_setopt_array($ch, [
    CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_USERAGENT => 'MedAlert-Updater', CURLOPT_HTTPHEADER => $headers,
  ]);
  $body = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  if ($body === false || $code !== 200) {
    throw new RuntimeException(curl_error($ch) ?: "HTTP $code");
  }
  return $body;
}

/** รายการไฟล์ของ master บน GitHub: ['commit' => sha, 'files' => [path => ['sha' => , 'size' => ]]] */
function upd_remote(): array {
  $commit = trim(upd_http(UPD_API_BASE . '/commits/master', ['Accept: application/vnd.github.sha']));
  if (!preg_match('/^[0-9a-f]{40}$/', $commit)) throw new RuntimeException('อ่านเลข commit จาก GitHub ไม่ได้');
  $j = json_decode(upd_http(UPD_API_BASE . "/git/trees/$commit?recursive=1", ['Accept: application/vnd.github+json']), true);
  if (!is_array($j) || empty($j['tree']) || !empty($j['truncated'])) throw new RuntimeException('อ่านรายการไฟล์จาก GitHub ไม่ครบ');
  $files = [];
  foreach ($j['tree'] as $t) {
    if (($t['type'] ?? '') !== 'blob' || upd_excluded($t['path'])) continue;
    $files[$t['path']] = ['sha' => $t['sha'], 'size' => (int)($t['size'] ?? 0)];
  }
  return ['commit' => $commit, 'files' => $files];
}

/**
 * หา commit ของรุ่นที่ติดตั้งอยู่ จากเลข VERSION ในเครื่อง: ไล่ commit ที่แก้ไฟล์ VERSION (ใหม่ → เก่า)
 * แล้วเอา commit แรกที่ VERSION ตรงกัน — ได้ commit ที่เก่ากว่าหรือเท่ากับรุ่นจริงเสมอ จึงปลอดภัย (รายการที่ได้เป็นส่วนเกินได้ ไม่ตกหล่น)
 */
function upd_installed_base(string $app): ?string {
  $ver = trim((string)@file_get_contents("$app/VERSION"));
  if ($ver === '') return null;
  $list = json_decode(upd_http(UPD_API_BASE . '/commits?sha=master&path=VERSION&per_page=20', ['Accept: application/vnd.github+json'], 15), true);
  foreach (is_array($list) ? $list : [] as $c) {
    $sha = (string)($c['sha'] ?? '');
    if (!preg_match('/^[0-9a-f]{40}$/', $sha)) continue;
    $v = trim(upd_http(upd_raw_url($sha, 'VERSION'), [], 10));
    if ($v === $ver) return $sha;
    if ($v < $ver) return null;            // เลยรุ่นที่ติดตั้งไปแล้ว (VERSION เป็น YYYY.MM.DD.HHMM เรียงตามตัวอักษรได้)
  }
  return null;
}

/** ไฟล์ที่ต่างกันระหว่าง 2 commit: ['paths' => [...มีในรุ่นใหม่], 'removed' => [...ถูกลบ/เปลี่ยนชื่อ]] หรือ null ถ้าเยอะเกิน/อ่านไม่ได้ */
function upd_changed_paths(string $base, string $head): ?array {
  $j = json_decode(upd_http(UPD_API_BASE . "/compare/$base...$head?per_page=100", ['Accept: application/vnd.github+json'], 20), true);
  $files = is_array($j) ? ($j['files'] ?? null) : null;
  if (!is_array($files) || count($files) >= 100) return null;     // ครบ 100 = อาจถูกตัด → เทียบทั้งหมดแทน
  $paths = []; $removed = [];
  foreach ($files as $f) {
    $name = (string)($f['filename'] ?? '');
    if (($f['status'] ?? '') === 'removed') $removed[] = $name; else $paths[] = $name;
    if (!empty($f['previous_filename'])) $removed[] = (string)$f['previous_filename'];
  }
  return ['paths' => $paths, 'removed' => $removed];
}

function upd_raw_url(string $commit, string $path): string {
  return UPD_RAW_BASE . "/$commit/" . implode('/', array_map('rawurlencode', explode('/', $path)));
}

function upd_blob_sha(string $data): string {
  return sha1('blob ' . strlen($data) . "\0" . $data);
}

/** เนื้อไฟล์ในเครื่องตรงกับ blob บน GitHub หรือไม่ (ไฟล์ข้อความที่เครื่องเก็บแบบ CRLF ถือว่าตรง) */
function upd_same(string $file, string $sha): bool {
  $data = @file_get_contents($file);
  if ($data === false) return false;
  if (upd_blob_sha($data) === $sha) return true;
  return strpos($data, "\0") === false && strpos($data, "\r\n") !== false
      && upd_blob_sha(str_replace("\r\n", "\n", $data)) === $sha;
}

/** รายการไฟล์จากโฟลเดอร์ที่แตก ZIP ไว้ (ทางสำรองเมื่ออ่านรายการจาก GitHub ไม่ได้) */
function upd_scan_dir(string $dir): array {
  $dir = rtrim(str_replace('\\', '/', $dir), '/');
  $files = [];
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
  foreach ($it as $f) {
    if (!$f->isFile()) continue;
    $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($dir) + 1);
    if (upd_excluded($rel)) continue;
    $files[$rel] = ['sha' => upd_blob_sha((string)file_get_contents($f->getPathname())), 'size' => $f->getSize()];
  }
  return $files;
}

/** ไฟล์ที่ git ติดตามอยู่ในเครื่อง — ใช้หาไฟล์ที่เวอร์ชันใหม่ลบทิ้ง (เฉพาะเครื่องที่ใช้ git) */
function upd_tracked(string $app): array {
  if (!is_dir("$app/.git") || !function_exists('exec')) return [];
  $out = [];
  @exec('git -C ' . escapeshellarg($app) . ' -c core.quotepath=false ls-files', $out, $rc);
  return $rc === 0 ? $out : [];
}

/**
 * เทียบเครื่องกับเวอร์ชันใหม่: คืน [['p' => path, 'k' => new|mod|del, 'size' => , 'sha' => ]] โดย VERSION อยู่ท้ายสุด
 * $only = เทียบเฉพาะพาธเหล่านี้ (null = ทุกไฟล์) · $deletable = พาธที่ลบได้ถ้ายังอยู่ในเครื่อง (null = ใช้ $tracked ทั้งหมด)
 */
function upd_plan(string $app, array $files, array $tracked = [], ?array $only = null, ?array $deletable = null, ?float $deadline = null): array {
  $changes = [];
  foreach ($only === null ? array_keys($files) : array_unique($only) as $p) {
    if ($deadline !== null && microtime(true) > $deadline) throw new UpdBudgetError('ตรวจรายการไฟล์ไม่ทันเวลา');
    $p = (string)$p;
    if (!isset($files[$p])) continue;
    $f = $files[$p];
    if (!is_file("$app/$p"))            $changes[] = ['p' => $p, 'k' => 'new', 'size' => $f['size'], 'sha' => $f['sha']];
    elseif (!upd_same("$app/$p", $f['sha'])) $changes[] = ['p' => $p, 'k' => 'mod', 'size' => $f['size'], 'sha' => $f['sha']];
  }
  $tracked = array_flip($tracked);
  foreach ($deletable ?? array_keys($tracked) as $p) {
    $p = (string)$p;
    if (isset($tracked[$p]) && !isset($files[$p]) && !upd_excluded($p) && is_file("$app/$p")) $changes[] = ['p' => $p, 'k' => 'del', 'size' => 0, 'sha' => null];
  }
  // VERSION เปลี่ยนเป็นอย่างสุดท้าย: เลขเวอร์ชันใหม่ต้องแปลว่าไฟล์ครบแล้ว
  usort($changes, fn($a, $b) => [$a['p'] === 'VERSION', $a['p']] <=> [$b['p'] === 'VERSION', $b['p']]);
  return $changes;
}

/**
 * แผนอัปเดตจริง: ถ้าหา commit ของรุ่นที่ติดตั้งได้ ตรวจเฉพาะไฟล์ที่ GitHub บอกว่าเปลี่ยนตั้งแต่รุ่นนั้น (ไม่ต้องเปิดอ่านทุกไฟล์ในเครื่อง
 * ซึ่งรอบแรกบนเครื่องที่มี antivirus ใช้เวลาเป็นนาที) · ถ้าหาไม่ได้/ผิดพลาดใดๆ ถอยกลับไปเทียบทุกไฟล์เหมือนเดิม
 * ข้อจำกัด: ไฟล์ที่ รพ. แก้เองและรุ่นใหม่ไม่ได้แตะ จะไม่ถูกตรวจ (ซึ่งก็ไม่ควรถูกทับอยู่แล้ว)
 */
function upd_plan_for(string $app, array $remote, ?float $deadline = null): array {
  try {
    $base = $remote['commit'] ? upd_installed_base($app) : null;
    $diff = $base ? upd_changed_paths($base, $remote['commit']) : null;
  } catch (Throwable $e) { $diff = null; }
  if ($diff === null) return upd_plan($app, $remote['files'], upd_tracked($app), null, null, $deadline);
  return upd_plan($app, $remote['files'], $diff['removed'] ? upd_tracked($app) : [], $diff['paths'], $diff['removed'], $deadline);
}

function upd_mkdir(string $dir): void {
  if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) throw new RuntimeException("สร้างโฟลเดอร์ไม่ได้: $dir");
}

/** ดาวน์โหลดไฟล์ที่เปลี่ยนไปพักใน $staging และตรวจ sha ทุกไฟล์ — ยังไม่แตะโปรเจกต์ */
function upd_download(string $commit, array $changes, string $staging, callable $tick): void {
  foreach ($changes as $i => $c) {
    if ($c['k'] === 'del') continue;
    for ($try = 1; ; $try++) {
      try {
        $data = upd_http(upd_raw_url($commit, $c['p']), [], 120);
        if (upd_blob_sha($data) !== $c['sha']) throw new RuntimeException('เนื้อไฟล์ไม่ตรงกับ GitHub');
        break;
      } catch (RuntimeException $e) {
        if ($try >= 3) throw new RuntimeException("ดาวน์โหลด {$c['p']} ไม่สำเร็จ: " . $e->getMessage());
        sleep($try * 2);
      }
    }
    $dst = "$staging/{$c['p']}";
    upd_mkdir(dirname($dst));
    if (file_put_contents($dst, $data) !== strlen($data)) throw new RuntimeException("พักไฟล์ {$c['p']} ไม่สำเร็จ");
    $tick($i, $c);
  }
}

class UpdApplyError extends RuntimeException {
  public bool $rolledBack = true;
}

/** วางไฟล์ลงปลายทางแบบเขียนไฟล์ชั่วคราวแล้ว rename — ไม่มีจังหวะที่ไฟล์ถูกเขียนครึ่งเดียว */
function upd_put(string $src, string $dst): void {
  upd_mkdir(dirname($dst));
  $tmp = $dst . '.upd-new';
  if (!@copy($src, $tmp)) throw new RuntimeException("เขียนไฟล์ไม่ได้: $dst");
  if (!@rename($tmp, $dst)) { @unlink($tmp); throw new RuntimeException("วางทับไฟล์ไม่ได้ (ถูกล็อกหรือไม่มีสิทธิ์เขียน): $dst"); }
}

/** สำรองเฉพาะไฟล์ที่จะถูกแตะ → วางทับ → ถ้าพังกลางทางคืนของเดิมทั้งหมด */
function upd_apply(string $app, array $changes, string $src, string $backup, callable $tick): void {
  upd_mkdir("$backup/files");
  foreach ([dirname($backup), $backup] as $d) {      // สำเนาโค้ดต้องเปิดผ่านเว็บไม่ได้
    if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");
  }
  foreach ($changes as $c) {
    if ($c['k'] === 'new') continue;
    upd_mkdir(dirname("$backup/files/{$c['p']}"));
    if (!@copy("$app/{$c['p']}", "$backup/files/{$c['p']}")) throw new RuntimeException("สำรองไฟล์ {$c['p']} ไม่สำเร็จ — ยังไม่ได้แก้ไฟล์ใด");
  }
  file_put_contents("$backup/manifest.json", json_encode(array_map(fn($c) => ['p' => $c['p'], 'k' => $c['k']], $changes), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

  $done = [];
  try {
    foreach ($changes as $i => $c) {
      if ($c['k'] === 'del') {
        if (!@unlink("$app/{$c['p']}")) throw new RuntimeException("ลบไฟล์ไม่ได้: {$c['p']}");
      } else {
        upd_put("$src/{$c['p']}", "$app/{$c['p']}");
      }
      $done[] = $c;
      $tick($i, $c);
    }
  } catch (Throwable $e) {
    $failed = upd_rollback($app, $done, $backup);
    $err = new UpdApplyError($e->getMessage() . ($failed ? ' · คืนค่าเดิมไม่ได้: ' . implode(', ', $failed) : ''));
    $err->rolledBack = !$failed;
    throw $err;
  }
}

/** คืนรายชื่อไฟล์ที่คืนค่าเดิมไม่ได้ (ว่าง = คืนครบ) */
function upd_rollback(string $app, array $done, string $backup): array {
  $failed = [];
  foreach (array_reverse($done) as $c) {
    try {
      if ($c['k'] === 'new') { if (!@unlink("$app/{$c['p']}")) $failed[] = $c['p']; }
      else upd_put("$backup/files/{$c['p']}", "$app/{$c['p']}");
    } catch (Throwable $e) { $failed[] = $c['p']; }
  }
  return $failed;
}

function upd_rmtree(string $dir): void {
  if (!is_dir($dir)) return;
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
  foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
  @rmdir($dir);
}

/** เก็บสำเนาของตัวอัปเดตรายไฟล์ไว้ UPD_KEEP_BACKUPS รอบ — ไม่ยุ่งกับสำเนาเต็มแบบเดิม */
function upd_prune_backups(string $root, string $leaf): void {
  $mine = array_values(array_filter(glob("$root/*", GLOB_ONLYDIR) ?: [],
    fn($d) => preg_match('/^' . preg_quote($leaf, '/') . '_files_\d{8}_\d{6}$/', basename($d))));
  rsort($mine, SORT_STRING);
  foreach (array_slice($mine, UPD_KEEP_BACKUPS) as $d) upd_rmtree($d);
}

function upd_status_read(string $file): array {
  $raw = (string)@file_get_contents($file);
  if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
  $j = json_decode($raw, true);
  return is_array($j) ? $j : [];
}

/** รวมค่าใหม่เข้ากับ logs/update_status.json (หน้าเว็บ poll ไฟล์นี้) */
function upd_status_merge(string $file, array $fields): void {
  $j = array_merge(upd_status_read($file), $fields, ['updatedAt' => date('Y-m-d\TH:i:s')]);
  $json = json_encode($j, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  $tmp = "$file.tmp";
  if (@file_put_contents($tmp, $json) !== false && @rename($tmp, $file)) return;
  @file_put_contents($file, $json);   // rename ไม่ได้ (มีคนเปิดอ่านอยู่) ก็เขียนตรง
}
