#!/usr/bin/env python3
"""src/<slug>.md (authoring format) -> out/<slug>.json (operations for the page tree)."""
import re, sys, json, html, os
NEW='<div class="alert theme-info my-6" role="note"><p class="mb-0"><strong>Available from 2026.11.0.</strong> That version is not released yet.</p></div>'
def esc(s): return s.replace('&','&amp;').replace('<','&lt;').replace('>','&gt;')
def ph(s): return re.sub(r'\{(path|software_directory)\}', lambda m:'&#123;'+m.group(1)+'}', s, flags=re.I)
def inline(s):
    keep=[]
    def k(x): keep.append(x); return '\x00%d\x00'%(len(keep)-1)
    s=re.sub(r'<kbd>.*?</kbd>', lambda m:k(m.group(0)), s)
    s=re.sub(r'`([^`]+)`', lambda m:k('<code>'+ph(esc(m.group(1)))+'</code>'), s)
    s=esc(s)
    s=re.sub(r'\[([^\]]+)\]\(([^)\s]+)\)', lambda m:'<a href="%s">%s</a>'%(m.group(2),m.group(1)), s)
    s=re.sub(r'\*\*([^*]+)\*\*', r'<strong>\1</strong>', s)
    s=re.sub(r'(?<![\w*])\*([^*\s][^*]*)\*(?![\w*])', r'<em>\1</em>', s)
    for _ in range(3): s=re.sub('\x00(\\d+)\x00', lambda m:keep[int(m.group(1))], s)
    return ph(s)
def mixed(s):
    h=inline(s); return '<span>'+h+'</span>' if '<' in h else h
def rows(line):
    line=line.strip().strip('|'); parts=re.split(r'(?<!\\)\|', line)
    return [p.strip().replace('\\|','|') for p in parts]
def blocks(md):
    out=[]; L=md.strip('\n').split('\n'); i=0; toc=[]
    while i<len(L):
        l=L[i]
        if not l.strip(): i+=1; continue
        m=re.match(r'^(#{2,4})\s+(.*?)(?:\s*\{#([\w-]+)\})?\s*$', l)
        if m:
            n=len(m.group(1)); t=inline(m.group(2)); a=m.group(3)
            if n==2: out.append('<h2 class="text-3xl mb-5">%s</h2>'%t); toc.append((a,m.group(2)))
            elif n==3: out.append('<h3 class="text-xl mt-9 mb-3"%s>%s</h3>'%(' id="%s"'%a if a else '',t))
            else: out.append('<h4 class="text-lg mt-7 mb-2"%s>%s</h4>'%(' id="%s"'%a if a else '',t))
            i+=1; continue
        if l.strip()=='[[new]]': out.append(NEW); i+=1; continue
        if l.startswith('Access: '):
            out.append('<p class="d-flex flex-wrap align-items-center gap-2 text-sm fg-3 mb-6">Access: '+''.join('<span class="chip theme-subtle">%s</span>'%esc(r.strip()) for r in l[8:].split(','))+'</p>'); i+=1; continue
        if l.startswith('```'):
            j=i+1; buf=[]
            while not L[j].startswith('```'): buf.append(L[j]); j+=1
            out.append('<pre class="p-5 rounded-7 bg-1"><code>'+ph(esc('\n'.join(buf)))+'</code></pre>'); i=j+1; continue
        if l.startswith('>'):
            kind='theme-warning' if l.startswith('>!') else 'theme-info'
            buf=[]
            while i<len(L) and L[i].startswith('>'): buf.append(re.sub(r'^>!?\s?','',L[i])); i+=1
            out.append('<div class="alert %s my-6" role="note"><p class="mb-0">%s</p></div>'%(kind,inline(' '.join(buf)))); continue
        if l.startswith('|'):
            buf=[]
            while i<len(L) and L[i].startswith('|'): buf.append(rows(L[i])); i+=1
            head=buf[0]; body=buf[2:]
            h='<div class="table-responsive my-6"><table class="table table-sm md:table-stacked align-middle"><thead><tr>'+''.join('<th scope="col">%s</th>'%inline(c) for c in head)+'</tr></thead><tbody>'
            for r in body:
                assert len(r)==len(head),('table row',r)
                h+='<tr>'+''.join('<td data-cell="%s">%s</td>'%(html.escape(head[c],quote=True),mixed(r[c])) for c in range(len(r)))+'</tr>'
            out.append(h+'</tbody></table></div>'); continue
        m=re.match(r'^(-|\d+\.)\s+(.*)$', l)
        if m:
            tag='ul' if m.group(1)=='-' else 'ol'; items=[]
            while i<len(L):
                m=re.match(r'^(-|\d+\.)\s+(.*)$', L[i])
                if m: items.append(m.group(2)); i+=1
                elif L[i].startswith('  ') and L[i].strip(): items[-1]+=' '+L[i].strip(); i+=1
                else: break
            out.append('<%s>%s</%s>'%(tag,''.join('<li><span>%s</span></li>'%inline(x) if '<' in inline(x) else '<li>%s</li>'%inline(x) for x in items),tag)); continue
        buf=[l]; i+=1
        while i<len(L) and L[i].strip() and not re.match(r'^(#{2,4}\s|- |\d+\.\s|\||>|```|\[\[new\]\]|Access: )',L[i]): buf.append(L[i]); i+=1
        out.append('<p>%s</p>'%inline(' '.join(buf)))
    return out,toc
