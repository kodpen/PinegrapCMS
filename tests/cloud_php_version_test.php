<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/install_ci_php.sh, which gives a cloud session the PHP
 * version CI runs the unit tests on: one version in both places, nothing
 * done outside a cloud session or when the version is there, and no package
 * source used with a key that is not the expected one alone. The commands it
 * would change the machine with are stood in for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function cloud_php_version_test_script()
{
	return (string) file_get_contents(dirname(__DIR__) . '/tools/install_ci_php.sh');
}

// Runs the script with commands of the test's own first on the PATH: a php
// of the given version, a key server that answers with the given keys and an
// apt-get that only writes down that it was called. Null without a shell.
function cloud_php_version_test_run($version, $fingerprints, $remote = 'true', $suite = 'noble', $user = 0)
{
	if ((DIRECTORY_SEPARATOR === '\\') || !function_exists('exec')) {
		return null;
	}

	$dir = sys_get_temp_dir() . '/pgciphp' . bin2hex(random_bytes(6));
	mkdir($dir);
	$keys = '';

	foreach ($fingerprints as $fingerprint) {
		$keys .= "pub:-:4096:1:0:0:::-:::scESC::::::23::0:\nfpr:::::::::" . $fingerprint . ":\nsub:-:4096:1:0:0:::::::e::::::23:\nfpr:::::::::SUBKEY:\n";
	}

	$stubs = array(
		'php'                 => 'case "$1" in -r) printf %s ' . escapeshellarg($version) . ';; -m) printf "%s\n" mbstring mysqli pdo_mysql gd intl dom SimpleXML zip curl pdo_sqlite;; esac',
		'php8.6'              => 'exit 1',
		'id'                  => 'echo ' . (int) $user,
		'curl'                => 'echo curl >>' . escapeshellarg($dir . '/log') . '; while [ $# -gt 0 ]; do [ "$1" = -o ] && : >"$2"; shift; done',
		'gpg'                 => 'cat ' . escapeshellarg($dir . '/keys'),
		'apt-get'             => 'echo apt-get >>' . escapeshellarg($dir . '/log') . '; exit 1',
		'update-alternatives' => 'echo alternatives >>' . escapeshellarg($dir . '/log'),
	);

	foreach ($stubs as $name => $body) {
		file_put_contents($dir . '/' . $name, "#!/bin/sh\n" . $body . "\n");
		chmod($dir . '/' . $name, 0755);
	}

	file_put_contents($dir . '/keys', $keys);
	file_put_contents($dir . '/os', 'VERSION_CODENAME=' . $suite . "\n");
	file_put_contents($dir . '/log', '');
	$lines = array();
	$code = 1;
	exec('PATH=' . escapeshellarg($dir) . ':"$PATH" OS_RELEASE_FILE=' . escapeshellarg($dir . '/os') . ' CLAUDE_CODE_REMOTE=' . escapeshellarg($remote)
		. ' bash ' . escapeshellarg(dirname(__DIR__) . '/tools/install_ci_php.sh') . ' --session-start 2>&1', $lines, $code);
	$out = array('code' => $code, 'said' => implode("\n", $lines), 'called' => trim((string) file_get_contents($dir . '/log')));

	foreach ((array) glob($dir . '/*') as $file) {
		unlink($file);
	}

	rmdir($dir);

	return $out;
}

function test_cloud_php_version_is_the_one_ci_runs()
{
	$workflow = (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/php-checks.yml');

	pg_assert_same(1, preg_match('/php-version: "([0-9.]+)"/', $workflow, $ci), 'the version of the unit test job');
	pg_assert_same(1, preg_match("/^WANTED='([0-9.]+)'$/m", cloud_php_version_test_script(), $here));
	pg_assert_same($ci[1] ?? '', $here[1] ?? '', 'raise php-checks.yml and tools/install_ci_php.sh together');
}

function test_cloud_php_version_leaves_the_machine_alone()
{
	$expected = 'B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6';
	$own = cloud_php_version_test_run('8.3', array($expected), '');

	if ($own === null) {
		return;
	}

	pg_assert_same(array('code' => 0, 'said' => '', 'called' => ''), $own, 'somebody\'s own computer: nothing is done or said');

	$user = cloud_php_version_test_run('8.3', array($expected), 'true', 'noble', 1000);
	pg_assert_same(array('code' => 0, 'said' => 'The unit tests run on PHP 8.3 here; CI runs 8.6 (no root to install it).', 'called' => ''), $user, 'no root');

	pg_assert_same('', cloud_php_version_test_run('8.3', array($expected), 'true', '')['called'], 'a system without a name');
	pg_assert_same(array('code' => 0, 'said' => 'The unit tests run on PHP 8.6 here, the version CI runs.', 'called' => ''), cloud_php_version_test_run('8.6', array($expected)), 'the version is there: no network');

	$other = cloud_php_version_test_run('8.3', array($expected), 'true', 'jammy');
	pg_assert_same('', $other['called'], 'another distribution');
	pg_assert_same('The unit tests run on PHP 8.3 here; CI runs 8.6 (no package for this system).', $other['said']);

	// Another key, a second key beside the expected one, no key at all.
	foreach (array(array('0000000000000000000000000000000000000000'), array($expected, '0000000000000000000000000000000000000000'), array()) as $keys) {
		$run = cloud_php_version_test_run('8.3', $keys);
		pg_assert_same(0, $run['code']);
		pg_assert_same('curl', $run['called'], count($keys) . ' key(s): no package is asked for');
		pg_assert_contains('the package key is not the expected one', $run['said']);
	}
}

function test_cloud_php_version_source_is_held_narrow()
{
	$script = cloud_php_version_test_script();

	pg_assert_contains('deb [signed-by=$key] $SOURCE_URL $SOURCE_SUITE main', $script, 'that key for that source alone');
	pg_assert_contains('-o Dir::Etc::sourceparts=-', $script, 'only its list is read');
	pg_assert_contains('trap \'rm -rf "$work" "$source" "$key"\' EXIT', $script, 'and it does not stay');
	pg_assert_true(strpos($script, '[ "$found" = "$FINGERPRINT" ]') < strpos($script, 'install -m 644 "$work/key.asc" "$key"'), 'compared before it is used');
	pg_assert_true(strpos($script, '--download-only') < strpos($script, '--no-download'), 'fetched whole before the first is installed');
	pg_assert_same(false, strpos($script, 'allow-unauthenticated'));
}
