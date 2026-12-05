/* กราฟแนวโน้ม (Case Trend) บนหน้าคิว — ข้อมูลรายวันจาก case_trend_data.php
 * จัดกลุ่มเป็นสัปดาห์ (จันทร์–อาทิตย์) / เดือน / ไตรมาสปีงบประมาณ และเทียบช่วงเดียวกันของปีก่อน */
(function () {
  const DAY = 864e5;
  const MONTH = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  const PRESETS = [['12w','12 สัปดาห์'],['12m','12 เดือน'],['fy','ปีงบนี้'],['3fy','3 ปีงบย้อนหลัง'],['custom','กำหนดเอง']];
  const GRAINS = { w: 'สัปดาห์', m: 'เดือน', q: 'ไตรมาส' };
  const TIPS = { w: 'ช่วงยาวเกินไปสำหรับรายสัปดาห์', m: 'ช่วงไม่เหมาะกับรายเดือน', q: 'ช่วงสั้นเกินไปสำหรับรายไตรมาส' };

  const ymd = (y, m, d) => Date.UTC(y, m, d);
  const parse = s => Date.parse(s + 'T00:00:00Z');
  const iso = t => new Date(t).toISOString().slice(0, 10);
  const startOf = (g, t) => {
    const d = new Date(t), y = d.getUTCFullYear(), m = d.getUTCMonth();
    if (g === 'w') return t - ((d.getUTCDay() + 6) % 7) * DAY;
    return ymd(y, g === 'm' ? m : m - (m % 3), 1);
  };
  const next = (g, t) => {
    const d = new Date(t);
    return g === 'w' ? t + 7 * DAY : ymd(d.getUTCFullYear(), d.getUTCMonth() + (g === 'm' ? 1 : 3), 1);
  };
  // สัปดาห์ถอย 364 วันเพื่อให้วันในสัปดาห์ตรงกัน
  const yearBack = (g, t) => {
    if (g === 'w') return t - 364 * DAY;
    const d = new Date(t);
    return ymd(d.getUTCFullYear() - 1, d.getUTCMonth(), d.getUTCDate());
  };
  const label = (g, t) => {
    const d = new Date(t), m = d.getUTCMonth(), y = d.getUTCFullYear() + 543;
    if (g === 'w') return d.getUTCDate() + ' ' + MONTH[m];
    if (g === 'm') return MONTH[m] + ' ' + String(y).slice(2);
    return 'Q' + (Math.floor(((m + 3) % 12) / 3) + 1) + '/' + String(y + (m >= 9 ? 1 : 0)).slice(2);
  };
  const thDateTime = s => {
    const d = new Date(parse(s.slice(0, 10)));
    return d.getUTCDate() + ' ' + MONTH[d.getUTCMonth()] + ' ' + (d.getUTCFullYear() + 543) + ' ' + s.slice(11, 16);
  };

  function init(el) {
    const { module, unit, word } = el.dataset;
    const today = parse(el.dataset.today), floor = parse(el.dataset.floor);
    const fyStart = ymd(new Date(today).getUTCFullYear() - (new Date(today).getUTCMonth() >= 9 ? 0 : 1), 9, 1);
    const store = 'tr-' + module;
    const saved = JSON.parse(localStorage.getItem(store) || '{}');
    const S = { p: saved.p || '12m', g: saved.g || null, open: saved.open !== false, from: iso(fyStart), to: iso(today) };
    const head = el.querySelector('.tr-head').innerHTML;
    let data = null, run = 0;

    function range() {
      const d = new Date(today);
      let from, to = today;
      if (S.p === '12w') from = startOf('w', today) - 11 * 7 * DAY;
      else if (S.p === '12m') from = ymd(d.getUTCFullYear(), d.getUTCMonth() - 11, 1);
      else if (S.p === 'fy') from = fyStart;
      else if (S.p === '3fy') from = floor;
      else {
        to = Math.min(today, parse(S.to) || today);
        from = Math.max(floor, Math.min(to, parse(S.from) || fyStart));
        to = Math.max(from, to);
      }
      const days = (to - from) / DAY + 1;
      const allowed = { w: days <= 400, m: days >= 28 && days <= 1200, q: days >= 150 };
      const pref = { '12w': 'w', '12m': 'm', fy: 'm', '3fy': 'q' }[S.p] || (days <= 90 ? 'w' : days <= 800 ? 'm' : 'q');
      const g = [S.g, pref, 'w', 'm', 'q'].find(k => k && allowed[k]) || 'w';
      return { from, to, g, allowed };
    }

    function series({ from, to, g }) {
      const sum = (a, b) => { let n = 0; for (let t = a; t <= Math.min(b, today); t += DAY) n += data.days[iso(t)] || 0; return n; };
      const out = [];
      for (let s = startOf(g, from); s <= to; s = next(g, s)) {
        const end = next(g, s) - DAY, a = Math.max(s, from), b = Math.min(end, to);
        out.push({ s, partial: a > s || b < end, v: sum(a, b), prev: sum(yearBack(g, a), yearBack(g, b)) });
      }
      return out;
    }

    const msg = (title, text, retry) => '<div class="tr-msg"><b>' + title + '</b><span>' + text + '</span>' +
      (retry ? '<button type="button" class="tr-btn" data-retry>ลองใหม่</button>' : '') + '</div>';

    function body(r) {
      if (!data) return loading('กำลังนับจาก HOSxP… รายการคิวด้านล่างใช้งานได้ตามปกติ');
      if (data.fail) return msg('โหลดกราฟแนวโน้มไม่ได้', data.fail, true);
      if (data.nosetup) return msg('ยังไม่ได้เลือกรายการยาที่เฝ้าระวัง', 'เลือกยาในรายการด้านล่างก่อน ระบบจึงจะนับแนวโน้มได้');
      if (data.pending) {
        if (data.hosxpError) return msg('เชื่อมต่อ HOSxP ไม่ได้ จึงนับยอดไม่ได้',
          (data.countedAt ? 'ยอดที่นับไว้ล่าสุด ' + thDateTime(data.countedAt) + ' ยังไม่ครบช่วงนี้ · ' : '') + 'คิวด้านล่างยังใช้งานได้', true);
        return loading('กำลังนับจาก HOSxP… เหลือ ' + data.pending + ' เดือน · รายการคิวด้านล่างใช้งานได้ตามปกติ');
      }
      const B = series(r);
      const total = B.reduce((x, b) => x + b.v, 0), before = B.reduce((x, b) => x + b.prev, 0);
      const note = '<div class="tr-note' + (data.hosxpError ? ' warn' : '') + '">' +
        (data.hosxpError ? 'เชื่อมต่อ HOSxP ไม่ได้ แสดงยอดที่นับไว้เดิม · ' : '') +
        'นับจาก HOSxP ตามเงื่อนไขของโมดูล จึงอาจไม่เท่ากับรายการในคิวด้านล่าง' +
        (data.countedAt ? ' · นับถึง ' + thDateTime(data.countedAt) : '') + '</div>';
      if (!total && !before) return msg('ไม่มีรายการเข้าเกณฑ์ในช่วงนี้', 'ลองเลือกช่วงเวลาที่ยาวขึ้น') + note;
      const done = B.filter(b => !b.partial);
      const avg = (done.length ? done : B).reduce((x, b) => x + b.v, 0) / (done.length || B.length);
      const max = Math.max(1, ...B.map(b => Math.max(b.v, b.prev)));
      const H = 52, n = B.length, every = Math.ceil(n / 14), diff = total - before;
      // ฐานน้อยกว่า 20 แสดงผลต่างเป็นจำนวน เพราะร้อยละจะชวนเข้าใจผิด
      const delta = !before ? 'ไม่มีข้อมูลปีก่อน' : before < 20 ? (diff >= 0 ? '+' : '−') + Math.abs(diff) + ' ' + word
        : (diff >= 0 ? '▲ ' : '▼ ') + Math.round(Math.abs(diff / before * 100)) + '%';
      const tip = b => (r.g === 'w' ? 'สัปดาห์เริ่ม ' : '') + label(r.g, b.s) + (b.partial ? ' (ยังไม่ครบงวด)' : '') +
        ' · ' + b.v.toLocaleString() + ' ' + word + ' · ปีก่อน ' + b.prev.toLocaleString();
      const bars = B.map(b => {
        const px = b.partial ? Math.max(5, Math.round(b.v / max * H)) : b.v ? Math.max(2, Math.round(b.v / max * H)) : 0;
        return '<button type="button" aria-label="' + tip(b) + '" data-tip="' + tip(b) + '"><span>' + (n <= 14 ? b.v.toLocaleString() : '') +
          '</span><b' + (b.partial ? ' class="tr-stripes"' : '') + ' style="height:' + px + 'px"></b></button>';
      }).join('');
      const line = B.map((b, i) => ((i + .5) / n * 100).toFixed(2) + ',' + (100 - b.prev / max * H / 70 * 100).toFixed(2)).join(' ');
      const axis = B.map((b, i) => '<span>' + (i % every === (n - 1) % every ? label(r.g, b.s) : '') + '</span>').join('');
      return '<div class="tr-body"><div class="tr-stats"><div>รวมในช่วงที่เลือก</div><div class="tr-total">' + total.toLocaleString() +
        ' <small>' + word + '</small></div><div>เฉลี่ย <b>' + (avg >= 10 ? Math.round(avg).toLocaleString() : avg.toFixed(1)) + '</b> ต่อ' + GRAINS[r.g] +
        '</div><div>เทียบปีก่อน <b>' + delta + '</b></div></div>' +
        '<div class="tr-plot"><div class="tr-legend"><span class="tr-readout" aria-live="polite">ชี้ที่แท่งเพื่อดูตัวเลข</span>' +
        '<span><i></i>ช่วงนี้<i class="line"></i>ปีก่อน<i class="part"></i>ยังไม่ครบงวด</span></div>' +
        '<div class="tr-area"><div class="tr-bars">' + bars + '</div><svg aria-hidden="true" viewBox="0 0 100 100" preserveAspectRatio="none">' +
        '<polyline points="' + line + '" fill="none" stroke="#64748b" stroke-width="1.6" vector-effect="non-scaling-stroke"/></svg></div>' +
        '<div class="tr-axis">' + axis + '</div></div></div>' + note;
    }

    function loading(text) {
      return '<div class="tr-skel">' + [40,58,35,72,53,82,64,46,75,56,69,32].map(h => '<span style="height:' + h + 'px"></span>').join('') +
        '</div><div class="tr-note">' + text + '</div>';
    }

    function render() {
      const r = range();
      const ready = data && !data.fail && !data.nosetup && !data.pending;
      const total = ready ? series(r).reduce((x, b) => x + b.v, 0) : null;
      let html = '<div class="tr-head">' + head;
      if (S.open && !(data && data.nosetup)) {
        html += '<div class="tr-seg" role="group" aria-label="มุมมอง">' + Object.entries(GRAINS).map(([k, l]) =>
          '<button type="button" data-g="' + k + '" aria-pressed="' + (r.g === k) + '"' + (r.allowed[k] ? '' : ' disabled title="' + TIPS[k] + '"') + '>' + l + '</button>').join('') +
          '</div><div class="tr-chips" role="group" aria-label="ช่วงเวลา">' + PRESETS.map(([k, l]) =>
          '<button type="button" data-p="' + k + '" aria-pressed="' + (S.p === k) + '">' + l + '</button>').join('') + '</div>';
      }
      html += '<button type="button" class="tr-btn" data-toggle aria-expanded="' + S.open + '">' +
        (S.open ? 'พับเก็บ' : 'แสดงกราฟ' + (total === null ? '' : ' · รวม ' + total.toLocaleString() + ' ' + word)) + '</button></div>';
      if (S.open) {
        if (S.p === 'custom' && !(data && data.nosetup)) {
          html += '<div class="tr-custom">' + [['from','ตั้งแต่'],['to','ถึง']].map(([k, l]) => '<label>' + l +
            ' <input type="date" class="form-control form-control-sm" data-d="' + k + '" value="' + S[k] + '" min="' + iso(floor) + '" max="' + iso(today) + '"></label>').join('') + '</div>';
        }
        html += body(r);
      }
      el.innerHTML = html;
    }

    async function load() {
      const mine = ++run;
      data = null;
      render();
      let last = Infinity;
      for (;;) {
        const r = range();
        const q = new URLSearchParams({ module, from: iso(yearBack(r.g, startOf(r.g, r.from)) - 7 * DAY), to: iso(r.to) });
        let res;
        try {
          const f = await fetch('case_trend_data.php?' + q, { headers: { Accept: 'application/json' } });
          res = f.redirected ? { ok: false, message: 'เซสชันหมดอายุ — รีเฟรชหน้าเพื่อเข้าสู่ระบบใหม่' } : await f.json();
        } catch (e) {
          res = { ok: false, message: 'ติดต่อเซิร์ฟเวอร์ไม่ได้' };
        }
        if (mine !== run) return;
        data = res.ok ? res : { fail: res.message || 'เกิดข้อผิดพลาด' };
        render();
        if (!res.ok || res.nosetup || res.hosxpError) return;
        const left = res.pending + res.stale;
        if (!left || (!res.busy && left >= last)) return;   // ครบแล้ว หรือไม่คืบหน้า
        if (res.busy) await new Promise(ok => setTimeout(ok, 2000)); else last = left;
        if (mine !== run) return;
      }
    }

    const save = () => localStorage.setItem(store, JSON.stringify({ p: S.p, g: S.g, open: S.open }));
    el.addEventListener('click', e => {
      const b = e.target.closest('button');
      if (!b) return;
      if (b.dataset.p) { S.p = b.dataset.p; S.g = null; save(); load(); }
      else if (b.dataset.g) { S.g = b.dataset.g; save(); load(); }
      else if ('toggle' in b.dataset) { S.open = !S.open; save(); render(); }
      else if ('retry' in b.dataset) load();
    });
    el.addEventListener('change', e => { if (e.target.dataset.d) { S[e.target.dataset.d] = e.target.value; load(); } });
    const show = e => {
      const b = e.target.closest('.tr-bars button');
      if (!b) return;
      el.querySelectorAll('.tr-bars button').forEach(x => x.classList.toggle('on', x === b));
      el.querySelector('.tr-readout').textContent = b.dataset.tip;
    };
    el.addEventListener('mouseover', show);
    el.addEventListener('focusin', show);
    load();
  }

  document.querySelectorAll('.tr[data-module]').forEach(init);
})();
