<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the country in the place line of an ERP account's address
 * (erp_address_locality() in includes/erp/accounts.php): the account's drawer
 * and the invoice, quote, purchase order and reconciliation PDFs name a
 * country abroad in the language of the words beside it, and
 * erp_country_name() keeps the stored name other systems are sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The place lines of a store in Turkey, in a process of its own with the real
// lang() and a fake db layer. Null when PHP cannot be started again.
function erp_address_country_test_run()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpaddr');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('SOFTWARE_LANGUAGE', 'es');

function escape($value) { return addslashes((string) $value); }
function db_items($sql)
{
	return array(
		array('code' => 'DE', 'name' => 'Germany'),
		array('code' => 'TR', 'name' => 'Turkey'),
		array('code' => 'FR', 'name' => 'Our French branch'),
	);
}
function db_value($sql)
{
	if (strpos($sql, 'default_selected') !== false) {
		return 'TR';
	}
	return (strpos($sql, "'DE'") !== false) ? 'Germany' : '';
}

require $pg_dir . '/includes/fn/lang_files.php';
require $pg_dir . '/includes/fn/lang.php';
require $pg_dir . '/includes/fn/translate.php';
require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/geo.php';
require $pg_dir . '/includes/erp/accounts.php';

$berlin = array('postcode' => '10115', 'city' => 'Berlin', 'district' => '', 'state' => '');
$line = function () use ($berlin) {
	return erp_address_locality($berlin, 'DE');
};

echo json_encode(array(
	'es' => $line(),
	'tr' => pg_tr_hold_language('tr', $line),
	'en' => pg_tr_hold_language('en', $line),
	'es_again' => $line(),
	'edited' => erp_address_locality(array('city' => 'Lyon'), 'FR'),
	'home' => erp_address_locality(array('city' => 'Ankara'), 'tr'),
	'without' => erp_address_locality($berlin, 'DE', false),
	'stored' => erp_country_name('de'),
	'same' => erp_address_locality(array('city' => 'Dubai', 'state' => 'DUBAI'), 'AE', false),
	'other' => erp_address_locality(array('postcode' => '400001', 'city' => 'Cluj-Napoca', 'state' => 'CJ'), 'RO', false),
));
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n");

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return is_array($result) ? $result : array('error' => implode("\n", $lines));
}

// The country follows the language lang() speaks at that moment, a name the
// administrator typed is printed as typed, and the store's own country is
// left out.
function test_erp_address_locality_names_the_country_in_the_language()
{
	$run = erp_address_country_test_run();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		'es' => '10115 Berlin, Alemania',
		'tr' => '10115 Berlin, Almanya',
		'en' => '10115 Berlin, Germany',
		'es_again' => '10115 Berlin, Alemania',
		'edited' => 'Lyon, Our French branch',
		'home' => 'Ankara',
		'without' => '10115 Berlin',
		'stored' => 'Germany',
		'same' => 'Dubai',
		'other' => '400001 Cluj-Napoca, CJ',
	), $run);
}

// Every place named in the issue prints that line; Paraşüt is sent the stored
// name.
function test_erp_address_country_callers()
{
	$read = function ($path) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $path);
	};

	pg_assert_contains("erp_address_lines(\$account, (string) \$account['country_code'])", $read('drawer.php'), 'the account drawer');
	pg_assert_contains("\$account['locality'] = erp_address_locality(\$account, \$account['country']);", $read('document.php'), 'invoice, quote and purchase order');
	pg_assert_contains("\$account['locality'] = erp_address_locality(\$account, \$account['country']);", $read('reconciliation.php'), 'the reconciliation letter');
	pg_assert_contains('return erp_country_name($code);', $read('edoc/parasut.php'), 'Paraşüt');
}
