#!/usr/bin/env bash
#
# Pinegrap - Enterprise Website Platform
#
# Installs Pinegrap through the real installation screen against a database
# server that is already running, and fails unless every upgrade step from the
# starter site's version up to the last version of versions.php went through
# and the data/config.php it wrote runs and names the database it was given.
# A fresh installation loads a starter site (data/backups/<starter>/sql.sql,
# taken at 2021.3) and runs the whole schema history from there, so this is
# the check that the steps run on a given MySQL or MariaDB version. The
# installation is run twice: the second run is a reinstallation into the same
# database, over the tables of the first.
#
# Then a backup of that site, with older character sets, is restored through the
# same screen. After every run each column must have the character set and
# comparison an upgraded site has (tools/check_exact_columns.php).
#
# The reinstallation loads another starter site (tests/fixtures/turkish_default)
# and a third run a new site from the baseline (includes/install/baseline.sql):
# the tables of all three must have one shape, or a site that went through the
# upgrades differs from a new one.
#
# Before that restore the site is made one that was installed before the
# installer kept the columns' character sets, and upgraded from the version
# before the newest, twice: every table must be as it was.
#
# With PANEL_SMOKE=1 it then signs in to the panel and opens the dashboard and
# every screen of the main menu once, and fails on a fatal error
# (panel_smoke() below, tools/panel_smoke.php).
#
# With SITE_SMOKE=1 the site of the first run is walked before the second: its
# own pages, as a visitor, a buyer, a customer and the administrator
# (site_smoke() below, tools/site_smoke.php).
#
# With DESIGN_DATABASE set to a second, empty database of the same user it also
# installs a new site with a design template there (design_install() below) and
# with SITE_SMOKE=1 opens its pages too.
#
# CI runs it once per database server (.github/workflows/install-check.yml),
# the panel smoke and the design template on one of them each, the site smoke
# on both.
# Locally: start a server, create an empty database and a user for it, then
#
#   PANEL_SMOKE=1 SITE_SMOKE=1 DB_HOST=127.0.0.1 DB_USERNAME=pinegrap DB_PASSWORD=pinegrap \
#   DB_DATABASE=pinegrap bash tools/check_install.sh [starter] [port]
#
# starter defaults to english_default, port to 8000. It overwrites
# pinegrap/data/config.php and the Pinegrap tables of that database, so never
# point it at a site.
#
# @author      Erdal Güral (Kodpen)
# @link        https://kodpen.com
# @copyright   2017–2026 Kodpen
# @license     https://opensource.org/licenses/mit-license.html MIT License

set -euo pipefail

STARTER="${1:-english_default}"
PORT="${2:-8000}"

: "${DB_HOST:?DB_HOST is not set}"
: "${DB_USERNAME:?DB_USERNAME is not set}"
: "${DB_PASSWORD:?DB_PASSWORD is not set}"
: "${DB_DATABASE:?DB_DATABASE is not set}"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_ROOT="$ROOT/pinegrap"
BASE_URL="http://127.0.0.1:$PORT"
WORK="$(mktemp -d)"

# The last version of the package: the number the database has to end on.
EXPECTED="$(php -r 'define("INSTALL_OR_UPDATE", true); $v = include $argv[1]; echo end($v);' "$WEB_ROOT/includes/migrations/versions.php")"

SERVER_PID=""

cleanup() {
	if [ -n "$SERVER_PID" ]; then
		kill "$SERVER_PID" 2>/dev/null || true
	fi
}

trap cleanup EXIT

# What PHP would hand to the host's mail program lands in a file here.
printf '#!/bin/sh\ncat >> "%s/mail.txt"\n' "$WORK" > "$WORK/sendmail"
chmod +x "$WORK/sendmail"

