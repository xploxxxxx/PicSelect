/* PicSelect 2.12 – Admin „Aufträge“: Vorschau-Ordner hochladen (im Browser verkleinert), fertige Bilder hochladen, Link kopieren, Titelbild-Ausschnitt */
(function () {
  const JB = window.JB;
  const $ = s => document.querySelector(s);
  const MAX = 2400;

  // ---- Link kopieren (zählt als „verschickt“) ----
  const cb = $('#copyLink');
  if (cb) cb.addEventListener('click', async () => {
    const link = cb.dataset.link;
    try { await navigator.clipboard.writeText(link); } catch (e) { prompt('Link kopieren:', link); }
    cb.textContent = 'Link kopiert ✓';
    setTimeout(() => { cb.textContent = 'Kundenlink kopieren'; }, 2500);
    const fd = new FormData(); fd.append('csrf', JB.csrf);
    fetch('admin.php?a=job_sent&id=' + JB.id, {method: 'POST', body: fd, credentials: 'same-origin'});
  });

  // ---- Titelbild: wichtigste Stelle antippen ----
  const ff = $('#focusForm');
  if (ff) {
    const box = ff.querySelector('.jb-focusimg');
    box.addEventListener('click', e => {
      const r = box.getBoundingClientRect();
      ff.x.value = Math.round((e.clientX - r.left) / r.width * 100);
      ff.y.value = Math.round((e.clientY - r.top) / r.height * 100);
      box.querySelector('i').style.left = ff.x.value + '%';
      box.querySelector('i').style.top = ff.y.value + '%';
      ff.submit();
    });
  }

  // ---- gemeinsam: Liste abarbeiten mit Fortschritt ----
  async function runQueue(list, statusEl, progEl, one) {
    const bar = progEl.querySelector('div');
    progEl.style.display = '';
    let done = 0, ok = 0, rep = 0, bad = [];
    for (const it of list) {
      statusEl.textContent = 'Lade hoch … ' + (done + 1) + ' von ' + list.length + ': ' + it.path;
      try {
        const r = await one(it, done);
        if (r.ok && !r.skipped) { ok++; if (r.replaced) rep++; }
        else if (!r.ok) bad.push(it.path + ' (' + (r.error || 'Fehler') + ')');
      } catch (e) { bad.push(it.path + ' (' + e.message + ')'); }
      done++;
      bar.style.width = Math.round(done / list.length * 100) + '%';
    }
    statusEl.innerHTML = '<b>' + ok + ' hochgeladen</b>' + (rep ? ', davon ' + rep + ' ersetzt' : '') + (bad.length ? '<br><span style="color:var(--bad)">Nicht geklappt: ' + bad.map(b => b.replace(/</g, '&lt;')).join(', ') + '</span>' : '') + ' – Seite wird neu geladen …';
    setTimeout(() => location.reload(), bad.length ? 6000 : 1200);
  }

  const byName = (a, b) => a.path.localeCompare(b.path, 'de', {numeric: true});
  const hidden = p => p.split('/').some(s => s.startsWith('.'));

  // Sterne aus dem XMP des Originals (vor dem Verkleinern, die Metadaten gehen beim Verkleinern verloren)
  async function rating(file) {
    try {
      const t = new TextDecoder('latin1').decode(await file.slice(0, 262144).arrayBuffer());
      const m = t.match(/xmp:Rating\s*=\s*["'](-?\d)["']/) || t.match(/<xmp:Rating>\s*(-?\d)\s*</);
      return m ? Math.max(0, Math.min(5, +m[1])) : 0;
    } catch (e) { return 0; }
  }

  async function shrink(file) {
    const bmp = await createImageBitmap(file);
    if (Math.max(bmp.width, bmp.height) <= MAX) { bmp.close && bmp.close(); return file; }
    const s = MAX / Math.max(bmp.width, bmp.height);
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
    const ctx = c.getContext('2d'); ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(bmp, 0, 0, c.width, c.height);
    bmp.close && bmp.close();
    return await new Promise((res, rej) => c.toBlob(b => b ? res(b) : rej(new Error('Verkleinern')), 'image/jpeg', 0.9));
  }

  // ---- Vorschau-Ordner ----
  async function previews(items) {
    const list = items.filter(it => !hidden(it.path) && /\.jpe?g$/i.test(it.path)).sort(byName);
    if (!list.length) { $('#jstatus').textContent = 'Keine JPG-Dateien gefunden.'; return; }
    const day = $('#jday').value.trim(), set = $('#jset').value.trim();
    await runQueue(list, $('#jstatus'), $('#jprog'), async (it, i) => {
      const fd = new FormData();
      fd.append('csrf', JB.csrf);
      fd.append('rel', it.path);
      fd.append('orig_name', it.f.name);
      fd.append('day', day);
      fd.append('set', set);
      fd.append('seq', String(i + 1));
      fd.append('rating', String(await rating(it.f)));
      fd.append('file', await shrink(it.f), it.f.name);
      const r = await fetch('admin.php?a=job_upload&id=' + JB.id, {method: 'POST', body: fd, credentials: 'same-origin'});
      return r.json().catch(() => ({ok: false, error: 'HTTP ' + r.status}));
    });
  }

  // ---- fertige Bilder (unverändert, volle Größe) ----
  async function finals(items) {
    const list = items.filter(it => !hidden(it.path)).sort(byName);
    if (!list.length) { $('#fstatus').textContent = 'Keine Dateien gefunden.'; return; }
    const CH = 16 * 1024 * 1024;
    await runQueue(list, $('#fstatus'), $('#fprog'), async it => {
      const cnt = Math.max(1, Math.ceil(it.f.size / CH));
      const upid = [...crypto.getRandomValues(new Uint8Array(8))].map(b => b.toString(16).padStart(2, '0')).join('');
      let res = {ok: false};
      for (let i = 0; i < cnt; i++) {
        const fd = new FormData();
        fd.append('csrf', JB.csrf);
        fd.append('orig_name', it.f.name);
        fd.append('upid', upid);
        fd.append('idx', String(i));
        fd.append('cnt', String(cnt));
        fd.append('file', it.f.slice(i * CH, (i + 1) * CH), it.f.name);
        const r = await fetch('admin.php?a=job_final_upload&id=' + JB.id, {method: 'POST', body: fd, credentials: 'same-origin'});
        res = await r.json().catch(() => ({ok: false, error: 'HTTP ' + r.status}));
        if (!res.ok || res.skipped) break;
      }
      return res;
    });
  }

  const fromInput = inp => [...inp.files].map(f => ({f, path: f.webkitRelativePath || f.name}));
  const wire = (dirId, pickId, filesId, dropId, fn) => {
    const d = $(dirId), p = $(pickId), f = $(filesId), z = $(dropId);
    if (!z) return;
    d.addEventListener('change', () => fn(fromInput(d)));
    p.addEventListener('click', () => f.click());
    f.addEventListener('change', () => fn(fromInput(f)));
    window.dropZone(z, fn);
  };
  wire('#jfiles', '#jpick', '#jfiles2', '#jdrop', previews);
  wire('#ffiles', '#fpick', '#ffiles2', '#fdrop', finals);
})();
