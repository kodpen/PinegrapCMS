#!/bin/bash
# start.sh <checkout of the joined code>: copies it into the work folder, starts
# MariaDB and installs the two shops the scripts use. Throwaway sandbox only.
set -e
H=$(cd "$(dirname "$0")" && pwd); C=$(cd "$1" && pwd); W=${PGTV_WORK:-/tmp/pgtv}
[ -e "$W/src" ] && { echo "$W is in use"; exit 1; }
which mariadbd >/dev/null || (apt-get update -qq; DEBIAN_FRONTEND=noninteractive apt-get install -y -qq mariadb-server) >/dev/null 2>&1
mysqladmin ping >/dev/null 2>&1 || service mariadb start; sleep 2
mysql -e "CREATE USER IF NOT EXISTS 'pinegrap'@'localhost' IDENTIFIED BY 'sandbox'"
mkdir -p "$W/src/tools" "$W/out" "$W/sites" "$W/ng/cache" "$W/sub"
cp -r "$H"/. "$W/"; ln -sfn "$C" "$W/join"
rsync -a "$C/pinegrap" "$W/src/"; cp "$C"/{index.php,.htaccess,web.config} "$W/src/"; cp "$C"/tools/{sandbox_router.php,measure_page_cache.php} "$W/src/tools/"
sed "s#@WORK@#$W#g" "$W/nginx.conf.in" > "$W/ng/nginx.conf"; mv "$W/sub_router.php" "$W/sub/router.php"
export NODE_PATH=$(npm root -g); cd "$W"
bash mk.sh probe 9000; sleep 2; node starters.js >/dev/null; kill $(cat sites/probe/pid); rm -rf sites/probe
bash mkall.sh 9101 store market | cut -c1-60
bash setup_store.sh; for s in store market; do bash on.sh $s 3600 1 0; mysql pg_t_$s -e "UPDATE config SET ecommerce_multicurrency=1"; done
python3 setup2.py >/dev/null; python3 setup3.py go >/dev/null; (cd t; python3 setup4.py >/dev/null)
echo "ready: $W"
