<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the addresses on the accounting papers in the order of their
 * country: the lines the built-in templates repeat (erp_address_lines(),
 * erp_seller_lines(), erp_waybill_ship_to_lines() in includes/erp/), the same
 * text as before in every country whose order the papers already had, and the
 * e-documents, which are sent an address by its fields.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * What a script answers in a process of its own, with the ERP's address
 * functions, the template engine and a fake database: the store's country is
 * $store. Null when PHP cannot be started again.
 */
function erp_address_order_test_run($store, $script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerporder');

	if ($file === false) {
		return null;
	}

	$head = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('SOFTWARE_LANGUAGE', 'en');
function escape($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function db_items($sql) { return array(); }
function db_values($sql) { return array('100-0001', '1051'); }
function db_value($sql) { return (strpos($sql, 'default_selected') !== false) ? $GLOBALS['store'] : ''; }
foreach (array('lang_files', 'lang', 'translate', 'content', 'geo', 'list_paging', 'order_view', 'country_states', 'address_order', 'text_direction', 'pdf_rtl') as $module) {
	require $pg_dir . '/includes/fn/' . $module . '.php';
}
require $pg_dir . '/includes/sales_map.php';
require $pg_dir . '/includes/erp/accounts.php';
require $pg_dir . '/includes/erp/document.php';
require $pg_dir . '/includes/erp/waybills.php';
PHP;

	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; $store = ' . var_export($store, true) . ";\n" . $head . "\n" . $script . "\n");
	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);
	$result = json_decode((string) end($lines), true);

	return is_array($result) ? $result : array('error' => implode("\n", $lines));
}

function test_erp_address_order_papers_of_a_country()
{
	$run = erp_address_order_test_run('TR', <<<'PHP'
$lines = function ($country, $parts) { return erp_address_lines($parts, $country); };
echo json_encode(array(
	'JP' => $lines('JP', array('address' => '丸の内1-1', 'district' => '', 'city' => '千代田区', 'state' => '東京都', 'postcode' => '100-0001')),
	'HU' => $lines('HU', array('address' => 'Váci utca 1', 'city' => 'Budapest', 'postcode' => '1051')),
	'GB' => $lines('GB', array('address' => '1 Mill Street', 'city' => 'London', 'postcode' => 'SW1A 1AA')),
	'BR' => $lines('BR', array('address' => 'Rua Augusta 1', 'city' => 'São Paulo', 'state' => 'SP', 'postcode' => '01310-100')),
	'place' => array(erp_address_locality(array('city' => 'Budapest', 'postcode' => '1051'), 'HU'), erp_address_locality(array('city' => 'London', 'postcode' => 'SW1A 1AA'), 'GB', false)),
	'seller' => erp_seller_lines(array('address_1' => '丸の内1-1', 'address_2' => '9F', 'city' => '千代田区', 'state' => '東京都', 'zip_code' => '100-0001', 'country' => 'Japan')),
	'typed' => erp_seller_lines(array('address_1' => 'Moda Cad. 1', 'city' => 'Kadıköy', 'state' => 'İstanbul', 'zip_code' => '34710', 'country' => 'TÜRKİYE CUMHURİYETİ')),
	'none' => erp_seller_lines(array('address_1' => '', 'country' => 'Japan')),
));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		'JP' => array('〒100-0001', '東京都', '千代田区', '丸の内1-1', 'Japan'),
		'HU' => array('Budapest', 'Váci utca 1', '1051', 'Hungary'),
		'GB' => array('1 Mill Street', 'London', 'SW1A 1AA', 'United Kingdom'),
		'BR' => array('Rua Augusta 1', 'São Paulo-SP', '01310-100', 'Brazil'),
		'place' => array('Budapest 1051, Hungary', 'London SW1A 1AA'),
		'seller' => array('〒100-0001', '東京都', '千代田区', '丸の内1-1', '9F', 'Japan'),
		'typed' => array('Moda Cad. 1', '34710 Kadıköy İstanbul TÜRKİYE CUMHURİYETİ'),
		'none' => array(''),
	), $run);
}