# The router stands in for the web server's rewrite rules, which give the
# site's addresses to pinegrap/router.php. opcache looks at each file on every
# request: by default it would keep a config.php for two seconds, and an
# installation that starts right after a walk would meet the site before it.
php -d opcache.revalidate_freq=0 -d "sendmail_path=$WORK/sendmail" -S "127.0.0.1:$PORT" -t "$ROOT" "$ROOT/tools/sandbox_router.php" > "$WORK/server.log" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 30); do
	if curl -fsS -o /dev/null "$BASE_URL/pinegrap/install/" 2>/dev/null; then
		break
	fi
	sleep 1
done

# The version string the server gives, for the report.
SERVER_VERSION="$(php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c = @mysqli_connect($argv[1], $argv[2], $argv[3], $argv[4]); echo $c ? mysqli_get_server_info($c) : "no connection: " . mysqli_connect_error();' "$DB_HOST" "$DB_USERNAME" "$DB_PASSWORD" "$DB_DATABASE")"

echo "Database server: $SERVER_VERSION"
echo "Starter site:    $STARTER"
echo "Expected:        $EXPECTED"

# The first value a query gives on the database being installed, '' when it fails.
db_answer() {
	php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c = @mysqli_connect($argv[1], $argv[2], $argv[3], $argv[4]); $r = $c ? @mysqli_query($c, $argv[5]) : false; $row = $r ? mysqli_fetch_row($r) : null; echo $row ? $row[0] : "";' "$DB_HOST" "$DB_USERNAME" "$DB_PASSWORD" "$DATABASE" "$1"
}

# Runs a statement on that database; fails when it does.
db_run() {
	php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c = @mysqli_connect($argv[1], $argv[2], $argv[3], $argv[4]); exit(($c && @mysqli_query($c, $argv[5])) ? 0 : 1);' "$DB_HOST" "$DB_USERNAME" "$DB_PASSWORD" "$DATABASE" "$1"
}

token_from() {
	grep -oE 'name="token" value="[^"]+"' "$1" | head -1 | sed -E 's/.*value="([^"]+)".*/\1/' || true
}

# What design_install() posts beside the fields of every installation, and the
# database it installs into.
EXTRA=()
DATABASE="$DB_DATABASE"

