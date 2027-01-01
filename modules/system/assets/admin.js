// Rafımda yönetim paneli — küçük yardımcılar (bağımlılık yok)
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-toggle]');
  if (t) { document.querySelector(t.dataset.toggle)?.classList.toggle('is-open'); }
  // telefonda açık menü: dışına dokununca kapanır
  const side = document.getElementById('adm-side');
  if (!t && side?.classList.contains('is-open') && !e.target.closest('#adm-side')) { side.classList.remove('is-open'); }
  const c = e.target.closest('[data-confirm]');
  if (c && !window.confirm(c.dataset.confirm)) { e.preventDefault(); }
  const cp = e.target.closest('code.copy');
  if (cp && navigator.clipboard) { navigator.clipboard.writeText(cp.textContent.trim()); cp.title = 'Kopyalandı'; }
});

// Ürün formu: ad yazılınca adres (slug) önerisi
document.querySelectorAll('[data-slug-from]').forEach((slug) => {
  const src = document.querySelector(slug.dataset.slugFrom);
  if (!src) return;
  let touched = slug.value !== '';
  slug.addEventListener('input', () => { touched = true; });
  src.addEventListener('input', () => {
    if (touched) return;
    const map = { ç: 'c', ğ: 'g', ı: 'i', İ: 'i', ö: 'o', ş: 's', ü: 'u', Ç: 'c', Ğ: 'g', Ö: 'o', Ş: 's', Ü: 'u' };
    slug.value = src.value.replace(/[çğıİöşüÇĞÖŞÜ]/g, (m) => map[m]).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  });
});

// Toplu seçim kutuları
document.querySelectorAll('[data-check-all]').forEach((all) => {
  all.addEventListener('change', () => {
    document.querySelectorAll(all.dataset.checkAll).forEach((cb) => { cb.checked = all.checked; });
  });
});

// Telefonda tablolar alt alta kutulara dönüşür: her hücreye sütun adını yaz
document.querySelectorAll('.adm-content table').forEach((tb) => {
  const heads = [...tb.querySelectorAll('thead th')].map((th) => th.textContent.trim());
  if (!heads.length || tb.closest('form.map-form') || tb.classList.contains('no-stack')) return;
  tb.classList.add('is-stacked');
  tb.querySelectorAll('tbody tr').forEach((tr) => {
    [...tr.children].forEach((td, i) => { if (!td.hasAttribute('data-label')) td.setAttribute('data-label', heads[i] ?? ''); });
  });
});

// Özet kartlarında sayılar kısa bir sayma animasyonuyla gelir (hareket azaltma tercihine uyar)
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.querySelectorAll('.stat-value').forEach((el) => {
    const txt = el.textContent.trim();
    const m = txt.match(/^([\d.]+)(,\d+)?(.*)$/);            // 139.247,73 TL → 139247 + ",73" + " TL"
    if (!m) return;
    const target = parseInt(m[1].replace(/\./g, ''), 10);
    if (!isFinite(target) || target === 0) return;
    const dec = m[2] || '';
    const rest = m[3] || '';
    const fmt = new Intl.NumberFormat('tr-TR');
    const start = performance.now();
    const dur = Math.min(900, 400 + String(target).length * 80);
    function step(now) {
      const p = Math.min(1, (now - start) / dur);
      const v = Math.round(target * (1 - Math.pow(1 - p, 3)));
      el.textContent = fmt.format(v) + (p === 1 ? dec : '') + rest;
      if (p < 1) requestAnimationFrame(step); else el.textContent = txt;
    }
    requestAnimationFrame(step);
  });
})();

// Menü grupları: biri açılınca diğerleri kapanır
document.querySelectorAll('.adm-group').forEach((g) => {
  g.addEventListener('toggle', () => {
    if (!g.open) return;
    document.querySelectorAll('.adm-group[open]').forEach((o) => { if (o !== g) o.open = false; });
  });
});

