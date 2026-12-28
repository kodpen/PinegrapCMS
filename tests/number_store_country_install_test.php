<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A figure written in Spanish asks the store's country
 * (pg_number_store_country()). While the installer loads the tables there is
 * a connection but no countries table yet: the figure is then written the
 * language's own way and the request goes on, where a failed query ended it
 * and no site could be installed in Spanish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

// Runs the function in its own PHP, where the database's functions are
// stand-ins: db_value() ends the request on a failed query, db_q() answers false.
function number_store_country_install_test_run($result)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function pg_number_store_country()');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);

	$code = "<?php\nclass db { public static \$con = 'open'; }\n"
		. "function db_value(\$sql) { echo 'ended'; exit; }\n"
		. "function db_q(\$sql, array \$params = array()) { return " . $result . "; }\n"
		. $body . "\necho '[' . pg_number_store_country() . ']';\n";

	$file = tempnam(sys_get_temp_dir(), 'pgn');
	file_put_contents($file, $code);
	$answer = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	return $answer;
}

function test_number_store_country_install_without_the_table_goes_on()
{
	pg_assert_same('[]', number_store_country_install_test_run('false'), 'no countries table yet: no country, and the request goes on');
}

function test_number_store_country_install_spanish_figure_without_a_country()
{
	pg_assert_same('1.234,56', pg_number_sample_for_country('es', '1.234,56', ''), 'the language\'s own way');
}
