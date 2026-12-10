/* PicSelect – Reihenfolge per Verschieben (Maus und Finger) oder mit ↑ ↓.
   Listen: [data-sort="packages|products|sets"], Einträge: [data-id], Griff: .dragh, Pfeile: .mv[data-dir].
   Nach jeder Änderung wird die Reihenfolge sofort gespeichert (admin.php?a=reorder). */
(function () {
  const save = list => {
    const fd = new FormData();
    fd.append('csrf', window.PS_CSRF || '');
    fd.append('type', list.dataset.sort);
    [...list.querySelectorAll(':scope > [data-id]')].forEach(el => fd.append('ids[]', el.dataset.id));
    fetch('admin.php?a=reorder', {method: 'POST', body: fd, credentials: 'same-origin'})
      .then(r => r.json()).then(j => { if (!j.ok) throw 0; flashSaved(list); })
      .catch(() => alert('Die Reihenfolge konnte nicht gespeichert werden. Bitte Seite neu laden.'));
  };
  const flashSaved = list => {
    let n = list.previousElementSibling && list.previousElementSibling.classList.contains('sortsaved') ? list.previousElementSibling : null;
    if (!n) { n = document.createElement('div'); n.className = 'sortsaved small'; list.before(n); }
    n.textContent = '✓ Reihenfolge gespeichert'; n.classList.add('on');
    clearTimeout(n._t); n._t = setTimeout(() => n.classList.remove('on'), 1600);
  };

  document.querySelectorAll('[data-sort]').forEach(list => {
    // ↑ ↓
    list.addEventListener('click', e => {
      const b = e.target.closest('.mv');
      if (!b || !list.contains(b)) return;
      e.preventDefault(); e.stopPropagation();
      const item = b.closest('[data-id]');
      if (+b.dataset.dir < 0 && item.previousElementSibling && item.previousElementSibling.dataset.id) item.previousElementSibling.before(item);
      else if (+b.dataset.dir > 0 && item.nextElementSibling && item.nextElementSibling.dataset.id) item.nextElementSibling.after(item);
      else return;
      save(list);
    });
    // Ziehen am Griff (Pointer-Ereignisse: Maus, Finger, Stift)
    list.addEventListener('pointerdown', e => {
      const h = e.target.closest('.dragh');
      if (!h || !list.contains(h)) return;
      const item = h.closest('[data-id]');
      if (!item || item.parentElement !== list) return;
      e.preventDefault();
      // am Dokument mithören: beim Umsortieren wandert der Griff im DOM, eine Zeiger-Bindung an ihn ginge verloren
      item.classList.add('dragging');
      const start = [...list.children].indexOf(item);
      const move = ev => {
        const others = [...list.querySelectorAll(':scope > [data-id]')].filter(x => x !== item);
        const after = others.find(o => { const r = o.getBoundingClientRect(); return ev.clientY < r.top + r.height / 2; });
        if (after) { if (item.nextElementSibling !== after) after.before(item); } else if (list.lastElementChild !== item) list.append(item);
        // am Rand des Fensters mitscrollen
        if (ev.clientY < 70) window.scrollBy(0, -12); else if (ev.clientY > innerHeight - 70) window.scrollBy(0, 12);
      };
      const up = () => {
        document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); document.removeEventListener('pointercancel', up);
        item.classList.remove('dragging');
        if ([...list.children].indexOf(item) !== start) save(list);
      };
      document.addEventListener('pointermove', move); document.addEventListener('pointerup', up); document.addEventListener('pointercancel', up);
    });
  });
  // Ein Klick auf den Griff soll ein <details> nicht auf- oder zuklappen
  document.addEventListener('click', e => { if (e.target.closest('summary .dragh')) e.preventDefault(); });
})();
