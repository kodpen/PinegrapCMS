# per section: labels not living in the files that hold most of the section's labels
import re,sys,os,pickle,collections
if os.path.exists('fl.pkl'): L=pickle.load(open('fl.pkl','rb'))
else:
    L=collections.defaultdict(set)
    for r,d,f in os.walk('sb/pinegrap'):
        if 'node_modules' in r or '/vendor' in r or '/data/temp' in r:continue
        for n in f:
            if n.endswith(('.php','.js')) and not n.endswith('.min.js') and not n.startswith('lang_'):
                p=os.path.join(r,n)[len('sb/pinegrap/'):]
                t=open(os.path.join(r,n),errors='ignore').read()
                for m in re.findall(r"(?:lang|_sdT|ws_js_template)\(\s*'((?:[^'\\]|\\.)*)'",t)+re.findall(r"'string'\s*=>\s*'((?:[^'\\]|\\.)*)'",t):
                    L[m.replace("\\'","'").strip(' .:…').lower()].add(p)
    L=dict(L);pickle.dump(L,open('fl.pkl','wb'))
t=open(sys.argv[1]).read()
secs=re.split(r'\n(?=#{2} )',t)
for s in secs:
    h=s.split('\n')[0][:60]
    labs=[]
    for m in re.findall(r'\*\*(.+?)\*\*',s):
        for x in re.split(r' / | › ',m):
            x=x.strip(' .:,…')
            if 2<len(x)<70 and x not in labs:labs.append(x)
    hit={x:L.get(x.lower()) for x in labs}
    have=[x for x in labs if hit[x]]
    if not have:continue
    # greedy: weigh files by labels that live in few files
    C=collections.Counter()
    for x in have:
        for p in hit[x]: C[p]+=1/len(hit[x])
    top=[p for p,c in C.most_common(8)]
    bad=[x for x in have if not hit[x]&set(top)]
    none=[x for x in labs if not hit[x]]
    print('==',h,'|',', '.join(top[:5]))
    if none:print('   NONE:',' ; '.join(none))
    if bad:print('   ELSEWHERE:',' ; '.join(x+' ['+','.join(sorted(hit[x])[:2])+']' for x in bad))