// Every country whose order the papers already had: the built-in templates
// print the bytes they printed when they held the street and the place line.
function test_erp_address_order_other_countries_print_as_before()
{
	foreach (array('TR', 'US', 'DE') as $store) {
		$run = erp_address_order_test_run($store, <<<'PHP'
// The papers' own order, as they had it before.
function before($p, $country)
{
	$join = function ($items, $glue = ' ') { return implode($glue, array_filter($items, 'strlen')); };

	if ($country === 'TR') { return $join(array($p['postcode'], $p['district'], $p['city'], $p['state'])); }
	if ($country === 'US') { return $join(array($join(array($p['district'], $p['city']), ', '), $join(array($p['state'], $p['postcode']))), ', '); }
	if ($country === 'SG') { return $join(array($p['district'], $p['city'], $p['state'], $p['postcode'])); }

	return $join(array($p['district'], $join(array($p['postcode'], $p['city'])), $p['state']), ', ');
}
$old_seller = '{{#seller.address_1}}{{seller.address_1}}<br>{{/seller.address_1}}{{#seller.address_2}}{{seller.address_2}}<br>{{/seller.address_2}}{{seller.locality}}<br>';
$old_account = '{{#account.address}}{{account.address}}<br>{{/account.address}}{{account.locality}}<br>';
$old_ship_to = '{{#ship_to.address}}{{ship_to.address}}<br>{{/ship_to.address}}{{ship_to.locality}}';
$new = array();
$source = file_get_contents($pg_dir . '/includes/erp/templates/waybill_default.html');
foreach (array('seller', 'account', 'ship_to') as $who) {
	preg_match('/\{\{#' . $who . '\.address_lines\}\}.*?\{\{\/' . $who . '\.address_lines\}\}(<br>)?/', $source, $found);
	$new[$who] = $found[0];
}
$bad = array();
$count = 0;
$kept = array_merge(array('US'), array_diff(array_keys(pg_sales_map_iso_countries()), array_keys(pg_address_order_data()['addresses'])));
$full = array('address' => '1 Mill & Son', 'district' => 'Moda', 'city' => 'Town', 'state' => 'ST', 'postcode' => '12345');
foreach ($kept as $country) {
	foreach (array(array(), array('district' => '', 'state' => ''), array('address' => ''), array('address' => '', 'district' => '', 'city' => '', 'state' => '', 'postcode' => '')) as $change) {
		$p = $change + $full;
		$count++;
		$label = ($country === $store) ? '' : pg_geo_country_label_site($country);
		$place = implode(', ', array_filter(array(before($p, $country), $label), 'strlen'));
		$old = array('account' => $p + array('locality' => $place), 'ship_to' => $p + array('locality' => $place));
		$now = array('account' => $p + array('address_lines' => erp_template_text_rows(erp_address_lines($p, $country))));
		$note = array('ship_to_country' => $country, 'order_id' => 0, 'account_title' => 'A', 'ship_to_address' => $p['address'], 'ship_to_district' => $p['district'], 'ship_to_city' => $p['city'], 'ship_to_state' => $p['state']);
		$old['ship_to']['locality'] = implode(', ', array_filter(array(before(array('postcode' => '') + $p, $country), $label), 'strlen'));
		$now['ship_to'] = array('address_lines' => erp_template_text_rows(erp_waybill_ship_to_lines($note)));
		$s = array('address_1' => $p['address'], 'address_2' => $change ? '' : 'Floor 2', 'city' => $p['city'], 'state' => $p['state'], 'zip_code' => $p['postcode'], 'country' => $country);
		$given = implode('', array_diff_key($s, array('country' => 1))) !== '';
		$line = before(array('district' => '') + $p, $country);
		$old['seller'] = $s + array('locality' => !$given ? '' : (($line === '') ? $country : $line . (($country === 'TR') ? ' ' : ', ') . $country));
		$now['seller'] = $s + array('address_lines' => erp_template_text_rows(erp_seller_lines($s)));
		foreach (array('seller' => $old_seller, 'account' => $old_account, 'ship_to' => $old_ship_to) as $who => $template) {
			$was = erp_template_render($template, $old);
			$is = erp_template_render($new[$who], $now);
			if ($was !== $is) { $bad[] = $country . ' ' . $who . ': ' . $was . ' / ' . $is; }
		}
		if (erp_address_locality($p, $country) !== $place) { $bad[] = $country . ' place line'; }
	}
}
echo json_encode(array('bad' => array_slice($bad, 0, 5), 'many' => ($count > 500)));
PHP
		);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('bad' => array(), 'many' => true), $run, 'a store in ' . $store);
	}
}