def build(path):
    slug=os.path.basename(path)[:-3]; src=open(path).read(); ops=[]
    parts=re.split(r'(?m)^@@(.*)$', src)
    meta=parts[0]
    for d,body in zip(parts[1::2],parts[2::2]):
        d=d.split(); op=d[0]; arg=d[1:]
        if op=='text':
            for ln in body.strip('\n').split('\n'):
                if not ln.strip(): continue
                a,b=ln.split(' ==> ',1) if ' ==> ' in ln else (ln.replace(' ==>',''),'')
                ops.append({'op':'text','old':inline(a.strip()),'new':inline(b.strip())})
            continue
        if op=='drop-row':
            ops.append({'op':op,'text':body.strip()}); continue
        if op=='row-in':
            key,rest=body.strip('\n').split('\n',1)
            out,toc=blocks('| Setting | Description |\n| --- | --- |\n'+rest)
            h=re.sub(r'<thead>.*?</thead>','',''.join(out),flags=re.S)
            ops.append({'op':op,'arg':arg,'text':key.strip(),'html':h}); continue
        if op in('h1','lead','toc-text','drop-part','drop-section'):
            ops.append({'op':op,'arg':arg,'text':body.strip()}); continue
        out,toc=blocks(body)
        o={'op':op,'arg':arg}
        if op in('section-replace','section-after','section-before','section-last'):
            assert len(toc)==1 and toc[0][0],(slug,op,toc)
            o['id'],o['title']=toc[0]; o['html']='<section id="%s" class="mb-12%s">%s</section>'%(toc[0][0],'' if 'first' in arg else ' nx-off',''.join(out))
        else:
            o['html']=''.join(out)
            o['ids']=re.findall(r'<h3[^>]* id="([\w-]+)"',o['html'])
        ops.append(o)
    KEEPB=re.findall(r'%%KEEP ([\w-]+)%%',json.dumps(ops))
    if KEEPB: ops=[{'op':'keep','ids':KEEPB}]+ops+[{'op':'restore','ids':KEEPB}]
    if slug=='site-settings':
        for o in ops:
            if 'html' in o:
                for nm,rid in (('Forms','forms'),('Calendars','calendars'),('Ads','ads-settings')): o['html']=o['html'].replace('<tr><td data-cell="Module"><span><strong>%s</strong>'%nm,'<tr id="%s"><td data-cell="Module"><span><strong>%s</strong>'%(rid,nm))
                o['html']=re.sub(r'(<h3 class="text-xl mt-9 mb-3" id="(mailchimp|smtp-settings-campaign)">.*?</h3>)',lambda m:'<div id="%s">%s</div>'%({'mailchimp':'mailchimp-settings'}.get(m.group(2),'campaigns'),m.group(1)),o['html'])
    json.dump({'slug':slug,'meta':meta.strip(),'ops':ops},open('/root/pg/out14/%s.json'%slug,'w'),ensure_ascii=False,indent=0)
    alltext=re.sub(r'<[^>]+>',' ',' '.join(o.get('html','') for o in ops))
    bad=[w for w in ['—','seamless','unlock','elevat','empower','leverag','robust','delve','ensure that','effortless','powerful','simply','not just','Not just','game-chang','streamlin'] if w in alltext]
    print(slug,len(ops),'ops',len(alltext.split()),'words','BAD:'+str(bad) if bad else '')
def newpage(path):
    slug=os.path.basename(path)[:-3]; src=open(path).read()
    head,_,body=src.partition('\n## ')
    meta=dict(l.split(': ',1) for l in head.strip().split('\n') if ': ' in l)
    secs=['## '+x for x in body.split('\n## ')]
    toc=[]; html_=''
    for i,s in enumerate(secs):
        out,t=blocks(s); assert t[0][0],s[:60]; toc.append(t[0])
        html_+='<section id="%s" class="mb-12%s">%s</section>'%(t[0][0],'' if i<2 else ' nx-off',''.join(out))
    art='<article id="docs-%s" class="docs-content"><header class="mb-9"><nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="/introduction" class="breadcrumb-link">Docs</a></li><li class="breadcrumb-divider" aria-hidden="true"></li><li class="breadcrumb-item" aria-current="page"><a href="/%s" class="breadcrumb-link active">%s</a></li></ol></nav><h1 class="text-4xl mb-4">%s</h1><p class="text-lg fw-light fg-2 text-pretty">%s</p><div class="nx-md"><a href="/docs-%s.txt" class="nx-md-link" type="text/plain">This page in Markdown for AI agents (about %sk tokens)</a><a href="/llms.txt" class="nx-md-link nx-md-idx" type="text/plain">All docs for AI agents: llms.txt</a></div></header>'%(slug,slug,esc(meta['title']),esc(meta.get('h1',meta['title'])),inline(meta['lead']),slug,max(1,round(len(src)/4000,1)))
    art+='<nav class="docs-toc mb-10" aria-label="On this page"><p class="text-sm text-uppercase fw-semibold fg-3 mb-3">On this page</p><ul class="list-unstyled d-grid gap-2">'+''.join('<li><a href="#%s">%s</a></li>'%(a,inline(t)) for a,t in toc)+'</ul></nav>'+html_+'</article>'
    json.dump({'slug':slug,'title':meta['title'],'desc':meta['desc'],'after':meta.get('after',''),'sub':meta.get('sub','')=='1','html':art},open('/root/pg/out14/new-%s.json'%slug,'w'),ensure_ascii=False)
    t=re.sub(r'<[^>]+>',' ',art); bad=[w for w in BAD if w in t]
    print('NEW',slug,len(secs),'sections',len(t.split()),'words desc',len(meta['desc']),'BAD:'+str(bad) if bad else '')
BAD=['—','seamless','unlock','elevat','empower','leverag','robust','delve','ensure that','effortless','powerful','simply','ot just','game-chang','streamlin']
for p in sys.argv[1:]: (newpage if '/new/' in p else build)(p)
