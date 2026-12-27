#!/bin/bash
# measure.sh <label> <forms 1|0> <captcha 0|1>: every site, eight at a time
W=${PGTV_WORK:-/tmp/pgtv}; mkdir -p $W/out/$1
one(){ n=$1; bash $W/on.sh $n 3600 $3 $4; [ -s $W/sites/$n/sitemap.ok ] ; php $W/src/tools/measure_page_cache.php http://127.0.0.1:$(cat $W/sites/$n/port) > $W/out/$2/$n.txt 2>&1; }
export -f one; export W
ls $W/sites | xargs -P 6 -I{} bash -c "one {} $1 $2 $3"
grep -h "^http" $W/out/$1/*.txt | awk '{p+=$2;k+=$4;v+=$6} END{print NR" sites, "p" pages, kept "k", in one visit "v}'
