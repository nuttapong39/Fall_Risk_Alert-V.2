<?php
/** การ์ด What's New — แสดงหลังล็อกอินจนกว่าจะกดปิด (เนื้อหาจาก docs/release-notes.html) */
if (empty($_SESSION['show_whats_new']) || !defined('APP_VERSION') || !defined('RELEASE_NOTES_FILE')) return;
require_once __DIR__ . '/../whats_new_lib.php';

$wnList = release_notes_for_update(
  release_notes_parse((string)@file_get_contents(RELEASE_NOTES_FILE)),
  APP_VERSION, whats_new_updated_from(APP_VERSION)
);
if (!$wnList) return;
$wnKind = ['new' => 'ใหม่', 'imp' => 'ปรับปรุง', 'fix' => 'แก้ไข'];
?>
<link href="assets/css/whats-new.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/whats-new.css') ?>" rel="stylesheet">
<div class="wn" id="whatsNew" role="dialog" aria-modal="true" aria-labelledby="wnTitle">
  <div class="wn-card">
    <header class="wn-head">
      <div class="wn-spark" aria-hidden="true"><?= ic('bell-ring', 28) ?></div>
      <div>
        <h2 id="wnTitle">มีอะไรใหม่ใน MedAlert</h2>
        <p>เวอร์ชัน <?= htmlspecialchars(APP_VERSION) ?></p>
      </div>
    </header>
    <div class="wn-body">
      <?php foreach ($wnList as $r): ?>
      <article class="wn-item wn-<?= $r['kind'] ?>">
        <div class="wn-meta"><span class="wn-tag"><?= $wnKind[$r['kind']] ?></span><span><?= $r['date'] ?></span></div>
        <h3><?= $r['title'] ?></h3>
        <?php if ($r['lead'] !== ''): ?><p><?= $r['lead'] ?></p><?php endif; ?>
        <?php if ($r['points']): ?><ul><?php foreach ($r['points'] as $pt): ?><li><?= $pt ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($r['where'] !== ''): ?><div class="wn-where"><?= $r['where'] ?></div><?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
    <footer class="wn-foot">
      <label><input type="checkbox" id="wnHide"> ไม่ต้องแสดงอีกจนกว่าจะมีเวอร์ชันใหม่</label>
      <a href="about.php" data-wn-close>ดูประวัติทั้งหมด</a>
      <button type="button" class="wn-btn" id="wnClose" data-wn-close>ปิด</button>
    </footer>
  </div>
</div>
<script>
(function () {
  var box = document.getElementById('whatsNew');
  var token = <?= json_encode(UI_ACTION_TOKEN) ?>;
  function close(e) {
    var href = e && e.currentTarget.getAttribute('href');
    if (e && href) e.preventDefault();
    var body = new URLSearchParams({ token: token, hide: document.getElementById('wnHide').checked ? '1' : '0' });
    box.remove();
    document.removeEventListener('keydown', onKey);
    fetch('whats_new_action.php', { method: 'POST', body: body }).catch(function () {})
      .then(function () { if (href) location.href = href; });
  }
  function onKey(e) { if (e.key === 'Escape') close(); }
  box.querySelectorAll('[data-wn-close]').forEach(function (el) { el.addEventListener('click', close); });
  document.addEventListener('keydown', onKey);
  document.getElementById('wnClose').focus();
})();
</script>
