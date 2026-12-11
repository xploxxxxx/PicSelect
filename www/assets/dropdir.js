// Ordner per Drag & Drop einlesen (auch Unterordner), mit relativem Pfad – für Safari, Chrome, Firefox
window.dropFiles = async function (dt) {
  const out = [];
  const readAll = r => new Promise(res => { const all = []; const step = () => r.readEntries(es => { if (!es.length) res(all); else { all.push(...es); step(); } }, () => res(all)); step(); });
  const walk = async e => {
    if (!e) return;
    if (e.isFile) { await new Promise(res => e.file(f => { out.push({f, path: e.fullPath.replace(/^\/+/, '')}); res(); }, res)); }
    else if (e.isDirectory) { for (const c of await readAll(e.createReader())) await walk(c); }
  };
  const items = dt.items ? [...dt.items].filter(i => i.kind === 'file') : [];
  const es = items.length && items[0].webkitGetAsEntry ? items.map(i => i.webkitGetAsEntry()).filter(Boolean) : [];
  if (es.length) { for (const e of es) await walk(e); }
  else for (const f of dt.files) out.push({f, path: f.webkitRelativePath || f.name});
  return out;
};
window.dropZone = function (el, onFiles) {
  ['dragenter', 'dragover'].forEach(t => el.addEventListener(t, e => { e.preventDefault(); el.classList.add('over'); }));
  ['dragleave', 'dragend'].forEach(t => el.addEventListener(t, () => el.classList.remove('over')));
  el.addEventListener('drop', async e => { e.preventDefault(); el.classList.remove('over'); onFiles(await window.dropFiles(e.dataTransfer)); });
};
