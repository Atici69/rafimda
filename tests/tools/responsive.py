#!/usr/bin/env python3
"""Checks horizontal overflow and takes screenshots at 360/768/1366 px on the local install."""
import sys, json
from playwright.sync_api import sync_playwright

BASE = 'http://127.0.0.1:8089'
PAGES = ['/', '/ara?q=termos', '/urun/deneme-termos-500-ml', '/sepet', '/satici-ol', '/yardim', '/sayfa/gizlilik-ve-kvkk',
         '/hesabim/giris', '/satici-paneli/giris', '/yonetim/giris']
OUT = sys.argv[1] if len(sys.argv) > 1 else '/home/claude/shots'
res = []
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='__import__('os').environ.get('CHROME', 'chrome-headless-shell')', args=['--no-sandbox'])
    for w in (360, 768, 1366):
        ctx = b.new_context(viewport={'width': w, 'height': 900}, device_scale_factor=1, is_mobile=w < 500, has_touch=w < 500)
        pg = ctx.new_page()
        errors = []
        pg.on('pageerror', lambda e: errors.append(str(e)))
        for path in PAGES:
            errors.clear()
            r = pg.goto(BASE + path, wait_until='networkidle')
            m = pg.evaluate('''() => {
                const vw = document.documentElement.clientWidth;
                const sw = document.documentElement.scrollWidth;
                const wide = [...document.querySelectorAll('body *')].filter(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.right > vw + 1 && getComputedStyle(e).position !== 'fixed'; })
                    .slice(0, 5).map(e => e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.split(' ')[0] : '') + ' ' + Math.round(e.getBoundingClientRect().right));
                const small = [...document.querySelectorAll('a,button,input,select')].filter(e => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && (r.height < 24 || r.width < 24) && getComputedStyle(e).visibility !== 'hidden'; }).length;
                return {vw, sw, wide, small};
            }''')
            name = path.strip('/').replace('/', '_').replace('?', '_') or 'anasayfa'
            pg.screenshot(path=f'{OUT}/{w}-{name}.png', full_page=False)
            res.append({'w': w, 'path': path, 'status': r.status if r else 0, 'overflow': m['sw'] > m['vw'] + 1, 'sw': m['sw'], 'vw': m['vw'], 'wide': m['wide'], 'small_targets': m['small'], 'js_errors': list(errors)})
        ctx.close()
    b.close()
for x in res:
    flag = 'TAŞMA' if x['overflow'] else 'ok'
    print(f"{x['w']:>5} {x['path']:<32} {x['status']} {flag} sw={x['sw']} küçük-hedef={x['small_targets']} js-hata={len(x['js_errors'])} {x['wide'] if x['overflow'] else ''} {x['js_errors'][:1]}")
