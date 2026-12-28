#!/usr/bin/env python3
"""Runs axe-core (WCAG 2.0/2.1/2.2 A+AA rules) on local pages. usage: a11y.py AXE_JS [CHROME]"""
import sys, json, collections
from playwright.sync_api import sync_playwright

axe = open(sys.argv[1]).read()
chrome = sys.argv[2] if len(sys.argv) > 2 else 'chrome-headless-shell'
BASE = 'http://127.0.0.1:8089'
PAGES = ['/', '/ara?q=termos', '/urun/deneme-termos-500-ml', '/sepet', '/satici-ol', '/yardim', '/hesabim/giris', '/hesabim/kayit', '/satici-paneli/giris', '/yonetim/giris']
tot = collections.Counter()
detail = collections.defaultdict(set)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
    for w in (360, 1366):
        pg = b.new_page(viewport={'width': w, 'height': 900})
        for path in PAGES:
            pg.goto(BASE + path, wait_until='networkidle')
            pg.add_script_tag(content=axe)
            r = pg.evaluate("() => axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})")
            for v in r['violations']:
                if v['impact'] in ('serious', 'critical'):
                    tot[(v['id'], v['impact'])] += len(v['nodes'])
                    for n in v['nodes'][:3]:
                        detail[v['id']].add(f"{w} {path} {n['target'][0]}")
        pg.close()
    b.close()
for (rid, imp), n in tot.most_common():
    print(f'{imp:9} {rid:28} {n}')
    for d in sorted(detail[rid])[:6]:
        print('          ', d)
print('toplam ciddi/kritik:', sum(tot.values()))
