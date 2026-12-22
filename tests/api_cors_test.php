<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's browser origin allow-list
 * (includes/api/cors.php): which origins a list takes, the match of a
 * request's Origin, the headers a listed origin gets and the token routes'
 * refusal of an unlisted one.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/cors.php');

// An https origin is kept in lower case, with a port only when it is not 443.
function test_api_cors_origin_normalize_https()
{
	pg_assert_same('https://app.example.com', api_cors_origin_normalize('https://app.example.com'), 'plain');
	pg_assert_same('https://app.example.com', api_cors_origin_normalize('  HTTPS://App.Example.COM  '), 'case and space');
	pg_assert_same('https://app.example.com', api_cors_origin_normalize('https://app.example.com:443'), 'default port');
	pg_assert_same('https://app.example.com:8443', api_cors_origin_normalize('https://app.example.com:8443'), 'own port');
	pg_assert_same('https://localhost', api_cors_origin_normalize('https://localhost'), 'the Android shell');
}

// The fixed origins of a native shell are taken as they are.
function test_api_cors_origin_normalize_native_shells()
{
	foreach (array('capacitor://localhost', 'ionic://localhost', 'tauri://localhost', 'http://localhost') as $origin) {
		pg_assert_same($origin, api_cors_origin_normalize($origin), $origin);
	}

	pg_assert_same('capacitor://localhost', api_cors_origin_normalize('Capacitor://LOCALHOST'), 'case');
}

// Anything else is not an origin a list takes.
function test_api_cors_origin_normalize_refuses()
{
	$bad = array(
		'', '*', 'null', 'http://app.example.com', 'http://localhost:3000',
		'https://', 'https://app.example.com/', 'https://app.example.com/path',
		'https://app.example.com?x=1', 'https://user@app.example.com',
		'https://app.example.com:0', 'https://app.example.com:99999',
		'https://*.example.com', 'ftp://app.example.com', 'app.example.com',
		'capacitor://other', 'https://app example.com', "https://app.example.com\r\nX: y"
	);

	foreach ($bad as $origin) {
		pg_assert_same('', api_cors_origin_normalize($origin), var_export($origin, true));
	}

	pg_assert_same('', api_cors_origin_normalize(null), 'null value');
	pg_assert_same('', api_cors_origin_normalize(array('https://a.example')), 'array');
}

// A text is read one origin per line; commas and spaces separate too,
// duplicates go and what is not an origin is reported.
function test_api_cors_origins_parse()
{
	$parsed = api_cors_origins_parse("https://a.example.com\n\nHTTPS://A.example.com, capacitor://localhost  http://b.example.com\r\n*");

	pg_assert_same(array('https://a.example.com', 'capacitor://localhost'), $parsed['origins'], 'origins');
	pg_assert_same(array('http://b.example.com', '*'), $parsed['invalid'], 'invalid');

	$empty = api_cors_origins_parse('   ');

	pg_assert_same(array(), $empty['origins'], 'empty origins');
	pg_assert_same(array(), $empty['invalid'], 'empty invalid');
}

// The list's text as it is stored and shown again.
function test_api_cors_origins_text()
{
	pg_assert_same("https://a.example.com\ncapacitor://localhost", api_cors_origins_text(array('https://a.example.com', 'capacitor://localhost')), 'joined');
	pg_assert_same('', api_cors_origins_text(array()), 'empty');
}