// A delivery note keeps the postcode behind the street.
function test_erp_address_order_note_sets_the_postcode_apart()
{
	$run = erp_address_order_test_run('TR', <<<'PHP'
$note = array('order_id' => 5, 'ship_to_district' => '', 'account_title' => 'A', 'account_postcode' => '');
echo json_encode(array(
	'split' => array(erp_waybill_street_postcode('Váci utca 1, 1051', array('', '1051')), erp_waybill_street_postcode('Road 11051', array('1051')), erp_waybill_street_postcode('1051', array('1051'))),
	'HU' => erp_waybill_ship_to_lines(array('ship_to_country' => 'HU', 'ship_to_address' => 'Váci utca 1 1051', 'ship_to_city' => 'Budapest', 'ship_to_state' => '') + $note),
	'JP' => erp_waybill_ship_to_lines(array('ship_to_country' => 'JP', 'ship_to_address' => '丸の内1-1 100-0001', 'ship_to_city' => '千代田区', 'ship_to_state' => '東京都') + $note),
	'US' => erp_waybill_ship_to_lines(array('ship_to_country' => 'US', 'ship_to_address' => '55 Sample St 10001-2345', 'ship_to_city' => 'New York', 'ship_to_state' => 'NY', 'account_postcode' => '10001-2345') + $note),
	'DE' => erp_waybill_ship_to_lines(array('ship_to_country' => 'DE', 'ship_to_address' => 'Weg 1 10115', 'ship_to_city' => 'Berlin', 'ship_to_state' => '') + $note),
));
PHP
	);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		'split' => array(array('Váci utca 1', '1051'), array('Road 11051', ''), array('1051', '')),
		'HU' => array('Budapest', 'Váci utca 1', '1051', 'Hungary'),
		'JP' => array('〒100-0001', '東京都', '千代田区', '丸の内1-1', 'Japan'),
		'US' => array('55 Sample St', 'New York, NY 10001-2345, United States'),
		'DE' => array('Weg 1 10115', 'Berlin, Germany'),
	), $run);
}

// The papers and screens ask the shared lines; an e-document takes no line,
// no name and no order from them.
function test_erp_address_order_callers()
{
	$read = function ($path) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
	};

	foreach (array('document', 'reconciliation', 'waybills') as $file) {
		pg_assert_contains("\$seller['address_lines'] = erp_template_text_rows(erp_seller_lines(\$seller));", $read('includes/erp/' . $file . '.php'), $file);
		pg_assert_contains("\$account['address_lines'] = erp_template_text_rows(erp_address_lines(\$account,", $read('includes/erp/' . $file . '.php'), $file);
	}

	foreach (array('invoice_default', 'purchase_order', 'reconciliation_default', 'waybill_default') as $file) {
		$body = substr($read('includes/erp/templates/' . $file . '.html'), (int) strpos($read('includes/erp/templates/' . $file . '.html'), '<body>'));
		pg_assert_contains('{{#seller.address_lines}}{{text}}<br>{{/seller.address_lines}}', $body, $file);
		pg_assert_contains('{{#account.address_lines}}{{text}}<br>{{/account.address_lines}}', $body, $file);
		pg_assert_false(strpos($body, '.locality}}'), $file . ' writes no place line of its own');
	}

	$files = glob(PG_FUNCTIONS_DIR . '/includes/erp/edoc/*.php');
	pg_assert_true(count($files) > 5, 'the e-document files');

	foreach ($files as $file) {
		pg_assert_false((bool) preg_match('/\b(pg_address_\w+|pg_person_\w+|erp_address_(lines|locality)|erp_seller_\w+|erp_waybill_ship_to_lines)\(|address_lines|\[.locality.\]/', (string) file_get_contents($file)), basename($file));
	}
}