# One installation: the form is posted, and as long as the answer asks for the next step of
# loading the starter site it is posted again with the id of that load.
install_once() {
	local label="$1"
	local cookies="$WORK/cookies_$label.txt"
	local answer="$WORK/answer_$label.html"
	local form="$WORK/form_$label.html"
	local token restore_id restore_accept

	# The installer only runs against a config file without connection details; the
	# second run replaces the first one's tables, as a reinstallation does.
	if [ "$label" != "design" ]; then
		printf '<?php ?>' > "$WEB_ROOT/data/config.php"
	fi
	rm -f "$WEB_ROOT/data/temp/upgrade_last.json" "$WEB_ROOT/data/temp/upgrade_running.json"

	curl -fsS -c "$cookies" "$BASE_URL/pinegrap/install/" > "$form"

	token="$(token_from "$form")"

	if [ -z "$token" ]; then
		echo "The installation screen has no CSRF token; it may have changed." >&2
		return 1
	fi

	restore_id=""
	restore_accept=""

	for _ in $(seq 1 100); do
		curl -sS -m 1800 -b "$cookies" -c "$cookies" \
			-d "token=$token" \
			-d "submit=1" \
			-d "install_type=install" \
			-d "install_from_folder=$STARTER" \
			-d "db_host=$DB_HOST" \
			-d "db_username=$DB_USERNAME" \
			-d "db_password=$DB_PASSWORD" \
			-d "db_database=$DATABASE" \
			-d "admin_username=admin" \
			-d "admin_password=Check-Install-2026" \
			-d "admin_confirm_password=Check-Install-2026" \
			-d "admin_email_address=admin@example.test" \
			-d "admin_confirm_email_address=admin@example.test" \
			-d "default_software_language=en" \
			-d "software_update_check=false" \
			-d "send_email=false" \
			-d "reinstall_software=1" \
			${restore_id:+-d "restore_id=$restore_id"} \
			${restore_accept:+-d "restore_accept=$restore_accept"} \
			"${EXTRA[@]}" \
			"$BASE_URL/pinegrap/install/" > "$answer"

		restore_id="$(grep -oE 'pg_install_stream_continue\("[^"]+"\)' "$answer" | head -1 | sed -E 's/.*\("([^"]+)"\).*/\1/' || true)"

		# The Turkish starter of the tests holds only the text parts of its files, so the
		# screen asks before it goes on; any other run that is asked fails.
		if [ -z "$restore_id" ] && [ -z "$restore_accept" ] && [ "$label" = "reinstall" ]; then
			restore_accept="$(grep 'id="pg_restore_question"' "$answer" | grep -oE "restore_accept[^>]*" | grep -oE '[a-f0-9]{16}' | head -1 || true)"
			restore_id="$restore_accept"
		fi

		if [ -z "$restore_id" ]; then
			break
		fi

		# the next step is posted with the token of this answer, or of a fresh form
		token="$(token_from "$answer")"

		if [ -z "$token" ]; then
			curl -fsS -b "$cookies" -c "$cookies" "$BASE_URL/pinegrap/install/" > "$form"
			token="$(token_from "$form")"
		fi
	done

	# The steps the screen reported, one per line.
	grep -oE 'pg_install_stream_step\([^;]*' "$answer" | sed -E 's/^pg_install_stream_step\(//' > "$WORK/steps_$label.txt" || true

	local version
	version="$(db_answer "SELECT version FROM config")"

	if grep -q '"error", [0-9]*)$' "$WORK/steps_$label.txt" || [ "$version" != "$EXPECTED" ] || ! grep -q 'The installation is complete' "$WORK/steps_$label.txt"; then
		echo "FAIL ($label): the database is at '${version:-nothing}', expected $EXPECTED." >&2
		echo "Last steps of the screen:" >&2
		tail -5 "$WORK/steps_$label.txt" >&2 || true
		if [ ! -s "$WORK/steps_$label.txt" ]; then
			# no steps at all: the form refused the post, so show what it said
			curl -fsS -b "$cookies" "$BASE_URL/pinegrap/install/" | grep -oE 'class="[^"]*(alert|invalid-feedback|text-danger)[^"]*"[^>]*>[^<]{1,400}' | head -5 >&2 || true
		fi
		echo "Server log:" >&2
		grep -E 'pinegrap upgrade|PHP (Fatal|Warning)' "$WORK/server.log" | tail -10 >&2 || true
		return 1
	fi

	# The version above is read with this script's own connection, so a config.php the
	# installer wrote but PHP cannot parse (a password with a quote in it) would still pass.
	# The site only works when the file runs and names the database it was given.
	if ! php -r 'include $argv[1]; exit(((DB_HOST === $argv[2]) && (DB_USERNAME === $argv[3]) && (DB_PASSWORD === $argv[4]) && (DB_DATABASE === $argv[5])) ? 0 : 1);' \
		"$WEB_ROOT/data/config.php" "$DB_HOST" "$DB_USERNAME" "$DB_PASSWORD" "$DATABASE" > /dev/null 2>&1; then
		echo "FAIL ($label): data/config.php does not run, or does not hold the database it was given." >&2
		php -l "$WEB_ROOT/data/config.php" >&2 || true
		return 1
	fi

	if ! php "$ROOT/tools/check_exact_columns.php" check > "$WORK/columns_$label.txt" 2>&1; then
		echo "FAIL ($label): columns without their character set or comparison:" >&2
		head -20 "$WORK/columns_$label.txt" >&2
		return 1
	fi

	echo "OK ($label): $(wc -l < "$WORK/steps_$label.txt") steps, the database is at $version. $(tail -1 "$WORK/columns_$label.txt")"
}

