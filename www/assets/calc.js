/* PicSelect 2.13 – Preiskalkulation: Prognose je Paket, Vergleich mit echten Bestellungen (Verlauf, Kennzahlen, über alle Kunden) */
(function () {
  const C = window.CALC;
  const $ = id => document.getElementById(id);
  const eur = v => v.toLocaleString('de-AT', {style: 'currency', currency: 'EUR', maximumFractionDigits: Math.abs(v) >= 1000 ? 0 : 2});
  const pct = v => Math.round(v) + ' %';

  // aktuelle Annahmen aus dem Formular
  function params() {
    const p = {part: 0, extra: 0, share: {}, dig: {}};
    document.querySelectorAll('[data-calc]').forEach(i => p[i.dataset.calc] = parseFloat(i.value) || 0);
    document.querySelectorAll('[data-share]').forEach(i => p.share[i.dataset.share] = parseFloat(i.value) || 0);
    document.querySelectorAll('[data-dig]').forEach(i => p.dig[i.dataset.dig] = parseFloat(i.value) || 0);
    return p;
  }
  window.calcParams = params;
  // Anteil/Upgrade für ein Paket (eigenes Set eines Kunden): gleicher Name, sonst gleiche Zahl Wunschfotos
  function pick(map, pkg) {
    if (pkg.key in map) return map[pkg.key];
    const m = C.pkgs.find(x => x.n === pkg.n && x.key in map);
    return m ? map[m.key] : 0;
  }
  // Erwartung je bestellfähigem Kind mit den Paketen pkgs
  function perKid(p, pkgs) {
    pkgs = pkgs || C.pkgs;
    const q = p.part / 100, raw = pkgs.map(k => Math.max(0, pick(p.share, k))), sum = raw.reduce((a, b) => a + b, 0) || 1;
    const r = {orders: q, pk: {}, dig: 0, rev: 0};
    pkgs.forEach((k, i) => {
      const s = raw[i] / sum, d = k.dig > 0 ? pick(p.dig, k) / 100 : 0;
      r.pk[k.key] = q * s;
      r.dig += q * s * d;
      r.rev += q * s * (k.price + d * k.dig);
    });
    r.rev += q * p.extra * C.extraPrice;
    r.avg = q ? r.rev / q : 0;
    return r;
  }
  window.calcPerKid = perKid;

  // Anteil der Bestellungen bis zum Zeitpunkt x (0…1) der Bestellphase: aus abgeschlossenen Kunden, sonst üblicher Verlauf
  const closed = (C.act || []).filter(a => a.closed && a.start && a.end && a.events.length >= 5);
  function shareAt(x) {
    if (closed.length) { let s = 0; closed.forEach(a => { const t0 = Date.parse(a.start.slice(0, 10)), t1 = Date.parse(a.end) + 864e5, n = a.events.length;
      s += a.events.filter(e => (Date.parse(e[0]) - t0) / (t1 - t0) <= x).length / n; }); return s / closed.length; }
    return 0.55 * (1 - Math.exp(-6 * x)) / (1 - Math.exp(-6)) + 0.45 * Math.pow(x, 5);
  }
  const NS = 'http://www.w3.org/2000/svg';
  const el = (n, a, p) => { const e = document.createElementNS(NS, n); for (const k in a) e.setAttribute(k, a[k]); if (p) p.appendChild(e); return e; };
  function svg(box, w, h) { box.innerHTML = ''; return el('svg', {viewBox: `0 0 ${w} ${h}`, width: '100%', role: 'img'}, box); }
  function text(s, x, y, t, a) { const e = el('text', Object.assign({x, y, 'font-size': 11, fill: 'var(--muted)'}, a || {}), s); e.textContent = t; return e; }
  const actRev = a => a.events.reduce((s, e) => s + e[4], 0);

  function drawTime() {
    const a = C.act.find(k => String(k.id) === $('kgSel').value); if (!a) return;
    const m = $('metSel').value, f = perKid(params(), a.pkgs), tot = (m === 'rev' ? f.rev : m === 'orders' ? f.orders : f.dig) * (a.base || 0);
    const t0 = Date.parse((a.start || (a.events[0] || ['2000-01-01'])[0]).slice(0, 10)), t1 = a.end ? Date.parse(a.end) + 864e5 : Math.max(Date.now(), t0 + 14 * 864e5);
    const days = Math.max(1, Math.round((t1 - t0) / 864e5)), W = 640, H = 260, L = 56, B = 28, T = 12, R = 12;
    const real = [], fc = []; let cum = 0, ei = 0; const ev = a.events.slice().sort((x, y) => x[0] < y[0] ? -1 : 1), today = Date.now();
    for (let d = 0; d <= days; d++) { const t = t0 + d * 864e5;
      while (ei < ev.length && Date.parse(ev[ei][0]) <= t) { cum += m === 'rev' ? ev[ei][4] : m === 'orders' ? ev[ei][1] : ev[ei][2]; ei++; }
      if (t <= today + 864e5) real.push([d, cum]); fc.push([d, tot * shareAt(d / days)]); }
    while (ei < ev.length) { cum += m === 'rev' ? ev[ei][4] : m === 'orders' ? ev[ei][1] : ev[ei][2]; ei++; } // Nachbestellungen nach dem Bestellschluss
    if (real.length) real[real.length - 1][1] = Math.max(real[real.length - 1][1], cum);
    const max = Math.max(1, tot, cum) * 1.08, X = d => L + (W - L - R) * d / days, Y = v => T + (H - T - B) * (1 - v / max);
    const s = svg($('chartTime'), W, H);
    for (let i = 0; i <= 4; i++) { const v = max * i / 4; el('line', {x1: L, x2: W - R, y1: Y(v), y2: Y(v), stroke: 'var(--line)'}, s); text(s, L - 6, Y(v) + 4, m === 'rev' ? eur(v) : Math.round(v), {'text-anchor': 'end'}); }
    [0, Math.round(days / 2), days].forEach(d => text(s, X(d), H - 8, new Date(t0 + d * 864e5).toLocaleDateString('de-AT', {day: '2-digit', month: '2-digit'}), {'text-anchor': 'middle'}));
    el('polyline', {points: fc.map(p => X(p[0]) + ',' + Y(p[1])).join(' '), fill: 'none', stroke: 'var(--muted)', 'stroke-width': 2, 'stroke-dasharray': '5 4'}, s);
    if (real.length) el('polyline', {points: real.map(p => X(p[0]) + ',' + Y(p[1])).join(' '), fill: 'none', stroke: 'var(--accent)', 'stroke-width': 2.5}, s);
    const last = real[real.length - 1], fNow = last ? fc[last[0]][1] : 0;
    if (last) { el('circle', {cx: X(last[0]), cy: Y(last[1]), r: 4, fill: 'var(--accent)'}, s);
      const dv = fNow ? Math.round((last[1] / fNow - 1) * 100) : 0;
      text(s, Math.min(X(last[0]) + 8, W - 150), Y(last[1]) - 8, 'echt ' + (m === 'rev' ? eur(last[1]) : Math.round(last[1])) + (fNow ? ' (' + (dv >= 0 ? '+' : '') + dv + ' %)' : ''), {fill: 'var(--ink)', 'font-weight': 700}); }
    text(s, W - R, Y(tot) - 6, 'Prognose ' + (m === 'rev' ? eur(tot) : Math.round(tot)), {'text-anchor': 'end'});
    drawMetrics(a, f);
  }

  function drawMetrics(a, f) {
    const b = Math.max(1, a.buyers), q = f.orders || 1;
    const rows = [['Bestellquote', f.orders * 100, a.base ? a.buyers / a.base * 100 : 0, '%']];
    a.pkgs.forEach(k => { const alt = Object.entries(a.pk).find(([kk, x]) => x.n === k.n && !a.pkgs.some(pp => pp.key === kk)), real = a.pk[k.key] || (alt && alt[1]);
      rows.push([k.name, (f.pk[k.key] || 0) / q * 100, real ? real.cnt / b * 100 : 0, '%']); });
    const digReal = Object.values(a.pk).reduce((s, x) => s + x.dig_cnt, 0);
    rows.push(['Datei-Upgrade', f.dig / q * 100, digReal / b * 100, '%']);
    rows.push(['Ø Bestellwert', f.avg, a.events.length ? actRev(a) / Math.max(1, a.events.length) : 0, '€']);
    const W = 440, rh = 34, H = rows.length * rh + 22, L = 130, R = 70, s = svg($('chartMetrics'), W, H);
    rows.forEach((r, i) => { const max = Math.max(r[1], r[2], r[3] === '%' ? 100 : 1), y = 18 + i * rh, X = v => (W - L - R) * v / max;
      text(s, 0, y + 12, r[0].length > 20 ? r[0].slice(0, 19) + '…' : r[0], {fill: 'var(--ink)'});
      el('rect', {x: L, y, width: Math.max(1, X(r[1])), height: 10, fill: 'var(--line)'}, s);
      el('rect', {x: L, y: y + 12, width: Math.max(1, X(r[2])), height: 10, fill: 'var(--accent)'}, s);
      const fmt = v => r[3] === '€' ? eur(v) : pct(v); text(s, W - R + 6, y + 9, fmt(r[1])); text(s, W - R + 6, y + 21, fmt(r[2]), {fill: 'var(--ink)', 'font-weight': 700}); });
    text(s, L, 10, '▬ Prognose', {}); text(s, L + 80, 10, '▬ echt', {fill: 'var(--accent)'});
  }

  function drawKgs() {
    const box = $('chartKgs'); if (!box) return; const p = params(), list = C.act.filter(a => a.base && a.buyers);
    const W = 440, rh = 26, H = Math.max(60, list.length * rh + 20), L = 140, mid = L + (W - L - 10) / 2, s = svg(box, W, H);
    el('line', {x1: mid, x2: mid, y1: 4, y2: H - 4, stroke: 'var(--muted)'}, s);
    list.forEach((a, i) => { const fc = perKid(p, a.pkgs).rev * a.base, dv = fc ? (actRev(a) / fc - 1) * 100 : 0, w = Math.min(1, Math.abs(dv) / 60) * (W - L - 10) / 2, y = 10 + i * rh;
      text(s, 0, y + 12, a.name.length > 22 ? a.name.slice(0, 21) + '…' : a.name, {fill: 'var(--ink)'});
      el('rect', {x: dv >= 0 ? mid : mid - w, y, width: Math.max(1, w), height: 16, fill: dv >= 0 ? 'var(--ok)' : 'var(--bad)', opacity: a.closed ? 1 : 0.45}, s);
      text(s, dv >= 0 ? mid + w + 4 : mid - w - 4, y + 12, (dv >= 0 ? '+' : '') + Math.round(dv) + ' %', {'text-anchor': dv >= 0 ? 'start' : 'end', fill: 'var(--ink)'}); });
  }

  function upd() {
    const p = params(), f = perKid(p), n = parseInt($('nk').value) || 0;
    $('perKid').innerHTML = '<p style="margin-top:0">Umsatz je bestellfähigem Kind: <b>' + eur(f.rev) + '</b> · je Besteller: <b>' + eur(f.avg) + '</b></p>';
    $('perKg').innerHTML = '<table><tr><td>Bestellungen</td><td class="right"><b>' + Math.round(f.orders * n) + '</b></td></tr>' +
      C.pkgs.map(k => '<tr><td>' + k.name.replace(/</g, '&lt;') + '</td><td class="right">' + Math.round((f.pk[k.key] || 0) * n) + '</td></tr>').join('') +
      '<tr><td>Datei-Upgrades</td><td class="right">' + Math.round(f.dig * n) + '</td></tr><tr><td>Umsatz</td><td class="right"><b>' + eur(f.rev * n) + '</b></td></tr></table>';
    if ($('kgSel')) { drawTime(); drawKgs(); }
    if (window.calcSimRefresh) window.calcSimRefresh();
  }
  document.querySelectorAll('[data-calc], [data-share], [data-dig], #nk').forEach(i => i.addEventListener('input', upd));
  ['kgSel', 'metSel'].forEach(id => $(id) && $(id).addEventListener('change', drawTime));
  upd();
})();