// Erişilebilirlik: etiketi olmayan filtre kutuları ilk seçeneğin adıyla, satır seçim kutuları satır adıyla okunur
(function () {
  function label() {
    document.querySelectorAll('select:not([aria-label]):not([aria-labelledby])').forEach(function (s) {
      if (s.id && document.querySelector('label[for="' + s.id + '"]')) return;
      if (s.closest('label')) return;
      var first = s.options[0];
      if (first && first.text.trim()) s.setAttribute('aria-label', first.text.trim());
    });
    document.querySelectorAll('input[type=checkbox].row-check:not([aria-label])').forEach(function (c) {
      var row = c.closest('tr');
      var name = row ? (row.querySelector('a, strong, td:nth-child(2)') || {}).textContent : '';
      c.setAttribute('aria-label', 'Seç' + (name ? ': ' + name.trim().slice(0, 60) : ''));
    });
    // yana kayan tablolar klavyeyle de kaydırılabilsin
    document.querySelectorAll('.table-wrap, .card').forEach(function (el) {
      if (el.scrollWidth > el.clientWidth + 1 && !el.hasAttribute('tabindex')) { el.setAttribute('tabindex', '0'); el.setAttribute('role', 'region'); el.setAttribute('aria-label', 'Kaydırılabilir tablo'); }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', label); else label();
})();

// Panel araması (yönetim ve satıcı paneli): yazdıkça gruplu sonuç, Ctrl+K ya da / ile açılır, oklarla gezilir
document.querySelectorAll('[data-panel-search]').forEach((form) => {
  const input = form.querySelector('input[name="q"]');
  const drop = form.querySelector('.panel-search-drop');
  let timer = null; let seq = 0; let active = -1;
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const links = () => [...drop.querySelectorAll('a')];
  const mark = (i) => { const l = links(); l.forEach((a, k) => a.classList.toggle('is-active', k === i)); active = i; l[i]?.scrollIntoView({ block: 'nearest' }); };
  const close = () => { drop.hidden = true; active = -1; };
  const run = async () => {
    const q = input.value.trim();
    if (q.length < 2) { close(); return; }
    const my = ++seq;
    try {
      const res = await fetch(form.dataset.panelSearch + '?json=1&q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (my !== seq) return;
      drop.innerHTML = data.groups.length ? data.groups.map((g) => '<div class="psd-group"><div class="psd-title">' + esc(g.title) + '</div>'
        + g.items.map((it) => '<a href="' + esc(it.url) + '"><strong>' + esc(it.label) + '</strong>' + (it.note ? '<span>' + esc(it.note) + '</span>' : '') + '</a>').join('') + '</div>').join('')
        + '<a class="psd-all" href="' + esc(form.action + '?q=' + encodeURIComponent(q)) + '">Tüm sonuçlar</a>'
        : '<div class="psd-empty">Sonuç yok. Başka bir sözcük deneyin.</div>';
      drop.hidden = false; active = -1;
    } catch (e) { /* bağlantı yoksa form gönderimi çalışır */ }
  };
  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 180); });
  input.addEventListener('focus', () => { if (drop.innerHTML && input.value.trim().length >= 2) drop.hidden = false; });
  input.addEventListener('keydown', (e) => {
    const l = links();
    if (e.key === 'ArrowDown' && l.length) { e.preventDefault(); mark(Math.min(l.length - 1, active + 1)); }
    else if (e.key === 'ArrowUp' && l.length) { e.preventDefault(); mark(Math.max(0, active - 1)); }
    else if (e.key === 'Enter' && active >= 0 && l[active]) { e.preventDefault(); window.location.href = l[active].href; }
    else if (e.key === 'Escape') { close(); input.blur(); }
  });
  document.addEventListener('click', (e) => { if (!form.contains(e.target)) close(); });
  document.addEventListener('keydown', (e) => {
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '') || document.activeElement?.isContentEditable;
    if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !typing)) { e.preventDefault(); input.focus(); input.select(); }
  });
});

// Aramadan gelinen ayar kutusu: sayfada kaydırılır ve kısa süre vurgulanır (tarayıcının kendi çapa atlamasından sonra)
window.addEventListener('load', () => setTimeout(() => {
  const h = decodeURIComponent(window.location.hash || '');
  if (!h.startsWith('#ayar-')) return;
  const el = document.getElementById(h.slice(1));
  if (!el) return;
  el.closest('details')?.setAttribute('open', '');
  el.classList.add('is-found');
  el.scrollIntoView({ block: 'center' });
  el.querySelector('input,select,textarea')?.focus({ preventScroll: true });
  setTimeout(() => el.classList.remove('is-found'), 5000);
}, 60));
