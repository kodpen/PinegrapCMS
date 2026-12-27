#!/bin/bash
# on.sh <site> <ttl> <forms 1|0> [captcha 0|1]
W=${PGTV_WORK:-/tmp/pgtv}; C=$W/sites/$1/pinegrap/data/config.php
sed -i "/PAGE_CACHE_TTL/d" $C
sed -i "s/^?>.*/define('PAGE_CACHE_TTL', $2);\n?>/" $C
D=pg_t_$1
mysql $D -e "DELETE FROM config_text WHERE name='page_cache_forms'; $( [ $3 = 1 ] && echo "INSERT INTO config_text (name,value) VALUES ('page_cache_forms','1');" ) UPDATE config SET page_cache_generation=page_cache_generation+1 $( [ -n "$4" ] && echo ", captcha=$4" )"
rm -rf $W/sites/$1/pinegrap/data/cache/page*
