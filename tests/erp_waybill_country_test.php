<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the countries of a delivery note: the recipient's country select
 * lists them by their name in the panel's language, the store's country
 * first, and the note's page, PDF and drawer name a recipient abroad in the
 * same words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_form.php');

function erp_waybill_country_test_rows()
{
	return array(
		array('code' => 'DE', 'name' => 'Germany'),
		array('code' => 'ES', 'name' => 'Spain'),
		array('code' => 'tr', 'name' => 'Turkey'),
		array('code' => 'US', 'name' => 'United States'),
		array('code' => 'TR', 'name' => 'Türkiye'),
	);
}

// The options carry the translated name, in the order of that name after the
// store's country; the value stays the code the note stores.
function test_erp_waybill_country_options_in_the_panel_language()
{
	$names = array(
		'es' => array('Turquía' => 'TR', 'Alemania' => 'DE', 'España' => 'ES', 'Estados Unidos' => 'US'),
		'tr' => array('Türkiye' => 'TR', 'Almanya' => 'DE', 'Amerika Birleşik Devletleri' => 'US', 'İspanya' => 'ES'),
	);

	foreach ($names as $language => $expected) {
		$options = pg_tr_hold_language($language, function () {
			return erp_waybill_country_options(erp_waybill_country_test_rows(), 'TR');
		});

		if (class_exists('Collator')) {
			pg_assert_same($expected, $options, $language);
		} else {
			ksort($expected);
			ksort($options);
			pg_assert_same($expected, $options, $language);
		}
	}
}

// A store without a home country gets the plain sorted list and no empty
// choice; a store whose list is empty keeps one country to choose.
function test_erp_waybill_country_options_without_a_store_country()
{
	$options = erp_waybill_country_options(erp_waybill_country_test_rows(), '');

	pg_assert_false(in_array('', $options, true), 'no empty choice');
	pg_assert_same(4, count($options), 'one option a code');
	pg_assert_same('DE', reset($options), 'the first by name');

	pg_assert_same(array('TR' => 'TR'), erp_waybill_country_options(array(), ''));
	pg_assert_same(array('TR' => 'TR'), erp_waybill_country_options(array(), 'DE'));
}

// Two countries an administrator gave one name both stay choosable, and a
// name is escaped for the select.
function test_erp_waybill_country_options_keep_both_of_a_shared_name()
{
	$options = erp_waybill_country_options(array(
		array('code' => 'XA', 'name' => 'North & South'),
		array('code' => 'XB', 'name' => 'North & South'),
	), 'XB');

	pg_assert_same(array('North &amp; South (XB)' => 'XB', 'North &amp; South' => 'XA'), $options);
}

// The place line of a note in a process of its own, whose store is in Turkey
// and whose language is Spanish. Null when PHP cannot be started again.
function erp_waybill_country_test_run()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpnote');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

function lang($text)
{
	if (is_array($text)) {
		return 'es';
	}
	$words = array('Germany' => 'Alemania');
	return isset($words[$text]) ? $words[$text] : (string) $text;
}
function escape($value) { return addslashes((string) $value); }
function db_items($sql) { return array(array('code' => 'DE', 'name' => 'Germany'), array('code' => 'TR', 'name' => 'Turkey')); }
function db_value($sql) { return (strpos($sql, 'default_selected') !== false) ? 'TR' : 'Germany'; }

require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/geo.php';
require $pg_dir . '/includes/erp/accounts.php';
require $pg_dir . '/includes/erp/waybills.php';

echo json_encode(array(
	'abroad' => erp_waybill_place_line(array('city' => 'Berlin', 'district' => '', 'state' => ''), 'DE'),
	'home' => erp_waybill_place_line(array('city' => 'İstanbul', 'district' => 'Kadıköy', 'state' => ''), 'tr'),
	'none' => erp_waybill_place_line(array('city' => 'Ankara'), ''),
	'no_place' => erp_waybill_place_line(array(), 'de'),
	'label_home' => erp_waybill_country_label('TR'),
));
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n");

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return is_array($result) ? $result : array('error' => implode("\n", $lines));
}

// A recipient abroad is named with its country in the language of the note's
// labels; the store's own country is left out.
function test_erp_waybill_place_line_names_the_country_in_the_language()
{
	$run = erp_waybill_country_test_run();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		'abroad' => 'Berlin, Alemania',
		'home' => 'Kadıköy İstanbul',
		'none' => 'Ankara',
		'no_place' => 'Alemania',
		'label_home' => '',
	), $run);
}

// The page, the PDF and the drawer all go through it.
function test_erp_waybill_places_use_the_note_place_line()
{
	$read = function ($path) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
	};

	pg_assert_contains('$ship_to_line = erp_waybill_place_line(', $read('edit_erp_waybill.php'), 'the page');
	pg_assert_contains("\$ship_to['locality'] = erp_waybill_place_line(", $read('includes/erp/waybills.php'), 'the PDF, the recipient');
	pg_assert_contains("\$account['locality'] = erp_waybill_place_line(", $read('includes/erp/waybills.php'), 'the PDF, the account');
	pg_assert_contains("erp_waybill_country_label((string) \$waybill['ship_to_country'])", $read('includes/erp/drawer.php'), 'the drawer');
}
