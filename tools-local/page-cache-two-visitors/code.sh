#!/bin/bash
# code.sh <worktree>: puts its product code into every sandbox site (data kept)
W=${PGTV_WORK:-/tmp/pgtv}
for d in $W/sites/*/; do [ -d $d/pinegrap ] && rsync -a --checksum --exclude=/data $W/$1/pinegrap/ $d/pinegrap/ & done; wait
