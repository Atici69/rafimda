#!/usr/bin/env python3
"""Logs in to a local Rafımda install and GETs every same-site link under a prefix; reports non-200s.
usage: crawl.py BASE LOGIN_PATH EMAIL PASSWORD PREFIX [MAX]"""
import sys, re, http.cookiejar, urllib.request, urllib.parse, html

base, login, email, pw, prefix = sys.argv[1:6]
limit = int(sys.argv[6]) if len(sys.argv) > 6 else 400
cj = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj), urllib.request.ProxyHandler({}))

class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None

def get(url, data=None):
    try:
        r = op.open(urllib.request.Request(url, data=data), timeout=60)
        return r.status, r.read().decode('utf-8', 'replace'), r.geturl()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), url

s, body, _ = get(base + login)
csrf = re.search(r'name="_csrf" value="([^"]+)"', body).group(1)
s, body, final = get(base + login, urllib.parse.urlencode({'_csrf': csrf, 'email': email, 'password': pw}).encode())
print('giriş:', s, final)

seen, queue, bad = set(), [base + prefix], []
while queue and len(seen) < limit:
    u = queue.pop(0)
    if u in seen:
        continue
    seen.add(u)
    s, body, final = get(u)
    if s != 200:
        bad.append((s, u))
    if not final.startswith(base + prefix):
        continue
    for h in re.findall(r'href="([^"#]+)"', body):
        h = html.unescape(h)
        if h.startswith('/'):
            h = base + h
        if not h.startswith(base + prefix):
            continue
        if re.search(r'(cikis|logout|sil|delete|indir|export|disa-aktar|\.xlsx|\.csv|\.pdf|etiket)', h):
            continue
        h = h.split('#')[0]
        if h not in seen:
            queue.append(h)
print('gezilen:', len(seen))
for s, u in bad:
    print(s, u)
