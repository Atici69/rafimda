// Ürün aktarma merkezi (bağımlılık yok)
(() => {
  document.querySelectorAll('.fd-drop').forEach((box) => {
    const input = box.querySelector('input[type=file]');
    const label = box.querySelector('strong');
    const show = () => { if (input.files.length) label.textContent = input.files[0].name; };
    input.addEventListener('change', show);
    ['dragover', 'dragenter'].forEach((ev) => box.addEventListener(ev, (e) => { e.preventDefault(); box.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => box.addEventListener(ev, () => box.classList.remove('is-over')));
    box.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); } });
  });

  // uzun süren gönderimlerde düğme ne olduğunu söylesin, iki kez basılmasın
  document.querySelectorAll('form[data-busy]').forEach((f) => {
    f.addEventListener('submit', (e) => {
      const b = e.submitter;
      if (!b || b.classList.contains('is-busy')) return;
      setTimeout(() => { b.classList.add('is-busy'); b.textContent = b.dataset.busy || f.dataset.busy; }, 0);
    });
  });
  window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

  document.addEventListener('click', (e) => {
    const chip = e.target.closest('[data-pick]');
    if (chip) {
      const input = chip.closest('.fd-cat').querySelector('input');
      input.value = chip.dataset.pick;
      input.dispatchEvent(new Event('change'));
    }
    const copy = e.target.closest('[data-copy]');
    if (copy) {
      const input = copy.parentElement.querySelector('input');
      input.select();
      const done = () => { copy.textContent = 'Kopyalandı'; setTimeout(() => { copy.textContent = 'Kopyala'; }, 2000); };
      if (navigator.clipboard) navigator.clipboard.writeText(input.value).then(done, () => { document.execCommand('copy'); done(); });
      else { document.execCommand('copy'); done(); }
    }
  });

  const run = document.querySelector('[data-run-url]');
  if (run) {
    const token = document.querySelector('meta[name=csrf-token]').content;
    const set = (k, v) => { const el = run.querySelector('[data-r="' + k + '"]'); if (el) el.textContent = v; };
    let wait = 800;
    const tick = () => {
      fetch(run.dataset.runUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' }, body: '_csrf=' + encodeURIComponent(token) })
        .then((r) => { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(({ data: d }) => {
          wait = 1500;
          ['created', 'updated', 'unchanged', 'processed', 'total', 'images'].forEach((k) => set(k, d[k]));
          set('problem', d.skipped + d.errors);
          const bar = run.querySelector('[data-r=bar]');
          if (bar && d.total > 0) bar.style.width = Math.min(100, Math.floor((d.processed / d.total) * 100)) + '%';
          const live = d.status === 'queued' || d.status === 'running';
          if (run.dataset.live === '1' && !live) { location.reload(); return; }
          if (live || d.images > 0) setTimeout(tick, wait);
          else if (run.dataset.live !== '1') { const im = run.querySelector('[data-images]'); if (im) im.textContent = 'Görsel indirme tamamlandı.'; }
        })
        .catch(() => { wait = Math.min(20000, wait * 2); setTimeout(tick, wait); });
    };
    setTimeout(tick, 300);
  }
})();