# The tables have the shape the first installation left.
same_shape() {
	if ! php "$ROOT/tools/check_exact_columns.php" same-shape "$WORK/first_shape.json" > "$WORK/same_$1.txt" 2>&1; then
		echo "FAIL ($1): the tables differ from those of the first installation:" >&2
		head -20 "$WORK/same_$1.txt" >&2
		return 1
	fi

	echo "OK ($1): $(tail -1 "$WORK/same_$1.txt")"
}

# The starter sites and the baseline end in one shape.
installs_have_one_shape() {
	local folder="turkish_default"
	local made=""

	php "$ROOT/tools/check_exact_columns.php" shape "$WORK/first_shape.json" > /dev/null

	if [ ! -d "$WEB_ROOT/data/backups/$folder" ]; then
		cp -r "$ROOT/tests/fixtures/$folder" "$WEB_ROOT/data/backups/$folder"
		made=1
	fi

	STARTER="$folder" install_once reinstall || return 1

	if [ -n "$made" ]; then
		rm -rf "${WEB_ROOT:?}/data/backups/$folder"
	fi

	same_shape reinstall || return 1

	EXTRA=(-d "design_template=later")
	install_once baseline || return 1
	EXTRA=()
	same_shape baseline
}

# A site installed earlier, upgraded by the command line; the second upgrade
# finds everything in place.
upgrade_earlier_site() {
	local shape="$WORK/shape.json"
	local run

	for run in first second; do
		if [ "$run" = "first" ]; then
			php "$ROOT/tools/check_exact_columns.php" earlier-site "$shape" > "$WORK/earlier.txt" 2>&1 || { echo "FAIL (upgrade): the earlier site was not made." >&2; tail -5 "$WORK/earlier.txt" >&2; return 1; }
		else
			db_run "UPDATE config SET version = '$(sed -nE 's/.* at ([0-9.]+)\.$/\1/p' "$WORK/earlier.txt")'"
		fi

		(cd "$WEB_ROOT/install" && php index.php automated_upgrade) > "$WORK/upgrade_$run.txt" 2>&1 || true

		if [ "$(db_answer "SELECT version FROM config")" != "$EXPECTED" ]; then
			echo "FAIL (upgrade, $run): the database is not at $EXPECTED." >&2
			tail -5 "$WORK/upgrade_$run.txt" >&2
			return 1
		fi

		if ! php "$ROOT/tools/check_exact_columns.php" updated "$shape" > "$WORK/updated_$run.txt" 2>&1; then
			echo "FAIL (upgrade, $run): the tables are not as on a new site:" >&2
			head -20 "$WORK/updated_$run.txt" >&2
			return 1
		fi

		echo "OK (upgrade, $run): $(tail -1 "$WORK/updated_$run.txt")"
	done

	db_run "DELETE FROM page_click_daily WHERE id = 'check'"
	db_run "DELETE FROM iyzipay_3ds_state WHERE conversation_id = 'check-dated'"
}

# A backup whose columns have older character sets, restored over the site.
restore_old_backup() {
	local folder="check_install_old"

	if ! php "$ROOT/tools/check_exact_columns.php" old-backup "$folder" > "$WORK/backup.txt" 2>&1; then
		echo "FAIL (restore): the backup was not written." >&2
		tail -5 "$WORK/backup.txt" >&2
		return 1
	fi

	STARTER="$folder" install_once restore || return 1
	rm -rf "${WEB_ROOT:?}/data/backups/$folder"
}

