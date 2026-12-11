/* PicSelect – Foto-Import mit QR-Erkennung (läuft komplett im Browser) */
(function () {
  const KF = window.KF;
  const $ = s => document.querySelector(s);
  const status = $('#status'), prog = $('#prog'), bar = prog.querySelector('div');
  const segBox = $('#segments'), upBox = $('#uploadBox'), summary = $('#summary'), upBtn = $('#uploadBtn');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  // Kantenlängen für die QR-Suche, der Reihe nach. Bei großen Bildern stört das Druckraster der Karte,
  // deshalb zuerst klein (800 px fand im Test alle Karten), danach weitere Größen als Rückfall.
  // Die Funde aller Größen werden zusammengezählt. Bei 800 und 600 px wird zusätzlich jede Bildhälfte einzeln
  // durchsucht: so findet die Erkennung auch zwei Karten nebeneinander (Geschwister).
  const DETECT_SIZES = [800, 1100, 600, 1400];
  const TILE_SIZES = [800, 600];
  const UPLOAD_MAX = 2000;   // Kantenlänge der hochgeladenen Bilder
  const THUMB = 160;
  let segments = [];
  let busy = false;

  let detector = null;
  if ('BarcodeDetector' in window) {
    try { detector = new BarcodeDetector({formats: ['qr_code']}); } catch (e) { detector = null; }
  }

  function setProgress(done, total) {
    prog.style.display = '';
    bar.style.width = (total ? Math.round(done / total * 100) : 0) + '%';
  }

  function parseQR(text) {
    if (!text) return null;
    const t = text.trim();
    if (/PICSELECT:PAUSE/i.test(t)) return {kind: 'pause'};
    let m = t.match(/PICSELECT:G:([A-Z2-9]{8})/i);
    if (m) {
      const code = m[1].toUpperCase(), g = KF.map.groups[code];
      return g ? {kind: 'group', target: 'group:' + g.id, label: 'Gruppe ' + g.name, code}
               : {kind: 'unknown', label: 'Unbekannte Gruppenkarte ' + code, code};
    }
    m = t.match(/(?:[?&]c=|PICSELECT:C:)([A-Z2-9]{8})/i);
    if (m) {
      const code = m[1].toUpperCase(), c = KF.map.children[code];
      if (c) return {kind: 'child', target: 'child:' + c.id, label: c.name + (c.group ? ' (' + c.group + ')' : ''), code};
      if (KF.foreign[code]) return {kind: 'unknown', label: 'Karte aus anderem Kindergarten: ' + KF.foreign[code], code};
      return {kind: 'unknown', label: 'Unbekannter Code ' + code, code};
    }
    return {kind: 'unknown', label: 'Fremder QR-Code: ' + t.slice(0, 40)};
  }

  function drawScaled(bmp, max) {
    const s = Math.min(1, max / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(bmp.width * s));
    c.height = Math.max(1, Math.round(bmp.height * s));
    const ctx = c.getContext('2d', {willReadFrequently: true});
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(bmp, 0, 0, c.width, c.height);
    return c;
  }

  // Alle QR-Codes im Bild (Geschwister halten mehrere Karten in die Kamera)
  async function detectQR(canvas, withTiles) {
    if (detector) {
      try {
        const r = await detector.detect(canvas);
        if (r && r.length) return [...new Set(r.map(x => x.rawValue).filter(Boolean))];
      } catch (e) { /* Fallback */ }
    }
    // jsQR findet nur einen Code und verwirrt sich bei mehreren Karten im Bild:
    // gefundenen Code übermalen und weitersuchen, dazu linke/rechte und obere/untere Hälfte einzeln
    const found = [];
    const scan = cv => {
      const ctx = cv.getContext('2d', {willReadFrequently: true});
      for (let i = 0; i < 4; i++) {
        const data = ctx.getImageData(0, 0, cv.width, cv.height);
        const res = jsQR(data.data, data.width, data.height, {inversionAttempts: 'dontInvert'});
        if (!res) break;
        if (!found.includes(res.data)) found.push(res.data);
        const L = res.location, pts = [L.topLeftCorner, L.topRightCorner, L.bottomRightCorner, L.bottomLeftCorner];
        const cx = pts.reduce((a, p) => a + p.x, 0) / 4, cy = pts.reduce((a, p) => a + p.y, 0) / 4;
        ctx.fillStyle = '#fff';
        ctx.beginPath();
        pts.forEach((p, k) => { const x = cx + (p.x - cx) * 1.3, y = cy + (p.y - cy) * 1.3; k ? ctx.lineTo(x, y) : ctx.moveTo(x, y); });
        ctx.closePath(); ctx.fill();
      }
    };
    const part = (x, y, w, h) => {
      const c = document.createElement('canvas'); c.width = w; c.height = h;
      c.getContext('2d', {willReadFrequently: true}).drawImage(canvas, x, y, w, h, 0, 0, w, h);
      return c;
    };
    const W = canvas.width, H = canvas.height, ow = Math.round(W * 0.6), oh = Math.round(H * 0.6);
    const tiles = withTiles ? [part(0, 0, ow, H), part(W - ow, 0, ow, H), part(0, 0, W, oh), part(0, H - oh, W, oh)] : [];
    scan(canvas);
    tiles.forEach(scan);
    return found;
  }

  // Mehrere Codes auf einem Bild: Geschwister (alle Kinderkarten) oder unklar
  function parseCodes(codes) {
    if (!codes || !codes.length) return null;
    if (codes.length === 1) return parseQR(codes[0]);
    const all = codes.map(parseQR);
    const kids = all.filter(q => q.kind === 'child');
    const other = all.filter(q => q.kind !== 'child' && !(q.kind === 'unknown' && /^Fremder/.test(q.label)));
    if (kids.length && !other.length) {
      const uniq = [...new Map(kids.map(k => [k.target, k])).values()];
      if (uniq.length === 1) return uniq[0];
      return {kind: 'child', target: 'child:' + uniq.map(k => k.target.split(':')[1]).join('+'), label: 'Geschwister: ' + uniq.map(k => k.label).join(' + ')};
    }
    if (!kids.length && other.length === 1) return other[0];
    if (!kids.length && !other.length) return all[0];
    return {kind: 'unknown', label: 'Mehrere Karten auf einem Bild, die nicht zusammenpassen – bitte Ziel wählen'};
  }

  const childOf = target => Object.values(KF.map.children).find(c => 'child:' + c.id === target);
  function targetLabel(target) {
    if (!target.includes('+')) return '';
    return 'Geschwister: ' + target.split(':')[1].split('+').map(id => { const c = childOf('child:' + id); return c ? c.name : '?'; }).join(' + ');
  }

  async function analyse(file) {
    const bmp = await createImageBitmap(file);
    try {
      const qr = [];
      let t = null;
      for (const size of DETECT_SIZES) {
        if (size > Math.max(bmp.width, bmp.height) * 1.2 && size !== DETECT_SIZES[0]) continue; // größer als das Bild bringt nichts
        const c = drawScaled(bmp, size);
        if (!t) t = drawScaled(c, THUMB); // Vorschau vor dem Übermalen
        for (const code of await detectQR(c, TILE_SIZES.includes(size))) if (!qr.includes(code)) qr.push(code);
      }
      return {qr, thumb: t.toDataURL('image/jpeg', 0.7)};
    } finally {
      bmp.close && bmp.close();
    }
  }

  function natural(a, b) { return a.localeCompare(b, undefined, {numeric: true, sensitivity: 'base'}); }

  async function handleFiles(list) {
    if (busy) return;
    let files = [...list].filter(f => /\.jpe?g$/i.test(f.name) && !f.name.startsWith('._'));
    if (!files.length) { status.innerHTML = '<div class="flash flash-err">Keine JPG-Dateien gefunden.</div>'; return; }
    if ($('#sort').value === 'date') files.sort((a, b) => a.lastModified - b.lastModified || natural(a.name, b.name));
    else files.sort((a, b) => natural(a.webkitRelativePath || a.name, b.webkitRelativePath || b.name));

    busy = true;
    segBox.innerHTML = ''; upBox.style.display = 'none';
    segments = [{card: null, kind: 'start', target: '', label: 'Vor der ersten Karte', files: []}];
    const t0 = Date.now();
    for (let i = 0; i < files.length; i++) {
      const f = files[i];
      status.textContent = `Analysiere ${i + 1} von ${files.length}: ${f.name}` + (detector ? '' : ' (jsQR)');
      setProgress(i, files.length);
      let r;
      try { r = await analyse(f); }
      catch (e) { r = {qr: null, thumb: '', error: true}; }
      const q = parseCodes(r.qr);
      if (q) {
        const seg = {card: {name: f.name, thumb: r.thumb}, kind: q.kind, target: q.target || '', label: q.kind === 'pause' ? 'PAUSE – nicht zuordnen' : q.label, files: []};
        // zwei Kinderkarten direkt hintereinander: vielleicht Geschwister – nachfragen, nichts automatisch
        const prev = segments[segments.length - 1];
        if (q.kind === 'child' && !seg.target.includes('+') && prev && prev.kind === 'child' && !prev.files.length && !prev.target.includes('+') && prev.target !== seg.target) {
          seg.sib = 'child:' + prev.target.split(':')[1] + '+' + seg.target.split(':')[1];
          prev.sibNext = true;
        }
        segments.push(seg);
      } else {
        segments[segments.length - 1].files.push({file: f, thumb: r.thumb, seq: i, error: r.error});
      }
    }
    setProgress(1, 1);
    const secs = Math.round((Date.now() - t0) / 1000);
    const cards = segments.length - 1;
    status.innerHTML = `<b>${files.length}</b> Bilder analysiert in ${secs} s · <b>${cards}</b> Karten erkannt. Bitte Zuordnung prüfen und dann hochladen.`;
    if (!segments[0].files.length) segments.shift();
    render();
    busy = false;
  }

  function render() {
    let html = '';
    const seen = new Set();
    segments.forEach((s, idx) => {
      if (s.target) seen.add(s.target);
      const tcw = s.target.startsWith('child:') ? Object.values(KF.map.children).find(c => 'child:' + c.id === s.target) : null;
      const sibOpen = s.sib && s.target !== s.sib;
      const warn = (!s.target && s.files.length) || s.kind === 'unknown' || (s.target && !s.files.length && !s.sibNext) || (tcw && tcw.nosolo && s.files.length) || sibOpen;
      let note = '';
      if (s.kind === 'start' && s.files.length) note = 'Bilder vor der ersten Karte – werden nicht hochgeladen, außer du wählst ein Ziel.';
      if (s.kind === 'unknown') note = 'Karte gehört nicht zu diesem Kindergarten. Ziel wählen oder überspringen.';
      if (s.target && !s.files.length) note = 'Karte erkannt, aber keine Bilder danach.';
      const tc = s.target.startsWith('child:') ? Object.values(KF.map.children).find(c => 'child:' + c.id === s.target) : null;
      if (tc && tc.nosolo && s.files.length) note = 'Für dieses Kind sind keine Einzelfotos vorgesehen (Gruppenbild oder keine Bestellung). Trotzdem hochladen?';
      if (s.sibNext && !s.files.length) note = 'Direkt danach kommt eine weitere Kinderkarte.';
      if (sibOpen) note = 'Geschwisterfoto? Zwei Kinderkarten direkt hintereinander. Die Fotos gehen sonst nur an dieses Kind.';
      const extra = [...new Set([s.target.includes('+') ? s.target : '', s.sib || ''].filter(Boolean))]
        .map(v => `<option value="${esc(v)}">${esc(targetLabel(v))}</option>`).join('');
      const strip = s.files.slice(0, 12).map(f => `<img src="${f.thumb}" title="${esc(f.file.name)}">`).join('');
      html += `<div class="seg${warn ? ' warn' : ''}" data-idx="${idx}">
        ${s.card ? `<img class="card-img" src="${s.card.thumb}" title="${esc(s.card.name)}">` : '<div class="card-img"></div>'}
        <div><b>${esc(s.label)}</b> <span class="muted small">· ${s.files.length} Bilder${s.card ? ' · Karte: ' + esc(s.card.name) : ''}</span>
          ${note ? `<div class="small" style="color:var(--warn)">${esc(note)}</div>` : ''}
          <div class="strip" style="margin-top:6px">${strip}${s.files.length > 12 ? `<span class="small muted" style="align-self:center">+${s.files.length - 12}</span>` : ''}</div></div>
        <div><select class="tsel"><option value="">— nicht hochladen —</option>${extra}${KF.targets}</select>
          ${sibOpen ? '<button type="button" class="btn small sibbtn" style="margin-top:6px">Beiden Kindern zuordnen</button>' : ''}</div>
      </div>`;
    });
    segBox.innerHTML = '<div class="card"><h2 style="margin-top:0">Zuordnung prüfen</h2>' + html + '</div>';
    segBox.querySelectorAll('.seg').forEach(el => {
      const s = segments[+el.dataset.idx];
      const sel = el.querySelector('.tsel');
      sel.value = s.target;
      sel.addEventListener('change', () => { s.target = sel.value; render(); });
      const sb = el.querySelector('.sibbtn');
      if (sb) sb.addEventListener('click', () => { s.target = s.sib; s.label = targetLabel(s.sib); render(); });
    });
    renderSummary();
    upBox.style.display = '';
  }

  function renderSummary() {
    const targets = new Set(segments.filter(s => s.target && s.files.length)
      .flatMap(s => { const [type, ids] = s.target.split(':'); return ids.split('+').map(id => type + ':' + id); }));
    const n = segments.reduce((a, s) => a + (s.target ? s.files.length : 0), 0);
    const skipped = segments.reduce((a, s) => a + (s.target ? 0 : s.files.length), 0);
    const missing = Object.values(KF.map.children).filter(c => !c.nosolo && !targets.has('child:' + c.id)); // „nur Gruppenfoto“ zählt nicht als fehlend
    summary.innerHTML = `<p><b>${n}</b> Bilder werden hochgeladen (${targets.size} Ziele)` +
      (skipped ? `, <b>${skipped}</b> werden übersprungen` : '') + '.</p>' +
      (missing.length ? `<p class="small" style="color:var(--warn)"><b>${missing.length} Kinder ohne Fotos in diesem Import:</b> ${missing.slice(0, 60).map(c => esc(c.name)).join(', ')}${missing.length > 60 ? ' …' : ''}</p>` : '<p class="small" style="color:var(--ok)">Alle Kinder haben Fotos.</p>') +
      '<p class="small muted">Schon hochgeladene Dateien (gleicher Name, gleiches Kind) werden automatisch übersprungen – ein erneuter Import ist also gefahrlos.</p>';
  }

  async function resizeForUpload(file) {
    const bmp = await createImageBitmap(file);
    try {
      const c = drawScaled(bmp, UPLOAD_MAX);
      return await new Promise((res, rej) => c.toBlob(b => b ? res(b) : rej(new Error('toBlob')), 'image/jpeg', 0.9));
    } finally { bmp.close && bmp.close(); }
  }

  async function uploadOne(job) {
    const blob = await resizeForUpload(job.file);
    const fd = new FormData();
    fd.append('csrf', KF.csrf);
    fd.append('target', job.target);
    fd.append('orig_name', job.file.name);
    fd.append('seq', job.seq);
    fd.append('file', blob, job.file.name);
    for (let attempt = 0; attempt < 3; attempt++) {
      try {
        const r = await fetch('admin.php?a=upload&id=' + KF.kgId, {method: 'POST', body: fd, credentials: 'same-origin'});
        const j = await r.json().catch(() => ({error: 'HTTP ' + r.status}));
        if (r.ok && j.ok) return j;
        if (r.status < 500) throw new Error(j.error || ('HTTP ' + r.status));
      } catch (e) {
        if (attempt === 2) throw e;
      }
      await new Promise(r => setTimeout(r, 1000 * (attempt + 1)));
    }
  }

  upBtn.addEventListener('click', async () => {
    if (busy) return;
    const jobs = [];
    segments.forEach(s => { if (s.target) s.files.forEach(f => jobs.push({file: f.file, seq: f.seq, target: s.target})); });
    if (!jobs.length) { alert('Nichts zum Hochladen ausgewählt.'); return; }
    busy = true; upBtn.disabled = true;
    let done = 0, skipped = 0;
    const errors = [];
    let next = 0;
    const worker = async () => {
      while (next < jobs.length) {
        const job = jobs[next++];
        try { const r = await uploadOne(job); if (r.skipped) skipped++; }
        catch (e) { errors.push(job.file.name + ': ' + e.message); }
        done++;
        setProgress(done, jobs.length);
        status.textContent = `Lade hoch: ${done} von ${jobs.length}`;
      }
    };
    await Promise.all([worker(), worker(), worker()]);
    busy = false; upBtn.disabled = false;
    status.innerHTML = `<div class="flash ${errors.length ? 'flash-warn' : 'flash-ok'}"><b>Fertig.</b> ${done - errors.length - skipped} neu hochgeladen` +
      (skipped ? `, ${skipped} waren schon vorhanden` : '') + (errors.length ? `, <b>${errors.length} Fehler</b> (nochmal auf „Hochladen“ klicken):<br>${errors.slice(0, 20).map(esc).join('<br>')}` : '') +
      ` · <a href="admin.php?a=kg&tab=photos&id=${KF.kgId}">Fotos ansehen →</a></div>`;
    window.scrollTo({top: 0, behavior: 'smooth'});
  });

  $('#files').addEventListener('change', e => handleFiles(e.target.files));
  $('#files2').addEventListener('change', e => handleFiles(e.target.files));
  $('#pickFiles').addEventListener('click', () => $('#files2').click());
  if (window.dropZone && $('#impDrop')) window.dropZone($('#impDrop'), list => handleFiles(list.map(x => x.f)));
})();
