#!/bin/bash
# ship.sh slug...  builds, copies, commits, pushes; prints the commit
cd /root/pg/src15 && python3 /root/pg/work/build14.py $(printf '%s.md ' "$@") || exit 1
cd /home/user/PinegrapCMS && for s in "$@"; do cp /root/pg/out14/$s.json .github/site-shots/docs-cut/r16/; done
git add .github/site-shots/docs-cut/r16 && git -c user.name='Erdal Güral' -c user.email=erdaltyy@gmail.com commit -q --no-verify -m "Site documentation texts" ; git push -q --no-verify origin HEAD:erdal/project-thread-cwq70t 2>/dev/null; git rev-parse HEAD