# A new site with the Online Store template, for a shop in Australia, while
# data/config.php already names the database and the database is still empty:
# the template is read before the first table is there. The browser builds the
# layouts of the template's widgets; here each is a root with one text, of the
# kinds the installation screen lists. The second request then writes the
# design, and the site must speak its country's tax word and calling code.
design_install() {
	local starters key design
	DATABASE="$DESIGN_DATABASE"

	if [ "$(db_answer "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")" != "0" ]; then
		echo "FAIL (design): the database $DESIGN_DATABASE is not empty, or cannot be read." >&2
		return 1
	fi

	php -r 'echo "<?php\n"; foreach (array("DB_HOST", "DB_USERNAME", "DB_PASSWORD", "DB_DATABASE") as $i => $name) { echo "define(" . var_export($name, true) . ", " . var_export($argv[$i + 1], true) . ");\n"; }' \
		"$DB_HOST" "$DB_USERNAME" "$DB_PASSWORD" "$DATABASE" > "$WEB_ROOT/data/config.php"

	# The built-in server's opcache keeps the last config.php for two seconds.
	sleep 3

	curl -fsS "$BASE_URL/pinegrap/install/" > "$WORK/design_form.html"
	starters="$(php -r '
		$html = (string) file_get_contents($argv[1]);
		$card = preg_match("/<[^>]*data-design=\"pinegrap-store\"[^>]*>/", $html, $m) ? $m[0] : "";
		$kinds = preg_match("/data-kinds=\"([^\"]*)\"/", $card, $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES), true) : null;
		$trees = array();
		foreach ((array) $kinds as $kind) {
			$trees[$kind] = array("id" => "root", "type" => "root", "props" => new stdClass(), "children" => array(
				array("id" => "n1", "type" => "semantic", "props" => array("tag" => "p", "text" => "VAT"), "children" => array())));
		}
		echo $trees ? json_encode($trees) : "";' "$WORK/design_form.html")"

	if [ -z "$starters" ]; then
		echo "FAIL (design): the installation screen lists no Online Store template with its widgets." >&2
		return 1
	fi

	EXTRA=(-d "design_template=pinegrap-store" --data-urlencode "design_template_starters=$starters" -d "install_country=AU")
	install_once design || return 1

	key="$(grep -oE 'data-key=[\\]*"[a-f0-9]{32}' "$WORK/answer_design.html" | head -1 | grep -oE '[a-f0-9]{32}$' || true)"
	design="$(curl -sS -m 300 -d "key=$key" "$BASE_URL/pinegrap/install/?install_action=design_template")"

	if ! printf '%s' "$design" | grep -q '"ok":true'; then
		echo "FAIL (design): the design template was not written: $(printf '%s' "$design" | head -c 500)" >&2
		return 1
	fi

	if [ "$(db_answer "SELECT erp_tax_name FROM config")" != "GST" ] \
		|| ! curl -fsS "$BASE_URL/" -o "$WORK/design_home.html" \
		|| ! grep -q 'tel:+61' "$WORK/design_home.html"; then
		echo "FAIL (design): the shop has no tax word or calling code of its country, or its home page does not open." >&2
		return 1
	fi

	echo "OK (design): $(db_answer "SELECT COUNT(*) FROM page") pages from the Online Store template."
}

# The size of a file in bytes, 0 when it is not there.
size_of() {
	if [ -f "$1" ]; then
		wc -c < "$1" | tr -d ' '
	else
		echo 0
	fi
}

