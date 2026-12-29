#!/usr/bin/env python3
"""Telefonda (390 px) küçük dokunma alanlarını listeler: görünür bağlantı, düğme ve form öğeleri 44 px'ten küçükse."""
import sys
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8089'
PAGES = sys.argv[2:] or ['/', '/urunler', '/urun/deneme-termos-500-ml', '/sepet', '/satici-ol', '/hesabim/giris']
JS = """() => [...document.querySelectorAll('a[href],button,input:not([type=hidden]),select,summary,[role=tab]')]
 .filter(e => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && !e.closest('footer,.cookie-bar,.content,.page-box .content,p'); })
 .map(e => { const r = e.getBoundingClientRect(); return [e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.split(' ')[0] : ''), (e.innerText || e.getAttribute('aria-label') || e.name || '').trim().slice(0, 30), Math.round(r.width), Math.round(r.height)]; })
 .filter(x => x[2] < 44 && x[3] < 44)"""
with sync_playwright() as p:
    b = p.chromium.launch(executable_path=sys.argv[1], args=['--no-sandbox'])
    pg = b.new_page(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True)
    for path in PAGES:
        pg.goto(BASE + path, wait_until='networkidle')
        small = pg.evaluate(JS)
        print(path, len(small))
        for s in small[:12]:
            print('   ', s)
    b.close()
