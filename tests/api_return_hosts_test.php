<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hosts an application may send a shopper back to after a
 * payment (includes/api/return_hosts.php) and their field on Application
 * Access (includes/api/app_return_view.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_return_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_new_view.php');

// Two spellings of one host are kept as one.
function test_api_return_host_normalize_one_spelling()
{
	foreach (array(
		'shop.example.com'       => 'shop.example.com',
		'SHOP.Example.COM'       => 'shop.example.com',
		'shop.example.com.'      => 'shop.example.com',
		'shop.example.com:443'   => 'shop.example.com',
		'shop.example.com.:0443' => 'shop.example.com',
		'shop.example.com:8443'  => 'shop.example.com:8443',
		'xn--bcher-kva.example'  => 'xn--bcher-kva.example',
	) as $typed => $kept) {
		pg_assert_same($kept, api_return_host_normalize($typed), $typed);
	}

	if (function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')) {
		pg_assert_same('xn--bcher-kva.example', api_return_host_normalize("B\u{DC}cher.example"), 'its own letters');
		pg_assert_same('xn--bcher-kva.example:8443', api_return_host_normalize("b\u{FC}cher.example:8443"), 'its own letters with a port');
	}
}

// A wildcard, a user, a path, an address in any notation and a name without
// a dot are no host to return to.
function test_api_return_host_normalize_refuses()
{
	foreach (array('', '*', '*.example.com', 'shop.*', '.example.com', 'shop..example.com', 'shop.example.com..', 'localhost', 'localhost:3000',
		'127.0.0.1', '2130706433', '127.1', '0x7f.1', 'a.0x7f', 'shop.0x', '[::1]', '::1', 'user@shop.example.com', 'shop.example.com/done', 'shop.example.com?x',
		'shop.example.com#x', 'shop.example.com\\x', 'shop_a.example.com', '-shop.example.com', 'shop-.example.com', 'shop.example.com:0', 'shop.example.com:65536',
		'shop.example.com:', 'shop.example.com:abc', "shop.example.com\n", '%73hop.example.com', 'http://shop.example.com', str_repeat('a', 64) . '.com',
		str_repeat('a.', 130) . 'com', null, array('shop.example.com')) as $typed) {
		pg_assert_same('', api_return_host_normalize($typed), var_export($typed, true));
	}
}

function test_api_return_hosts_parse()
{
	$parsed = api_return_hosts_parse("shop.example.com\r\nhttps://Shop.example.com/, pay.example.com:8443;\n*.example.com http://a.example.com https://b.example.com/done");

	pg_assert_same(array('shop.example.com', 'pay.example.com:8443'), $parsed['hosts'], 'each host once');
	pg_assert_same(array('*.example.com', 'http://a.example.com', 'https://b.example.com/done'), $parsed['invalid'], 'what is no host, as typed');
	pg_assert_same(array('hosts' => array(), 'invalid' => array()), api_return_hosts_parse(null), 'nothing');
}

// The stored list speaks for the application whose key it holds, and is
// checked again when it is read.
function test_api_return_hosts_stored()
{
	$text = api_return_hosts_text('pg_live_a', array('shop.example.com', 'pay.example.com:8443'));

	pg_assert_same(array('shop.example.com', 'pay.example.com:8443'), api_return_hosts_read($text, 'pg_live_a'), 'its own');
	pg_assert_same(array(), api_return_hosts_read($text, 'pg_live_b'), 'another application');
	pg_assert_same(array(), api_return_hosts_read(api_return_hosts_text('', array('shop.example.com')), ''), 'no key');
	pg_assert_same('', api_return_hosts_text('pg_live_a', array()), 'an empty list removes the row');

	foreach (array('', 'x', '[]', '{"key":"pg_live_a"}', '{"key":"pg_live_a","hosts":"shop.example.com"}') as $broken) {
		pg_assert_same(array(), api_return_hosts_read($broken, 'pg_live_a'), $broken);
	}

	pg_assert_same(array('shop.example.com'), api_return_hosts_read('{"key":"pg_live_a","hosts":["*","*.example.com",["a.example.com"],"localhost","Shop.example.com"]}', 'pg_live_a'), 'a hand-edited row widens nothing');

	$many = array();
	for ($i = 1; $i <= 12; $i++) {
		$many[] = 'h' . $i . '.example.com';
	}
	pg_assert_same(PG_API_RETURN_HOSTS_MAX, count(api_return_hosts_read(api_return_hosts_text('pg_live_a', $many), 'pg_live_a')), 'no more than the limit');
	pg_assert_same('api_app_return_hosts_12', api_return_hosts_name('12'), 'one row an application');
}

function test_api_return_address_check_listed()
{
	$hosts = array('shop.example.com', 'pay.example.com:8443');

	foreach (array(
		'https://shop.example.com'                      => 'https://shop.example.com',
		'https://shop.example.com/done?a=1&b=%20@x'     => 'https://shop.example.com/done?a=1&b=%20@x',
		'HTTPS://Shop.Example.com.:443/Done'            => 'https://shop.example.com/Done',
		'https://shop.example.com?a=https://b.example/' => 'https://shop.example.com?a=https://b.example/',
		'https://pay.example.com:8443/x'                => 'https://pay.example.com:8443/x',
	) as $address => $kept) {
		pg_assert_same(array('address' => $kept, 'refused' => ''), api_return_address_check($address, $hosts, 'pg_live_a'), $address);
	}
}

function test_api_return_address_check_refuses()
{
	$hosts = array('shop.example.com', 'pay.example.com:8443');

	foreach (array(
		'https://evil.example'                             => 'host',
		'https://a.shop.example.com/'                      => 'host',
		'https://evilshop.example.com/'                    => 'host',
		'https://shop.example.com.evil.example/'           => 'host',
		'https://shop.example.com:8443/'                   => 'host',
		'https://pay.example.com/'                         => 'host',
		'https://%73hop.example.com/'                      => 'host',
		'https://localhost/'                               => 'host',
		'https://127.0.0.1/'                               => 'host',
		'https://shop.example.com@evil.example/'           => 'user',
		'https://u:p@shop.example.com/'                    => 'user',
		'http://shop.example.com/'                         => 'scheme',
		'http://localhost:3000/'                           => 'scheme',
		'ftp://shop.example.com/'                          => 'scheme',
		'javascript://shop.example.com/%0aalert(1)'        => 'scheme',
		'javascript:alert(1)'                              => 'invalid',
		'//shop.example.com/'                              => 'invalid',
		'https:/shop.example.com/'                         => 'invalid',
		'https:///shop.example.com/'                       => 'invalid',
		'shop.example.com'                                 => 'invalid',
		'https://evil.example\\@shop.example.com/'         => 'invalid',
		'https://shop.example.com\\.evil.example/'         => 'invalid',
		"https://shop.exa\tmple.com/"                      => 'invalid',
		"https://shop.example.com/a\nb"                    => 'invalid',
		"https://shop.example.com/\n"                      => 'invalid',
		' https://shop.example.com/'                       => 'invalid',
		'https://shop.example.com/a b'                     => 'invalid',
		'https://shop.example.com/"><b>'                   => 'invalid',
		"https://shop.example.com/\u{FC}"                  => 'invalid',
		'https://shop.example.com/#done'                   => 'invalid',
		''                                                 => 'invalid',
	) as $address => $why) {
		pg_assert_same(array('address' => '', 'refused' => $why), api_return_address_check($address, $hosts, 'pg_live_a'), json_encode($address));
	}

	pg_assert_same('invalid', api_return_address_check('https://shop.example.com/' . str_repeat('a', PG_API_RETURN_ADDRESS_MAX), $hosts, 'pg_live_a')['refused'], 'too long');
	pg_assert_same('invalid', api_return_address_check(array('https://shop.example.com/'), $hosts, 'pg_live_a')['refused'], 'not a text');
	pg_assert_same('host', api_return_address_check('https://shop.example.com/', array(), 'pg_live_a')['refused'], 'an empty list lets nothing through');
}

// Localhost is for a test key alone, and does not open anything beside it.
function test_api_return_address_check_test_key()
{
	foreach (array(
		'http://localhost:3000/done' => 'http://localhost:3000/done',
		'https://LocalHost./done'    => 'https://localhost/done',
		'http://localhost'           => 'http://localhost',
	) as $address => $kept) {
		pg_assert_same(array('address' => $kept, 'refused' => ''), api_return_address_check($address, array(), 'pg_test_a'), $address);
	}

	foreach (array(
		'http://localhost.evil.example/' => 'scheme',
		'https://a.localhost/'           => 'host',
		'http://127.0.0.1/'              => 'scheme',
		'http://localhost@evil.example/' => 'user',
		'https://shop.example.com/'      => 'host',
	) as $address => $why) {
		pg_assert_same($why, api_return_address_check($address, array(), 'pg_test_a')['refused'], $address);
	}
}

// What a save of the screen asks for.
function test_api_app_return_from_post()
{
	$scopes = array('storefront:checkout');

	pg_assert_same(array('shop.example.com'), api_app_return_from_post(array('return_hosts' => "Shop.example.com\r\n"), $scopes), 'the hosts');
	pg_assert_same(array(), api_app_return_from_post(array('return_hosts' => ''), $scopes), 'emptied');
	pg_assert_same(null, api_app_return_from_post(array(), $scopes), 'not posted: the stored list stays');
	pg_assert_same(array(), api_app_return_from_post(array('return_hosts' => 'shop.example.com'), array('storefront:cart')), 'without the checkout there is no list');

	$refusal = api_app_return_from_post(array('return_hosts' => "shop.example.com\n*.example.com"), $scopes);
	pg_assert_true(is_string($refusal) && (strpos($refusal, '*.example.com') !== false), 'the wrong entry is named and nothing is kept');

	$many = implode("\n", array_map(function ($i) { return 'h' . $i . '.example.com'; }, range(1, PG_API_RETURN_HOSTS_MAX + 1)));
	pg_assert_true(is_string(api_app_return_from_post(array('return_hosts' => $many), $scopes)), 'over the limit');
}

// A refused save hands the field back as it was typed, on its own tab.
function test_api_app_return_refused_save()
{
	$typed = api_app_drawer_typed(4, array('return_hosts' => "*.example.com\r\nshop.example.com"), 'return_hosts', array(), array(), 'No.');

	pg_assert_same('#d_perms', $typed['tab'], 'the tab');
	pg_assert_same('d_return_hosts', $typed['focus'], 'the field');
	pg_assert_same(array('*.example.com', 'shop.example.com'), $typed['values']['return_hosts'], 'as typed');
	pg_assert_same('n_return_hosts', api_app_new_typed(array(), 'return_hosts', array(), array())['focus'], 'New application');
	pg_assert_true(!array_key_exists('return_hosts', api_app_drawer_typed(4, array(), 'name', array(), array())['values']), 'not posted: the saved list stays');
}

// Both copies of the field post one name, and the list goes with its
// application.
function test_api_app_return_screen()
{
	foreach (array('d', 'n') as $prefix) {
		$html = api_app_return_field_html($prefix);
		pg_assert_true(strpos($html, 'name="return_hosts" id="' . $prefix . '_return_hosts"') !== false, $prefix);
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_true(strpos($screen, "pg_config_text_save(api_return_hosts_name(\$app_id), '')") !== false, 'a deleted application');
}
