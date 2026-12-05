#!/usr/bin/env python3
"""Maakt assets/xmas-colors.css: alle regels uit de plugin-CSS met PromoFun-paars,
met kerstkleuren en voorafgegaan door body.mdo-xmas. Opnieuw draaien na CSS-wijzigingen."""
import re, os, sys
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
A = os.path.join(ROOT, 'assets')
MAP = {
 '6123E0':'C8102E','4E14C4':'9E0B22','3E1A8F':'8E0C21','2A1260':'0E3B2A',
 'F3EDFD':'FDECEE','F6F3FC':'FBF1F2','F4F0FC':'FBF1F2','F5F2FC':'FBF4EC','EFE7FD':'FDECEE','F1EBFF':'FDECEE',
 'FAF8FF':'FFF8F8','F1EEF8':'F8EEEF','E3DDF3':'F3D3D8','CDBDF7':'EBA9B3','D9D6E3':'E6D8DA','7E57C2':'A8323E',
 '2EC5EE':'C8102E','5A7BF0':'E0533D','9A4BEA':'E8A33D','E048C8':'1F7A4D',
 'EEF4FF':'FDECEE','FCEFF8':'EAF5EE','EEF9FD':'FFF4DE',
 'D6EEFB':'F9D9DD','D9F5E8':'D8EEDF','E6DDFB':'FBE7C6','EAF6FD':'FDECEE','FBDDF1':'DCEFE3','FBF4FE':'FFF6E5','2F6FD3':'1F7A4D',
}
RGBA = {'97,35,224':'200,16,46'}
SKIP = {'xmas.css','xmas-colors.css'}
hexre = re.compile(r'(#|%23)([0-9A-Fa-f]{6})\b')
def recolor(v):
    v2 = hexre.sub(lambda m: m.group(1)+MAP.get(m.group(2).upper(), m.group(2)), v)
    for a,b in RGBA.items(): v2 = re.sub(r'rgba\(\s*'+a.replace(',',r'\s*,\s*')+r'\s*,', 'rgba('+b+',', v2)
    return v2
def prefix(sel):
    out=[]
    for s in sel.split(','):
        s=s.strip()
        if not s: continue
        if s.startswith(':root'): s='body.mdo-xmas'+s[5:]
        elif s.startswith('html body'): s='html body.mdo-xmas'+s[9:]
        elif s.startswith('html'): s='html body.mdo-xmas '+s[4:].strip() if s[4:].strip() else 'html body.mdo-xmas'
        elif re.match(r'body(\b|[.#:\[])', s): s='body.mdo-xmas'+s[4:]
        else: s='body.mdo-xmas '+s
        out.append(s)
    return ','.join(out)
def rules(text):
    """Geeft (selector, body) en ('@media..', [subrules]) terug."""
    i=0; n=len(text); res=[]
    while i<n:
        j=text.find('{',i)
        if j<0: break
        head=text[i:j].strip()
        depth=1;k=j+1
        while k<n and depth:
            if text[k]=='{': depth+=1
            elif text[k]=='}': depth-=1
            k+=1
        body=text[j+1:k-1]
        if head.startswith('@media') or head.startswith('@supports'):
            res.append((head, rules(body)))
        elif head.startswith('@'):
            pass
        else:
            res.append((head, body))
        i=k
    return res
def emit(rs):
    out=[]
    for h,b in rs:
        if isinstance(b,list):
            inner=emit(b)
            if inner: out.append(h+'{'+''.join(inner)+'}')
            continue
        decls=[d for d in b.split(';') if d.strip()]
        keep=[]
        for d in decls:
            if ':' not in d: continue
            nd=recolor(d)
            if nd!=d: keep.append(nd.strip())
        if keep: out.append(prefix(h)+'{'+';'.join(keep)+'}\n')
    return out
allout=['/* Gegenereerd door tools/build-xmas.py — niet met de hand aanpassen */\n']
for f in sorted(os.listdir(A)):
    if not f.endswith('.css') or f in SKIP: continue
    t=re.sub(r'/\*.*?\*/','',open(os.path.join(A,f),encoding='utf8').read(),flags=re.S)
    part=emit(rules(t))
    if part: allout.append('/* '+f+' */\n'+''.join(part))
open(os.path.join(A,'xmas-colors.css'),'w',encoding='utf8').write(''.join(allout))
print(sum(len(x) for x in allout),'bytes')
