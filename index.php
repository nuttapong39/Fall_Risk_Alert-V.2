<?php
require_once __DIR__ . '/auth_guard.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user']) && empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config.php';
date_default_timezone_set('Asia/Bangkok');

$displayName = $_SESSION['full_name']
    ?? ($_SESSION['user']['full_name'] ?? ($_SESSION['username'] ?? 'ผู้ใช้งาน'));
$position    = $_SESSION['position'] ?? ($_SESSION['user']['position'] ?? 'เจ้าหน้าที่ระบบ');

/* ---- งานค้างต่อโมดูล (30 วันล่าสุด — ตัวนับเดียวกับเมนูข้าง) ---- */
require_once __DIR__ . '/partials/nav_counts.php';
$moduleCounts = nav_queue_counts($dbcon ?? null);
$sumPending   = array_sum(array_column($moduleCounts, 'n'));
$sumFailed    = array_sum(array_column($moduleCounts, 'failed'));

/* ---- Recent pending (fracture) ---- */
$recentPending = [];
try {
    $stmt = $dbcon->query("SELECT id, fullname, pdx_name, vstdate, created_at
        FROM fracture_queue WHERE status=0 ORDER BY id DESC LIMIT 5");
    $recentPending = $stmt->fetchAll();
} catch (Exception $e) {}

/* ---- Recent sent ---- */
$recentSent = [];
try {
    $stmt = $dbcon->query("SELECT id, fullname, pdx_name, sent_at
        FROM fracture_queue WHERE status=1 ORDER BY sent_at DESC LIMIT 5");
    $recentSent = $stmt->fetchAll();
} catch (Exception $e) {}

/* ---- Thai greeting by hour ---- */
$hr = (int)date('H');
if ($hr < 12)      $greeting = 'สวัสดีตอนเช้า';
elseif ($hr < 17)  $greeting = 'สวัสดีตอนบ่าย';
else               $greeting = 'สวัสดีตอนเย็น';

$PAGE_TITLE = 'หน้าหลัก';
$PAGE_KEY   = 'home';

$EXTRA_HEAD = '
<style>
.home-sum { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:22px }
.home-sum .card { padding:12px 18px; min-width:190px; flex-direction:row; align-items:center; gap:12px }
.home-sum b { font-size:1.5rem; line-height:1.1; display:block }
.home-sum small { color:var(--muted) }

/* ===== Section heading ===== */
.section-head {
  font-size: .78rem; font-weight: 700;
  letter-spacing: .06em;
  text-transform: uppercase;
  color: var(--muted);
  margin-bottom: 14px;
  display: flex; align-items: center; gap: 8px;
}
.section-head::after {
  content: ""; flex: 1; height: 1px;
  background: var(--border);
}

/* ===== การ์ดโมดูล ===== */
.shortcut-card { display:flex; align-items:center; gap:12px; padding:14px; height:100%; text-decoration:none; color:var(--text);
  background:var(--card-bg); border:1px solid var(--card-border); border-radius:12px; box-shadow:var(--card-shadow);
  position:relative; transition:transform .15s ease, box-shadow .15s ease, border-color .15s }
/* ชี้เมาส์แล้วการ์ดนูนขึ้น ขอบใช้สีประจำโมดูล (แบบเดียวกับเมนูข้าง) */
.shortcut-card:hover { z-index:1; transform:translateY(-4px) scale(1.035); color:var(--text); border-color:var(--nav-accent, var(--blue));
  box-shadow:0 0 0 1px var(--nav-accent, var(--blue)), 0 12px 22px -6px rgba(15,23,42,.28), 0 3px 6px rgba(15,23,42,.12) }
html[data-theme="dark"] .shortcut-card:hover { box-shadow:0 0 0 1px var(--nav-accent, var(--blue)), 0 12px 22px -6px rgba(0,0,0,.7) }
@media (prefers-reduced-motion: reduce) { .shortcut-card, .shortcut-card:hover { transition:none; transform:none } }
.sc-title { font-weight:700; font-size:.95rem; line-height:1.3 }
.sc-desc  { font-size:.78rem; color:var(--muted); margin-top:2px }
.sc-desc .fail { color:#dc2626; font-weight:700 }

/* โมดูลหลัก: พลัดตกหกล้ม — การ์ดใหญ่เต็มแถว เด่นแบบเดียวกับเมนูข้าง */
.shortcut-card.is-main { gap:18px; padding:22px 24px; border:2px solid var(--nav-accent); border-radius:16px;
  background:color-mix(in srgb, var(--nav-accent) 14%, var(--card-bg));
  box-shadow:0 10px 22px -8px color-mix(in srgb, var(--nav-accent) 65%, transparent) }
.shortcut-card.is-main:hover { transform:translateY(-5px) scale(1.012); background:color-mix(in srgb, var(--nav-accent) 22%, var(--card-bg));
  box-shadow:0 18px 30px -8px color-mix(in srgb, var(--nav-accent) 70%, transparent) }
.is-main .q-tile { width:66px; height:66px; border-radius:16px }
.is-main .sc-title { font-size:1.5rem }
.is-main .sc-desc { font-size:.95rem; margin-top:4px }
.sc-tag { display:inline-block; vertical-align:middle; margin-left:10px; font-size:.72rem; font-weight:700; line-height:1.7; padding:0 10px; border-radius:999px; background:#047857; color:#fff }
.sc-go { margin-left:auto; white-space:nowrap; font-size:.9rem; font-weight:700; padding:8px 18px; border-radius:999px; background:#047857; color:#fff }
@media (max-width:575.98px) { .sc-go { display:none } }
@media (prefers-reduced-motion: reduce) { .shortcut-card.is-main:hover { transform:none } }

/* ===== Status section cards ===== */
.status-card {
  background: var(--card-bg);
  border: 1px solid var(--card-border);
  border-radius: 14px;
  box-shadow: var(--card-shadow);
  overflow: hidden;
}
.status-card-head {
  padding: 14px 18px;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
  font-weight: 700; font-size: .92rem;
}
.status-card-body { padding: 0; }
.status-item {
  display: flex; align-items: flex-start; gap: 12px;
  padding: 12px 18px; border-bottom: 1px solid var(--card-border);
}
.status-item:last-child { border-bottom: 0; }
.status-item-dot {
  width: 8px; height: 8px; border-radius: 50%;
  margin-top: 6px; flex-shrink: 0;
}
.dot-pending { background: #f59e0b; }
.dot-sent    { background: #10b981; }
.status-item-name { font-size: .88rem; font-weight: 500; line-height: 1.3; }
.status-item-meta { font-size: .75rem; color: var(--muted); margin-top: 2px; }
.status-empty {
  display: flex; flex-direction: column; align-items: center;
  padding: 36px 20px; color: var(--muted); gap: 10px;
}
.status-empty i { font-size: 2rem; opacity: .4; }
.status-empty p { font-size: .85rem; margin: 0; }
</style>
';

require_once __DIR__ . '/partials/header.php';
?>

<?php
$thMonths = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
$thDays   = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
?>
<div class="mb-3">
  <h1 class="q-h1" style="font-size:1.3rem;margin:0"><span class="q-tile"><?= ic('house', 22) ?></span>
    <?= $greeting ?> <?= htmlspecialchars($displayName) ?></h1>
  <div style="font-size:.82rem;color:var(--muted);margin-top:4px">
    วัน<?= $thDays[date('w')] ?>ที่ <?= date('j') ?> <?= $thMonths[date('n') - 1] ?> <?= date('Y') + 543 ?> · <?= htmlspecialchars($position ?: 'เจ้าหน้าที่ระบบ') ?>
  </div>
</div>

<div class="home-sum">
  <div class="card"><span class="q-tile" style="--q-accent:#b45309"><?= ic('clock', 20) ?></span><div><b><?= number_format($sumPending) ?></b><small>ยังไม่ได้ส่ง (30 วันล่าสุด)</small></div></div>
  <div class="card"><span class="q-tile" style="--q-accent:#dc2626"><?= ic('circle-x', 20) ?></span><div><b><?= number_format($sumFailed) ?></b><small>ส่งไม่ได้ (30 วันล่าสุด)</small></div></div>
</div>

<?php
$moduleCard = function (array $m, bool $main = false) use ($moduleCounts) {
    [$key, $href, $icon, $label, $accent] = $m;
    $c = $moduleCounts[$key] ?? null; ?>
    <a href="<?= $href ?>" class="shortcut-card<?= $main ? ' is-main' : '' ?>" style="--nav-accent:<?= $accent ?>" data-label="<?= htmlspecialchars($label . ' ' . $key) ?>">
      <span class="q-tile" style="--q-accent:<?= $accent ?>"><?= ic($icon, $main ? 36 : 22) ?></span>
      <span>
        <span class="sc-title d-block"><?= htmlspecialchars($label) ?><?php if ($main): ?><span class="sc-tag">โมดูลหลัก</span><?php endif; ?></span>
        <span class="sc-desc d-block">
          <?php if (!$c): ?>ไม่มีรายการค้าง<?php else: ?>ยังไม่ได้ส่ง <?= number_format($c['n']) ?><?php if ($c['failed']): ?> · <span class="fail">ส่งไม่ได้ <?= number_format($c['failed']) ?></span><?php endif; ?><?php endif; ?>
        </span>
      </span>
      <?php if ($main): ?><span class="sc-go">เปิดคิวแจ้งเตือน</span><?php endif; ?>
    </a>
<?php };

// โมดูลหลักแยกออกมาเป็นการ์ดใหญ่เหนือกลุ่มต่างๆ
$groups = ckh_nav_groups();
foreach ($groups['patient'][1] as $i => $m) {
    if ($m[0] !== 'fracture') continue;
    echo '<div class="row mb-4"><div class="col-12">';
    $moduleCard($m, true);
    echo '</div></div>';
    unset($groups['patient'][1][$i]);
}
?>

<?php foreach ($groups as $grp => [$groupTitle, $mods]): if ($grp === 'settings') continue; ?>
<div class="section-head"><?= htmlspecialchars($groupTitle) ?></div>
<div class="row g-3 mb-4">
  <?php foreach ($mods as $m): ?>
  <div class="col-12 col-sm-6 col-xl-3"><?php $moduleCard($m); ?></div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>

<!-- ===== STATUS SECTIONS (2-col) ===== -->
<div class="section-head">
  <?= ic('history', 15) ?>
  พลัดตกหกล้ม — รายการแจ้งเตือนล่าสุด
</div>

<div class="row g-3 mb-2">

  <!-- Pending -->
  <div class="col-12 col-lg-6">
    <div class="status-card">
      <div class="status-card-head">
        <span><?= ic('clock', 15, 'me-2') ?>คิวรอส่ง (ล่าสุด)</span>
        <a href="fracture_queue_ui.php" class="btn btn-sm btn-outline-secondary"
           style="font-size:.75rem; padding:3px 10px">ดูทั้งหมด</a>
      </div>
      <div class="status-card-body">
        <?php if ($recentPending): ?>
          <?php foreach ($recentPending as $r): ?>
            <div class="status-item">
              <div class="status-item-dot dot-pending"></div>
              <div>
                <div class="status-item-name"><?= htmlspecialchars($r['fullname'] ?? '—') ?></div>
                <div class="status-item-meta">
                  <?= htmlspecialchars($r['pdx_name'] ?? '—') ?>
                  · <?= htmlspecialchars(substr($r['created_at'] ?? '', 0, 10)) ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="status-empty">
            <?= ic('circle-check', 28) ?>
            <p>ยังไม่มีคิวรอส่งในขณะนี้</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Sent -->
  <div class="col-12 col-lg-6">
    <div class="status-card">
      <div class="status-card-head">
        <span><?= ic('circle-check', 15, 'me-2') ?>ส่งสำเร็จล่าสุด</span>
        <a href="fracture_queue_ui.php?status=1" class="btn btn-sm btn-outline-secondary"
           style="font-size:.75rem; padding:3px 10px">ดูทั้งหมด</a>
      </div>
      <div class="status-card-body">
        <?php if ($recentSent): ?>
          <?php foreach ($recentSent as $r): ?>
            <div class="status-item">
              <div class="status-item-dot dot-sent"></div>
              <div>
                <div class="status-item-name"><?= htmlspecialchars($r['fullname'] ?? '—') ?></div>
                <div class="status-item-meta">
                  <?= htmlspecialchars($r['pdx_name'] ?? '—') ?>
                  · <?= htmlspecialchars(substr($r['sent_at'] ?? '', 0, 10)) ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="status-empty">
            <?= ic('message-circle', 28) ?>
            <p>ยังไม่มีประวัติการส่งในขณะนี้</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div>

<script>
/* Quick search filter */
document.addEventListener('DOMContentLoaded', function () {
  const cards = Array.from(document.querySelectorAll('.shortcut-card'));
  const searchBox = document.querySelector('#quickSearch');
  if (!searchBox) return;
  searchBox.addEventListener('input', function () {
    const q = this.value.toLowerCase().trim();
    cards.forEach(c => {
      const text = (c.innerText + ' ' + (c.dataset.label || '')).toLowerCase();
      c.closest('.col-12').style.display = (!q || text.includes(q)) ? '' : 'none';
    });
  });
});
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