# The panel smoke: signs in as the administrator the installation made, opens
# the dashboard and requests each address of the main menu's own links once
# with GET (tools/panel_smoke.php picks them and judges each answer). Only a
# fatal error fails: a status of 500 or above, "Fatal error" or "Uncaught" in
# the body, a new "PHP Fatal" line in the server's log or a new fatal entry in
# the panel's own error log, which says why the panel answered a 500. It posts
# no form but the sign-in and follows no link that acts.
panel_smoke() {
	local cookies="$WORK/cookies_smoke.txt"
	local page="$WORK/smoke_page.html"
	local error_log="$WEB_ROOT/data/temp/php_errors.log"
	local token status offset error_offset reason url
	local failures=0 count=0

	curl -fsS -c "$cookies" "$BASE_URL/pinegrap/" > "$page"
	token="$(token_from "$page")"

	if [ -z "$token" ]; then
		echo "FAIL (panel smoke): the sign-in screen has no CSRF token; it may have changed." >&2
		return 1
	fi

	curl -sS -o /dev/null -b "$cookies" -c "$cookies" \
		-d "token=$token" \
		-d "email=admin" \
		-d "password=Check-Install-2026" \
		-d "send_to=" \
		-d "require_cookies=true" \
		"$BASE_URL/pinegrap/index.php"

	# The dashboard is the first page checked, and its menu gives the rest.
	offset="$(size_of "$WORK/server.log")"
	error_offset="$(size_of "$error_log")"
	status="$(curl -sS -m 120 -o "$page" -w '%{http_code}' -b "$cookies" -c "$cookies" "$BASE_URL/pinegrap/welcome.php" || echo 0)"

	if ! reason="$(php "$ROOT/tools/panel_smoke.php" check "$status" "$page" "$WORK/server.log" "$offset" "$error_log" "$error_offset")"; then
		echo "FAIL (panel smoke): /pinegrap/welcome.php: $reason" >&2
		return 1
	fi

	php "$ROOT/tools/panel_smoke.php" urls "$page" /pinegrap/ > "$WORK/smoke_urls.txt"

	if [ ! -s "$WORK/smoke_urls.txt" ]; then
		echo "FAIL (panel smoke): the dashboard has no main menu; the sign-in may have been refused." >&2
		grep -oE '<title>[^<]*' "$page" >&2 || true
		return 1
	fi

	while IFS= read -r url; do
		count=$((count + 1))
		offset="$(size_of "$WORK/server.log")"
		error_offset="$(size_of "$error_log")"
		status="$(curl -sS -m 120 -o "$page" -w '%{http_code}' -b "$cookies" -c "$cookies" "$BASE_URL$url" || echo 0)"

		if ! reason="$(php "$ROOT/tools/panel_smoke.php" check "$status" "$page" "$WORK/server.log" "$offset" "$error_log" "$error_offset")"; then
			echo "FAIL (panel smoke): $url: $reason" >&2
			failures=$((failures + 1))
		fi
	done < "$WORK/smoke_urls.txt"

	if [ "$failures" -gt 0 ]; then
		echo "FAIL (panel smoke): $failures of $count menu addresses stopped with a fatal error." >&2
		return 1
	fi

	echo "OK (panel smoke): the dashboard and $count menu addresses opened without a fatal error."
}

# The site smoke: one walk of tools/site_smoke.php over the pages of the site
# that is installed now. It places no order and sends no mail.
site_smoke() {
	rm -f "$WORK/mail.txt"

	DB_DATABASE="$DATABASE" php "$ROOT/tools/site_smoke.php" "$1" "$BASE_URL" "$WORK/server.log" "$WEB_ROOT/data/temp/php_errors.log" || return 1

	if [ -s "$WORK/mail.txt" ]; then
		echo "FAIL (site smoke, $1): the walk sent a mail:" >&2
		head -20 "$WORK/mail.txt" >&2
		return 1
	fi
}

install_once install

# While the starter site is there: the installations after it replace it. A
# failure is counted and the installations are still checked.
SITE_FAILURES=0

if [ "${SITE_SMOKE:-}" = "1" ]; then
	site_smoke walk || SITE_FAILURES=$((SITE_FAILURES + 1))
	site_smoke system || SITE_FAILURES=$((SITE_FAILURES + 1))
fi

installs_have_one_shape
upgrade_earlier_site
restore_old_backup

# One database server of the CI matrix runs it (PANEL_SMOKE=1): the others
# would repeat the same PHP.
if [ "${PANEL_SMOKE:-}" = "1" ]; then
	panel_smoke
fi

if [ -n "${DESIGN_DATABASE:-}" ]; then
	design_install

	if [ "${SITE_SMOKE:-}" = "1" ]; then
		site_smoke designer || SITE_FAILURES=$((SITE_FAILURES + 1))
	fi
fi

if [ "$SITE_FAILURES" -gt 0 ]; then
	echo "FAIL: $SITE_FAILURES walks of the site's pages failed (FAIL (site smoke) above)." >&2
	exit 1
fi
