<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/sandbox_closed.php: the lines a sandbox's data/config.php
 * gets, what a request then meets, and what the check says of a road that is
 * open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/sandbox_closed.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_sandbox_closed_config_keeps_the_file_and_is_added_once()
{
	foreach (array("<?php\ndefine('DB_HOST', 'localhost');\n?>", "<?php\ndefine('DB_HOST', 'localhost');\n?>\n", "<?php\ndefine('DB_HOST', 'localhost');\n") as $config) {
		$closed = sandbox_closed_config($config);

		pg_assert_same(0, strpos($closed, "<?php\ndefine('DB_HOST', 'localhost');\n// Closed by"), 'what the installer wrote stays');
		pg_assert_same(1, substr_count($closed, '?>'), 'one closing tag');
		pg_assert_same($closed, sandbox_closed_config($closed), 'a second time changes nothing');
	}
}

// The file as the site loads it: the product takes both addresses, and cURL
// goes to the dead proxy whatever the machine's own settings were.
function test_sandbox_closed_config_names_no_outside_server()
{
	$out = pg_test_php_run('foreach (array("HTTPS_PROXY", "NO_PROXY") as $name) { putenv($name . "=.example.test"); }
		$file = tempnam(sys_get_temp_dir(), "pgclosed"); file_put_contents($file, ' . var_export(sandbox_closed_config("<?php\n?>"), true) . ');
		require $file; unlink($file); define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/vendor_api.php";
		echo json_encode(array(pg_vendor_api_base(), WS_AI_ENDPOINT, getenv("HTTPS_PROXY"), getenv("https_proxy"), getenv("NO_PROXY"), isset($sandbox_proxy)));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('https://127.0.0.1:9/v1', 'https://127.0.0.1:9/v1', 'http://127.0.0.1:9', 'http://127.0.0.1:9', '127.0.0.1,localhost', false), $out);
}

function test_sandbox_closed_check_names_the_open_roads()
{
	$no = function () { return false; };
	$yes = function () { return true; };

	pg_assert_same(array('closed: no outside server can be reached', 0), sandbox_closed_said(array('cURL' => $no, 'a PHP stream' => $no)));
	pg_assert_same(array('NOT CLOSED: a PHP stream, a bare address reached an outside server', 1), sandbox_closed_said(array('cURL' => $no, 'a PHP stream' => $yes, 'a bare address' => $yes)));
}

// The installer writes data/config.php anew, so lines written before it are lost.
function test_sandbox_closed_lines_are_written_after_the_installer()
{
	$script = (string) file_get_contents(dirname(__DIR__) . '/tools/setup_sandbox.sh');

	pg_assert_true(strpos($script, 'sandbox_closed.php" --write') > strpos($script, 'say "Running the installer"'), 'after the installer');
	pg_assert_contains('inside php -S', $script, 'the server starts in the network of its own');
	pg_assert_contains('(inside php "$ROOT/tools/sandbox_closed.php" --check)', $script);
}
