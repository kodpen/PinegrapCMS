<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses of a page sent as an e-mail in another site
 * language (pg_tr_rewrite_url(), pg_tr_rewrite_links() in
 * includes/translate/render.php): the pass runs before the e-mail's fields
 * are filled in, so an address that starts with a ^^field^^ stays as written,
 * and a page address with a field in it goes to the language's page with the
 * field still readable.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shop at $base served in English, German and Arabic, in a PHP process of
// its own: the functions under test read constants and the database, which
// stand-ins answer; $functions names the site's own functions it also needs.
// $code fills $out. Null where exec() is off.
function translate_mail_fields_run($code, $base = '/', array $functions = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtmf');
	file_put_contents($file, "<?php\nerror_reporting(E_ALL);\n"
		. "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. "define('PATH', " . var_export($base, true) . ");\ndefine('SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('HOSTNAME', 'shop.example');\ndefine('HOSTNAME_SETTING', 'shop.example');\n"
		. <<<'PHP'
set_error_handler(function ($no, $text, $file, $line) { throw new ErrorException($text, 0, $no, $file, $line); });
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return addslashes($text); }
function db_value($sql) { return (strpos($sql, "'logo.png'") !== false) ? 1 : 0; }
function db_values($sql) { return db_value($sql) ? array('logo.png') : array(); }
function db_item($sql) { return null; }
function db_items($sql) {
	return array(
		array('page_id' => 1, 'page_name' => 'home', 'page_home' => 'yes'),
		array('page_id' => 2, 'page_name' => 'order-view', 'page_home' => 'no'),
		array('page_id' => 3, 'page_name' => 'shop', 'page_home' => 'no'));
}
function pg_tr_prefix_map() { return array('de' => 'de', 'ar' => 'ar'); }
function pg_tr_source_language() { return 'en'; }
function pg_lang_short_link_path() { return ''; }
function prepare_form_data_for_output($data, $type, $html) { return $html ? h($data) : $data; }

PHP
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/includes/translate/render.php', true) . ";\n"
		. implode("\n", array_map('pg_test_function_source', $functions)) . "\n"
		. "\$out = array();\n" . $code . "\necho \"\\nRESULT:\" . json_encode(\$out);\n");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strrpos($text, 'RESULT:');
	pg_assert_true($at !== false, 'the child process answers: ' . substr($text, 0, 300));

	return ($at === false) ? null : json_decode(substr($text, $at + 7), true);
}

// Each address => what the German e-mail holds.
function translate_mail_fields_compare(array $expected, $label, $base = '/')
{
	$out = translate_mail_fields_run('foreach (' . var_export(array_keys($expected), true) . ' as $url) { $out[] = pg_tr_rewrite_url($url, "de"); }', $base);

	if ($out === null) {
		return;
	}

	foreach (array_values($expected) as $i => $address) {
		pg_assert_same($address, $out[$i], $label . ': ' . array_keys($expected)[$i]);
	}
}

function test_translate_mail_fields_address_of_a_field_stays()
{
	$stay = array(
		'^^tracking_url^^', ' ^^key_code^^', '^^link^^?x=1&amp;y=2', '^^link^^#part', '^^my link^^', '^^größe^^/x',
		'%5E%5Eemail_preferences_url%5E%5E', '%5e%5eemail_preferences_url%5e%5e',
		'[[^^key_code^^||shop]]', '[[^^key_code^^]]',
		'http://^^review_url^^', '/^^page_name^^', '#^^part^^', 'mailto:^^email_address^^',
	);

	foreach (array('/', '/magaza/') as $base) {
		translate_mail_fields_compare(array_combine($stay, $stay), 'site at ' . $base, $base);
	}
}

function test_translate_mail_fields_page_address_with_a_field()
{
	translate_mail_fields_compare(array(
		'/order-view?r=^^reference_code^^'                 => '/de/order-view?r=^^reference_code^^',
		'order-view?r=^^reference_code^^&amp;a=1'          => '/de/order-view?r=^^reference_code^^&amp;a=1',
		'https://shop.example/order-view?r=^^code^^'       => 'https://shop.example/de/order-view?r=^^code^^',
		'/order-view#^^part^^'                             => '/de/order-view#^^part^^',
		'/order-view/^^reference_code^^'                   => '/de/order-view/^^reference_code^^',
		'/order-view/%5E%5Ereference_code%5E%5E'           => '/de/order-view/^^reference_code^^',
		'/shop/^^my group^^/a b'                           => '/de/shop/^^my group^^/a%20b',
		'/shop/^^date^^%%d/m/Y%%/^^größe^^'                => '/de/shop/^^date^^%%d/m/Y%%/^^größe^^',
		'https://carrier.example/^^number^^'               => 'https://carrier.example/^^number^^',
	), 'page');
	translate_mail_fields_compare(array(
		'/magaza/order-view?r=^^code^^' => '/magaza/de/order-view?r=^^code^^',
		'order-view/^^code^^'           => '/magaza/de/order-view/^^code^^',
	), 'subfolder', '/magaza/');
}

// What the pass did before for an address without a field.
function test_translate_mail_fields_other_addresses_as_before()
{
	translate_mail_fields_compare(array(
		'/'                => '/de/',
		'/shop/x y'        => '/de/shop/x%20y',
		'shop'             => '/de/shop',
		'/shop/a^b'        => '/de/shop/a%5Eb',
		'/shop/a^^b'       => '/de/shop/a%5E%5Eb',
		'/shop/^^a%0Ab^^'  => '/de/shop/%5E%5Ea%0Ab%5E%5E',
		'/shop/^^a%22b^^'  => '/de/shop/%5E%5Ea%22b%5E%5E',
		'/ar/shop'         => '/ar/shop',
		'/logo.png'        => '/logo.png',
		'[draft]'          => '/%5Bdraft%5D',
	), 'plain');
}

// Links, a button's link, forms and pictures of a drawn page, then the fields
// filled in as the senders do.
function test_translate_mail_fields_filled_after_the_pass()
{
	$html = '<a class="btn" href="^^key_code^^">Open</a><area href=\'^^key_code^^\'><form action="^^key_code^^"></form>'
		. '<img src="^^key_code^^"><img src="logo.png"><a href="/order-view/^^key_code^^?r=^^key_code^^">O</a><a href="[[^^key_code^^||/shop]]">C</a>';
	$code = '$html = ' . var_export($html, true) . ";\n" . <<<'PHP'
foreach (array('de', 'ar') as $prefix) {
	$out[] = replace_variables(array(
		'content' => pg_tr_rewrite_links($html, $prefix),
		'fields' => array(array('name' => 'key_code', 'data' => 'K1', 'type' => '')),
		'format' => 'html'));
}
PHP;
	$out = translate_mail_fields_run($code, '/', array('replace_variables'));

	if ($out === null) {
		return;
	}

	foreach (array('de', 'ar') as $i => $prefix) {
		pg_assert_same('<a class="btn" href="K1">Open</a><area href=\'K1\'><form action="K1"></form>'
			. '<img src="K1"><img src="/logo.png"><a href="/' . $prefix . '/order-view/K1?r=K1">O</a><a href="K1">C</a>', $out[$i], $prefix);
	}
}
