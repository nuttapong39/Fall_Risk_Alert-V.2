<?php
/**
 * หัวหน้าเพจ + แท็บหมวด ใช้ร่วมกันทุกหน้าในกลุ่ม "ตั้งค่าระบบ" (คู่กับ assets/css/settings.css)
 * $actions = HTML ปุ่มมุมขวาของหัวเพจ
 */
require_once __DIR__ . '/icons.php';

if (!function_exists('settings_head')) {
  function settings_head(string $key, string $sub, string $actions = ''): void {
    $tabs = [
      'settings'    => ['settings.php',        'settings',  'ตั้งค่า &amp; Update Version'],
      'db_config'   => ['db_config_admin.php', 'database',  'ฐานข้อมูล'],
      'moph_keys'   => ['moph_keys_admin.php', 'key-round', 'MOPH Key และ Telegram'],
      'flex_editor' => ['flex_editor.php',     'palette',   'ข้อความ LINE'],
      'province'    => ['province_report_admin.php', 'send',  'ส่งยอดจังหวัด'],
      'about'       => ['about.php',           'info',      'เกี่ยวกับระบบ'],
    ];
    echo '<link rel="stylesheet" href="assets/css/settings.css?v=' . @filemtime(__DIR__ . '/../assets/css/settings.css') . '">';
    echo '<div class="q-head"><span class="q-tile">' . ic($tabs[$key][1], 22) . '</span><div><h1 class="q-h1">' . $tabs[$key][2] . '</h1>'
       . '<div class="q-sub">' . $sub . '</div></div>' . ($actions !== '' ? '<div class="q-actions">' . $actions . '</div>' : '') . '</div>';
    echo '<nav class="set-tabs" aria-label="หมวดตั้งค่า"><span class="set-tabs-cap">' . ic('layout-list', 15) . 'เมนูตั้งค่าระบบ</span>';
    foreach ($tabs as $k => [$href, $icon, $label]) {
      echo '<a href="' . $href . '"' . ($k === $key ? ' class="on" aria-current="page"' : '') . '>' . ic($icon, 15) . $label . '</a>';
    }
    echo '</nav>';
  }
}
