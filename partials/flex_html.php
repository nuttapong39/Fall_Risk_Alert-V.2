<?php
/**
 * แปลง Flex Message (เฉพาะ box/text/image ที่ flex_card.php ใช้) เป็น HTML สำหรับ "ตัวอย่างข้อความ"
 * ใช้ payload จาก builder ตัวจริง เพื่อให้ตัวอย่างตรงกับที่ส่งเข้า LINE
 */
if (!function_exists('flex_html')) {
  function flex_html(array $n, string $parentLayout = 'vertical'): string {
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $px   = fn($v) => preg_match('/^\d{1,3}px$/', (string)$v) ? $v : null;
    $hex  = fn($v) => preg_match('/^#[0-9a-fA-F]{6}([0-9a-fA-F]{2})?$/', (string)$v) ? $v : null;
    $gap  = ['xs'=>'2px','sm'=>'4px','md'=>'8px','lg'=>'12px','xl'=>'16px','xxl'=>'20px'];
    $font = ['xxs'=>'11px','xs'=>'12px','sm'=>'13px','md'=>'15px','lg'=>'17px','xl'=>'19px','xxl'=>'23px'];
    $css  = [];
    if (isset($gap[$n['margin'] ?? ''])) $css[] = ($parentLayout === 'vertical' ? 'margin-top:' : 'margin-left:') . $gap[$n['margin']];
    if (isset($n['flex'])) $css[] = (int)$n['flex'] === 0 ? 'flex:none' : 'flex:' . (int)$n['flex'] . ' 1 0';

    $type = $n['type'] ?? '';
    if ($type === 'text') {
      $css[] = 'font-size:' . ($font[$n['size'] ?? 'md'] ?? '15px');
      if ($c = $hex($n['color'] ?? '')) $css[] = "color:$c";
      if (($n['weight'] ?? '') === 'bold') $css[] = 'font-weight:700';
      if (($n['align'] ?? '') === 'end') $css[] = 'text-align:right';
      $css[] = empty($n['wrap']) ? 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis' : 'overflow-wrap:anywhere';
      return '<div style="min-width:0;' . implode(';', $css) . '">' . $e($n['text'] ?? '') . '</div>';
    }
    if ($type === 'image') {
      if (!preg_match('#^https://#', (string)($n['url'] ?? ''))) return '';
      if (($n['position'] ?? '') === 'absolute') {
        $css[] = 'position:absolute';
        if ($v = $px($n['offsetTop'] ?? '')) $css[] = "top:$v";
        if ($v = $px($n['offsetEnd'] ?? '')) $css[] = "right:$v";
      }
      $css[] = 'width:' . ($px($n['size'] ?? '') ?? '72px');
      return '<img alt="" src="' . $e($n['url']) . '" style="' . implode(';', $css) . '">';
    }
    if ($type !== 'box') return '';
    $layout = $n['layout'] ?? 'vertical';
    $css[] = 'position:relative;display:flex;min-width:0';
    $css[] = $layout === 'vertical' ? 'flex-direction:column' : 'flex-direction:row;align-items:' . ($layout === 'baseline' ? 'baseline' : 'stretch');
    if (isset($gap[$n['spacing'] ?? ''])) $css[] = 'gap:' . $gap[$n['spacing']];
    foreach (['paddingAll'=>'padding','paddingTop'=>'padding-top','paddingStart'=>'padding-left','paddingEnd'=>'padding-right','cornerRadius'=>'border-radius'] as $k => $prop) {
      if ($v = $px($n[$k] ?? '')) $css[] = "$prop:$v";
    }
    if ($c = $hex($n['backgroundColor'] ?? '')) $css[] = "background:$c";
    $bg = $n['background'] ?? null;
    if ($bg && ($a = $hex($bg['startColor'] ?? '')) && ($b = $hex($bg['endColor'] ?? ''))) {
      $css[] = 'background:linear-gradient(' . (int)($bg['angle'] ?? 135) . "deg,$a,$b)";
    }
    $inner = '';
    foreach (($n['contents'] ?? []) as $child) $inner .= flex_html($child, $layout === 'vertical' ? 'vertical' : 'horizontal');
    return '<div style="' . implode(';', $css) . '">' . $inner . '</div>';
  }
}
