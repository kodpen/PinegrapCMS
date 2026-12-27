#!/bin/bash
# mkall.sh <port0> name...
W=${PGTV_WORK:-/tmp/pgtv}; P=$1; shift
for n in "$@"; do bash $W/mk.sh $n $P; sleep 1; python3 $W/install.py $n $P pinegrap-$n; P=$((P+1)); done
