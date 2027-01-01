#!/usr/bin/env bash
#
# Pinegrap - Enterprise Website Platform
#
# Brings up a throwaway Pinegrap instance inside an ephemeral sandbox so a
# runtime bug can be reproduced. It touches nothing outside the sandbox: a
# local MariaDB, a local database, a generated data/config.php and PHP's
# built-in server on 127.0.0.1.
#
# Do NOT run this on a development machine or a live site: it overwrites
# pinegrap/data/config.php and drops the database it creates.
#
# The generated config.php is marked skip-worktree so that git never stages
# it; tools/check_pr.php refuses any branch that changes it all the same.
#
# Usage:  bash tools/setup_sandbox.sh [port]        (default port: 8000)
#         bash tools/setup_sandbox.sh --cleanup     restores the tracked
#                                                   config.php and clears the
#                                                   skip-worktree mark
#
# The site runs in a network of its own that holds only the loopback, and
# data/config.php names no outside server (tools/sandbox_closed.php), so a trial
# asks none by mistake. A job, a script or a local stand-in runs beside it with
# the prefix printed at the end. PINEGRAP_SANDBOX_OPEN=1 leaves both out, for
# the one trial that has to ask a real service.
#
# A made-up key with the shape of a Pinegrap licence key in the environment
# variable PINEGRAP_LICENSE_KEY is saved in the new site
# (tools/sandbox_license_key.php), which sends no request without one. The
# real key never goes there: it is a network secret of the cloud environment,
# whose proxy puts it on the requests. In case one is put there by mistake the
# value is never printed, and this script never expands the variable: bash -x
# would show it.
#
# @author      Erdal Güral (Kodpen)
# @link        https://kodpen.com
# @copyright   2017–2026 Kodpen
# @license     https://opensource.org/licenses/mit-license.html MIT License

set -euo pipefail

# Everything started below (MariaDB, PHP's server, the installer's requests)
# runs without the licence key, so no error page, phpinfo() or log of the site
# can hold it. The one step that saves it exports the variable again.
export -n PINEGRAP_LICENSE_KEY

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_ROOT="$ROOT/pinegrap"
CONFIG_FILE="$WEB_ROOT/data/config.php"

if [ "${1:-}" = "--cleanup" ]; then
	git -C "$ROOT" update-index --no-skip-worktree pinegrap/data/config.php
	git -C "$ROOT" checkout -- pinegrap/data/config.php
	echo "pinegrap/data/config.php is the tracked <?php ?> again and git sees its changes."
	exit 0
fi

PORT="${1:-8000}"

DB_NAME="pinegrap_sandbox"
DB_USER="pinegrap"
DB_PASSWORD="sandbox"

ADMIN_USER="admin"
ADMIN_PASSWORD="Sandbox-Only-2026"
ADMIN_EMAIL="admin@example.test"

BASE_URL="http://127.0.0.1:$PORT"

say() { printf '\n== %s\n' "$1"; }

if [ ! -d "$WEB_ROOT" ]; then
	echo "Product tree not found at $WEB_ROOT - run this from the repository." >&2
	exit 1
fi

# Root is expected: the sandbox runs as root, a workstation does not.
SUDO=""
if [ "$(id -u)" -ne 0 ]; then
	if command -v sudo >/dev/null 2>&1; then
		SUDO="sudo"
	else
		echo "This script needs root to install and start MariaDB." >&2
		exit 1
	fi
fi

# The sandbox's own network; empty where the site runs in the machine's.
NETWORK=""

# Runs a command where the site runs; exec, so that $! is the command itself.
inside() {
	if [ -z "$NETWORK" ]; then
		exec "$@"
	elif [ -z "$SUDO" ]; then
		exec ip netns exec "$NETWORK" "$@"
	else
		exec sudo ip netns exec "$NETWORK" sudo -u "$(id -un)" -- "$@"
	fi
}

say "Installing MariaDB and the PHP extensions Pinegrap needs"

export DEBIAN_FRONTEND=noninteractive

# The PHP extension packages are only requested when the interpreter lacks
# mysqli; an image that already ships the extensions may have no package
# source for them at all. The list is read to its end first: grep -q ends at
# the match, and pipefail would take php, cut off while writing, for a failure.
PACKAGES="mariadb-server"
PHP_MODULES="$(php -m || true)"
if ! grep -qi '^mysqli$' <<< "$PHP_MODULES"; then
	PACKAGES="$PACKAGES php-mysqli php-gd php-mbstring php-curl php-zip php-xml"
fi
if [ -z "${PINEGRAP_SANDBOX_OPEN:-}" ]; then
	command -v ip >/dev/null 2>&1 || PACKAGES="$PACKAGES iproute2"
	command -v socat >/dev/null 2>&1 || PACKAGES="$PACKAGES socat"
fi

$SUDO apt-get update -qq
# shellcheck disable=SC2086
$SUDO apt-get install -y -qq $PACKAGES >/dev/null

say "Starting MariaDB"

