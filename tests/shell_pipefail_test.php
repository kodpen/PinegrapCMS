<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * No shell script or CI step that runs under pipefail asks "command | grep -q":
 * grep ends at the first match, the command still writing is stopped by the
 * closed pipe, and the match counts as a failure. The output is read to its
 * end first and grep gets it with <<<. printf '%s' of one value is allowed: it
 * writes a short line in one go, before grep can end.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The numbers of the lines of a script that hand a command's output to grep -q
// under pipefail.
function pg_test_pipefail_lines($source)
{
	$lines = array();

	if (!preg_match('/^\s*set\s.*\bpipefail\b/m', $source)) {
		return $lines;
	}

	foreach (preg_split('/\r?\n/', $source) as $index => $line) {
		if (preg_match('/^\s*#/', $line) || !preg_match('/^(.*?)(?<!\|)\|\s*grep\s+(?:-\S+\s+)*(?:-[a-zA-Z]*q|--quiet\b)/', $line, $m)) {
			continue;
		}

		if (!preg_match('/\bprintf \'%s\' "\$\w+"\s*$/', $m[1])) {
			$lines[] = $index + 1;
		}
	}

	return $lines;
}

function test_shell_pipefail_finds_the_early_end()
{
	$head = "set -euo pipefail\n";

	pg_assert_same(array(2), pg_test_pipefail_lines($head . "if ! php -m | grep -qi '^mysqli$'; then"));
	pg_assert_same(array(2), pg_test_pipefail_lines($head . "printf '%s\\n' \"\$list\" | grep -E -q x"));
	pg_assert_same(array(3), pg_test_pipefail_lines($head . "true\n\t| grep --quiet x"));
	pg_assert_same(array(), pg_test_pipefail_lines("set -u\nphp -m | grep -q x"), 'no pipefail');
	pg_assert_same(array(), pg_test_pipefail_lines($head . "grep -q x <<< \"\$LIST\" || grep -q y file\n# php -m | grep -q x"));
	pg_assert_same(array(), pg_test_pipefail_lines($head . "if ! printf '%s' \"\$design\" | grep -q x; then"), 'one short value');
}

function test_shell_pipefail_no_script_ends_a_pipe_early()
{
	$root = dirname(__DIR__);
	$files = array_merge(glob($root . '/tools/*.sh'), glob($root . '/docker/*.sh'), glob($root . '/.github/workflows/*.yml'));

	pg_assert_true(count($files) > 10, 'the scripts were read');

	foreach ($files as $file) {
		pg_assert_same(array(), pg_test_pipefail_lines((string) file_get_contents($file)), basename($file));
	}
}
