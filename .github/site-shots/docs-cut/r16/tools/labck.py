import re,sys,subprocess,os
src=open(sys.argv[1]).read()
new='\n'.join(l.split(' ==> ')[1] if ' ==> ' in l else l for l in src.split('\n'))
L=set()
for m in re.findall(r'\*\*(.+?)\*\*',new):
    for x in re.split(r' / | › ',m):
        x=x.strip(' .:,…')
        if x and not re.match(r'^[A-Z]-…',x):L.add(x)
import pickle
if os.path.exists('blob.pkl'):blob=pickle.load(open('blob.pkl','rb'))
else:
    B=set()
    for r,d,f in os.walk('sb/pinegrap'):
        if 'node_modules' in r or '/vendor' in r or '/data/temp' in r:continue
        for n in f:
            if n.endswith(('.php','.js')) and not n.endswith('.min.js') and not n.startswith('lang_'):
                t=open(os.path.join(r,n),errors='ignore').read()
                for m in re.findall(r"(?:lang|_sdT|ws_js_template)\(\s*'((?:[^'\\]|\\.)*)'",t):B.add(m.replace("\\'","'"))
    blob='"'+'"\n"'.join(B)+'"';pickle.dump(blob,open('blob.pkl','wb'))
for x in sorted(L):
    ok=any(q+x+e in blob for q in "'\"`>" for e in ("'",'"','`','<','…','...',':','.'))
    if not ok: print('??',x,'| loose' if x in blob else '')
