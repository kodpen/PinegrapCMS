#!/usr/bin/env bash
#
# Pinegrap - Enterprise Website Platform
#
# Makes the PHP version CI runs the unit tests on (php-version of the first
# job of .github/workflows/php-checks.yml) the "php" of a cloud session. The
# image of a cloud session brings an older one, on which a call a newer PHP
# deprecates says nothing: the whole suite passed before the push and failed
# on CI, which nobody could see before.
#
# A cloud session runs it when it starts (a SessionStart hook in
# .claude/settings.json), or once by hand where there is no such hook. It
# changes the machine it runs on, so with --session-start it does nothing
# outside a cloud session (CLAUDE_CODE_REMOTE=true): never on anybody's own
# computer.
#
# The packages come from the PPA of Debian's PHP maintainer (ppa:ondrej/php),
# not from Ubuntu. So the key is used only when its fingerprint is the one
# written here and it is the only key in the answer, it signs that one source
# alone, only that source's list is read, only the packages named here are
# asked for, and the source is taken away again when they are in. Anything
# that does not fit (another key, no network, another distribution, no root)
# leaves the image's PHP as it is and says so in one line. Each step over the
# network has a time limit, together about a minute, and the packages are
# fetched before the first one is installed, so a slow network never leaves
# half an installation.
#
# Usage:  bash tools/install_ci_php.sh
#         bash tools/install_ci_php.sh --session-start
#                                 for a SessionStart hook; what it prints on
#                                 standard output becomes part of the
#                                 session's context
# Prints: one line, always: which PHP the session has now.
# Exit:   always 0: a session starts with the PHP it has.
#
# @author      Erdal Güral (Kodpen)
# @link        https://kodpen.com
# @copyright   2017–2026 Kodpen
# @license     https://opensource.org/licenses/mit-license.html MIT License

set -u

# The same as CI's (tests/cloud_php_version_test.php).
WANTED='8.6'
FINGERPRINT='B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6'
KEY_URL="https://keyserver.ubuntu.com/pks/lookup?op=get&search=0x$FINGERPRINT"
SOURCE_URL='https://ppa.launchpadcontent.net/ondrej/php/ubuntu'
SOURCE_SUITE='noble'
# mysql holds mysqli and pdo_mysql; xml holds dom and SimpleXML.
EXTENSIONS='mbstring mysql gd intl xml zip curl sqlite3'
LOADED='mbstring mysqli pdo_mysql gd intl dom SimpleXML zip curl pdo_sqlite'

if [ "${1:-}" = '--session-start' ] && [ "${CLAUDE_CODE_REMOTE:-}" != 'true' ]; then
	exit 0
fi

# Is this command the wanted version, with every extension?
is_wanted() {
	local modules name
	[ "$("$1" -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null)" = "$WANTED" ] || return 1
	modules=$("$1" -m 2>/dev/null)
	for name in $LOADED; do
		printf '%s\n' "$modules" | grep -qix "$name" || return 1
	done
}

same="The unit tests run on PHP $WANTED here, the version CI runs."

if is_wanted php; then
	echo "$same"
	exit 0
fi

keep() {
	local have
	have=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null)
	echo "The unit tests run on PHP ${have:-(none)} here; CI runs $WANTED ($1)."
	exit 0
}

if ! is_wanted "php$WANTED"; then

	[ "$(id -u)" = 0 ] || keep 'no root to install it'

	# shellcheck disable=SC1090
	suite=$(. "${OS_RELEASE_FILE:-/etc/os-release}" 2>/dev/null && printf '%s' "${VERSION_CODENAME:-}")
	[ "$suite" = "$SOURCE_SUITE" ] || keep "no package for this system"

	for command in curl gpg apt-get timeout update-alternatives; do
		command -v "$command" >/dev/null 2>&1 || keep "$command is missing"
	done

	work=$(mktemp -d) || keep 'no temporary folder'
	key=/etc/apt/keyrings/pinegrap-ci-php.asc
	source=/etc/apt/sources.list.d/pinegrap-ci-php.list
	trap 'rm -rf "$work" "$source" "$key"' EXIT

	curl -fsSL --proto '=https' --proto-redir '=https' --connect-timeout 5 --max-time 10 "$KEY_URL" -o "$work/key.asc" 2>/dev/null \
		|| keep 'the package key could not be fetched'

	mkdir -m 700 "$work/gnupg"
	found=$(GNUPGHOME="$work/gnupg" gpg --batch --with-colons --show-keys "$work/key.asc" 2>/dev/null \
		| awk -F: '$1 == "pub" || $1 == "sec" { main = 1 } $1 == "fpr" && main { print $10; main = 0 }')
	[ "$found" = "$FINGERPRINT" ] || keep 'the package key is not the expected one'

	packages="php$WANTED-cli"
	for name in $EXTENSIONS; do
		packages="$packages php$WANTED-$name"
	done

	mkdir -p /etc/apt/keyrings && install -m 644 "$work/key.asc" "$key" \
		&& echo "deb [signed-by=$key] $SOURCE_URL $SOURCE_SUITE main" >"$source" || keep 'the package source could not be written'

	export DEBIAN_FRONTEND=noninteractive
	wait_for_lock='-oDPkg::Lock::Timeout=10'

	# This source's list alone; the lists of the others stay as they are.
	timeout 20 apt-get update -qq "$wait_for_lock" -o "Dir::Etc::sourcelist=$source" -o Dir::Etc::sourceparts=- -o APT::Get::List-Cleanup=0 >"$work/log" 2>&1 \
		|| keep 'the package list could not be read'

	# shellcheck disable=SC2086
	timeout 35 apt-get install -y -qq --no-install-recommends --download-only "$wait_for_lock" $packages >"$work/log" 2>&1 \
		|| keep 'the packages could not be fetched'

	# No network from here on, so no time limit that would stop dpkg half way.
	# shellcheck disable=SC2086
	apt-get install -y -qq --no-install-recommends --no-download "$wait_for_lock" $packages >"$work/log" 2>&1 \
		|| keep 'the packages could not be installed'

	is_wanted "php$WANTED" || keep 'an extension is missing'

fi

# Installing a newer version may have made it "php" already.
update-alternatives --set php "$(command -v "php$WANTED")" >/dev/null 2>&1
hash -r

if is_wanted php; then
	echo "$same"
else
	keep "another php comes first on the PATH"
fi

exit 0