# Depending on the image either service or mysqld_safe is the way in.
$SUDO service mariadb start >/dev/null 2>&1 || $SUDO service mysql start >/dev/null 2>&1 || {
	$SUDO mkdir -p /var/run/mysqld /var/lib/mysql
	$SUDO chown -R mysql:mysql /var/run/mysqld /var/lib/mysql
	$SUDO mysqld_safe --skip-grant-tables=0 >/dev/null 2>&1 &
}

for _ in $(seq 1 30); do
	if $SUDO mysqladmin ping >/dev/null 2>&1; then
		break
	fi
	sleep 1
done

$SUDO mysqladmin ping >/dev/null 2>&1 || { echo "MariaDB did not come up." >&2; exit 1; }

say "Creating the database and its user"

$SUDO mysql <<SQL
DROP DATABASE IF EXISTS \`$DB_NAME\`;
CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

say "Writing data/config.php"

# The installer refuses to run against a config that already holds a version,
# so the file is written with connection details only. The encryption key is
# generated per sandbox and never reused anywhere else; it has the same shape
# as generate_encryption_key() produces (32 characters of A-Z0-9). The random
# bytes are read with a fixed size first so that no producer in the pipeline is
# cut off by the consumer, which pipefail would otherwise report as a failure.
ENCRYPTION_KEY="$(head -c 4096 /dev/urandom | tr -dc 'A-Z0-9' | cut -c1-32)"

# The access guard keys off the script filename, like the one the installer
# writes itself: install/index.php requires this file before it defines
# CONFIG_FILE_PATH, so a guard on that constant would deny the installer.
cat > "$CONFIG_FILE" <<PHP
<?php
// Generated by tools/setup_sandbox.sh for a throwaway sandbox instance.
if (php_sapi_name() !== 'cli' && basename(__FILE__) === basename(\$_SERVER['SCRIPT_FILENAME'])) {
	http_response_code(403);
	exit("Forbidden");
}
define('DB_HOST', 'localhost');
define('DB_USERNAME', '$DB_USER');
define('DB_PASSWORD', '$DB_PASSWORD');
define('DB_DATABASE', '$DB_NAME');
define('ENCRYPTION_KEY', '$ENCRYPTION_KEY');
define('DEFAULT_SOFTWARE_LANGUAGE', 'tr');
define('ENVIRONMENT', 'development');
?>
PHP

# The sandbox's credentials and key stay out of every commit: git no longer
# sees changes to the file (undone by --cleanup).
git -C "$ROOT" update-index --skip-worktree pinegrap/data/config.php

if [ -z "${PINEGRAP_SANDBOX_OPEN:-}" ]; then
	say "Giving the site a network of its own"

	# Named after the port, so a second sandbox has another one. A browser
	# outside it reaches the site through a socket file.
	#
	# A restart of the machine can leave the name without its network: no
	# command runs in it, and it is made again.
	if $SUDO ip netns list 2>/dev/null | grep "^pinegrap-$PORT\b" >/dev/null \
		&& ! $SUDO ip netns exec "pinegrap-$PORT" true 2>/dev/null; then
		$SUDO ip netns delete "pinegrap-$PORT" 2>/dev/null || true
	fi

	if { $SUDO ip netns list | grep "^pinegrap-$PORT\b" >/dev/null || $SUDO ip netns add "pinegrap-$PORT"; } 2>/dev/null \
		&& $SUDO ip netns exec "pinegrap-$PORT" ip link set lo up 2>/dev/null; then
		NETWORK="pinegrap-$PORT"
		RELAY="/tmp/pinegrap-$PORT.sock"
		inside socat "UNIX-LISTEN:$RELAY,fork,unlink-early" "TCP:127.0.0.1:$PORT" >/dev/null 2>&1 &
		socat "TCP-LISTEN:$PORT,bind=127.0.0.1,fork,reuseaddr" "UNIX-CONNECT:$RELAY" >/dev/null 2>&1 &
	else
		echo "This machine gives no network of its own; only data/config.php closes the roads out." >&2
	fi
fi

say "Starting PHP's built-in server on $BASE_URL"

# The document root is the repository root, which is also the site layout in
# production: index.php there hands every friendly URL to pinegrap/router.php,
# and the panel lives under /pinegrap/. Serving pinegrap/ itself would make the
# built-in server answer /staff-home with the login page, which redirects back
# to /staff-home in a loop as soon as someone signs in.
#
# The built-in server has no rewrite rules, so tools/sandbox_router.php plays
# the part of the root .htaccess: files that exist are served as they are, the
# data and includes folders are refused, and everything else (theme CSS, logos
# and other files from the files table, friendly URLs) runs
# pinegrap/router.php. Without it those files answer 404 and the site's pages
# open unstyled.
inside php -S "127.0.0.1:$PORT" -t "$ROOT" "$ROOT/tools/sandbox_router.php" >/tmp/pinegrap-server.log 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 20); do
	if curl -fsS -o /dev/null "$BASE_URL/pinegrap/install/" 2>/dev/null; then
		break
	fi
	sleep 1
done

if ! kill -0 "$SERVER_PID" 2>/dev/null; then
	echo "The PHP server exited. See /tmp/pinegrap-server.log" >&2
	exit 1
fi

say "Running the installer"

# The schema is built by the migration runner, which only the installer drives;
# there is no SQL dump of a complete install to load instead. The wizard is a
# plain form, so it is posted here with a CSRF token taken from the page. The
# handler only runs when the "submit" button is in the request, and a fresh
# install has to name the starter site folder it is built from.
COOKIES="$(mktemp)"

# A pipeline that finds no token fails, and would end the script here before
# the message below.
TOKEN="$(curl -fsS -c "$COOKIES" "$BASE_URL/pinegrap/install/" \
	| grep -oE "name=\"token\" value=\"[^\"]+\"" \
	| head -1 \
	| sed -E 's/.*value="([^"]+)".*/\1/' || true)"

if [ -z "$TOKEN" ]; then
	echo "Could not read the installer's CSRF token - the install page may have changed." >&2
	echo "The database, config.php and the server at $BASE_URL/pinegrap/install/ are ready; finish the wizard by hand." >&2
	exit 2
fi

# The installation runs in steps: a request that ends with
# pg_install_stream_continue("<id>") is posted again with that id, as the
# screen does, until a request finishes it.
install_post() {
	curl -fsS -b "$COOKIES" -c "$COOKIES" \
	-d "token=$TOKEN" \
	-d "submit=1" \
	-d "restore_id=$1" \
	-d "install_type=install" \
	-d "install_from_folder=english_default" \
	-d "db_host=localhost" \
	-d "db_username=$DB_USER" \
	-d "db_password=$DB_PASSWORD" \
	-d "db_database=$DB_NAME" \
	-d "admin_username=$ADMIN_USER" \
	-d "admin_password=$ADMIN_PASSWORD" \
	-d "admin_confirm_password=$ADMIN_PASSWORD" \
	-d "admin_email_address=$ADMIN_EMAIL" \
	-d "admin_confirm_email_address=$ADMIN_EMAIL" \
	-d "default_software_language=tr" \
	-d "software_update_check=false" \
	-d "send_email=false" \
	"$BASE_URL/pinegrap/install/" || true
}

RESPONSE="$(install_post "")"

for _ in $(seq 1 200); do
	CONTINUE_ID="$(printf '%s' "$RESPONSE" | grep -oE 'pg_install_stream_continue\("[a-f0-9]{16}"\)' | head -1 | grep -oE '[a-f0-9]{16}' || true)"
	if [ -z "$CONTINUE_ID" ]; then
		break
	fi
	RESPONSE="$(install_post "$CONTINUE_ID")"
done

# The schema is the only honest proof that the install worked.
TABLE_COUNT="$($SUDO mysql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAME';")"

if [ "$TABLE_COUNT" -lt 50 ]; then
	echo "The installer did not build the schema (only $TABLE_COUNT table(s) exist)." >&2
	echo "Its response is in /tmp/pinegrap-install.html; the server is still running at $BASE_URL/pinegrap/install/." >&2
	printf '%s' "$RESPONSE" > /tmp/pinegrap-install.html
	exit 2
fi

say "Saving the licence key"

# In a subshell, so that the variable is back in the environment for this one
# command alone.
(
	export PINEGRAP_LICENSE_KEY
	exec php "$ROOT/tools/sandbox_license_key.php"
) || echo "No licence key was saved; the site works without it." >&2

if [ -z "${PINEGRAP_SANDBOX_OPEN:-}" ]; then
	say "Closing the roads out"

	# After the installer, which writes config.php anew.
	php "$ROOT/tools/sandbox_closed.php" --write || { echo "data/config.php could not be written." >&2; exit 1; }
	(inside php "$ROOT/tools/sandbox_closed.php" --check) || {
		$SUDO kill "$SERVER_PID" 2>/dev/null || true
		wait "$SERVER_PID" 2>/dev/null || true
		echo "The site could ask an outside server. Its server was stopped; do not start it by hand." >&2
		echo "Run this script again on a machine where 'ip netns add' works." >&2
		exit 1
	}
fi

say "Ready"

cat <<INFO
Site        $BASE_URL
Panel       $BASE_URL/pinegrap/ (sign in as $ADMIN_USER / $ADMIN_PASSWORD)
Database    $DB_NAME as $DB_USER / $DB_PASSWORD ($TABLE_COUNT tables)
Server log  /tmp/pinegrap-server.log (PID $SERVER_PID)

Everything here lives and dies with this sandbox. data/config.php is
skip-worktree; bash tools/setup_sandbox.sh --cleanup restores it.
INFO

if [ -n "$NETWORK" ]; then
	cat <<INFO

The site reaches no outside server. A browser opens it as usual; job.php, a
script that loads the site, a local stand-in and a server started again run
beside it with this in front:
  ${SUDO:+sudo }ip netns exec $NETWORK <command>
The address of a stand-in goes into PG_VENDOR_API_URL or WS_AI_ENDPOINT at the
end of data/config.php.
INFO
fi
