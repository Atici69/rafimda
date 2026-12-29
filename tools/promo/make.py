"""Rafımda tanıtım slider ve bannerları: çizim (SVG) + Poppins, Chrome ile PNG, sonra WebP.
Fotoğraf kullanılmaz (ücretsiz fotoğraf siteleri bu ortamdan erişilemiyor); bütün çizimler bu betikte üretilir.
Çıktı: modules/storefront/data/promo/*.webp
"""
import os, sys
from playwright.sync_api import sync_playwright
from PIL import Image

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
OUT = ROOT + '/modules/storefront/data/promo'
TMP = os.path.join(ROOT, 'storage', 'tmp', 'promo')
CH = os.environ.get('CHROME', 'chromium')
import base64
def _font(name):
    with open(ROOT + '/themes/rafimda/assets/fonts/' + name, 'rb') as fh:
        return 'data:font/woff2;base64,' + base64.b64encode(fh.read()).decode()
FONTS = ''.join(f"@font-face{{font-family:{fam};src:url('{_font(f'poppins-{wt}-latin-ext.woff2')}') format('woff2');unicode-range:U+0100-0130,U+0132-024F,U+1E00-1EFF,U+20A0-20B9,U+20BB-20CF}}"
                f"@font-face{{font-family:{fam};src:url('{_font(f'poppins-{wt}-latin.woff2')}') format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+2000-206F,U+20BA,U+20AC}}"
                for fam, wt in (('P7', 700), ('P6', 600), ('P5', 500)))
os.makedirs(OUT, exist_ok=True); os.makedirs(TMP, exist_ok=True)

NAVY, BLUE, SKY, ORANGE, AMBER, WHITE = '#0B1F3A', '#1557B0', '#4AA3E8', '#F37021', '#FFB347', '#FFFFFF'

# ---------------------------------------------------------------- çizimler (viewBox 0 0 400 400)
def box_mark(x=0, y=0, s=1.0):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <rect x="40" y="10" width="22" height="22" rx="4" fill="{ORANGE}" transform="rotate(-12 51 21)"/>
      <path d="M14 40 L30 34 L50 44 L34 52 Z" fill="{SKY}"/><path d="M86 40 L70 34 L50 44 L66 52 Z" fill="{SKY}"/>
      <path d="M22 46 L50 58 L78 46 V76 Q78 82 72 84 L50 92 L28 84 Q22 82 22 76 Z" fill="{NAVY}"/>
      <path d="M50 58 V92" stroke="#fff" stroke-width="2.5" opacity=".35"/></g>'''

def bag(x, y, s, c, h='#fff'):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <path d="M20 40 h80 l-8 90 h-64 z" fill="{c}"/><path d="M40 40 v-12 a20 20 0 0 1 40 0 v12" fill="none" stroke="{h}" stroke-width="7" stroke-linecap="round" opacity=".9"/>
      <circle cx="42" cy="56" r="5" fill="{h}" opacity=".9"/><circle cx="78" cy="56" r="5" fill="{h}" opacity=".9"/></g>'''

def parcel(x, y, s, c='#E8B27A', t='#C98A4B'):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <path d="M10 40 L60 20 L110 40 L60 60 Z" fill="#F2C998"/><path d="M10 40 L60 60 V120 L10 100 Z" fill="{c}"/>
      <path d="M110 40 L60 60 V120 L110 100 Z" fill="{t}"/><path d="M35 30 L85 50 V70 L75 66 V54 L25 34 Z" fill="#fff" opacity=".55"/></g>'''

def phone(x, y, s, screen):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <rect x="0" y="0" width="150" height="290" rx="26" fill="{NAVY}"/><rect x="10" y="22" width="130" height="246" rx="14" fill="#fff"/>
      <rect x="55" y="8" width="40" height="6" rx="3" fill="#2a3d5c"/>{screen}</g>'''

