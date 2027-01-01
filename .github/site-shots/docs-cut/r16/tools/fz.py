import pickle,sys,re
L=pickle.load(open('fl.pkl','rb'))
toks=lambda s:set(re.findall(r'[a-z0-9]+',s.lower()))-{'the','a','of','to','and','for','in','on'}
K=[(k,toks(k)) for k in L if len(k)<110]
for q in sys.argv[1:]:
    t=toks(q);r=[]
    for k,kt in K:
        if not kt:continue
        i=len(t&kt)
        if i:r.append((i/len(t|kt),k))
    r.sort(reverse=True)
    print('*',q,'->',' | '.join('%s [%s]'%(k,sorted(L[k])[0].split('/')[-1]) for s,k in r[:6] if s>0.25))
