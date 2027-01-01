#!/bin/bash
# dump.sh url... : prints text of each screen
python3 - "$@" <<'P' > k_dump.json
import sys,json
st=[]
for u in sys.argv[1:]:
    st.append({"go":u}); st.append({"eval":"'#### "+u+" :: '+document.title+' :: '+(document.querySelector('#content, main')||document.body).innerText.replace(/\\s*\\n\\s*/g,' | ').slice(0,3000)"})
print(json.dumps({"steps":st}))
P
timeout 110 node scr.js k_dump.json
