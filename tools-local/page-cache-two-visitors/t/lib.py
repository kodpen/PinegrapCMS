import http.client,re,json,os,glob,subprocess,urllib.parse,html,time,ssl
W=os.environ.get('PGTV_WORK','/tmp/pgtv')
UA='Mozilla/5.0 (X11; Linux x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'
PHONE='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
def sql(site,q):
    r=subprocess.run(['mysql','-N','-B','pg_t_'+site,'-e',q],capture_output=True,text=True)
    if r.returncode: raise Exception(r.stderr)
    return [l.split('\t') for l in r.stdout.splitlines()]
class R:
    def __init__(s,st,h,b): s.status=st;s.h=h;s.body=b
    def head(s,n): return next((v for k,v in s.h if k.lower()==n.lower()),'')
    @property
    def cache(s): return s.head('X-Pinegrap-Cache')
    @property
    def loc(s): return s.head('Location')
class V:
    allv=[]
    def __init__(s,name,port=9101,ua=UA,lang='en-GB,en',host=None,cookies=True):
        s.name=name;s.port=port;s.ua=ua;s.lang=lang;s.host=host or f'127.0.0.1:{port}';s.jar={};s.marks=set();s.keep=cookies;s.last='';V.allv.append(s)
    def req(s,m,path,data=None,headers=None,nocookie=False,ref=True,multipart=None):
        if path.startswith('http'): 
            u=urllib.parse.urlsplit(path);path=(u.path or '/')+('?'+u.query if u.query else '')
        path=path.split('#')[0]
        h={'Host':s.host,'User-Agent':s.ua,'Accept-Language':s.lang,'Accept':'text/html'}
        if s.jar and not nocookie: h['Cookie']='; '.join(f'{k}={v}' for k,v in s.jar.items())
        if ref and s.last: h['Referer']=f'http://{s.host}{s.last}'
        body=None
        if data is not None:
            if multipart is not None:
                b='XXBOUND';parts=[]
                for k,v in data: parts.append(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
                for k,fn,c in multipart: parts.append(f'--{b}\r\nContent-Disposition: form-data; name="{k}"; filename="{fn}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+c+b'\r\n')
                body=b''.join(parts)+f'--{b}--\r\n'.encode();h['Content-Type']='multipart/form-data; boundary='+b
            else:
                body=urllib.parse.urlencode(data);h['Content-Type']='application/x-www-form-urlencoded'
            h['Origin']=f'http://{s.host}';h['Sec-Fetch-Site']='same-origin'
        h.update(headers or {}); h={k:v for k,v in h.items() if v is not None}
        c=http.client.HTTPConnection('127.0.0.1',s.port,timeout=60);c.request(m,path,body,h);r=c.getresponse()
        b=r.read().decode('utf-8','replace');hs=r.getheaders();c.close()
        if s.keep:
            for k,v in hs:
                if k.lower()=='set-cookie':
                    n,_,rest=v.partition('=');val=rest.split(';')[0]
                    ex=re.search(r'expires=([^;]+)',v,re.I); ma=re.search(r'max-age=(-?\d+)',v,re.I)
                    if (ma and int(ma.group(1))<=0) or val in('','deleted'): s.jar.pop(n,None)
                    else:
                        s.jar[n]=val
                        if n=='PHPSESSID': s.marks.add(val)
        if m=='GET' and r.status==200: s.last=path
        if 'X-Pinegrap-Cache' not in dict(hs) or dict(hs)['X-Pinegrap-Cache'].startswith('bypass'):
            for t in re.findall(r'name="token" value="([0-9a-f]{64})"|software_token = "([0-9a-f]{64})"',b): s.marks.add(t[0] or t[1])
        return R(r.status,hs,b)
    def get(s,p,**k): return s.req('GET',p,**k)
    def post(s,p,d,**k): return s.req('POST',p,list(d.items()) if isinstance(d,dict) else d,**k)
    def go(s,p,**k):
        r=s.get(p,**k)
        for _ in range(6):
            if r.status in(301,302,303) and r.loc: r=s.get(r.loc)
            else: break
        return r
    def follow(s,r):
        return s.go(r.loc) if r.status in(301,302,303) else r
    def values(s,kinds,**k):
        r=s.post('/pinegrap/form_values.php',{'forms':kinds},**k)
        try:
            j=json.loads(r.body); r.j=j
            if j.get('token'): s.marks.add(j['token'])
            for f in (j.get('forms') or {}).values():
                if isinstance(f,dict): s.marks|={x for x in f.values() if not re.match(r'\d{10}\.',str(x))}
        except Exception: r.j=None
        return r
def forms(b):
    out=[]
    for m in re.finditer(r'<form\b([^>]*)>(.*?)</form>',b,re.S):
        a=dict((k.lower(),html.unescape(v)) for k,v in re.findall(r'([\w-]+)="([^"]*)"',m.group(1)));f=[]
        for i in re.finditer(r'<(input|select|textarea|button)\b([^>]*)>([^<]*)',m.group(2)):
            x=dict((k.lower(),html.unescape(v)) for k,v in re.findall(r'([\w-]+)="([^"]*)"',i.group(2)))
            if x.get('name'):
                f.append((x['name'],x.get('value',i.group(3) if i.group(1)=='textarea' else ''),x.get('type',i.group(1))))
        out.append({'a':a,'f':f,'d':{k:v for k,v,t in f if t not in('submit','file')},'raw':m.group(0)})
    return out
def form(b,action,n=0):
    l=[f for f in forms(b) if action in f['a'].get('action','')];return l[n] if len(l)>n else None
def filled(v,f):
    "what the page's script does: the values are put in"
    k=f['a'].get('data-pg-values');d=dict(f['d'])
    if d.get('token')=='' and k:
        r=v.values(k);d['token']=r.j['token']
        for a,b in (r.j['forms'].get(k) or {}).items():
            if a in d: d[a]=b
    return d
def copies(site): return [f for f in glob.glob(f'{W}/sites/{site}/pinegrap/data/cache/page*/**/*',recursive=True) if os.path.isfile(f)]
def scan(site,extra=()):
    "marks of anybody in a stored copy"
    marks={m:v.name for v in V.allv for m in v.marks};marks.update({m:'extra' for m in extra});bad=[]
    marks={m:n for m,n in marks.items() if m and len(m)>5}
    n=0
    for f in copies(site):
        try:b=open(f,encoding='utf-8',errors='replace').read()
        except OSError: continue
        n+=1
        for m,w in marks.items():
            if m in b: bad.append((f[-60:],w,m[:40],b[max(0,b.find(m)-80):b.find(m)+60]))
        if re.search(r'(token|pg_form_issued|pg_form_drawing|captcha_validation)" value="[^"]+"|software_token = "[^"]',b): bad.append((f[-60:],'token-like'))
    return n,bad
def foreign(v,r):
    "marks of somebody else in v's answer"
    own=v.marks;return [(o.name,m[:50],r.body[max(0,r.body.find(m)-60):r.body.find(m)+60]) for o in V.allv if o is not v for m in o.marks if len(m)>5 and m not in own and (m in r.body or any(m in x for _,x in r.h))]
def clear(site): sql(site,'UPDATE config SET page_cache_generation=page_cache_generation+1')
fails=[];okc=0
def ok(c,t,more=''):
    global okc
    if c: okc+=1;print('  ok  ',t)
    else: fails.append(t);print('  FAIL',t,str(more)[:600])
def end(): print(f'{okc} ok, {len(fails)} failed');[print('   -',f) for f in fails]
def norm(b):
    b=re.sub(r'<script>\(function\(\)\{function g\(\)\{try\{var u="[^"]*page_view\.php".*?</script>','',b,flags=re.S)
    return re.sub(r'pgC\d{6}','pgC',b)