// A request's Origin matches only an origin on the list, compared normalised.
function test_api_cors_origin_match()
{
	$list = array('https://a.example.com', 'capacitor://localhost');

	pg_assert_same('https://a.example.com', api_cors_origin_match('https://A.example.com', $list), 'listed');
	pg_assert_same('https://a.example.com', api_cors_origin_match('https://a.example.com:443', $list), 'default port');
	pg_assert_same('capacitor://localhost', api_cors_origin_match('capacitor://localhost', $list), 'native shell');
	pg_assert_same('', api_cors_origin_match('https://b.example.com', $list), 'not listed');
	pg_assert_same('', api_cors_origin_match('https://a.example.com.evil.test', $list), 'suffix');
	pg_assert_same('', api_cors_origin_match('http://a.example.com', $list), 'plain http');
	pg_assert_same('', api_cors_origin_match('null', $list), 'null origin');
	pg_assert_same('', api_cors_origin_match('', $list), 'no origin');
	pg_assert_same('', api_cors_origin_match('https://a.example.com', array()), 'empty list');
	pg_assert_same('', api_cors_origin_match('*', array('*')), 'a star never matches');
}

// A listed origin gets itself back and Vary, never a star or credentials;
// an unlisted one gets nothing.
function test_api_cors_headers()
{
	$list = array('https://a.example.com');

	pg_assert_same(array(
		'Access-Control-Allow-Origin' => 'https://a.example.com',
		'Vary'                        => 'Origin'
	), api_cors_headers('https://a.example.com', $list, false), 'answer');

	$preflight = api_cors_headers('https://a.example.com', $list, true);

	pg_assert_same('https://a.example.com', $preflight['Access-Control-Allow-Origin'], 'preflight origin');
	pg_assert_same('Origin', $preflight['Vary'], 'preflight vary');
	pg_assert_true(strpos($preflight['Access-Control-Allow-Methods'], 'POST') !== false, 'methods');
	pg_assert_true(stripos($preflight['Access-Control-Allow-Headers'], 'Authorization') !== false, 'headers');
	pg_assert_true(stripos($preflight['Access-Control-Allow-Headers'], 'If-None-Match') !== false, 'if-none-match');
	pg_assert_true((int)$preflight['Access-Control-Max-Age'] > 0, 'max age');
	pg_assert_true(!isset($preflight['Access-Control-Allow-Credentials']), 'no credentials');

	pg_assert_same(array(), api_cors_headers('https://b.example.com', $list, false), 'unlisted answer');
	pg_assert_same(array(), api_cors_headers('https://b.example.com', $list, true), 'unlisted preflight');
	pg_assert_same(array(), api_cors_headers('', $list, true), 'no origin');
}

// The token routes refuse a browser origin that is not listed; a call with no
// Origin (a server, a native client) or a listed one passes, and every other
// route is left as it is.
function test_api_cors_token_route_refused()
{
	$list  = array('https://a.example.com');
	$token = array('id' => 'auth.login', 'public' => true);
	$other = array('id' => 'products.list', 'scope' => 'products:read');

	pg_assert_true(api_cors_token_route_refused($token, 'https://b.example.com', $list), 'unlisted');
	pg_assert_true(api_cors_token_route_refused($token, 'null', $list), 'null origin');
	pg_assert_true(api_cors_token_route_refused($token, 'https://b.example.com', array()), 'empty list');
	pg_assert_true(!api_cors_token_route_refused($token, 'https://a.example.com', $list), 'listed');
	pg_assert_true(!api_cors_token_route_refused($token, '', $list), 'no origin');
	pg_assert_true(!api_cors_token_route_refused($other, 'https://b.example.com', $list), 'not a token route');
}

// A refused list comes back in the box as it was typed: the box was drawn
// from the saved list, so a list of twenty origins with one mistyped had to
// be typed again whole.
function test_api_cors_refused_list_stays_in_the_box()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_contains("\$_SESSION['software']['api_cors_typed'] = ", $screen, 'the refused text is kept for the next request');
	pg_assert_contains("unset(\$_SESSION['software']['api_cors_typed'])", $screen, 'read once');
	pg_assert_contains('h($cors_box_text)', $screen, 'the box shows it');
}

