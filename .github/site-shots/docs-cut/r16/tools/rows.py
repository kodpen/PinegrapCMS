import re,sys
a,b=int(sys.argv[1]),int(sys.argv[2])
src=open('sb/pinegrap/assets/js/style_designer.src.js',encoding='utf8').read().split('\n')[a-1:b]
t='\n'.join(src)
tok=re.compile(r"sect\([^,]*,\s*_sdT\('((?:[^'\\]|\\.)*)'|row\(\s*_sdT\('((?:[^'\\]|\\.)*)'|_sdT\('((?:[^'\\]|\\.)*)'|(_regionType\s*===?\s*'[a-z_]+'|if \(_is[A-Za-z]+)")
for m in tok.finditer(t):
    if m.group(1): print('\n## '+m.group(1))
    elif m.group(2): print('\n - **'+m.group(2)+'**',end=' ')
    elif m.group(3): print('| '+m.group(3)[:1200],end=' ')
    elif m.group(4): print('\n['+m.group(4)+']',end=' ')
