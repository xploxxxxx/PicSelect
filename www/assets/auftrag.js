/* PicSelect 2.12 – Auswahlgalerie eines Auftrags: Reihen gleicher Höhe, Häkchen, Punkte mit Kommentar, Zeichnen, Übersicht, Abschicken */
(function () {
  const AG = window.AG, T = AG.T;
  const $ = s => document.getElementById(s);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const img = (id, s) => 'auftrag.php?k=' + AG.k + '&img=' + id + '&s=' + s;
  const byId = new Map(AG.photos.map(p => [p.id, p]));
  const setById = new Map(AG.sets.map(s => [s.id, s]));
  const hasDays = AG.sets.some(s => s.day);
  let view = 'tage', only = false;

  // ---- Server ----
  async function api(data) {
    if (AG.ro) return {ok: false};
    try {
      const r = await fetch(location.pathname + '?k=' + AG.k, {method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', 'X-CSRF': AG.csrf}, body: JSON.stringify(data)});
      const j = await r.json();
      if (!r.ok) { toast(j.error || T.saveErr); if (j.locked) setTimeout(() => location.reload(), 1500); }
      return j;
    } catch (e) { toast(T.saveErr); return {ok: false}; }
  }
  let tt = null;
  function toast(msg) { const t = $('agToast'); t.textContent = msg; t.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 3500); }

  // ---- Zahlen und Preis ----
  const nImg = n => n === 1 ? T.img1 : T.imgN.replace('{n}', n);
  const euro = c => (c / 100).toLocaleString('de-AT', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €';
  function price(n, long) {
    const P = AG.price;
    if (P.mode === 'stueck' && P.price > 0) return long ? n + ' × ' + euro(P.price) + ' = ' + euro(n * P.price) + ' ' + P.tax : euro(n * P.price) + ' ' + P.tax;
    if (P.mode === 'pauschale') {
      const more = Math.max(0, n - P.inc);
      if (!more) return P.inc + ' Bilder inklusive';
      return long ? P.inc + ' inklusive, ' + more + ' weitere × ' + euro(P.price) + ' = ' + euro(more * P.price) + ' ' + P.tax : P.inc + ' inklusive, ' + more + ' extra: ' + euro(more * P.price);
    }
    return '';
  }
  const picked = () => AG.photos.filter(p => p.on);
  function updateBar() {
    const n = picked().length;
    if ($('agCount')) $('agCount').textContent = nImg(n) + ' ' + T.sel;
    if ($('agPrice')) $('agPrice').textContent = price(n, false);
  }

  // ---- Gruppen: nach Tagen (Tag → Set) oder nach Themen (gleicher Set-Name über alle Tage) ----
  function groups() {
    const out = [], idx = new Map();
    let lastDay = null;
    for (const p of AG.photos) {
      const s = setById.get(p.s);
      const key = view === 'tage' ? 's' + s.id : 'n' + s.name.toLowerCase();
      let g = idx.get(key);
      if (!g) {
        g = {key, name: s.name, day: '', sets: [s], all: []};
        if (view === 'tage' && hasDays && s.day !== lastDay) { g.day = s.day; lastDay = s.day; }
        idx.set(key, g); out.push(g);
      } else if (!g.sets.includes(s)) g.sets.push(s);
      g.all.push(p);
    }
    return out;
  }

  // ---- Reihen gleicher Höhe, unbeschnitten ----
  function rowsOf(list, W) {
    const gap = 8, phone = W < 640;
    const H = AG.size === 'gross' ? (phone ? W / 1.5 : Math.min(420, W / 3)) : (phone ? W / 2.4 : Math.min(240, W / 5));
    const rows = []; let cur = [], sum = 0;
    for (const p of list) {
      cur.push(p); sum += p.r;
      const w = sum * H + gap * (cur.length - 1);
      if (w >= W) { rows.push({items: cur, h: (W - gap * (cur.length - 1)) / sum}); cur = []; sum = 0; }
    }
    if (cur.length) rows.push({items: cur, h: Math.min(H, (W - gap * (cur.length - 1)) / sum)});
    return rows;
  }

  function tile(p, h) {
    const pts = p.p.length, sk = p.k.length;
    return '<div class="ag-ph' + (p.on ? ' on' : '') + (p.old ? ' old' : '') + '" style="width:' + (p.r * h).toFixed(1) + 'px;height:' + h.toFixed(1) + 'px" data-id="' + p.id + '">' +
      '<button type="button" class="ag-open" aria-label="' + esc(p.n + ' ' + T.open) + '"><img src="' + img(p.id, 't') + '" alt="" loading="lazy" draggable="false"></button>' +
      (AG.ro && !p.on ? '' : '<button type="button" class="ag-check" aria-pressed="' + p.on + '" aria-label="' + esc(p.n + ' ' + T.pick) + '"' + (AG.ro || p.old ? ' disabled' : '') + '><span><svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M3.5 9.5l3.6 3.6L14.5 5"/></svg></span></button>') +
      (pts || sk ? '<span class="ag-badge"><svg width="13" height="13" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M1.5 2h11v7.5H6L3.5 12V9.5h-2z"/></svg>' + (pts || T.sketch) + '</span>' : '') +
      '</div>';
  }

  let order = [];
  function render() {
    const box = $('agGallery');
    if (!box) return;
    const W = box.clientWidth;
    const gs = groups();
    order = [];
    let html = '', nav = '';
    for (const g of gs) {
      const list = only ? g.all.filter(p => p.on) : g.all;
      if (g.day) html += '<h2 class="ag-day">' + esc(g.day) + '</h2>';
      if (!list.length) continue;
      const n = g.all.filter(p => p.on).length;
      html += '<section class="ag-set" id="set-' + g.key + '"><div class="ag-sethead"><h3>' + esc(g.name) + '</h3><span>' + n + ' ' + T.of + ' ' + g.all.length + ' ' + T.sel + '</span></div>';
      for (const r of rowsOf(list, W)) html += '<div class="ag-row">' + r.items.map(p => tile(p, r.h)).join('') + '</div>';
      html += '</section>';
      order.push(...list);
      const s0 = g.sets.find(s => s.c) || g.sets[0];
      nav += '<button type="button" data-go="set-' + g.key + '">' + (s0.c ? '<img src="' + img(s0.c, 't') + '" alt="" style="object-position:' + s0.x + '% ' + s0.y + '%" loading="lazy">' : '<i></i>') + '<span>' + esc(g.name) + (view === 'tage' && hasDays && s0.day ? '<small>' + esc(s0.day) + '</small>' : '') + '</span></button>';
    }
    box.innerHTML = html || '<p class="ag-muted">' + esc(T.none) + '</p>';
    $('agSets').innerHTML = gs.length > 1 ? nav : '';
    updateBar();
  }

  function setPick(p, on) {
    if (AG.ro || p.old || p.on === on) return;
    p.on = on;
    api({do: 'pick', photo: p.id, on});
    document.querySelectorAll('.ag-ph[data-id="' + p.id + '"]').forEach(el => {
      el.classList.toggle('on', on);
      const b = el.querySelector('.ag-check'); if (b) b.setAttribute('aria-pressed', on);
    });
    if (only && !on) render(); else refreshCounts();
    updateBar();
  }
  function refreshCounts() {
    for (const g of groups()) {
      const sec = document.getElementById('set-' + g.key);
      if (sec) sec.querySelector('.ag-sethead span').textContent = g.all.filter(p => p.on).length + ' ' + T.of + ' ' + g.all.length + ' ' + T.sel;
    }
  }

  // ---- Galerie-Ereignisse ----
  const gal = $('agGallery');
  if (gal) {
    gal.addEventListener('click', e => {
      const ph = e.target.closest('.ag-ph'); if (!ph) return;
      const p = byId.get(+ph.dataset.id);
      if (e.target.closest('.ag-check')) setPick(p, !p.on);
      else if (e.target.closest('.ag-open')) openLb(p.id);
    });
    gal.addEventListener('contextmenu', e => { if (e.target.tagName === 'IMG') e.preventDefault(); });
    $('agSets').addEventListener('click', e => {
      const b = e.target.closest('[data-go]'); if (!b) return;
      const t = document.getElementById(b.dataset.go); if (t) window.scrollTo({top: t.getBoundingClientRect().top + scrollY - 12, behavior: 'smooth'});
    });
    const vw = $('agView');
    if (hasDays) vw.hidden = false;
    vw.addEventListener('click', e => {
      const b = e.target.closest('[data-v]'); if (!b) return;
      view = b.dataset.v;
      vw.querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', x === b));
      render();
    });
    $('agOnly').addEventListener('click', () => { only = !only; $('agOnly').setAttribute('aria-pressed', only); render(); });
    let rt = null, lastW = gal.clientWidth;
    window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => { if (gal.clientWidth !== lastW) { lastW = gal.clientWidth; render(); } }, 120); });
    render();
  }

  // ---- Großansicht mit Punkten und Zeichnung ----
  const lb = $('agLb');
  let cur = null, tool = 'point', drawing = null, saveT = null;
  const canEdit = p => !AG.ro && !p.old;

  function openLb(id) {
    cur = byId.get(id);
    lb.hidden = false;
    document.body.classList.add('ag-noscroll');
    showLb();
    $('lbClose').focus();
  }
  function closeLb() {
    flushSave();
    lb.hidden = true;
    document.body.classList.remove('ag-noscroll');
    render();
  }
  function showLb() {
    const p = cur, i = order.indexOf(p), s = setById.get(p.s);
    $('lbName').textContent = p.n;
    $('lbPos').textContent = (s.day ? s.day + ' · ' : '') + s.name + ' · ' + (i + 1) + ' ' + T.of + ' ' + order.length;
    const im = $('lbImg');
    im.src = img(p.id, 'm');
    $('lbSheet').style.aspectRatio = p.r;
    $('lbSheet').style.setProperty('--ar', p.r);
    $('lbSheet').classList.toggle('portrait', p.r < 1);
    $('lbTools').hidden = !canEdit(p);
    $('lbHint').textContent = canEdit(p) ? (tool === 'point' ? T.hintPoint : T.hintDraw) : (p.old ? T.earlier : '');
    drawMarks();
    notes();
    const pk = $('lbPick');
    pk.textContent = p.old ? T.sent : (p.on ? T.chosen : T.choose);
    pk.setAttribute('aria-pressed', p.on);
    pk.disabled = AG.ro || p.old;
    pk.hidden = AG.ro && !p.on;
  }
  function drawMarks() {
    const p = cur;
    $('lbSvg').innerHTML = p.k.map(l => '<polyline points="' + l.map(q => q[0] + ',' + q[1]).join(' ') + '" fill="none" stroke="#ff5a36" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>').join('');
    $('lbPins').innerHTML = p.p.map((q, i) => '<span class="ag-pin" style="left:' + q.x + '%;top:' + q.y + '%">' + (i + 1) + '</span>').join('');
  }
  function notes() {
    const p = cur, ed = canEdit(p);
    $('lbNotes').innerHTML = p.p.map((q, i) => '<div class="ag-noterow"><span class="ag-pin static">' + (i + 1) + '</span>' +
      (ed ? '<input type="text" data-i="' + i + '" value="' + esc(q.t || '') + '" placeholder="' + esc(T.placeholder) + '" aria-label="' + esc(T.comment + ' ' + (i + 1)) + '" maxlength="500">'
          : '<span class="ag-notetext">' + esc(q.t || '') + '</span>') + '</div>').join('');
  }
  $('lbNotes') && $('lbNotes').addEventListener('input', e => {
    const i = +e.target.dataset.i; if (isNaN(i)) return;
    cur.p[i].t = e.target.value; queueSave();
  });
  function queueSave() { clearTimeout(saveT); const p = cur; saveT = setTimeout(() => save(p), 700); }
  function flushSave() { if (saveT) { clearTimeout(saveT); saveT = null; save(cur); } }
  function save(p) { saveT = null; if (p && canEdit(p)) api({do: 'mark', photo: p.id, points: p.p, strokes: p.k}); }
  function autoPick(p) { if (!p.on) { setPick(p, true); showLbPick(); } }
  function showLbPick() { const pk = $('lbPick'); pk.textContent = cur.on ? T.chosen : T.choose; pk.setAttribute('aria-pressed', cur.on); }

  const sheet = $('lbSheet');
  const pos = e => { const r = sheet.getBoundingClientRect(); const k = v => Math.max(0, Math.min(100, Math.round(v * 10) / 10)); return [k((e.clientX - r.left) / r.width * 100), k((e.clientY - r.top) / r.height * 100)]; };
  if (sheet) {
    sheet.addEventListener('pointerdown', e => {
      if (!cur || !canEdit(cur)) return;
      e.preventDefault();
      const [x, y] = pos(e);
      cur.undo = cur.undo || [];
      if (tool === 'point') {
        cur.p.push({x, y, t: ''}); cur.undo.push('p');
        drawMarks(); notes(); autoPick(cur); queueSave();
        const ins = $('lbNotes').querySelectorAll('input'); if (ins.length) ins[ins.length - 1].focus({preventScroll: false});
      } else {
        sheet.setPointerCapture(e.pointerId);
        drawing = [[x, y]]; cur.k.push(drawing); cur.undo.push('s'); drawMarks();
      }
    });
    sheet.addEventListener('pointermove', e => {
      if (!drawing) return;
      const q = pos(e), l = drawing[drawing.length - 1];
      if (Math.abs(q[0] - l[0]) + Math.abs(q[1] - l[1]) < .6) return;
      drawing.push(q); drawMarks();
    });
    const end = () => { if (drawing) { if (drawing.length < 2) { cur.k.pop(); cur.undo.pop(); } else { autoPick(cur); } drawing = null; drawMarks(); queueSave(); } };
    sheet.addEventListener('pointerup', end);
    sheet.addEventListener('pointercancel', end);
    sheet.addEventListener('contextmenu', e => e.preventDefault());
  }
  const setTool = t => { tool = t; $('toolPoint').setAttribute('aria-pressed', t === 'point'); $('toolDraw').setAttribute('aria-pressed', t === 'draw'); sheet.classList.toggle('draw', t === 'draw'); $('lbHint').textContent = t === 'point' ? T.hintPoint : T.hintDraw; };
  if (lb) {
    $('toolPoint').addEventListener('click', () => setTool('point'));
    $('toolDraw').addEventListener('click', () => setTool('draw'));
    $('toolUndo').addEventListener('click', () => {
      const u = (cur.undo || []).pop() || (cur.k.length ? 's' : 'p'); // nach dem Neuladen: zuerst Zeichnungen, dann Punkte
      if (u === 's') cur.k.pop(); else cur.p.pop();
      drawMarks(); notes(); queueSave();
    });
    $('lbClose').addEventListener('click', closeLb);
    const step = d => { flushSave(); const i = order.indexOf(cur); cur = order[(i + d + order.length) % order.length]; showLb(); };
    $('lbPrev').addEventListener('click', () => step(-1));
    $('lbNext').addEventListener('click', () => step(1));
    $('lbPick').addEventListener('click', () => { setPick(cur, !cur.on); showLbPick(); });
    document.addEventListener('keydown', e => {
      if (lb.hidden || e.target.tagName === 'INPUT') { if (!lb.hidden && e.key === 'Escape') e.target.blur(); return; }
      if (e.key === 'Escape') closeLb();
      if (e.key === 'ArrowLeft') step(-1);
      if (e.key === 'ArrowRight') step(1);
    });
    window.addEventListener('beforeunload', flushSave);
  }

  // ---- Übersicht und Abschicken ----
  const ov = $('agOv');
  function openOv() {
    flushSave();
    const list = picked();
    $('ovList').innerHTML = list.length ? list.map(p => {
      const s = setById.get(p.s);
      return '<div class="ag-ovrow"><img src="' + img(p.id, 't') + '" alt="" loading="lazy" style="aspect-ratio:' + p.r + '"><div><b>' + esc((s.day ? s.day + ' · ' : '') + s.name) + '</b><span class="ag-muted">' + esc(p.n) + (p.old ? ' · ' + esc(T.earlier) : '') + '</span>' +
        p.p.filter(q => (q.t || '').trim()).map((q, i) => '<div class="ag-ovnote">' + (i + 1) + '. ' + esc(q.t) + '</div>').join('') + (p.k.length ? '<div class="ag-ovnote ag-muted">+ ' + esc(T.sketch) + '</div>' : '') + '</div></div>';
    }).join('') : '<p class="ag-muted">' + esc(T.none) + '</p>';
    $('ovCount').textContent = nImg(list.length);
    $('ovPrice').textContent = price(list.length, true);
    $('ovSubmit').disabled = !list.length || AG.ro;
    ov.hidden = false; document.body.classList.add('ag-noscroll'); $('ovBack').focus();
  }
  if (ov) {
    $('agToOverview').addEventListener('click', openOv);
    $('ovBack').addEventListener('click', () => { ov.hidden = true; document.body.classList.remove('ag-noscroll'); });
    $('ovSubmit').addEventListener('click', async () => {
      if (!confirm(T.submitConfirm)) return;
      $('ovSubmit').disabled = true;
      const r = await api({do: 'submit'});
      if (r && r.ok) {
        ov.hidden = true;
        $('thText').textContent = nImg(r.n) + ' – ' + T.sel + '.';
        $('agThanks').hidden = false;
      } else $('ovSubmit').disabled = false;
    });
  }
})();
