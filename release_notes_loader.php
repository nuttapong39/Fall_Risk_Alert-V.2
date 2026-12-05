<?php
/**
 * release_notes_loader.php
 * อ่านรายการเวอร์ชันที่มี release note จาก docs/release-notes.html
 *
 * ใช้ทำ badge "มีของใหม่ยังไม่ได้อ่าน" บนเมนู "เกี่ยวกับระบบ" ใน partials/header.php
 * — เทียบกับ localStorage['ckh-seen-release'] ของเบราว์เซอร์นั้นๆ
 *
 * เจตนา: ให้ไฟล์ HTML เป็น single source of truth ที่เดียว เพิ่มรีลีสใหม่ = แก้ไฟล์เดียว
 * ไม่ต้องมานั่งรักษารายการเวอร์ชันซ้ำอีกที่ให้ลืมอัปเดตแล้ว badge เพี้ยน
 *
 * fail-safe เสมอ: ไฟล์หาย / อ่านไม่ได้ / ไม่เจอ section → คืน [] = ไม่มี badge
 * ห้าม throw เด็ดขาด เพราะ sidebar อยู่ทุกหน้าของระบบ
 */

if (!defined('RELEASE_NOTES_FILE')) {
  define('RELEASE_NOTES_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'release-notes.html');
}

if (!function_exists('release_notes_versions')) {
  /**
   * คืนรายการเวอร์ชันที่มี release note เรียงใหม่สุดก่อน เช่น ['2026.09.21.0018','2026.09.19.1344']
   *
   * รับเฉพาะรูปแบบ YYYY.MM.DD[.HHMM] เท่านั้น — ตั้งใจให้เข้มเพื่อให้ตัวอย่าง
   * data-version="YYYY.MM.DD.HHMM" ที่เขียนไว้ในคอมเมนต์สอนวิธีเพิ่มรีลีส ไม่ถูกนับเป็นของจริง
   */
  function release_notes_versions(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $cache = [];
    if (!is_readable(RELEASE_NOTES_FILE)) return $cache;

    $html = @file_get_contents(RELEASE_NOTES_FILE);
    if ($html === false || $html === '') return $cache;

    if (!preg_match_all('/data-version="(\d{4}\.\d{2}\.\d{2}(?:\.\d{4})?)"/', $html, $m)) return $cache;

    // SORT_STRING บังคับเทียบแบบข้อความ — วิธีเดียวกับที่ system_update_action.php ใช้เทียบเวอร์ชัน
    // (รูปแบบ YYYY.MM.DD.HHMM zero-pad สม่ำเสมอ เรียงข้อความจึงได้ลำดับเวลาที่ถูกต้อง)
    $cache = array_values(array_unique($m[1]));
    rsort($cache, SORT_STRING);
    return $cache;
  }
}

if (!function_exists('release_notes_inline')) {
  /** แปลงเนื้อในของ node เป็น HTML ที่อนุญาตเฉพาะ b/em/code/path — ใช้ได้กับไฟล์ที่โหลดจาก GitHub ด้วย */
  function release_notes_inline(?DOMNode $node): string {
    $out = '';
    foreach ($node ? $node->childNodes : [] as $c) {
      if ($c instanceof DOMText) { $out .= htmlspecialchars($c->textContent, ENT_QUOTES, 'UTF-8'); continue; }
      if (!$c instanceof DOMElement) continue;
      $in  = release_notes_inline($c);
      $tag = strtolower($c->tagName);
      if (in_array($tag, ['b', 'strong', 'em', 'code'], true)) $out .= "<$tag>$in</$tag>";
      elseif ($tag === 'span' && $c->getAttribute('class') === 'path') $out .= "<span class=\"rn-path\">$in</span>";
      else $out .= $in;
    }
    return trim(preg_replace('/\s+/u', ' ', $out));
  }
}

if (!function_exists('release_notes_parse')) {
  /**
   * แตก release-notes.html เป็นรายการ (ใหม่สุดก่อน) สำหรับการ์ด What's New และป๊อปอัปก่อนอัปเดต
   * ค่า title/lead/where/points เป็น HTML ที่ผ่าน release_notes_inline() แล้ว
   */
  function release_notes_parse(string $html): array {
    if (trim($html) === '' || !class_exists('DOMDocument')) return [];
    $doc  = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $x = new DOMXPath($doc);
    $class = fn(string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";

    $out = [];
    foreach ($x->query('//section[@data-version]') as $s) {
      $v = $s->getAttribute('data-version');
      if (!preg_match('/^\d{4}\.\d{2}\.\d{2}(\.\d{4})?$/', $v)) continue;
      $one = fn(string $q) => $x->query($q, $s)->item(0);
      $tag = $one('.//span[' . $class('tag') . ']');
      $kind = 'imp';
      foreach (['new', 'fix'] as $k) if ($tag && preg_match("/\\b$k\\b/", $tag->getAttribute('class'))) $kind = $k;
      $points = [];
      foreach ($x->query('.//ul[' . $class('pts') . ']/li', $s) as $li) $points[] = release_notes_inline($li);
      $out[] = [
        'version' => $v,
        'kind'    => $kind,
        'date'    => release_notes_inline($one('.//span[' . $class('rel-date') . ']')),
        'title'   => release_notes_inline($one('./h2')),
        'lead'    => release_notes_inline($one('./p[' . $class('lead') . ']')),
        'where'   => release_notes_inline($one('./div[' . $class('where') . ']/div[last()]')),
        'points'  => $points,
      ];
    }
    usort($out, fn($a, $b) => strcmp($b['version'], $a['version']));   // sort ของ PHP 8 คงลำดับเดิมเมื่อเวอร์ชันเท่ากัน
    return $out;
  }
}

if (!function_exists('release_notes_for_update')) {
  /**
   * เรื่องที่ต้องแสดงหลังอัปเดตเป็น $current: ทุกเวอร์ชันที่เพิ่งเข้ามาในรอบนั้น (> $from)
   * ถ้าไม่รู้ว่ามาจากเวอร์ชันไหน หรือรอบนั้นไม่มีเรื่องใหม่ -> เฉพาะเวอร์ชันล่าสุดที่ไม่เกิน $current
   */
  function release_notes_for_update(array $all, string $current, ?string $from): array {
    $upto = array_values(array_filter($all, fn($r) => $r['version'] <= $current));
    if (!$upto) return [];
    $round = $from ? array_values(array_filter($upto, fn($r) => $r['version'] > $from)) : [];
    return $round ?: array_values(array_filter($upto, fn($r) => $r['version'] === $upto[0]['version']));
  }
}