// A file answer to a listed origin lets the page read its name, its tag and
// the part of a Range answer: api_send_file() exposes them as api_send() does.
function test_api_cors_file_answer_headers_readable()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/manners.php');

	$open = api_with_exposed_headers(array('Access-Control-Allow-Origin' => 'https://app.example.com'));

	foreach (array('ETag', 'Content-Disposition', 'Content-Range', 'Accept-Ranges') as $name) {
		pg_assert_true(strpos($open['Access-Control-Expose-Headers'], $name) !== false, $name);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/response.php');
	$file = substr($source, strpos($source, 'function api_send_file('));
	$file = substr($file, 0, strpos($file, "\nfunction ", 10));

	pg_assert_contains('api_with_exposed_headers(api_extra_headers())', $file, 'api_send_file() exposes');
}

// A page on the site's own address signs in as it did before the list
// existed: a browser sends Origin on every POST, a same-origin one included,
// so with the list empty the site's own pages were refused. The own origin is
// the site's configured scheme and host name, a default port left out as a
// browser does; never the Host header, which a rebinding page names.
function test_api_cors_own_origin_passes_token_routes()
{
	pg_assert_same('https://shop.example.com', api_cors_own_origin(true, 'Shop.Example.com'), 'https');
	pg_assert_same('https://shop.example.com', api_cors_own_origin(true, 'shop.example.com:443'), 'https default port');
	pg_assert_same('http://intranet', api_cors_own_origin(false, 'intranet:80'), 'http default port');
	pg_assert_same('http://intranet:8080', api_cors_own_origin(false, 'intranet:8080'), 'http own port');
	pg_assert_same('', api_cors_own_origin(true, ''), 'no host');
	pg_assert_same('', api_cors_own_origin(true, "a.example\r\nX: y"), 'not a host');

	$token = array('id' => 'auth.login', 'public' => true);
	$own = 'https://shop.example.com';

	pg_assert_true(!api_cors_token_route_refused($token, 'https://shop.example.com', array(), $own), 'own origin, empty list');
	pg_assert_true(!api_cors_token_route_refused($token, 'http://intranet', array(), 'http://intranet'), 'own http origin');
	pg_assert_true(api_cors_token_route_refused($token, 'https://evil.example', array(), $own), 'another origin');
	pg_assert_true(api_cors_token_route_refused($token, 'https://shop.example.com.evil.test', array(), $own), 'suffix');
	pg_assert_true(api_cors_token_route_refused($token, 'null', array(), $own), 'null origin');
	pg_assert_true(api_cors_token_route_refused($token, 'https://shop.example.com', array(), ''), 'no own origin known');

	$bootstrap = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');

	pg_assert_contains('api_cors_token_route_refused($route, $cors_origin, $cors_list, api_cors_own_origin(', $bootstrap, 'the API passes its own origin');
	pg_assert_contains("api_cors_own_origin(defined('URL_SCHEME') && (URL_SCHEME === 'https://'), defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')", $bootstrap, 'from the configured address, not the Host header');
}

// A host typed in its own letters is the origin a browser sends in its
// ASCII form: https://bücher.example is sent as https://xn--bcher-kva.example,
// so the save took it, and the request matched it, only in that form.
function test_api_cors_origin_normalize_idn()
{
	if (!function_exists('idn_to_ascii')) {
		return;
	}

	pg_assert_same('https://xn--bcher-kva.example', api_cors_origin_normalize('https://bücher.example'), 'idn host');
	pg_assert_same('https://xn--bcher-kva.example:8443', api_cors_origin_normalize('HTTPS://BÜCHER.example:8443'), 'idn host, case and port');
	pg_assert_same('https://xn--bcher-kva.example', api_cors_origin_match('https://xn--bcher-kva.example', array(api_cors_origin_normalize('https://bücher.example'))), 'matches the sent form');
	pg_assert_same('', api_cors_origin_normalize('https://bücher.example/path'), 'still no path');
	pg_assert_same('', api_cors_origin_normalize('https://*.bücher.example'), 'still no wildcard');
}
