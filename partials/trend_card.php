<?php
/** การ์ดกราฟแนวโน้ม (Case Trend) บนหน้าคิว — โมดูลเลือกจากชื่อไฟล์ของหน้า คู่กับ assets/js/trend.js */

require_once __DIR__ . '/../case_trend.php';
require_once __DIR__ . '/icons.php';

if (!function_exists('trend_card')) {
  function trend_card(): void {
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    foreach (CASE_TREND_MODULES as $mod => $m) {
      if (strcasecmp($m['page'], $page) !== 0) continue;
      $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
      $v = fn($f) => (int)@filemtime(__DIR__ . '/../assets/' . $f);
      $today = (new DateTime('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
      echo '<link href="assets/css/trend.css?v=' . $v('css/trend.css') . '" rel="stylesheet">';
      echo '<section class="card tr" aria-label="แนวโน้มจำนวนเคส" style="--tc:' . $h($m['color']) . '"'
         . ' data-module="' . $h($mod) . '" data-unit="' . $h($m['unit']) . '" data-word="' . $h($m['word']) . '"'
         . ' data-today="' . $today . '" data-floor="' . case_trend_floor($today) . '">'
         . '<div class="tr-head"><span class="tr-tile">' . ic('bar-chart-3', 15) . '</span>'
         . '<h2>แนวโน้ม ' . $h($m['title']) . '</h2><span class="tr-unit">' . $h($m['unit']) . '</span></div></section>';
      echo '<script src="assets/js/trend.js?v=' . $v('js/trend.js') . '"></script>';
      return;
    }
  }
}