def shield(x, y, s):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <path d="M60 0 L115 20 V60 C115 95 92 118 60 130 C28 118 5 95 5 60 V20 Z" fill="{ORANGE}"/>
      <path d="M60 12 L103 28 V60 C103 88 85 107 60 117 Z" fill="#fff" opacity=".18"/>
      <path d="M33 64 L52 83 L89 44" fill="none" stroke="#fff" stroke-width="13" stroke-linecap="round" stroke-linejoin="round"/></g>'''

def store(x, y, s):
    stripes = ''.join(f'<rect x="{10+i*30}" y="40" width="30" height="34" fill="{ORANGE if i%2==0 else "#fff"}"/>' for i in range(8))
    scallops = ''.join(f'<path d="M{10+i*30} 74 a15 12 0 0 0 30 0 z" fill="{ORANGE if i%2==0 else "#fff"}"/>' for i in range(8))
    return f'''<g transform="translate({x} {y}) scale({s})">
      <rect x="20" y="70" width="220" height="150" rx="6" fill="#fff"/><rect x="0" y="20" width="260" height="26" rx="8" fill="{NAVY}"/>
      {stripes}{scallops}
      <rect x="40" y="110" width="80" height="110" rx="4" fill="{SKY}"/><rect x="140" y="110" width="80" height="60" rx="4" fill="#DDEBFA"/>
      <circle cx="108" cy="168" r="4" fill="#fff"/>{box_mark(150, 112, .55)}</g>'''

def avatar(x, y, r, c, skin='#F6C9A8'):
    return f'''<g><circle cx="{x}" cy="{y}" r="{r}" fill="{c}"/><circle cx="{x}" cy="{y-r*.18}" r="{r*.36}" fill="{skin}"/>
      <path d="M{x-r*.62} {y+r*.62} a{r*.62} {r*.5} 0 0 1 {r*1.24} 0 z" fill="{skin}"/></g>'''

def coin(x, y, r, label='₺'):
    return f'''<g><circle cx="{x}" cy="{y}" r="{r}" fill="{AMBER}"/><circle cx="{x}" cy="{y}" r="{r*.78}" fill="#FFC56E"/>
      <text x="{x}" y="{y+r*.36}" font-family="P7" font-size="{r}" text-anchor="middle" fill="#B5650A">{label}</text></g>'''

def offer_cards(x, y, s):
    rows = ''
    for i, (c, best) in enumerate([(SKY, False), (ORANGE, True), ('#7FC8A9', False)]):
        yy = i * 78
        rows += f'''<g transform="translate(0 {yy})"><rect width="300" height="64" rx="14" fill="#fff" {'stroke="'+ORANGE+'" stroke-width="4"' if best else ''}/>
          <circle cx="34" cy="32" r="18" fill="{c}"/><rect x="64" y="18" width="110" height="10" rx="5" fill="#C9D6E6"/><rect x="64" y="36" width="70" height="9" rx="4.5" fill="#E2EAF3"/>
          <rect x="200" y="20" width="76" height="24" rx="12" fill="{ORANGE if best else '#E8EEF6'}"/>
          {('<text x="238" y="37" font-family="P6" font-size="13" text-anchor="middle" fill="#fff">En uygun</text>') if best else ''}</g>'''
    return f'<g transform="translate({x} {y}) scale({s})">{rows}</g>'

def rafi(x, y, s):
    return f'''<g transform="translate({x} {y}) scale({s})">
      <path d="M20 10 h200 a20 20 0 0 1 20 20 v110 a20 20 0 0 1 -20 20 h-150 l-40 34 v-34 h-10 a20 20 0 0 1 -20 -20 v-110 a20 20 0 0 1 20 -20 z" fill="#fff"/>
      <rect x="60" y="48" width="120" height="78" rx="34" fill="{NAVY}"/><circle cx="96" cy="86" r="11" fill="{SKY}"/><circle cx="144" cy="86" r="11" fill="{SKY}"/>
      <path d="M104 108 q16 10 32 0" stroke="#fff" stroke-width="5" fill="none" stroke-linecap="round"/><rect x="114" y="30" width="12" height="20" rx="6" fill="{ORANGE}"/></g>'''

def megaphone(x, y, s):
    return f'''<g transform="translate({x} {y}) scale({s})"><path d="M10 50 L90 20 V120 L10 90 Z" fill="{ORANGE}"/><rect x="0" y="48" width="22" height="44" rx="6" fill="{NAVY}"/>
      <rect x="88" y="14" width="16" height="112" rx="8" fill="{NAVY}"/><path d="M30 92 L44 130 h18 l-12 -34" fill="{NAVY}"/>
      <path d="M122 50 q14 20 0 40" stroke="#fff" stroke-width="7" fill="none" stroke-linecap="round"/><path d="M138 36 q26 34 0 68" stroke="#fff" stroke-width="7" fill="none" stroke-linecap="round" opacity=".7"/></g>'''

def sparkle(x, y, r, c='#fff', o=.8):
    return f'<path d="M{x} {y-r} Q{x+r*.18} {y-r*.18} {x+r} {y} Q{x+r*.18} {y+r*.18} {x} {y+r} Q{x-r*.18} {y+r*.18} {x-r} {y} Q{x-r*.18} {y-r*.18} {x} {y-r} Z" fill="{c}" opacity="{o}"/>'

def blobs(w, h, c1, c2):
    return f'''<circle cx="{w*.78}" cy="{h*.5}" r="{h*.62}" fill="#fff" opacity=".10"/><circle cx="{w*.96}" cy="{h*.08}" r="{h*.26}" fill="#fff" opacity=".10"/>
      <circle cx="{w*.6}" cy="{h*1.04}" r="{h*.2}" fill="#fff" opacity=".08"/>'''

# ---------------------------------------------------------------- sahneler: (çizim svg 400x400)
SCENES = {
    'market': lambda: f'''{store(60, 90, 1.08)}{bag(250, 210, 1.0, ORANGE)}{bag(-10, 250, .8, SKY)}{parcel(285, 120, .7)}{sparkle(70, 70, 16)}{sparkle(350, 70, 10)}''',
    'seller': lambda: f'''{store(40, 70, 1.05)}{coin(330, 110, 30)}{coin(360, 170, 22)}{coin(300, 175, 18)}{parcel(250, 250, .8)}{sparkle(40, 60, 14)}''',
    'invite': lambda: f'''{avatar(110, 170, 70, SKY)}{avatar(290, 170, 70, ORANGE)}<path d="M180 170 h40" stroke="#fff" stroke-width="10" stroke-linecap="round"/>
        <circle cx="200" cy="170" r="22" fill="#fff"/><path d="M200 158 v24 M188 170 h24" stroke="{NAVY}" stroke-width="7" stroke-linecap="round"/>
        {coin(200, 300, 34, '%')}{coin(130, 310, 22)}{coin(272, 312, 22)}{sparkle(60, 70, 14)}{sparkle(350, 60, 12)}''',
    'secure': lambda: f'''{phone(110, 40, 1.05, f'<rect x="24" y="60" width="102" height="64" rx="10" fill="{NAVY}"/><rect x="34" y="72" width="20" height="14" rx="3" fill="{AMBER}"/><rect x="34" y="100" width="70" height="7" rx="3.5" fill="#fff" opacity=".6"/><rect x="24" y="150" width="102" height="10" rx="5" fill="#E2EAF3"/><rect x="24" y="170" width="70" height="10" rx="5" fill="#E2EAF3"/><rect x="24" y="210" width="102" height="30" rx="15" fill="{ORANGE}"/>')}
        {shield(240, 180, 1.05)}{sparkle(70, 90, 16)}{sparkle(350, 80, 10)}''',
    'offers': lambda: f'''{offer_cards(50, 90, 1.0)}{box_mark(270, 10, .9)}{sparkle(40, 60, 14)}{sparkle(370, 330, 12)}''',
    'cart': lambda: f'''<g transform="translate(60 110)"><path d="M0 20 h50 l36 150 h170 l34 -120 h-220" fill="none" stroke="#fff" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="110" cy="210" r="20" fill="#fff"/><circle cx="230" cy="210" r="20" fill="#fff"/></g>{parcel(140, 70, .9)}{bag(230, 60, .9, ORANGE)}{sparkle(60, 70, 16)}{sparkle(360, 300, 12)}''',
    'shop': lambda: f'''{store(70, 60, 1.0)}{parcel(20, 230, .75)}{parcel(110, 250, .6, '#F2C998', '#E0A564')}<g transform="translate(250 230)"><rect width="130" height="100" rx="12" fill="#fff"/>
        <rect x="14" y="16" width="102" height="10" rx="5" fill="{SKY}"/><rect x="14" y="36" width="80" height="8" rx="4" fill="#C9D6E6"/><rect x="14" y="52" width="90" height="8" rx="4" fill="#C9D6E6"/><rect x="14" y="68" width="60" height="8" rx="4" fill="#C9D6E6"/></g>''',
    'boost': lambda: f'''{megaphone(60, 120, 1.25)}<g transform="translate(250 90)"><rect width="120" height="150" rx="14" fill="#fff"/><rect x="12" y="12" width="96" height="72" rx="8" fill="{SKY}"/>
        {box_mark(28, 10, .7)}<rect x="12" y="96" width="80" height="9" rx="4.5" fill="#C9D6E6"/><rect x="12" y="114" width="54" height="12" rx="6" fill="{ORANGE}"/></g>{sparkle(240, 70, 14)}{sparkle(380, 280, 12)}''',
    'rafi': lambda: f'''{rafi(80, 80, 1.0)}{bag(270, 230, .8, ORANGE)}{sparkle(70, 60, 14)}{sparkle(360, 90, 10)}''',
}

def page(w, h, bg, scene, title, sub, button, mobile, light=False, tag=None):
    ink = NAVY if light else '#fff'
    subc = '#33475f' if light else 'rgba(255,255,255,.9)'
    if mobile:
        # 4:3, yazı üstte, çizim altta
        layout = f'''<div class="t" style="position:absolute;left:{w*.07}px;top:{h*.08}px;right:{w*.07}px">
            {('<div class="tag">'+tag+'</div>') if tag else ''}<h1 style="font-size:{h*.1}px">{title}</h1><p style="font-size:{h*.05}px">{sub}</p>
            {('<span class="btn" style="font-size:'+str(h*.046)+'px">'+button+'</span>') if button else ''}</div>
          <svg viewBox="0 0 400 400" style="position:absolute;right:{w*.02}px;bottom:-{h*.02}px;width:{h*.56}px;height:{h*.56}px">{scene}</svg>'''
    else:
        layout = f'''<div class="t" style="position:absolute;left:{w*.075}px;top:50%;transform:translateY(-50%);width:{w*.53}px">
            {('<div class="tag">'+tag+'</div>') if tag else ''}<h1 style="font-size:{h*.125}px">{title}</h1><p style="font-size:{h*.05}px">{sub}</p>
            {('<span class="btn" style="font-size:'+str(h*.042)+'px">'+button+'</span>') if button else ''}</div>
          <svg viewBox="0 0 400 400" style="position:absolute;right:{w*.07}px;top:50%;transform:translateY(-50%);width:{h*.9}px;height:{h*.9}px">{scene}</svg>'''
    return f'''<html><head><style>
      {FONTS}
      body{{margin:0}}.b{{width:{w}px;height:{h}px;position:relative;overflow:hidden;background:{bg}}}
      h1{{font-family:P7;color:{ink};line-height:1.08;margin:0 0 .35em;letter-spacing:-.01em}}
      p{{font-family:P5;color:{subc};margin:0 0 1.1em;line-height:1.35}}
      .btn{{display:inline-block;font-family:P6;background:{ORANGE if not light else NAVY};color:#fff;padding:.7em 1.5em;border-radius:999px;box-shadow:0 10px 24px rgba(0,0,0,.18)}}
      .tag{{display:inline-block;font-family:P6;font-size:{h*.032 if not mobile else h*.036}px;color:{ink};border:2px solid {ink};opacity:.85;border-radius:999px;padding:.2em .9em;margin-bottom:.8em}}
    </style></head><body><div class="b"><svg width="{w}" height="{h}" style="position:absolute;inset:0">{blobs(w, h, SKY if not light else '#BFE0FA', ORANGE if not light else '#FFD3B0')}</svg>
      {layout}</div></body></html>'''

G = {
    'navy': f'linear-gradient(120deg,{NAVY} 0%,#13305A 55%,{BLUE} 100%)',
    'orange': f'linear-gradient(120deg,#C2540A 0%,{ORANGE} 60%,{AMBER} 100%)',
    'blue': f'linear-gradient(120deg,{BLUE} 0%,{SKY} 100%)',
    'sky': 'linear-gradient(120deg,#EAF4FD 0%,#D4E9FB 100%)',
    'deep': f'linear-gradient(120deg,#081628 0%,{NAVY} 60%,#1B3F73 100%)',
}

# ad, konum, sahne, zemin, açık zemin mi, etiket, başlık, alt yazı, düğme
SLIDES = [
    ('hero-1-rafimda', 'hero', 'market', 'navy', False, None, 'Rafında yoksa,<br>Rafımda var!', 'Güvenilir mağazalar, tek sepet, tek ödeme', 'Alışverişe başla'),
    ('hero-2-satici-ol', 'hero', 'seller', 'orange', False, 'Satıcılar için', 'Satıcı ol, kazan', 'Mağaza açmak ücretsiz. Aidat yok, abonelik yok.', 'Hemen başvur'),
    ('hero-3-davet', 'hero', 'invite', 'blue', False, 'Davet et, kazan', 'Satıcı davet et,<br>ilk yıl %2 kazan', 'Davetinle gelen satıcıya ilk 12 ay %8 komisyon', 'Davet bağlantını al'),
    ('hero-4-guvenli', 'hero', 'secure', 'deep', False, None, 'Güvenli alışveriş', 'Kart bilgilerin Rafımda’da saklanmaz. Satıcıya ödeme, ürün sana teslim edildikten sonra yapılır.', 'Nasıl çalışır?'),
    ('hero-5-teklif', 'hero', 'offers', 'sky', True, None, 'Tek sayfada<br>en uygun teklif', 'Aynı ürünü satan mağazaları yan yana gör, sana uyanı seç.', 'Ürünleri keşfet'),
    ('band1-sepet', 'band1', 'cart', 'blue', False, None, 'Aradığını bul,<br>beklemeden sepete ekle', 'Farklı mağazaların ürünleri tek sepette, tek ödemeyle', 'Alışverişe başla'),
    ('band2-magaza', 'band2', 'shop', 'navy', False, 'Satıcılar için', 'Mağazanı bugün aç', 'Başvuru ücretsiz. Ürünlerini tek tek ya da Excel ile toplu yükle.', 'Satıcı ol'),
    ('band3-vitrin', 'band3', 'boost', 'orange', False, 'Satıcılar için', 'Ürünlerini vitrine çıkar', 'Ana sayfada ve kategori sayfalarında 15, 20 ya da 30 gün öne çık.', 'Satıcı ol'),
]
# kampanya bannerları: yazı sayfada (görselin üstünde) gösterilir, görsel yalnızca çizim ve zemin
BANNERS = [
    ('banner-1-satici-ol', 'seller', 'orange'), ('banner-2-guvenli', 'secure', 'deep'),
    ('banner-3-rafi', 'rafi', 'blue'), ('banner-4-davet', 'invite', 'navy'),
]

def banner_page(w, h, bg, scene):
    return f'''<html><head><style>body{{margin:0}}.b{{width:{w}px;height:{h}px;position:relative;overflow:hidden;background:{bg}}}</style></head>
      <body><div class="b"><svg width="{w}" height="{h}" style="position:absolute;inset:0">{blobs(w, h, SKY, ORANGE)}</svg>
      <svg viewBox="0 0 400 400" style="position:absolute;right:{w*.17}px;top:{h*.06}px;width:{h*.88}px;height:{h*.88}px">{scene}</svg></div></body></html>'''

def save(pg, name):
    png = f'{TMP}/{name}.png'
    pg.screenshot(path=png)
    Image.open(png).convert('RGB').save(f'{OUT}/{name}.webp', 'WEBP', quality=86, method=6)

with sync_playwright() as p:
    br = p.chromium.launch(executable_path=CH, args=['--no-sandbox'])
    for name, pos, scene, bg, light, tag, title, sub, btn in SLIDES:
        dw, dh = (1750, 750) if pos == 'hero' else (1750, 700)
        for mobile, (w, h) in ((False, (dw, dh)), (True, (1080, 810))):
            pg = br.new_page(viewport={'width': w, 'height': h})
            pg.set_content(page(w, h, G[bg], SCENES[scene](), title, sub, btn, mobile, light, tag))
            pg.wait_for_timeout(250)
            save(pg, name + ('-mobil' if mobile else ''))
            pg.close()
    for name, scene, bg in BANNERS:
        pg = br.new_page(viewport={'width': 1200, 'height': 520})
        pg.set_content(banner_page(1200, 520, G[bg], SCENES[scene]()))
        pg.wait_for_timeout(200)
        save(pg, name)
        pg.close()
    br.close()
print('ok', len(os.listdir(OUT)))
