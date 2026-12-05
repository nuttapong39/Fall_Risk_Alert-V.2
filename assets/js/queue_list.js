/* หน้าคิวแบบรายการ + รายละเอียด — ใช้ร่วมกันทุกหน้าคิว
 * หน้า PHP กำหนด window.QUEUE: rows, tab, table, exportName, orderCol, preview, actions
 * และฟังก์ชัน meta(r), sub(r), search(r), fields(r, thDate), note(r), warn(action, ids) (ไม่บังคับ) */
$(function () {
  const Q = window.QUEUE;
  const rows = Q.rows || [];
  const PAGE = 50;
  const LABEL = { fail: 'ส่งไม่ได้', wait: 'รอส่ง', sent: 'ส่งแล้ว', manual: 'ต้องส่งเอง' };
  const MONTH = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  const icons = document.getElementById('qIcons').content;
  const icon = k => icons.querySelector('[data-i="' + k + '"]').innerHTML;
  const $id = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));

  const thDate = s => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? (+m[3]) + ' ' + MONTH[m[2] - 1] + ' ' + (+m[1] + 543) : '—';
  };
  const thDateTime = s => s ? thDate(s) + ' ' + s.slice(11, 16) + ' น.' : '—';
  const chip = r => '<span class="q-chip ' + r.state + '">' + icon(r.state) + LABEL[r.state] + '</span>';

  let tab = Q.tab || 'all', term = '', shown = PAGE, current = null;
  const picked = new Set();

  const matches = () => rows.filter(r =>
    (tab === 'all' || r.state === tab) &&
    (!term || Q.search(r).toLowerCase().includes(term)));

  function render() {
    const list = matches();
    const visible = list.slice(0, shown);
    if (!list.some(r => r.id === current)) current = list.length ? list[0].id : null;
    $id('qList').innerHTML = visible.length ? visible.map(r =>
      '<div class="q-row' + (r.id === current ? ' on' : '') + '" data-id="' + r.id + '">' +
        '<input class="form-check-input" type="checkbox"' + (picked.has(r.id) ? ' checked' : '') + ' aria-label="เลือก HN ' + esc(r.hn) + '">' +
        '<button type="button" class="q-row-main">' +
          '<span class="q-line"><strong>' + esc(r.name) + '</strong><span class="q-meta">' + esc(thDate(r.date)) + '</span></span>' +
          '<span class="q-line"><span class="q-meta">' + esc(Q.meta(r)) + '</span>' + chip(r) + '</span>' +
        '</button>' +
      '</div>').join('') : '<div class="q-empty">ไม่มีรายการตามตัวกรองนี้</div>';
    $id('qMoreWrap').hidden = list.length <= shown;
    const n = picked.size;
    $id('qInfo').textContent = n ? 'เลือก ' + n + ' รายการ' : 'แสดง ' + visible.length + ' จาก ' + list.length + ' รายการ';
    $id('qBulk').hidden = !n;
    const all = $id('qAll'), sel = visible.filter(r => picked.has(r.id)).length;
    all.checked = sel > 0 && sel === visible.length;
    all.indeterminate = sel > 0 && sel < visible.length;
  }

  function errorTitle(r) {
    if (!r.error) return 'ยังไม่ถูกส่ง';
    if (/\b(401|403)\b/.test(r.error)) return 'MOPH Alert ไม่ยอมรับคีย์ของโมดูลนี้';
    if (/^CURL/i.test(r.error)) return 'เชื่อมต่อ MOPH Alert ไม่ได้';
    return 'ส่งข้อความไม่สำเร็จ';
  }

  function renderDetail() {
    const r = rows.find(x => x.id === current);
    const box = $id('qDetail');
    if (!r) { box.innerHTML = '<div class="q-empty">เลือกรายการทางซ้ายเพื่อดูรายละเอียด</div>'; return; }
    let alert = '';
    const note = Q.note(r);
    if (r.state === 'fail') {
      alert = '<div class="q-error"><strong>' + esc(errorTitle(r)) + '</strong><br>' + esc(note || '') +
        (/\b(401|403)\b/.test(r.error) ? ' · <a href="moph_keys_admin.php">ตรวจคีย์</a>' : '') +
        (r.error ? '<details><summary>รายละเอียดทางเทคนิค</summary><pre>' + esc(r.error) + '</pre></details>' : '') + '</div>';
    } else if (note) {
      alert = '<div class="q-error note">' + esc(note) + '</div>';
    }
    const field = (k, v) => '<div><dt>' + k + '</dt><dd>' + esc(v || '—') + '</dd></div>';
    const history = ['<li><strong>' + esc(thDateTime(r.created)) + '</strong> เข้าคิว</li>'];
    if (r.tried && r.state !== 'sent') history.push('<li><strong>' + esc(thDateTime(r.tried)) + '</strong> พยายามส่งล่าสุด (รวม ' + r.attempt + ' ครั้ง) ไม่สำเร็จ</li>');
    if (r.sent) history.push('<li><strong>' + esc(thDateTime(r.sent)) + '</strong> ส่งสำเร็จ' + (r.ref ? ' · อ้างอิง ' + esc(r.ref) : '') + '</li>');
    box.innerHTML =
      '<div class="q-line"><div><h2>' + esc(r.name) + '</h2><div class="q-meta">' + esc(Q.sub(r)) + '</div></div>' + chip(r) + '</div>' +
      alert +
      '<div class="q-cols"><div>' +
        '<dl class="q-fields">' + Q.fields(r, thDate).map(f => field(f[0], f[1])).join('') + '</dl>' +
        '<div class="mt-3 fw-semibold">' + icon('history') + ' ประวัติการส่ง</div><ol class="q-history">' + history.join('') + '</ol>' +
      '</div><div>' +
        '<div class="q-meta mb-1">' + icon('chat') + ' ตัวอย่างข้อความที่กลุ่ม LINE ได้รับ</div>' +
        '<div class="q-preview" id="qPreview"><div class="q-empty">กำลังสร้างตัวอย่าง…</div></div>' +
      '</div></div>' +
      '<div class="q-foot">' +
        '<button type="button" class="btn btn-primary btn-sm q-btn" data-one="send_now">' + icon('send') + (r.state === 'sent' ? ' ส่งซ้ำเดี๋ยวนี้' : ' ส่งเดี๋ยวนี้') + '</button>' +
        (Q.actions.includes('requeue') ? '<button type="button" class="btn btn-outline-secondary btn-sm q-btn" data-one="requeue">' + icon('requeue') + ' ให้ส่งในรอบอัตโนมัติถัดไป</button>' : '') +
        (r.error ? '<button type="button" class="btn btn-link btn-sm q-btn text-secondary" data-one="clear_error">' + icon('clear') + ' ล้างข้อความผิดพลาด</button>' : '') +
      '</div>';
    loadPreview(r.id);
  }

  function loadPreview(id) {
    const done = html => { if (current === id && $id('qPreview')) $id('qPreview').innerHTML = html; };
    fetch(Q.preview + id, { credentials: 'same-origin' })
      .then(res => { if (!res.ok || res.redirected) throw 0; return res.text(); })
      .then(done)
      .catch(() => done('<div class="q-empty">สร้างตัวอย่างไม่ได้</div>'));
  }

  /* ยืนยันก่อนทุกคำสั่ง — send_now และ requeue ทำให้ข้อความเข้ากลุ่ม LINE จริง */
  function act(action, ids) {
    const sentCount = rows.filter(r => ids.includes(r.id) && r.state === 'sent').length;
    const title = { send_now: 'ส่งเดี๋ยวนี้', requeue: 'ให้ส่งในรอบอัตโนมัติถัดไป', clear_error: 'ล้างข้อความผิดพลาด' }[action];
    let text = {
      send_now: 'ส่งข้อความเข้ากลุ่ม LINE ทันที ' + ids.length + ' รายการ',
      requeue: 'ตั้งกลับเป็นรอส่ง (เริ่มนับจำนวนครั้งใหม่) ' + ids.length + ' รายการ',
      clear_error: 'ล้างข้อความผิดพลาด ' + ids.length + ' รายการ (ไม่เริ่มนับจำนวนครั้งใหม่)',
    }[action];
    const resend = sentCount > 0 && action !== 'clear_error';
    if (resend) text += ' · มี ' + sentCount + ' รายการที่เคยส่งสำเร็จแล้ว กลุ่ม LINE จะได้รับซ้ำ';
    const extra = Q.warn ? Q.warn(action, ids) : '';
    if (extra) text += ' · ' + extra;
    Swal.fire({
      title: title, text: text, icon: resend || extra ? 'warning' : 'question',
      showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ยกเลิก',
      confirmButtonColor: '#1d4ed8', reverseButtons: true, focusCancel: true,
    }).then(res => {
      if (!res.isConfirmed) return;
      $id('qAction').value = action;
      $id('qIds').innerHTML = ids.map(i => '<input type="hidden" name="ids[]" value="' + (+i) + '">').join('');
      $id('bulkForm').submit();
    });
  }

  function reset() { picked.clear(); shown = PAGE; render(); renderDetail(); }

  function setTab(t) {
    tab = t;
    document.querySelectorAll('#qTabs button').forEach(b => b.setAttribute('aria-pressed', b.dataset.tab === t));
  }

  $id('qTabs').addEventListener('click', e => {
    const b = e.target.closest('button[data-tab]');
    if (b) { setTab(b.dataset.tab); reset(); }
  });
  $id('qSearch').addEventListener('input', e => { term = e.target.value.trim().toLowerCase(); reset(); });
  $id('qSearch').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
  $id('qList').addEventListener('click', e => {
    const row = e.target.closest('.q-row');
    if (!row) return;
    const id = +row.dataset.id;
    if (e.target.matches('input[type=checkbox]')) {
      e.target.checked ? picked.add(id) : picked.delete(id);
      render();
    } else {
      current = id;
      document.querySelectorAll('.q-row').forEach(x => x.classList.toggle('on', x === row));
      renderDetail();
    }
  });
  $id('qAll').addEventListener('change', e => {
    matches().slice(0, shown).forEach(r => e.target.checked ? picked.add(r.id) : picked.delete(r.id));
    render();
  });
  $id('qMore').addEventListener('click', () => { shown += PAGE; render(); });
  $id('qBulk').addEventListener('click', e => {
    const b = e.target.closest('[data-bulk]');
    if (b && picked.size) act(b.dataset.bulk, [...picked]);
  });
  $id('qDetail').addEventListener('click', e => {
    const b = e.target.closest('[data-one]');
    if (b) act(b.dataset.one, [current]);
  });

  /* มุมมองตาราง — สร้าง DataTable ครั้งแรกที่เปิด */
  let table = null;
  $id('qViewBtn').addEventListener('click', function () {
    const on = $id('qTable').hidden;
    $id('qTable').hidden = !on;
    $id('qSplit').hidden = on;
    $id('qTabs').hidden = on;
    $id('qSearch').hidden = on;
    this.setAttribute('aria-pressed', on);
    this.querySelector('span').textContent = on ? 'มุมมองรายการ' : 'มุมมองตาราง';
    if (on && !table) table = $(Q.table).DataTable({
      autoWidth: false, pageLength: 25, order: [[Q.orderCol, 'desc']],
      lengthMenu: [[10,25,50,100,-1], ['10','25','50','100','ทั้งหมด']],
      dom: '<"row align-items-center mb-2"<"col-sm-6"B><"col-sm-6 text-end"f>>rt<"row mt-2"<"col-sm-5"i><"col-sm-7"p>>',
      buttons: [
        { extend: 'excel', text: 'ส่งออก Excel', className: 'btn btn-sm btn-success',
          title: Q.exportName + '_' + new Date().toLocaleDateString('th-TH') },
        { extend: 'print', text: 'พิมพ์', className: 'btn btn-sm btn-secondary' },
      ],
      language: { search: 'ค้นหา:', info: 'แสดง _START_–_END_ จาก _TOTAL_ รายการ', infoEmpty: 'ไม่มีข้อมูล',
        paginate: { previous: 'ก่อน', next: 'ถัดไป' }, zeroRecords: 'ไม่พบข้อมูลที่ค้นหา', emptyTable: 'ไม่มีข้อมูล' },
    });
  });

  setTab(tab);
  render();
  renderDetail();
});
