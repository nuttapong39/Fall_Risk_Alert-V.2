<?php
// province_report_admin.php — ตั้งค่าการส่งยอดสถิติขึ้น Provincial Dashboard (ดู docs/adr/0008)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/province_sender.php';
date_default_timezone_set('Asia/Bangkok');

// ─── AJAX actions ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json; charset=utf-8');
  if (!hash_equals((string)UI_ACTION_TOKEN, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); echo json_encode(['ok' => false, 'msg' => 'Invalid token — refresh แล้วลองใหม่']); exit; }
  $act = $_POST['action'] ?? '';
  try {
    if ($act === 'save') {
      $old = province_cfg();
      $endpoint = trim((string)($_POST['endpoint'] ?? ''));
      if ($endpoint !== '' && !province_endpoint_ok($endpoint)) { echo json_encode(['ok' => false, 'msg' => 'URL ต้องขึ้นต้น https:// (และห้ามมี user:password)']); exit; }
      $prov = trim((string)($_POST['province'] ?? '55'));
      if (!preg_match('/^\d{2}$/', $prov)) { echo json_encode(['ok' => false, 'msg' => 'รหัสจังหวัดต้องเป็นตัวเลข 2 หลัก (น่าน = 55)']); exit; }
      $key = trim((string)($_POST['report_key'] ?? ''));       // ว่าง = คงค่าเดิม
      $new = ['enabled' => !empty($_POST['enabled']), 'endpoint' => $endpoint, 'report_key' => $key !== '' ? $key : $old['report_key'], 'province' => $prov];
      if ($new['enabled'] && ($new['endpoint'] === '' || $new['report_key'] === '')) { echo json_encode(['ok' => false, 'msg' => 'เปิดใช้งานต้องมี URL และ Report Key']); exit; }
      echo json_encode(province_cfg_save($new) ? ['ok' => true, 'msg' => 'บันทึกแล้ว'] : ['ok' => false, 'msg' => 'เขียนไฟล์ secrets/province_report.json ไม่ได้']);
      exit;
    }
    if ($act === 'preview') {          // สร้างข้อมูลที่จะส่ง แต่ไม่ส่ง
      $from = ($_POST['all'] ?? '') === '1' ? PROVINCE_BACKFILL_FROM : province_from_ym(date('Y-m-d'));
      $p = province_build($from);
      echo json_encode(['ok' => true, 'payload' => $p], JSON_UNESCAPED_UNICODE);
      exit;
    }
    if ($act === 'send') {
      $from = ($_POST['all'] ?? '') === '1' ? PROVINCE_BACKFILL_FROM : province_from_ym(date('Y-m-d'));
      [$ok, $msg] = province_send_now($from);
      echo json_encode(['ok' => $ok, 'msg' => $msg]);
      exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'ไม่รู้จักคำสั่ง']);
  } catch (Throwable $e) {
    echo json_encode(['ok' => false, 'msg' => 'ผิดพลาด: ' . $e->getMessage()]);
  }
  exit;
}

$PAGE_TITLE = 'ส่งยอดจังหวัด';
$PAGE_KEY   = 'province';
require_once __DIR__ . '/partials/header.php';
require_once __DIR__ . '/partials/settings_tabs.php';
$cfg = province_cfg();
$st  = province_state();
$e   = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
settings_head('province', 'ส่งเฉพาะยอดนับรายเดือนขึ้น Provincial Dashboard · ค่าเริ่มต้น = ปิด (ไม่มีข้อมูลออกจากเครื่อง)');
?>
<div class="set-card">
  <h2><?= ic('send', 18) ?>สถานะการส่งล่าสุด</h2>
  <p class="set-desc" id="provState">
    <?php if (!$st): ?>ยังไม่เคยส่ง
    <?php else: ?><?= !empty($st['ok']) ? '✓ สำเร็จ' : '✗ ไม่สำเร็จ' ?> · <?= $e(date('d/m/Y H:i', (int)($st['at'] ?? 0))) ?> · <?= $e($st['msg'] ?? '') ?>
    <?php endif; ?>
  </p>
</div>

<div class="set-card">
  <h2><?= ic('key-round', 18) ?>การตั้งค่า</h2>
  <p class="set-desc">URL และ Report Key ได้จากผู้ดูแล Provincial Dashboard (รพ.เชียงกลาง) · ระบบส่งวันละครั้งต่อท้ายรอบของโมดูลพลัดตกหกล้ม ไม่ต้องติดตั้ง scheduled task เพิ่ม</p>
  <div class="set-grid">
    <div>
      <label class="form-label">URL ปลายทาง</label>
      <input class="form-control" id="pEndpoint" value="<?= $e($cfg['endpoint']) ?>" placeholder="https://xxxx.vercel.app/api/report" autocomplete="off">
    </div>
    <div>
      <label class="form-label">Report Key <?= $cfg['report_key'] !== '' ? '<span class="set-badge own">ตั้งค่าแล้ว ' . $e(province_mask($cfg['report_key'])) . '</span>' : '' ?></label>
      <input class="form-control" id="pKey" type="password" placeholder="<?= $cfg['report_key'] !== '' ? 'ว่าง = ใช้คีย์เดิม' : 'วางคีย์ที่ได้รับ' ?>" autocomplete="new-password">
    </div>
    <div>
      <label class="form-label">รหัสจังหวัด (2 หลัก)</label>
      <input class="form-control" id="pProv" value="<?= $e($cfg['province']) ?>" maxlength="2" style="max-width:100px">
    </div>
    <div class="form-check form-switch" style="align-self:end">
      <input class="form-check-input" type="checkbox" id="pEnabled" <?= $cfg['enabled'] ? 'checked' : '' ?>>
      <label class="form-check-label" for="pEnabled">เปิดการส่งอัตโนมัติวันละครั้ง</label>
    </div>
  </div>
  <div class="mt-3 d-flex flex-wrap gap-2">
    <button class="btn btn-primary" id="bSave"><?= ic('save', 15) ?> บันทึก</button>
    <button class="btn btn-outline-secondary" id="bPreview"><?= ic('table', 15) ?> ดูข้อมูลที่จะส่ง</button>
    <button class="btn btn-outline-secondary" id="bSend"><?= ic('send', 15) ?> ส่งตอนนี้</button>
    <button class="btn btn-outline-secondary" id="bAll"><?= ic('history', 15) ?> ส่งย้อนหลังทั้งหมด (ตั้งแต่ ต.ค. 2565)</button>
  </div>
  <pre id="pOut" style="display:none;margin-top:14px;max-height:340px;overflow:auto;font-size:.78rem;background:var(--nav-ic-bg);padding:12px;border-radius:10px"></pre>
