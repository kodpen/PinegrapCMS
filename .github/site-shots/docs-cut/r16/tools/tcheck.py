import sys,re
slug=sys.argv[1]
old=open('now/p_%s.txt'%slug).read()
norm=lambda t: re.sub(r'\s+',' ',re.sub(r'<[^>]+>|\*\*|`|\*','',re.sub(r'\[([^\]]*)\]\([^)]*\)',r'\1',t))).strip()
o=norm(old.replace('|',' '))
intext=False
for l in open('/root/pg/src15/%s.md'%slug):
    if l.startswith('@@'): intext=l.startswith('@@text'); continue
    if intext and ' ==> ' in l:
        a=norm(l.split(' ==> ')[0].replace('|',' ').lstrip('- '))
        n=o.count(a)
        if n!=1: print(n,a[:140])
