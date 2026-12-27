#!/bin/bash
# mk.sh <name> <port> : a copy with its own data dir, database and server
S=${PGTV_WORK:-/tmp/pgtv}; N=$1; P=$2; D=$S/sites/$N; DB=pg_t_${N//-/_}
[ -d $D ] && { echo exists; exit 1; }
mkdir -p $D; cp -al $S/src/pinegrap $D/; rm -rf $D/pinegrap/data; cp -a $S/src/pinegrap/data $D/pinegrap/data
cp -a $S/src/index.php $S/src/.htaccess $S/src/web.config $D/; mkdir $D/tools; cp $S/src/tools/sandbox_router.php $D/tools/
mysql -e "CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON $DB.* TO 'pinegrap'@'localhost'"
K=$(head -c 4096 /dev/urandom | tr -dc 'A-Z0-9' | cut -c1-32)
cat > $D/pinegrap/data/config.php <<P
<?php
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'pinegrap');
define('DB_PASSWORD', 'sandbox');
define('DB_DATABASE', '$DB');
define('ENCRYPTION_KEY', '$K');
define('DEFAULT_SOFTWARE_LANGUAGE', 'en');
define('ENVIRONMENT', 'development');
?>
P
PHP_CLI_SERVER_WORKERS=${PGTV_WORKERS:-6} setsid nohup php -d opcache.enable_cli=1 -d opcache.revalidate_freq=0 -d opcache.memory_consumption=${PGTV_OPCACHE:-256} -d max_execution_time=600 -S 127.0.0.1:$P -t $D $D/tools/sandbox_router.php > $D/server.log 2>&1 &
echo $! > $D/pid; echo $P > $D/port