</div>

<div class="set-card">
  <h2><?= ic('info', 18) ?>ข้อมูลอะไรที่ส่ง และไม่ส่ง</h2>
  <div class="set-grid">
    <div><b>ส่ง</b> (เฉพาะจำนวนคนต่อเดือน)
      <ul class="mb-0"><li>ยอดรวมตามอำเภอที่อยู่ของผู้ป่วย และนอกจังหวัด</li><li>ยอดตาม รพ.สต. ที่รับผิดชอบ</li><li>เพศ · ช่วงอายุ (60–69 / 70–79 / 80+) · ตำแหน่งกระดูกหัก · รหัส ICD-10 4 ตัวอักษร</li><li>จำนวนที่รับส่งต่อเข้ามา</li></ul></div>
    <div><b>ไม่ส่ง</b>
      <ul class="mb-0"><li>ชื่อ · HN · VN · เลขบัตรประชาชน · เบอร์โทร · ที่อยู่</li><li>วันที่รักษารายคน (ส่งแค่เดือน)</li><li>ข้อมูลของโมดูลอื่น</li></ul></div>
  </div>
  <p class="set-desc mt-3 mb-0">นิยามเดียวทั้งจังหวัด: ผู้ป่วยอายุ ≥60 ปี มี pdx กระดูกหัก (S72, S52, S42, S22, S32) นับเป็นคนต่อเดือน ใช้ visit แรกของเดือน · visit ที่รับส่งต่อเข้ามาไม่นับ (นับที่ รพ. แรก) · ไม่เท่ากับกราฟ Case Trend ในหน้าคิว เพราะนับคนละแบบ · ใช้เงื่อนไขของโมดูลที่ รพ. แก้เองไม่ได้ · กด "ดูข้อมูลที่จะส่ง" เพื่อตรวจก่อนเปิดใช้</p>
</div>

<?php
$EXTRA_FOOTER = '<script>
const TOKEN = ' . json_encode(UI_ACTION_TOKEN) . ';
const out = document.getElementById("pOut");
const post = (d) => { const f = new FormData(); f.append("csrf", TOKEN); for (const k in d) f.append(k, d[k]);
  return fetch("province_report_admin.php", { method: "POST", body: f }).then(r => r.json()); };
const busy = (b, on) => { document.querySelectorAll(".set-card button").forEach(x => x.disabled = on); };
document.getElementById("bSave").onclick = () => post({ action: "save", endpoint: pEndpoint.value, report_key: pKey.value, province: pProv.value, enabled: pEnabled.checked ? 1 : "" })
  .then(j => Swal.fire({ icon: j.ok ? "success" : "error", title: j.msg, timer: j.ok ? 1500 : undefined, showConfirmButton: !j.ok }).then(() => { if (j.ok) location.reload(); }));
function preview(all) {
  busy(0, true); out.style.display = "block"; out.textContent = "กำลังสร้างข้อมูล...";
  post({ action: "preview", all: all ? 1 : "" }).then(j => {
    if (!j.ok) { out.textContent = j.msg; return; }
    const p = j.payload, sum = k => (p[k] || []).reduce((a, r) => a + r[r.length - 1], 0);
    out.textContent = "ช่วง " + p.from + " ถึง " + p.to + " · รวมคน-เดือน " + sum("area") + " · รับส่งต่อเข้า " + sum("referin") + "\n\n" + JSON.stringify(p);
  }).catch(() => out.textContent = "เชื่อมต่อไม่สำเร็จ").finally(() => busy(0, false));
}
document.getElementById("bPreview").onclick = () => preview(false);
function send(all) {
  Swal.fire({ icon: "question", title: all ? "ส่งย้อนหลังทั้งหมด?" : "ส่งตอนนี้?", text: "จะส่งยอดนับ (ไม่มีข้อมูลรายบุคคล) ไปยัง URL ที่ตั้งไว้ และแทนที่ข้อมูลช่วงเดียวกันของ รพ. นี้", showCancelButton: true, confirmButtonText: "ส่ง", cancelButtonText: "ยกเลิก" })
    .then(r => { if (!r.isConfirmed) return; busy(0, true);
      post({ action: "send", all: all ? 1 : "" }).then(j => Swal.fire({ icon: j.ok ? "success" : "error", title: j.msg }).then(() => location.reload()))
        .catch(() => Swal.fire({ icon: "error", title: "เชื่อมต่อไม่สำเร็จ" })).finally(() => busy(0, false)); });
}
document.getElementById("bSend").onclick = () => send(false);
document.getElementById("bAll").onclick = () => send(true);
</script>';
require_once __DIR__ . '/partials/footer.php';
