/* ป๊อปอัปอัปเดตเวอร์ชันในหน้าตั้งค่า: สรุปก่อนอัปเดต → ความคืบหน้าจริง → ผลลัพธ์ (docs/adr/0007) */
(function () {
  const TOKEN = document.currentScript.dataset.token;
  const KIND = { new: 'ใหม่', mod: 'แก้ไข', del: 'ลบ' };
  const NOTE_KIND = { new: 'ใหม่', imp: 'ปรับปรุง', fix: 'แก้ไข' };
  const STEPS = ['ตรวจไฟล์', 'ดาวน์โหลด', 'ติดตั้ง', 'ฐานข้อมูล', 'เสร็จ'];
  const SEEN_ERROR = 'ckh-upd-error';
  let timer = null;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const size = n => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(n ? 1 : 0, Math.round(n / 1024)) + ' KB';
  const post = (data, ms) => fetch('system_update_action.php', { method: 'POST', body: new URLSearchParams(data), signal: ms ? AbortSignal.timeout(ms) : undefined }).then(r => r.json());
  const status = () => fetch('system_update_status.php', { cache: 'no-store' }).then(r => r.json());
  const fileRow = f => '<li class="up-f s' + (f.s || 0) + '"><span class="up-k k-' + esc(f.k) + '">' + (KIND[f.k] || '') + '</span><span class="up-p">' + esc(f.p) + '</span></li>';

  window.verCheck = function () {
    const btn = document.getElementById('verCheckBtn');
    const out = document.getElementById('verCheckResult');
    btn.disabled = true;
    const t0 = Date.now();
    const tick = setInterval(() => {
      const sec = Math.round((Date.now() - t0) / 1000);
      out.textContent = 'กำลังตรวจสอบ... ' + sec + ' วินาที' + (sec >= 20 ? ' (ยังทำงานอยู่ รอบแรกอาจนานถึงไม่กี่นาที)' : '');
    }, 1000);
    out.textContent = 'กำลังตรวจสอบ...';
    post({ action: 'check' }, 300000).then(j => {
      if (!j.ok) { out.textContent = 'ผิดพลาด: ' + (j.msg || 'ไม่ทราบสาเหตุ'); return; }
      if (!j.updateAvailable) { out.textContent = 'ใช้เวอร์ชันล่าสุดแล้ว (' + j.current + ')'; return; }
      out.innerHTML = 'มีเวอร์ชันใหม่ <b>' + esc(j.latest) + '</b> · <a href="#" id="verOpen">ดูรายละเอียดและอัปเดต</a>';
      document.getElementById('verOpen').onclick = e => { e.preventDefault(); summary(j); };
      summary(j);
    }).catch(e => { out.textContent = e && e.name === 'TimeoutError' ? 'ตรวจสอบนานเกิน 5 นาที — ลองกดใหม่อีกครั้ง หากยังไม่ได้ให้แจ้งผู้ดูแลระบบ' : 'เชื่อมต่อไม่สำเร็จ'; })
      .finally(() => { clearInterval(tick); btn.disabled = false; });
  };

  function summary(j) {
    let h = '<div class="up"><div class="up-ver"><span>' + esc(j.current) + '</span><b>→ ' + esc(j.latest) + '</b></div>';
    if (j.notes && j.notes.length) {
      // title ผ่านการกรอง HTML จากฝั่ง server แล้ว (release_notes_inline)
      h += '<ul class="up-notes">' + j.notes.map(n => '<li><span class="up-tag t-' + n.kind + '">' + NOTE_KIND[n.kind] + '</span><span>' + n.title + '</span></li>').join('') + '</ul>';
    }
    if (j.plan) {
      h += '<details class="up-files"><summary><b>' + j.plan.files.length + '</b> ไฟล์ที่จะเปลี่ยน · ' + size(j.plan.bytes) + '</summary>'
         + '<ul class="up-list">' + j.plan.files.map(fileRow).join('') + '</ul></details>';
    } else if (j.planBudget) {
      h += '<div class="up-note">รายการไฟล์ละเอียดจะตรวจตอนกดอัปเดต (ทำเบื้องหลัง ไม่ติดเวลาของหน้าเว็บ) · ขั้น "ตรวจไฟล์" อาจใช้เวลาหลายนาที</div>';
    } else {
      h += '<div class="up-note warn">อ่านรายการไฟล์จาก GitHub ไม่ได้ ระบบจะดาวน์โหลดเป็น ZIP ทั้งก้อน (ใช้เวลาหลายนาที)</div>';
    }
    h += j.blocked
      ? '<div class="up-note bad">' + esc(j.blocked) + '</div>'
      : '<div class="up-note">สำรองไฟล์เดิมก่อนเสมอ · ไม่แตะการตั้งค่าของ รพ. (secrets/, logs/) · ห้ามปิดเครื่อง server ระหว่างอัปเดต · เสร็จแล้วทุกคนต้องเข้าสู่ระบบใหม่</div>';
    Swal.fire({
      title: 'มีเวอร์ชันใหม่', html: h + '</div>', width: 640,
      showConfirmButton: !j.blocked, confirmButtonText: 'อัปเดตเลย', confirmButtonColor: '#1d4ed8',
      showCancelButton: true, cancelButtonText: j.blocked ? 'ปิด' : 'ยกเลิก',
    }).then(r => { if (r.isConfirmed) run(); });
  }

  function run() {
    progress();
    post({ action: 'run', token: TOKEN }).then(r => {
      if (r.ok || r.running) { poll(); return; }
      Swal.fire({ icon: 'error', title: 'เริ่มอัปเดตไม่ได้', text: r.msg || 'ผิดพลาด' });
    }).catch(() => Swal.fire({ icon: 'error', title: 'เริ่มอัปเดตไม่ได้', text: 'เชื่อมต่อไม่สำเร็จ' }));
  }

  function progress() {
    Swal.fire({
      title: 'กำลังอัปเดตระบบ', width: 640, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
      html: '<div class="up" id="upBox">'
        + '<div class="up-pct" id="upPct">0%</div><div class="up-bar" id="upBar"><i></i></div>'
        + '<ol class="up-steps">' + STEPS.map(s => '<li>' + s + '</li>').join('') + '</ol>'
        + '<div class="up-msg" id="upMsg" aria-live="polite">กำลังเริ่ม...</div>'
        + '<div class="up-count" id="upCount"></div>'
        + '<ul class="up-list tall" id="upList" hidden></ul>'
        + '<div class="up-note warn" id="upStale" hidden></div></div>',
    });
  }

  function poll() {
    clearTimeout(timer);
    status().then(j => {
      if (j.status === 'done') return done(j);
      if (j.status === 'error') return failed(j);
      draw(j);
      timer = setTimeout(poll, 1000);
    }).catch(() => { timer = setTimeout(poll, 2000); });   // ระหว่างวางไฟล์อาจตอบพลาดชั่วคราว
  }

  function draw(j) {
    const box = document.getElementById('upBox');
    if (!box) return;
    const pct = Math.max(0, Math.min(100, j.percent || 0));
    document.getElementById('upPct').textContent = j.indeterminate ? '…' : pct + '%';
    const bar = document.getElementById('upBar');
    bar.classList.toggle('busy', !!j.indeterminate);
    bar.firstChild.style.width = (j.indeterminate ? 100 : pct) + '%';
    box.querySelectorAll('.up-steps li').forEach((li, i) => {
      li.className = i + 1 < j.step ? 'ok' : (i + 1 === j.step ? 'on' : '');
    });
    document.getElementById('upMsg').textContent = j.message || '';
    const files = j.files || [];
    const list = document.getElementById('upList');
    list.hidden = !files.length;
    if (files.length) {
      const got = files.filter(f => f.s >= 1).length, put = files.filter(f => f.s === 2).length;
      document.getElementById('upCount').textContent = 'ดาวน์โหลด ' + Math.max(got, put) + '/' + files.length + ' ไฟล์'
        + (j.bytesTotal ? ' (' + size(j.bytesDone || 0) + ' / ' + size(j.bytesTotal) + ')' : '') + ' · ติดตั้ง ' + put + '/' + files.length;
      const sig = files.map(f => f.s).join('');
      if (list.dataset.sig !== sig) {
        list.dataset.sig = sig;
        list.innerHTML = files.map(fileRow).join('');
        const level = put ? 2 : 1;
        const last = files.reduce((a, f, i) => f.s >= level ? i : a, 0);
        const row = list.children[last];
        if (row) list.scrollTop = row.offsetTop - list.offsetTop - list.clientHeight / 2;
      }
    }
    const stale = document.getElementById('upStale');
    let why = '';
    if (!j.step && j.age > 45) why = 'ตัวอัปเดตยังไม่เริ่มทำงาน — ไปที่เครื่อง server แล้วดับเบิลคลิก task\\update.bat';
    else if (j.age > 600) why = 'ไม่มีความคืบหน้านานเกิน 10 นาที — ตรวจ logs\\update_*.log ที่เครื่อง server';
    stale.hidden = !why;
    stale.textContent = why;
    if (why) { Swal.getConfirmButton().textContent = 'ปิดหน้าต่างนี้'; Swal.getConfirmButton().style.display = 'inline-block'; }
  }

  function done(j) {
    Swal.fire({
      icon: 'success', title: 'อัปเดตสำเร็จ',
      html: '<div class="up">เวอร์ชัน <b>' + esc(j.newVersion || '') + '</b>'
        + (j.files ? ' · เปลี่ยน ' + j.files.length + ' ไฟล์' : '')
        + (j.warning ? '<div class="up-note warn">' + esc(j.warning) + '</div>' : '')
        + '<div class="up-note">กด “ตกลง” เพื่อเข้าสู่ระบบใหม่</div></div>',
      confirmButtonText: 'ตกลง', confirmButtonColor: '#1d4ed8', allowOutsideClick: false, allowEscapeKey: false,
    }).then(() => { location.href = 'logout.php?updated=1'; });
  }

  function failed(j) {
    try { sessionStorage.setItem(SEEN_ERROR, j.updatedAt || ''); } catch (e) {}
    let state = '';
    if (j.rolledBack === true) state = 'คืนค่าไฟล์เดิมให้แล้ว ระบบใช้งานต่อได้ตามปกติ';
    else if (j.rolledBack === false) state = 'คืนค่าไฟล์เดิมได้ไม่ครบ — ต้องคัดลอกจากโฟลเดอร์สำรองกลับด้วยมือ';
    else if ((j.step || 0) <= 2) state = 'ยังไม่มีไฟล์ใดถูกแก้';
    Swal.fire({
      icon: 'error', title: 'อัปเดตไม่สำเร็จ', width: 640,
      html: '<div class="up">' + esc(j.message || '') + (state ? '<div class="up-note ' + (j.rolledBack === false ? 'bad' : '') + '">' + state + '</div>' : '')
        + (j.backup && j.rolledBack === false ? '<div class="up-path">' + esc(j.backup) + '</div>' : '')
        + '<div class="up-count">บันทึกการทำงาน: logs\\update_*.log</div></div>',
      confirmButtonText: 'ปิด',
    });
  }

  // เปิดหน้าตั้งค่าระหว่างที่มีการอัปเดตอยู่ (หรือเพิ่งล้มเหลว) ให้เห็นสถานะต่อทันที
  status().then(j => {
    if (j.status === 'running' && j.age < 600) { progress(); poll(); }
    else if (j.status === 'error' && j.age < 1800) {
      let seen = null; try { seen = sessionStorage.getItem(SEEN_ERROR); } catch (e) {}
      if (seen !== (j.updatedAt || '')) failed(j);
    }
  }).catch(() => {});
})();
