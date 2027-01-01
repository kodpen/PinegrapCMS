import json,re,html
L=json.load(open('lang.json'))
LOW={}
for k,v in L.items(): LOW.setdefault(k.lower().strip(),v)
FIX=json.load(open('fix.json')) if __import__('os').path.exists('fix.json') else {}
def look(s):
    s0=html.unescape(s)
    if s0 in FIX: return FIX[s0]
    if s0 in L: return L[s0]
    for a,b in ((s0.rstrip(':'),':'),(s0+':',None),(s0.rstrip('…')+'...',None),(s0.rstrip('.'),'.'),(s0+'.',None)):
        if a!=s0 and a in L:
            v=L[a]
            if b: return v+b
            return v.rstrip(':.') if s0[-1:] not in '.…:' else v
    v=LOW.get(s0.lower().strip())
    return v
def lab(s):
    if '<' in s: 
        return s
    out=[]
    for q in s.split(' › '):
        v=look(q)
        out.append('?'+q if v is None else html.escape(v,quote=False))
    return ' › '.join(out)
def view(src,fmt,tr=True):
    if fmt=='text': return src
    s=src
    s=re.sub(r'<strong>((?:(?!</strong>).)*)</strong>',lambda m:'*'+(lab(m.group(1)) if tr else m.group(1))+'*',s)
    s=re.sub(r'<code>(.*?)</code>',r'`\1`',s)
    s=re.sub(r'<a [^>]*>','{',s).replace('</a>','}')
    return s
def unview(t,src,fmt):
    """compact Turkish -> html with the source's hrefs"""
    if fmt=='text': return t
    refs=re.findall(r'<a [^>]*>',src)
    t=re.sub(r'`([^`]*)`',r'<code>\1</code>',t)
    # bold, outside code
    parts=re.split(r'(<code>.*?</code>)',t)
    parts=[p if p.startswith('<code>') else p for p in parts]
    joined=''.join(p if not p.startswith('<code>') else '\x01%d\x02'%i for i,p in enumerate(parts))
    joined=re.sub(r'\*([^*]+)\*',r'<strong>\1</strong>',joined)
    n=[0]
    def a(m):
        k=m.group(1)
        if k: i=int(k[:-1])-1
        else: i=n[0]
        n[0]=i+1
        return (refs[i] if i<len(refs) else '<BAD>')
    joined=re.sub(r'\{(\d+:)?',a,joined).replace('}','</a>')
    joined=re.sub('\x01(\\d+)\x02',lambda m:parts[int(m.group(1))],joined)
    return joined
def check(t,src,fmt):
    e=[]
    f=lambda s:sorted(re.findall(r'<[^>]+>',s))
    if f(t)!=f(src): e.append('TAG %s / %s'%(len(f(t)),len(f(src))))
    c=lambda s:sorted(re.findall(r'<code>(.*?)</code>',s))
    if c(t)!=c(src): e.append('CODE %s'%(set(c(t))^set(c(src))))
    nums=lambda s:sorted(re.findall(r'\d+',re.sub(r'<[^>]+>','',s)))
    if nums(t)!=nums(src): e.append('NUM %s'%(set(nums(t))^set(nums(src)) or 'count'))
    if '—' in t or ' – ' in t: e.append('DASH')
    if fmt!='text':
        want=sorted(lab(x) for x in re.findall(r'<strong>(.*?)</strong>',src) if '<' not in x)
        got=sorted(x for x in re.findall(r'<strong>(.*?)</strong>',t) if '<' not in x)
        for w in set(want):
            if '?' not in w and want.count(w)!=got.count(w): e.append('LAB %s [%s]'%(w,' ~ '.join(g for g in got if g not in want)))
    if re.search(r'&(?!(amp|lt|gt|quot|nbsp|#\d+);)',t) and fmt!='text': e.append('AMP')
    return e
