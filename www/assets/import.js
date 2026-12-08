/* PicSelect – Foto-Import mit QR-Erkennung (läuft komplett im Browser) */
(function () {
  const KF = window.KF;
  const $ = s => document.querySelector(s);
  const status = $('#status'), prog = $('#prog'), bar = prog.querySelector('div');
  const segBox = $('#segments'), upBox = $('#uploadBox'), summary = $('#summary'), upBtn = $('#uploadBtn');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  // Kantenlängen für die QR-Suche, der Reihe nach. Bei großen Bildern stört das Druckraster der Karte,
  // deshalb zuerst klein (800 px fand im Test alle Karten), danach weitere Größen als Rückfall.
  const DETECT_SIZES = [800, 1100, 600, 1400];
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

  async function detectQR(canvas) {
    if (detector) {
      try {
        const r = await detector.detect(canvas);
        if (r && r.length) return r[0].rawValue;
      } catch (e) { /* Fallback */ }
    }
    const ctx = canvas.getContext('2d', {willReadFrequently: true});
    const data = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const res = jsQR(data.data, data.width, data.height, {inversionAttempts: 'dontInvert'});
    return res ? res.data : null;
  }

  async function analyse(file) {
    const bmp = await createImageBitmap(file);
    try {
      let qr = null, c = null;
      for (const size of DETECT_SIZES) {
        c = drawScaled(bmp, size);
        qr = await detectQR(c);
        if (qr) break;
      }
      const t = drawScaled(c, THUMB);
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
      const q = parseQR(r.qr);
      if (q) {
        segments.push({card: {name: f.name, thumb: r.thumb}, kind: q.kind, target: q.target || '', label: q.kind === 'pause' ? 'PAUSE – nicht zuordnen' : q.label, files: []});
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
      const warn = (!s.target && s.files.length) || s.kind === 'unknown' || (s.target && !s.files.length) || (tcw && tcw.nosolo && s.files.length);
      let note = '';
      if (s.kind === 'start' && s.files.length) note = 'Bilder vor der ersten Karte – werden nicht hochgeladen, außer du wählst ein Ziel.';
      if (s.kind === 'unknown') note = 'Karte gehört nicht zu diesem Kindergarten. Ziel wählen oder überspringen.';
      if (s.target && !s.files.length) note = 'Karte erkannt, aber keine Bilder danach.';
      const tc = s.target.startsWith('child:') ? Object.values(KF.map.children).find(c => 'child:' + c.id === s.target) : null;
      if (tc && tc.nosolo && s.files.length) note = 'Für dieses Kind sind keine Einzelfotos vorgesehen (Gruppenbild oder keine Bestellung). Trotzdem hochladen?';
      const strip = s.files.slice(0, 12).map(f => `<img src="${f.thumb}" title="${esc(f.file.name)}">`).join('');
      html += `<div class="seg${warn ? ' warn' : ''}" data-idx="${idx}">
        ${s.card ? `<img class="card-img" src="${s.card.thumb}" title="${esc(s.card.name)}">` : '<div class="card-img"></div>'}
        <div><b>${esc(s.label)}</b> <span class="muted small">· ${s.files.length} Bilder${s.card ? ' · Karte: ' + esc(s.card.name) : ''}</span>
          ${note ? `<div class="small" style="color:var(--warn)">${esc(note)}</div>` : ''}
          <div class="strip" style="margin-top:6px">${strip}${s.files.length > 12 ? `<span class="small muted" style="align-self:center">+${s.files.length - 12}</span>` : ''}</div></div>
        <div><select class="tsel"><option value="">— nicht hochladen —</option>${KF.targets}</select></div>
      </div>`;
    });
    segBox.innerHTML = '<div class="card"><h2 style="margin-top:0">Zuordnung prüfen</h2>' + html + '</div>';
    segBox.querySelectorAll('.seg').forEach(el => {
      const s = segments[+el.dataset.idx];
      const sel = el.querySelector('.tsel');
      sel.value = s.target;
      sel.addEventListener('change', () => { s.target = sel.value; render(); });
    });
    renderSummary();
    upBox.style.display = '';
  }

  function renderSummary() {
    const targets = new Set(segments.filter(s => s.target && s.files.length).map(s => s.target));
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
})();
