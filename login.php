<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/session_boot.php';
require_once __DIR__.'/whats_new_lib.php';
$hasUsers = (int)$dbcon->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;

$error         = '';
$login_success = false;
$redirect_to   = 'index.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    } else {
        $stmt = $dbcon->prepare("SELECT * FROM users WHERE username = :u AND is_active = 1");
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            unset($_SESSION['csrf']);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['full_name'] = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? ''));
            $_SESSION['position']  = $user['position_name'] ?? '';
            $_SESSION['user']      = [
                'id'        => $user['id'],
                'username'  => $user['username'],
                'full_name' => $_SESSION['full_name'],
                'position'  => $_SESSION['position'],
            ];
            $_SESSION['app_version'] = APP_VERSION;
            if (whats_new_should_show($dbcon, (int)$user['id'], APP_VERSION)) $_SESSION['show_whats_new'] = 1;
            $login_success = true;
        } else {
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>เข้าสู่ระบบ | MedAlert · <?= htmlspecialchars(defined('HOSPITAL_SHORT') ? HOSPITAL_SHORT : 'รพ.เชียงกลาง') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
/* ── Material Symbols ─────────────────────────────────────── */
.msi {
  font-family: 'Material Symbols Outlined';
  font-weight: normal; font-style: normal;
  font-size: 1.15em; line-height: 1;
  letter-spacing: normal; text-transform: none;
  display: inline-block; white-space: nowrap; direction: ltr;
  -webkit-font-smoothing: antialiased;
  vertical-align: -0.2em;
  font-variation-settings: 'FILL' 1, 'wght' 400, 'GRAD' 0, 'opsz' 24;
  user-select: none; pointer-events: none;
}
.msi-o { font-variation-settings: 'FILL' 0, 'wght' 300, 'GRAD' 0, 'opsz' 20; }
@keyframes msi-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
.msi-spin { animation: msi-spin .8s linear infinite; display: inline-block; }

/* ── MedAlert Design Tokens ───────────────────────────────── */
:root {
  --primary:   #059669;   /* เขียวเดียวกับเมนูโมดูลหลัก (พลัดตกหกล้ม) */
  --primary-2: #10b981;
  --alert:     #E63946;   /* alert red        */
  --dark:      #052e26;   /* เขียวเข้ม        */
  --text:      #0f172a;
  --muted:     #64748b;
  --border:    #e2e8f0;
}

*, *::before, *::after { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body {
  font-family: "Kanit", system-ui, -apple-system, sans-serif;
  font-size: 16px;
  font-weight: 300;
  -webkit-font-smoothing: antialiased;
  background: #ecfdf5;
  display: flex;
  align-items: stretch;
  min-height: 100vh;
}
h1, h2, h3, h4, h5, h6 { font-weight: 700; }

/* ── LEFT panel ───────────────────────────────────────────── */
.login-left {
  flex: 1;
  background: linear-gradient(160deg, var(--dark) 0%, #065f46 55%, #047857 100%);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 48px 40px;
  position: relative;
  overflow: hidden;
  min-width: 0;
}

/* decorative blobs */
.login-left::before {
  content: "";
  position: absolute; top: -80px; left: -80px;
  width: 340px; height: 340px; border-radius: 50%;
  background: rgba(255,255,255,.06);
  pointer-events: none;
}
.login-left::after {
  content: "";
  position: absolute; bottom: -70px; right: -70px;
  width: 260px; height: 260px; border-radius: 50%;
  background: rgba(255,255,255,.05);
  pointer-events: none;
}
/* extra decorative ring (top-right) */
.login-left .deco-ring {
  position: absolute; top: 30%; right: -40px;
  width: 160px; height: 160px; border-radius: 50%;
  border: 2px solid rgba(255,255,255,.08);
  pointer-events: none;
}

/* โล่ + เส้นชีพจรพาดหลัง ในระดับเดียวกับเส้นขาวในรูป (57.7% จากบนของรูป) */
.ll-logo {
  position: relative; width: 100%;
  display: flex; justify-content: center;
  margin-bottom: 24px;
}
.ll-logo img {
  width: 260px; max-width: 100%; height: auto;
  position: relative; z-index: 1;
  filter: drop-shadow(0 14px 28px rgba(0,0,0,.35));
}
.ll-pulse {
  position: absolute; left: -40px; top: 57.7%;
  width: calc(100% + 80px); height: 120px;
  transform: translateY(-50%);
  fill: none; stroke: #6ee7b7; stroke-width: 2.5;
  stroke-linecap: round; stroke-linejoin: round;
  opacity: .55; pointer-events: none;
  animation: pulse-draw 4s linear infinite;
}
.ll-pulse path { vector-effect: non-scaling-stroke; }
@keyframes pulse-draw {
  0%        { clip-path: inset(0 100% 0 0); opacity: .55; }
  60%, 85%  { clip-path: inset(0 0 0 0);    opacity: .55; }
  100%      { clip-path: inset(0 0 0 0);    opacity: 0; }
}

.ll-title {
  font-size: 2.2rem; font-weight: 700; color: #fff;
  text-align: center; line-height: 1.2;
  letter-spacing: -.01em;
}
.ll-title em {
  font-style: normal;
  color: #ff7a7a;   /* แดงอ่อนลง ให้อ่านออกบนพื้นเขียวเข้ม */
}
.ll-sub {
  font-size: 1rem; color: rgba(255,255,255,.78);
  text-align: center; margin-top: 10px; max-width: 340px;
  line-height: 1.65;
}
.ll-divider {
  width: 160px; height: 3px;
  background: linear-gradient(90deg, transparent, var(--alert), transparent);
  border-radius: 2px;
  margin: 22px auto 20px;
}
.credit-divider {
  width: 120px; height: 2px;
  background: linear-gradient(90deg, transparent, var(--alert), transparent);
  border-radius: 2px;
  margin: 20px auto 16px;
}
.ll-badges {
  display: flex; gap: 8px; flex-wrap: wrap;
  justify-content: center; margin-top: 10px;
}
.ll-badge {
  display: flex; align-items: center; gap: 6px;
  background: rgba(255,255,255,.1);
  border: 1px solid rgba(255,255,255,.18);
  border-radius: 999px;
  padding: 5px 13px;
  font-size: .78rem; color: rgba(255,255,255,.92);
}
.ll-badge .msi { font-size: .95rem; }
.ll-badge.is-main {
  background: #fff; border-color: #fff; color: #047857;
  font-size: .95rem; font-weight: 600; padding: 7px 18px;
  box-shadow: 0 8px 20px rgba(0,0,0,.22);
}
.ll-badge.is-main .msi { font-size: 1.15rem; }

/* ── RIGHT form ───────────────────────────────────────────── */
.login-right {
  width: 480px;
  max-width: 100%;
  background: #fff;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 48px 40px;
  border-left: 1px solid var(--border);
}

.form-card { width: 100%; max-width: 380px; margin: auto 0; }  /* auto margin จัดกลางโดยไม่ตัดด้านบนเมื่อจอเตี้ย */

.form-top { text-align: center; margin-bottom: 28px; }

/* โลโก้เล็ก แสดงเฉพาะจอมือถือ (จอใหญ่มีฝั่งซ้ายแล้ว) */
.form-top img { width: 112px; height: auto; margin-bottom: 8px; }

/* brand name above form */
.form-brand {
  font-size: 1.6rem; font-weight: 700;
  color: var(--primary);
  letter-spacing: -.01em;
  line-height: 1;
  margin-bottom: 14px;
}
.form-brand em {
  font-style: normal;
  color: var(--alert);
}
.form-title { font-size: 1.5rem; font-weight: 600; color: var(--text); }
.form-sub   { font-size: .88rem; color: var(--muted); margin-top: 4px; }

label.lbl { font-weight: 600; font-size: .85rem; color: #334155; margin-bottom: 6px; display: block; }

.input-group-text {
  background: #f8fafc;
  border-color: var(--border);
  color: var(--muted);
}
.form-control {
  border-color: var(--border);
  padding: .6rem .9rem;
  font-family: inherit;
  font-size: .95rem;
}
.form-control:focus {
  border-color: var(--primary-2);
  box-shadow: 0 0 0 3px rgba(5,150,105,.18);
}

.pw-toggle {
  background: #f8fafc;
  border: 1px solid var(--border);
  border-left: 0;
  border-radius: 0 .375rem .375rem 0;
  color: var(--muted);
  cursor: pointer; width: 44px;
  transition: color .15s;
}
.pw-toggle:hover { color: var(--primary); }

.btn-login {
  width: 100%; border: none;
  padding: .75rem 1rem;
  border-radius: 10px;
  background: linear-gradient(135deg, var(--primary), #047857);
  position: relative; overflow: hidden;
  color: #fff; font-weight: 700; font-size: 1rem;
  font-family: inherit;
  cursor: pointer;
  box-shadow: 0 6px 20px rgba(5,150,105,.35);
  transition: filter .15s, transform .1s;
  display: flex; align-items: center; justify-content: center; gap: 8px;
}
.btn-login:hover  { filter: brightness(1.07); }
.btn-login:active { transform: translateY(1px); }
.btn-login:disabled { opacity: .7; cursor: wait; }
/* แสงสะท้อนวิ่งผ่านปุ่มตอนชี้เมาส์ */
.btn-login::after {
  content: ""; position: absolute; top: 0; bottom: 0; left: -45%; width: 40%;
  background: linear-gradient(100deg, transparent, rgba(255,255,255,.45), transparent);
  transform: skewX(-20deg); pointer-events: none;
}
.btn-login:not(:disabled):hover::after { animation: btn-shine .75s ease; }
@keyframes btn-shine { to { left: 120%; } }

/* ลอยในช่องว่างใต้ช่องรหัสผ่าน ไม่ดันปุ่ม (ไม่งั้นตอน blur ปุ่มขยับก่อนปล่อยเมาส์ คลิกหาย) */
.caps-hint { position: absolute; top: 100%; left: 0; margin-top: 2px; font-size: .78rem; line-height: 1.3; color: #b45309; }

.register-link { text-align: center; font-size: .88rem; color: var(--muted); margin-top: 20px; }
.register-link a { color: var(--primary); font-weight: 600; text-decoration: none; }
.register-link a:hover { text-decoration: underline; }

.credit { text-align: center; font-size: .72rem; color: #94a3b8; margin-top: 24px; line-height: 1.6; }

/* เนื้อหาลอยขึ้นตอนเปิดหน้า จบใน 0.6 วินาที (พิมพ์ได้ทันที) */
.rise { animation: rise .45s ease-out both; animation-delay: var(--d, 0s); }
@keyframes rise { from { opacity: 0; transform: translateY(14px); } }

@media (prefers-reduced-motion: reduce) {
  .rise, .ll-pulse, .btn-login:not(:disabled):hover::after { animation: none; }
}

/* ── Responsive ───────────────────────────────────────────── */
@media (max-width: 767.98px) {
  body { flex-direction: column; }
  .login-left { padding: 32px 24px; }
  .ll-title { font-size: 1.6rem; }
  .ll-badges { display: none; }
  .login-right {
    width: 100%; flex: 1; padding: 32px 24px;
    border-left: none; border-top: 1px solid var(--border);
  }
}
</style>
</head>
<body>

<!-- ═══════════════ LEFT panel ═══════════════ -->
<div class="login-left d-none d-md-flex flex-column align-items-center justify-content-center">
  <div class="deco-ring"></div>

  <div class="ll-logo rise">
    <svg class="ll-pulse" viewBox="0 0 1000 120" preserveAspectRatio="none" aria-hidden="true">
      <path d="M0 60 H70 L85 48 L100 60 H120 L135 14 L155 106 L172 38 L186 60 H814 L828 38 L845 106 L865 14 L880 60 H900 L915 48 L930 60 H1000"/>
    </svg>
    <img src="img/medalert_shield.png" width="520" height="462" alt="MedAlert">
  </div>

  <h1 class="ll-title rise" style="--d:.05s">Med<em>Alert</em></h1>
  <p class="ll-sub rise" style="--d:.08s">
    ระบบแจ้งเตือนทางการแพทย์<br>
    <?= htmlspecialchars(defined('HOSPITAL_FULL') ? HOSPITAL_FULL : 'โรงพยาบาลเชียงกลาง · จ.น่าน') ?>
  </p>

  <div class="ll-divider rise" style="--d:.1s"></div>

  <div class="rise" style="--d:.12s">
    <div class="d-flex justify-content-center">
      <div class="ll-badge is-main"><span class="msi">falling</span> พลัดตก / หกล้ม</div>
    </div>
    <div class="ll-badges">
      <div class="ll-badge"><span class="msi">groups</span> กลุ่มผู้ป่วย</div>
      <div class="ll-badge"><span class="msi">coronavirus</span> โรคติดต่อ</div>
      <div class="ll-badge"><span class="msi">science</span> เภสัชและแล็บ</div>
    </div>
  </div>
</div>

<!-- ═══════════════ RIGHT form ═══════════════ -->
<div class="login-right">
  <div class="form-card rise" style="--d:.1s">
    <div class="form-top">
      <div class="d-md-none">
        <img src="img/medalert_shield.png" width="520" height="462" alt="">
        <div class="form-brand">Med<em>Alert</em></div>
      </div>
      <div class="form-title">เข้าสู่ระบบ</div>
      <div class="form-sub"><?= htmlspecialchars(defined('HOSPITAL_FULL') ? HOSPITAL_FULL : 'โรงพยาบาลเชียงกลาง · จ.น่าน') ?></div>
    </div>

    <?php if (isset($_GET['updated']) && !$login_success): ?>
    <div class="alert alert-info py-2" role="status" style="font-size:.88rem; border-radius:10px">
      <span class="msi me-1">system_update_alt</span>ระบบเพิ่งอัปเดตเป็นเวอร์ชัน <b><?= htmlspecialchars(APP_VERSION) ?></b> กรุณาเข้าสู่ระบบอีกครั้ง
    </div>
    <?php endif; ?>

    <form method="post" id="loginForm" novalidate>

      <div class="mb-3">
        <label class="lbl" for="username">
          <span class="msi me-1" style="color:var(--muted)">person</span>
          ชื่อผู้ใช้ (Username)
        </label>
        <div class="input-group">
          <span class="input-group-text"><span class="msi">account_circle</span></span>
          <input type="text" class="form-control" id="username" name="username"
                 placeholder="กรอกชื่อผู้ใช้"
                 autocomplete="username" required autofocus
                 value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
        </div>
      </div>

      <div class="mb-4 position-relative">
        <label class="lbl" for="password">
          <span class="msi me-1" style="color:var(--muted)">lock</span>
          รหัสผ่าน (Password)
        </label>
        <div class="input-group">
          <span class="input-group-text"><span class="msi">key</span></span>
          <input type="password" class="form-control" id="password" name="password"
                 placeholder="กรอกรหัสผ่าน"
                 autocomplete="current-password" required>
          <button type="button" class="pw-toggle" id="pwToggle" aria-label="แสดง/ซ่อนรหัสผ่าน">
            <span class="msi" id="pwIcon">visibility</span>
          </button>
        </div>
        <div class="caps-hint" id="capsHint" role="status" hidden><span class="msi me-1">keyboard_capslock</span>Caps Lock เปิดอยู่</div>
      </div>

      <button class="btn-login" type="submit" id="submitBtn">
        <span class="msi">login</span>เข้าสู่ระบบ
      </button>

    </form>

    <div class="register-link">
      ยังไม่มีบัญชีผู้ใช้?
      <?php if ($hasUsers): ?>ติดต่อผู้ดูแลระบบให้เพิ่มบัญชี<?php else: ?><a href="register.php">สมัครใช้งานระบบ</a><?php endif; ?>
    </div>

    <div class="credit-divider"></div>
    <div class="credit">
      พัฒนาโดย นายณัฐพงษ์ นิลคง<br>
      นักวิชาการคอมพิวเตอร์ · รพ.เชียงกลาง
    </div>
  </div>
</div>

<script>
  /* Show / hide password */
  const pwInput  = document.getElementById('password');
  const pwToggle = document.getElementById('pwToggle');
  const pwIcon   = document.getElementById('pwIcon');
  pwToggle.addEventListener('click', () => {
    const show = pwInput.type === 'password';
    pwInput.type       = show ? 'text' : 'password';
    pwIcon.textContent = show ? 'visibility_off' : 'visibility';
  });

  /* เตือน Caps Lock ขณะอยู่ในช่องรหัสผ่าน */
  const capsHint = document.getElementById('capsHint');
  ['keydown', 'keyup', 'mousedown'].forEach(type => pwInput.addEventListener(type, e => {
    if (e.getModifierState) capsHint.hidden = !e.getModifierState('CapsLock');   // autofill ส่ง event ที่ไม่มีเมธอดนี้
  }));
  pwInput.addEventListener('blur', () => { capsHint.hidden = true; });

  /* Disable button on submit */
  const form      = document.getElementById('loginForm');
  const submitBtn = document.getElementById('submitBtn');
  form.addEventListener('submit', () => {
    submitBtn.disabled  = true;
    submitBtn.innerHTML = '<span class="msi msi-spin">progress_activity</span>กำลังเข้าสู่ระบบ…';
  });

  /* Server feedback */
  document.addEventListener('DOMContentLoaded', function () {
    const ok  = <?= $login_success ? 'true' : 'false' ?>;
    const err = <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>;
    const to  = <?= json_encode($redirect_to, JSON_UNESCAPED_UNICODE) ?>;

    if (ok) {
      Swal.fire({
        icon: 'success',
        title: 'เข้าสู่ระบบสำเร็จ',
        text: 'กำลังเข้าสู่หน้าระบบ…',
        timer: 900, showConfirmButton: false, timerProgressBar: true
      }).then(() => { window.location.href = to; });
      return;
    }
    if (err) {
      Swal.fire({
        icon: 'error',
        title: 'เข้าสู่ระบบไม่สำเร็จ',
        text: err,
        confirmButtonText: 'ตกลง',
        confirmButtonColor: '#059669',
        returnFocus: false
      }).then(() => {
        const user = document.getElementById('username');
        (user.value ? pwInput : user).focus();
      });
    }
  });
</script>
</body>
</html>
