<?php
/* ลายพื้นหลังตามหน้า */
function ckh_page_art(string $PAGE_KEY): void {
$artMod = [
  'accident'=>['warning','#92400e'], 'fracture'=>['bone','#047857'], 'patient'=>['brain','#0369a1'],
  'drug'=>['capsule','#6d28d9'], 'sexual'=>['shield','#9d174d'], 'covid'=>['virus','#c2410c'],
  'dengue'=>['mosquito','#b91c1c'], 'lepto'=>['rat','#0f766e'], 'scrub'=>['mite','#78350f'],
  'pharm'=>['flask','#0e7490'], 'lab_hemato'=>['flask','#9f1239'], 'had'=>['warning','#155e75'],
  'drugs_alert'=>['capsule','#4d7c0f'],
];
if (isset($artMod[$PAGE_KEY])) {
  [$n, $c] = $artMod[$PAGE_KEY];
  $art = [ [$n,$c,560,.11,'right:-70px;bottom:-60px'], [$n,$c,180,.13,'left:44%;top:-40px;transform:rotate(-14deg)'] ];
} else {
  $art = [ ['virus','#1d4ed8',470,.09,'right:-90px;bottom:-90px'], ['bone','#047857',230,.10,'right:330px;bottom:30px'],
           ['capsule','#6d28d9',190,.10,'left:20px;bottom:10px'], ['mosquito','#b91c1c',150,.10,'left:300px;bottom:90px'],
           ['shield','#9d174d',160,.11,'left:46%;top:-38px;transform:rotate(12deg)'] ];
}
?>
<div class="page-art" aria-hidden="true">
<?php foreach ($art as [$n,$c,$s,$o,$pos]): ?>
  <i style="--art:url('assets/flex_icons/<?= $n ?>.svg');background:<?= $c ?>;width:<?= $s ?>px;height:<?= $s ?>px;opacity:<?= $o ?>;<?= $pos ?>"></i>
<?php endforeach; ?>
</div>
<?php
}
