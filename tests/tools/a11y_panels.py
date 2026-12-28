from playwright.sync_api import sync_playwright
import collections, sys
axe=open('/home/claude/chrome/package/axe.min.js').read()
tot=collections.Counter(); ex={}
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/home/claude/chrome/chrome-headless-shell-linux64/chrome-headless-shell',args=['--no-sandbox'])
    for login,email,pw,pages in [('/yonetim/giris','yonetici@rafimda.test','kurulum-deneme-sifresi-1',['/yonetim','/yonetim/siparisler','/yonetim/saticilar','/yonetim/urunler','/yonetim/komisyon','/yonetim/hakedisler']),
                                 ('/satici-paneli/giris','deneme-satici@rafimda.test','satici-deneme-sifre-1',['/satici-paneli','/satici-paneli/urunler','/satici-paneli/siparisler','/satici-paneli/finans','/satici-paneli/urunler/yeni'])]:
        for w in (360, 1366):
            pg=b.new_page(viewport={'width':w,'height':900})
            pg.goto('http://127.0.0.1:8089'+login); pg.fill('input[name=email]',email); pg.fill('input[name=password]',pw); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
            for path in pages:
                pg.goto('http://127.0.0.1:8089'+path,wait_until='networkidle'); pg.add_script_tag(content=axe)
                res=pg.evaluate("() => axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})")
                ov=pg.evaluate("() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1")
                if ov: tot['yana-tasma']+=1; ex.setdefault('yana-tasma',(w,path,'',''))
                for v in res['violations']:
                    if v['impact'] in ('serious','critical'):
                        tot[v['id']]+=len(v['nodes']); ex.setdefault(v['id'],(w,path,v['nodes'][0]['target'][0], v['nodes'][0]['any'][0]['data'] if v['nodes'][0]['any'] else ''))
            pg.close()
    b.close()
for k,n in tot.most_common(): print(k,n,ex[k])
print('toplam:', sum(tot.values()))
