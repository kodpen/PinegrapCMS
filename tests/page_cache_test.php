<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the anonymous page cache gate in includes/fn/page_cache.php: the
 * lifetime setting, the anonymous session allowlist, taking the token out of
 * the page, reading Set-Cookie names, every reason the gate refuses, the
 * shared-cache headers and the marker cookie; then the file cache: when the
 * router may answer from a stored copy, the key, freshness, the stored file,
 * the visitor beacon and which writes make stored pages old.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A request the gate lets through; each refusal test changes one thing.
function page_cache_test_request(array $change = array())
{
	return array_merge(array(
		'ttl' => 120,
		'method' => 'GET',
		'status' => 200,
		'get' => array('page' => 'about-us'),
		'rendered_html_page' => true,
		'toolbar' => false,
		'access_control_type' => 'public',
		'mobile' => false,
		'cookies' => array('PHPSESSID' => 'abc'),
		'session' => array('software' => array('token' => str_repeat('a', 64), 'visitor_id' => '12')),
		'set_cookies' => array('PHPSESSID'),
		'session_name' => 'PHPSESSID',
		'token_left' => 0,
		'personal' => '',
	), $change);
}

// Missing, malformed and negative lifetimes are off; large ones are held at the maximum.
function test_page_cache_ttl_value_is_clamped()
{
	pg_assert_same(0, pg_page_cache_ttl_value(null), 'missing');
	pg_assert_same(0, pg_page_cache_ttl_value('abc'), 'not a number');
	pg_assert_same(0, pg_page_cache_ttl_value('-5'), 'negative string');
	pg_assert_same(0, pg_page_cache_ttl_value(-5), 'negative');
	pg_assert_same(0, pg_page_cache_ttl_value('1.5'), 'fraction');
	pg_assert_same(120, pg_page_cache_ttl_value('120'), 'string from config.php');
	pg_assert_same(120, pg_page_cache_ttl_value(120), 'integer');
	pg_assert_same(PG_PAGE_CACHE_TTL_MAX, pg_page_cache_ttl_value('999999'), 'held at the maximum');
	pg_assert_same(0, pg_page_cache_ttl(), 'off in the test runner');
}

// The switch off stores 0; a typed lifetime is held between the limits; nothing usable keeps or defaults.
function test_page_cache_ttl_from_form()
{
	pg_assert_same(0, pg_page_cache_ttl_from_form('', '300', 120), 'switch off');
	pg_assert_same(300, pg_page_cache_ttl_from_form('1', '300', 0), 'typed');
	pg_assert_same(PG_PAGE_CACHE_TTL_MIN, pg_page_cache_ttl_from_form('1', '5', 0), 'below the minimum');
	pg_assert_same(PG_PAGE_CACHE_TTL_MAX, pg_page_cache_ttl_from_form('1', '9999', 0), 'above the maximum');
	pg_assert_same(PG_PAGE_CACHE_TTL_DEFAULT, pg_page_cache_ttl_from_form('1', '', 0), 'empty when off: the default');
	pg_assert_same(600, pg_page_cache_ttl_from_form('1', 'ten', 600), 'garbage keeps the lifetime in force');
	pg_assert_same(PG_PAGE_CACHE_TTL_DEFAULT, pg_page_cache_ttl_from_form('1', null, 0), 'not posted');
}

// Only the keys every anonymous session has; anything else is personal.
function test_page_cache_session_allowlist()
{
	pg_assert_true(pg_page_cache_session_anonymous(array()), 'empty');
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => array(
		'token' => 'x', 'device_type' => 'desktop', 'visitor_id' => '5', 'http_referer' => 'https://example.com/',
		'tracking_code' => 't', 'affiliate_code' => 'a', 'utm_source' => 's', 'utm_medium' => 'm',
		'utm_campaign' => 'c', 'utm_term' => 't', 'utm_content' => 'c', 'cookie_id' => '9'))), 'tracking keys');
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'wishlist_cookie' => str_repeat('a', 64)))), 'a guest who saved a favourite');

	pg_assert_false(pg_page_cache_session_anonymous(array('sessionusername' => 'erdal')), 'signed in');
	pg_assert_false(pg_page_cache_session_anonymous(array('ecommerce' => array('order_id' => 4))), 'an order');
	pg_assert_false(pg_page_cache_session_anonymous(array('ecommerce' => array())), 'an empty ecommerce key');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'guest' => true))), 'guest');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('urls' => array('/a')))), 'stored url ids');
	pg_assert_true(pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'visit_start_timestamp' => 1))), 'the auto dialogs\' old visit start, which no page reads');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('token' => array('x')))), 'an array where a value belongs');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => 'x')), 'software not an array');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('new_key_added_later' => 1))), 'an unknown key');
}

// The inline script's token is blanked; a form field's copy stays and is counted.
function test_page_cache_strip_token()
{
	$token = str_repeat('f', 64);
	$page = '<script>var software_token = "' . $token . '";</script><p>Hello</p>';

	pg_assert_same(array('<script>var software_token = "";</script><p>Hello</p>', 0), pg_page_cache_strip_token($page, $token), 'script only');

	$form = $page . '<input type="hidden" name="token" value="' . $token . '">';
	list($html, $left) = pg_page_cache_strip_token($form, $token);
	pg_assert_same(1, $left, 'a form still carries it');
	pg_assert_contains('var software_token = "";', $html, 'the script is blanked anyway');

	pg_assert_same(array($page, 0), pg_page_cache_strip_token($page, ''), 'no token in the session');
}

// Cookie names from headers_list(), each once; other headers ignored.
function test_page_cache_set_cookie_names()
{
	pg_assert_same(
		array('PHPSESSID', 'software[number_of_visits]'),
		pg_page_cache_set_cookie_names(array(
			'X-Powered-By: PHP',
			'Set-Cookie: PHPSESSID=abc; path=/; HttpOnly',
			'set-cookie: software[number_of_visits]=1; expires=Thu, 01 Jan 2037 00:00:00 GMT; path=/',
			'Set-Cookie: PHPSESSID=def; path=/',
			'Cache-Control: no-store',
		)));
	pg_assert_same(array(), pg_page_cache_set_cookie_names(array()), 'none');
}

// The plain anonymous page is cacheable, a HEAD too.
function test_page_cache_decide_lets_an_anonymous_page_through()
{
	pg_assert_same(array('cacheable' => true, 'reason' => ''), pg_page_cache_decide(page_cache_test_request()));
	pg_assert_true(pg_page_cache_decide(page_cache_test_request(array('method' => 'HEAD')))['cacheable'], 'HEAD');
	pg_assert_true(pg_page_cache_decide(page_cache_test_request(array('cookies' => array('pg_consent' => '1.a1.m0'))))['cacheable'], 'the cookie notice is answered');
	pg_assert_same('', pg_page_cache_serve_check(page_cache_test_serve(array('cookies' => array('pg_consent' => '1.a1.m0')))), 'and the router serves the copy');
	pg_assert_true(pg_page_cache_decide(page_cache_test_request(array('get' => array(), 'set_cookies' => array(), 'cookies' => array())))['cacheable'], 'home, first visit');
}

// One refusal per rule, in the order the gate checks them.
function test_page_cache_decide_reasons()
{
	$cases = array(
		'off' => array('ttl' => 0),
		'method' => array('method' => 'POST'),
		'status' => array('status' => 404),
		'query' => array('get' => array('page' => 'x', 'utm_source' => 'mail')),
		'not_html' => array('rendered_html_page' => false),
		'toolbar' => array('toolbar' => true),
		'access' => array('access_control_type' => 'private'),
		'mobile' => array('mobile' => true),
		// An address on the maintenance list sees the site; a shared cache
		// must not keep that page and hand it to everyone else.
		'maintenance' => array('maintenance' => true),
		'marker' => array('cookies' => array('pg_nc' => '1')),
		'signed_in' => array('cookies' => array('software' => array('auth' => 'x'))),
		'session' => array('session' => array('software' => array('token' => 'x'), 'ecommerce' => array('currency_id' => 2))),
		'set_cookie' => array('set_cookies' => array('PHPSESSID', 'software[number_of_visits]')),
		'token' => array('token_left' => 1),
		'personal_php_region' => array('personal' => 'php_region'),
	);

	foreach ($cases as $reason => $change) {
		pg_assert_same(array('cacheable' => false, 'reason' => $reason), pg_page_cache_decide(page_cache_test_request($change)), $reason);
	}

	pg_assert_same('access', pg_page_cache_decide(page_cache_test_request(array('access_control_type' => '')))['reason'], 'unknown access type');
	pg_assert_same('status', pg_page_cache_decide(page_cache_test_request(array('status' => false)))['reason'], 'no status');
	pg_assert_same('query', pg_page_cache_decide(page_cache_test_request(array('get' => array('t' => 'abc'))))['reason'], 'short link tracking code');
	pg_assert_same('query', pg_page_cache_decide(page_cache_test_request(array('query_string' => '?page=zzz')))['reason'], 'the router key typed in the address');
	pg_assert_same('query', pg_page_cache_decide(page_cache_test_request(array('query_string' => '?')))['reason'], 'a bare question mark');
	pg_assert_true(pg_page_cache_decide(page_cache_test_request(array('query_string' => '')))['cacheable'], 'no question mark');
}

// The request address from its first question mark on.
function test_page_cache_query_string()
{
	pg_assert_same('', pg_page_cache_query_string('/about'), 'none');
	pg_assert_same('', pg_page_cache_query_string(''), 'empty address');
	pg_assert_same('?', pg_page_cache_query_string('/about?'), 'a bare question mark');
	pg_assert_same('?page=zzz', pg_page_cache_query_string('/about?page=zzz'));
	pg_assert_same('?a=1?b=2', pg_page_cache_query_string('/x?a=1?b=2'), 'from the first one');
}

// Only staff learn why a page was not cacheable.
function test_page_cache_bypass_header()
{
	pg_assert_same('X-Pinegrap-Cache: bypass', pg_page_cache_bypass_header('personal_php_region', false), 'visitor');
	pg_assert_same('X-Pinegrap-Cache: bypass; reason=personal_php_region', pg_page_cache_bypass_header('personal_php_region', true), 'staff');
	pg_assert_same('X-Pinegrap-Cache: bypass; reason=sessionx', pg_page_cache_bypass_header('Session ' . chr(13) . chr(10) . 'X', true), 'header-safe');
	pg_assert_same('X-Pinegrap-Cache: bypass', pg_page_cache_bypass_header('', true), 'no reason');
}

// The marker lives as long as the session cookie and on the same path.
function test_page_cache_marker_cookie_params()
{
	pg_assert_same(array(0, '/'), pg_page_cache_marker_cookie_params(array('lifetime' => 0, 'path' => '/'), 1000), 'browser session');
	pg_assert_same(array(1000 + 86400, '/'), pg_page_cache_marker_cookie_params(array('lifetime' => 86400, 'path' => '/'), 1000), 'outlives the browser');
	pg_assert_same(array(0, '/shop/'), pg_page_cache_marker_cookie_params(array('lifetime' => 0, 'path' => '/shop/'), 1000), 'site in a folder');
	pg_assert_same(array(0, '/'), pg_page_cache_marker_cookie_params(array(), 1000), 'nothing known');
	pg_assert_same(array(0, '/'), pg_page_cache_marker_cookie_params(array('path' => '/; domain=x'), 1000), 'unsafe path');
	pg_assert_same(array(0, '/'), pg_page_cache_marker_cookie_params(array('path' => 'shop'), 1000), 'relative path');
}

// Browsers ask again every time; a shared cache keeps it for the lifetime.
function test_page_cache_headers()
{
	pg_assert_same(array('Cache-Control: public, max-age=0, s-maxage=120', 'Vary: Accept-Encoding'), pg_page_cache_headers(120));
	pg_assert_same('Cache-Control: public, max-age=0, s-maxage=' . PG_PAGE_CACHE_TTL_MAX, pg_page_cache_headers(99999)[0], 'held at the maximum');
}

// The marker follows the session and never rides on a cacheable answer.
function test_page_cache_marker_action()
{
	pg_assert_same('set', pg_page_cache_marker_action(false, false, false), 'personal session without it');
	pg_assert_same('', pg_page_cache_marker_action(false, true, false), 'personal session with it');
	pg_assert_same('clear', pg_page_cache_marker_action(true, true, false), 'anonymous again');
	pg_assert_same('', pg_page_cache_marker_action(true, false, false), 'anonymous without it');
	pg_assert_same('', pg_page_cache_marker_action(false, false, true), 'cacheable answer');
	pg_assert_same('', pg_page_cache_marker_action(true, true, true), 'cacheable answer, stale marker');
	pg_assert_same('set', pg_page_cache_marker_action(false, true, false, true), 'another value');
	pg_assert_same('', pg_page_cache_marker_action(false, true, true, true), 'cacheable answer, another value');
}

// The mark says whether the visit's pages look different (1) or only a form
// was sent and a message waits (2), and nothing more.
function test_page_cache_session_mark()
{
	$key = str_repeat('a1', 16);

	foreach (array(
		'nobody' => array('', array('software' => array('token' => 'x'))),
		'a question drawn' => array('', array('software' => array('token' => 'x', 'form_captcha' => array($key => array('answer' => 7, 'issued' => 5))))),
		'a form sent' => array('2', array('software' => array('token' => 'x', 'form_sent' => 1, 'submitted_form_reference_codes' => array('AB'), 'forms_sent_once' => array('k' => array()), 'liveforms' => array('12' => array())))),
		'a message waits' => array('2', array('software' => array('token' => 'x', 'liveforms' => array('login' => array(array('notices' => array('x'))))))),
		'a cart' => array('1', array('software' => array('token' => 'x'), 'ecommerce' => array('order_id' => 4))),
		'a cart and a form sent' => array('1', array('software' => array('token' => 'x', 'form_sent' => 1), 'ecommerce' => array('order_id' => 4))),
		'signed in' => array('1', array('sessionusername' => 'x', 'software' => array('token' => 'x', 'form_sent' => 1))),
		'a key added later' => array('1', array('software' => array('token' => 'x', 'new_key' => 1))),
		'software not an array' => array('1', array('software' => 'x')),
	) as $label => $case) {
		pg_assert_same($case[0], pg_page_cache_session_mark($case[1]), $label);
	}
}

// The page's script has to read the mark, so its cookie is not HttpOnly.
function test_page_cache_marker_is_read_by_the_page()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$cookie = pg_test_function_source('pg_page_cache_marker_cookie');

	pg_assert_contains("'httponly' => false", $cookie);
	pg_assert_contains("'; samesite=Lax', '', \$secure, false)", $cookie);
	pg_assert_contains('return pg_page_cache_back_inject($stripped);', pg_test_function_source('pg_page_cache_apply'));
}

// The rules we give for a cache in front (docs/memory/platform/
// page-cache-proxy-rules.md) and our own router pass a marked visit whatever
// the mark's value is.
function test_page_cache_marker_passes_a_proxy_with_either_value()
{
	$rules = (string) file_get_contents(dirname(__DIR__) . '/docs/memory/platform/page-cache-proxy-rules.md');
	pg_assert_same(1, preg_match('/map \$http_cookie \$pg_skip \{ default 0; ~(\S+) 1; /', $rules, $nginx), 'nginx');
	pg_assert_same(1, preg_match('/req\.http\.Cookie ~ "([^"]+)"/', $rules, $varnish), 'Varnish');
	pg_assert_same(1, preg_match('/Cookie header contains neither `([^`]+)`/', $rules, $cloudflare), 'Cloudflare');

	foreach (array('1', '2') as $value) {
		$cookie = 'a=b; ' . PG_PAGE_CACHE_MARKER . '=' . $value;
		pg_assert_same(1, preg_match('~' . $nginx[1] . '~', $cookie), 'nginx, ' . $value);
		pg_assert_same(1, preg_match('~' . $varnish[1] . '~', $cookie), 'Varnish, ' . $value);
		pg_assert_contains($cloudflare[1], $cookie, 'Cloudflare, ' . $value);
		pg_assert_same('marker', pg_page_cache_serve_check(page_cache_test_serve(array('cookies' => array(PG_PAGE_CACHE_MARKER => $value)))), 'the router, ' . $value);
		pg_assert_same('marker', pg_page_cache_decide(page_cache_test_request(array('cookies' => array(PG_PAGE_CACHE_MARKER => $value))))['reason'], 'the gate, ' . $value);
	}
}

// A kept page brought back by Back loads anew only when the visit's pages
// look different now; never when it is opened or loaded again, or a cache in
// front that ignores the mark would send it round for ever.
function test_page_cache_back_script()
{
	pg_assert_same('<p>x</p>', pg_page_cache_back_inject('<p>x</p>'), 'no body to end');
	$page = pg_page_cache_back_inject('<body><p>x</p></body></html>');
	pg_assert_same(1, substr_count($page, '<script>'));
	pg_assert_same(true, substr($page, -14) === '</body></html>', 'before the end of the body');

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgback');
	file_put_contents($file, '
		var show, loads, r = {};
		var document = { cookie: "" }, location = { reload: function () { loads++; } }, kind = "navigate";
		var performance = { getEntriesByType: function () { return [{ type: kind }]; } };
		function addEventListener(t, f) { show = f; }
		function back(cookie, persisted, type) { document.cookie = cookie; kind = type; loads = 0; show({ persisted: persisted }); return loads; }
		' . preg_replace('~^.*<script>|</script>.*$~s', '', $page) . '
		[["nothing", "", 1], ["cart", "a=1; pg_nc=1; b=2", 1], ["form", "pg_nc=2", 1], ["other cookie", "xpg_nc=1", 1]].forEach(function (c) { r[c[0]] = [back(c[1], true, "navigate"), back(c[1], false, "back_forward")]; });
		r.opened = back("pg_nc=1", false, "navigate"); r.reloaded = back("pg_nc=1", false, "reload");
		performance = null; r.old = [back("pg_nc=1", true), back("pg_nc=1", false)];
		console.log(JSON.stringify(r));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array('nothing' => array(0, 0), 'cart' => array(1, 1), 'form' => array(0, 0), 'other cookie' => array(0, 0),
		'opened' => 0, 'reloaded' => 0, 'old' => array(1, 0)), json_decode(implode("\n", $out), true), implode("\n", $out));
}

// The first reason given is kept, cleaned to a header-safe word.
function test_page_cache_personal_keeps_the_first_reason()
{
	// The reason is kept for the whole process, so a test that ran earlier
	// may have given the first one already.
	$before = pg_page_cache_personal();
	pg_page_cache_personal('Language Redirect!');
	pg_page_cache_personal('php_region');
	pg_assert_same(($before !== '') ? $before : 'languageredirect', pg_page_cache_personal(), 'the first, cleaned');
}

// Callbacks are kept once each, in the order added.
function test_page_cache_header_callbacks_list()
{
	$before = pg_header_callbacks();
	pg_header_callbacks('page_cache_test_callback_a');
	pg_header_callbacks('page_cache_test_callback_b');
	pg_header_callbacks('page_cache_test_callback_a');

	pg_assert_same(array_merge($before, array('page_cache_test_callback_a', 'page_cache_test_callback_b')), pg_header_callbacks());
}

// Translated redirects and the marker share the one header callback slot.
function test_page_cache_translate_uses_the_shared_header_callback()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');

	pg_assert_contains("pg_header_callback_add('pg_tr_redirect_hook')", $source);
}

// -- the file cache -----------------------------------------------------------

// A request the router may answer from a stored copy; each bypass test
// changes one thing.
function page_cache_test_serve(array $change = array())
{
	return array_merge(array(
		'ttl' => 120,
		'file' => true,
		'generation_known' => true,
		'method' => 'GET',
		'uri' => '/about-us',
		'host' => 'www.example.com',
		'hostname' => 'www.example.com',
		'authorization' => false,
		'cookies' => array('PHPSESSID' => 'abc', 'pg_language' => 'en'),
		'mobile' => false,
		'maintenance' => false,
	), $change);
}

function test_page_cache_serve_check_lets_a_plain_visit_through()
{
	pg_assert_same('', pg_page_cache_serve_check(page_cache_test_serve()));
	pg_assert_same('', pg_page_cache_serve_check(page_cache_test_serve(array('method' => 'HEAD'))), 'HEAD');
	pg_assert_same('', pg_page_cache_serve_check(page_cache_test_serve(array('host' => 'WWW.Example.com'))), 'host case');
}

function test_page_cache_serve_check_bypass_reasons()
{
	$cases = array(
		'off' => array('ttl' => 0),
		'file_off' => array('file' => false),
		'generation' => array('generation_known' => false),
		'method' => array('method' => 'POST'),
		'query' => array('uri' => '/about-us?x=1'),
		'host' => array('host' => 'evil.example.net'),
		'authorization' => array('authorization' => true),
		'marker' => array('cookies' => array('pg_nc' => '1')),
		'signed_in' => array('cookies' => array('software' => array('auth' => 'x'))),
		'mobile' => array('mobile' => true),
		'maintenance' => array('maintenance' => true),
	);

	foreach ($cases as $reason => $change) {
		pg_assert_same($reason, pg_page_cache_serve_check(page_cache_test_serve($change)), $reason);
	}

	pg_assert_same('query', pg_page_cache_serve_check(page_cache_test_serve(array('uri' => '/about-us?'))), 'a bare ?');
	pg_assert_same('host', pg_page_cache_serve_check(page_cache_test_serve(array('host' => ''))), 'no host');
}

// Maintenance keeps the cache off only while it holds: a mode whose end time
// has passed is over (pg_maintenance_holds()), and the cache serves again.
function test_page_cache_maintenance_holds_until_its_end()
{
	$now = 2000000000;

	pg_assert_false(pg_page_cache_maintenance_holds(array(), $now), 'no column');
	pg_assert_false(pg_page_cache_maintenance_holds(array('maintenance_mode' => '0', 'maintenance_until' => '0'), $now), 'off');
	pg_assert_true(pg_page_cache_maintenance_holds(array('maintenance_mode' => '1', 'maintenance_until' => '0'), $now), 'on, no end');
	pg_assert_true(pg_page_cache_maintenance_holds(array('maintenance_mode' => '1'), $now), 'on, before the end column');
	pg_assert_true(pg_page_cache_maintenance_holds(array('maintenance_mode' => '1', 'maintenance_until' => (string) ($now + 60)), $now), 'end ahead');
	pg_assert_false(pg_page_cache_maintenance_holds(array('maintenance_mode' => '1', 'maintenance_until' => (string) $now), $now), 'end reached');
	pg_assert_false(pg_page_cache_maintenance_holds(array('maintenance_mode' => '1', 'maintenance_until' => (string) ($now - 3600)), $now), 'end passed');
}

// The key follows the scheme, the proxy's word on it, the host, the address
// and the software version, and nothing else.
function test_page_cache_key_parts()
{
	$base = array('scheme' => 'https', 'forwarded' => '', 'host' => 'www.example.com', 'path' => '/about-us', 'version' => '2026.11.0');
	$key = pg_page_cache_key($base);

	pg_assert_true((bool) preg_match('/^[0-9a-f]{40}$/', $key), 'sha1');
	pg_assert_same($key, pg_page_cache_key(array_merge($base, array('host' => 'WWW.EXAMPLE.COM'))), 'host case');

	foreach (array('scheme' => 'http', 'forwarded' => 'https', 'host' => 'example.com', 'path' => '/About-us', 'version' => '2026.11.1') as $part => $value) {
		pg_assert_true($key !== pg_page_cache_key(array_merge($base, array($part => $value))), $part);
	}

	pg_assert_same($key, pg_page_cache_key(array_merge($base, array('path' => '/about-us?x=1'))), 'the query is never part of it');
}

function test_page_cache_request_scheme()
{
	pg_assert_same(array('https', ''), pg_page_cache_request_scheme(array('HTTPS' => 'on')));
	pg_assert_same(array('http', ''), pg_page_cache_request_scheme(array('HTTPS' => 'off')));
	pg_assert_same(array('https', ''), pg_page_cache_request_scheme(array('SERVER_PORT' => '443')));
	pg_assert_same(array('http', 'https'), pg_page_cache_request_scheme(array('HTTP_X_FORWARDED_PROTO' => 'HTTPS, http')));

	// Every header Secure Mode reads (pg_forwarded_https()) says https the
	// same way; anything else is no word at all, so a made-up header value
	// cannot make a copy of its own.
	$says_https = array(
		'cf' => array('HTTP_CF_VISITOR' => '{"scheme":"https"}'),
		'forwarded' => array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=https'),
		'ssl' => array('HTTP_X_FORWARDED_SSL' => 'on'),
		'front_end' => array('HTTP_FRONT_END_HTTPS' => 'On'),
		'arr' => array('HTTP_X_ARR_SSL' => '2048|256|C=US|CN=www.example.com'),
		'port' => array('HTTP_X_FORWARDED_PORT' => '443'),
	);

	foreach ($says_https as $name => $server) {
		pg_assert_same(array('http', 'https'), pg_page_cache_request_scheme($server), $name);
	}

	foreach (array('http', 'ftp', 'httpsx', 'abcdefghij', '') as $value) {
		pg_assert_same(array('http', ''), pg_page_cache_request_scheme(array('HTTP_X_FORWARDED_PROTO' => $value)), 'X-Forwarded-Proto: ' . $value);
	}

	pg_assert_same(array('http', ''), pg_page_cache_request_scheme(array('HTTP_X_FORWARDED_PORT' => '8080', 'HTTP_X_FORWARDED_SSL' => 'off')));
}

function test_page_cache_file_path()
{
	$key = sha1('x');
	pg_assert_same('/d/g7/' . substr($key, 0, 2) . '/' . $key . '.html', pg_page_cache_file_path('/d/', 7, $key));
	pg_assert_same('', pg_page_cache_file_path('/d', 7, '../../x'), 'not a key');
}

function test_page_cache_freshness_boundaries()
{
	pg_assert_same('fresh', pg_page_cache_freshness(1000, 1000, 120));
	pg_assert_same('fresh', pg_page_cache_freshness(1000, 1119, 120));
	pg_assert_same('stale', pg_page_cache_freshness(1000, 1120, 120));
	pg_assert_same('stale', pg_page_cache_freshness(1000, 1239, 120));
	pg_assert_same('expired', pg_page_cache_freshness(1000, 1240, 120));
	pg_assert_same('expired', pg_page_cache_freshness(1000, 2000, 0), 'off');
	pg_assert_same('expired', pg_page_cache_freshness(1300, 1000, 120), 'from the future');
}

// A render the store check lets through; each refusal changes one thing.
function page_cache_test_store(array $change = array())
{
	return array_merge(array(
		'key' => sha1('k'),
		'cacheable' => true,
		'bot' => false,
		'automated' => false,
		'bytes' => 5000,
	), $change);
}

function test_page_cache_store_check_reasons()
{
	pg_assert_same('', pg_page_cache_store_check(page_cache_test_store()));

	$cases = array(
		'no_key' => array('key' => ''),
		'not_cacheable' => array('cacheable' => false),
		'bot' => array('bot' => true),
		'automated' => array('automated' => true),
		'size' => array('bytes' => PG_PAGE_CACHE_MAX_BYTES + 1),
		'empty' => array('bytes' => 0),
	);

	foreach ($cases as $reason => $change) {
		pg_assert_same($reason, pg_page_cache_store_check(page_cache_test_store($change)), $reason);
	}
}

// Copies of many pages can still fill a small disk before the sweep removes
// them, so the free space on the disk stops a copy that would cross the floor.
function test_page_cache_store_check_keeps_disk_room()
{
	$floor = PG_PAGE_CACHE_MIN_FREE_BYTES;

	pg_assert_same('disk', pg_page_cache_store_check(page_cache_test_store(array('free' => $floor))), 'at the floor');
	pg_assert_same('disk', pg_page_cache_store_check(page_cache_test_store(array('free' => $floor + 4999))), 'the copy would cross it');
	pg_assert_same('disk', pg_page_cache_store_check(page_cache_test_store(array('free' => 0))), 'full');
	pg_assert_same('', pg_page_cache_store_check(page_cache_test_store(array('free' => $floor + 5000))), 'room left');
	pg_assert_same('', pg_page_cache_store_check(page_cache_test_store(array('free' => (float) $floor * 100))), 'a float, as disk_free_space() gives');

	// Unknown (disk_free_space() disabled or failing): stored as before.
	pg_assert_same('', pg_page_cache_store_check(page_cache_test_store(array('free' => false))), 'unknown');
	pg_assert_same('', pg_page_cache_store_check(page_cache_test_store()), 'not asked');

	// The page's own reasons come first.
	pg_assert_same('not_cacheable', pg_page_cache_store_check(page_cache_test_store(array('cacheable' => false, 'free' => 0))), 'order');
}

function test_page_cache_pack_round_trip_and_corrupt_input()
{
	$meta = array('created' => 1700000000, 'headers' => array('Content-Type: text/html; charset=utf-8'));
	$body = "<html>\n<body>line one\nline two</body></html>";

	$raw = pg_page_cache_pack($meta, $body);
	$back = pg_page_cache_unpack($raw);

	pg_assert_true(is_array($back));
	pg_assert_same($body, $back['body']);
	pg_assert_same(1700000000, $back['meta']['created']);
	pg_assert_same($meta['headers'], $back['meta']['headers']);

	pg_assert_same(null, pg_page_cache_unpack(''), 'empty');
	pg_assert_same(null, pg_page_cache_unpack("not json\n<html>"), 'no meta');
	pg_assert_same(null, pg_page_cache_unpack('{"v":1,"created":5}'), 'no body line');
	pg_assert_same(null, pg_page_cache_unpack("{\"v\":99,\"created\":5,\"headers\":[]}\nx"), 'another format');
	pg_assert_same(null, pg_page_cache_unpack("{\"v\":1,\"headers\":[]}\nx"), 'no time');
}

// Only the headers a page answer carries are kept, and never a cookie or the
// cache's own lines.
function test_page_cache_kept_headers()
{
	$kept = pg_page_cache_kept_headers(array(
		'Content-Type: text/html; charset=UTF-8',
		'Set-Cookie: PHPSESSID=abc; path=/',
		'Cache-Control: public, max-age=0, s-maxage=120',
		'X-Robots-Tag: noindex',
		"Content-Security-Policy-Report-Only: default-src 'self'",
		'Strict-Transport-Security: max-age=31536000',
		'Link: <https://www.example.com/about>; rel="canonical"',
		'X-Pinegrap-Cache: cacheable',
		"X-Robots-Tag: x\r\nSet-Cookie: a=b",
	));

	pg_assert_same(array(
		'Content-Type: text/html; charset=UTF-8',
		'X-Robots-Tag: noindex',
		"Content-Security-Policy-Report-Only: default-src 'self'",
		'Strict-Transport-Security: max-age=31536000',
		'Link: <https://www.example.com/about>; rel="canonical"',
	), $kept);
}

function test_page_cache_beacon_sign_and_verify()
{
	$payload = pg_page_cache_beacon_payload(array('page_id' => 5, 'page_name' => 'about-us', 'pretty' => '', 'item_type' => 'product', 'item_id' => 9, 'form_id' => 0, 'record_page_id' => 0));
	$signature = pg_page_cache_beacon_sign($payload, 'secret-key');

	pg_assert_true(is_string($payload) && ($payload !== ''));
	pg_assert_true(pg_page_cache_beacon_verify($payload, $signature, 'secret-key'));
	pg_assert_false(pg_page_cache_beacon_verify($payload, $signature, 'other-key'), 'another key');
	pg_assert_false(pg_page_cache_beacon_verify(str_replace('"page_id":5', '"page_id":6', $payload), $signature, 'secret-key'), 'changed page');
	pg_assert_false(pg_page_cache_beacon_verify($payload, '', 'secret-key'), 'no signature');
	pg_assert_same('', pg_page_cache_beacon_sign($payload, ''), 'no key, no signature');
	pg_assert_false(pg_page_cache_beacon_verify($payload, pg_page_cache_beacon_sign($payload, ''), ''), 'an empty key never verifies');

	$read = pg_page_cache_beacon_read($payload);
	pg_assert_same(5, $read['page_id']);
	pg_assert_same('product', $read['item_type']);
	pg_assert_same(null, pg_page_cache_beacon_read('[1,2]'), 'not an object');
	pg_assert_same(null, pg_page_cache_beacon_read('{"page_id":0}'), 'no page');
}

function test_page_cache_beacon_inject()
{
	$html = '<html><body><p>a</p><script>var s = "</body>";</script></body></html>';
	$out = pg_page_cache_beacon_inject($html, '{"page_id":5}', 'abc', '/pinegrap/page_view.php');

	$at = strrpos($out, '</body>');
	$script = strrpos($out, '<script>(function(){');
	pg_assert_true(($script !== false) && ($script < $at) && ($script > strpos($out, 'var s')), 'before the last </body>');
	pg_assert_contains('navigator.sendBeacon', $out);
	pg_assert_contains('keepalive', $out);
	pg_assert_contains('document.prerendering', $out, 'a prerendered page posts once it is shown');
	pg_assert_contains('"prerenderingchange"', $out);
	pg_assert_true(substr($out, -14) === '</body></html>', 'the end of the page stays');

	pg_assert_false(strpos($out, 'pgPageView'), 'no form of the page waits for it');

	// pg_form_values.js asks for its values once this call is answered.
	$form = '<html><body><form><input type="hidden" name="pg_kept" value="1"></form></body></html>';
	$out = pg_page_cache_beacon_inject($form, '{"page_id":5}', 'abc', '/pinegrap/page_view.php');
	$held = strpos($out, 'window.pgPageView=fetch(u,');
	pg_assert_true(($held !== false) && ($held < strpos($out, 'navigator.sendBeacon')), 'a kept form can wait for the answer');
	pg_assert_same('<p>no body</p>', pg_page_cache_beacon_inject('<p>no body</p>', '{"page_id":5}', 'abc', '/x'), 'no </body>');
	pg_assert_same($html, pg_page_cache_beacon_inject($html, '{"page_id":5}', '', '/x'), 'no signature');

	// The payload is a JavaScript string that cannot end the script.
	$evil = pg_page_cache_beacon_inject($html, '{"page_name":"</script><b>"}', 'abc', '/x');
	pg_assert_false(strpos($evil, '</script><b>') !== false, 'escaped');
}

function test_page_cache_referer_value()
{
	pg_assert_same('https://www.google.com/search?q=x', pg_page_cache_referer('https://www.google.com/search?q=x'));
	pg_assert_same('', pg_page_cache_referer('javascript:alert(1)'));
	pg_assert_same('', pg_page_cache_referer('/relative'));
	pg_assert_same('', pg_page_cache_referer(array('x')));
	pg_assert_same(2048, strlen(pg_page_cache_referer('https://a.example/' . str_repeat('x', 3000))));
}

// Which requests make every stored page old.
function test_page_cache_request_dirties()
{
	pg_assert_true(pg_page_cache_request_dirties('POST', 'edit_page.php', true, false));
	pg_assert_true(pg_page_cache_request_dirties('PUT', 'integration.php', false, true), 'an API write');
	pg_assert_false(pg_page_cache_request_dirties('GET', 'edit_page.php', true, false), 'a read');
	pg_assert_false(pg_page_cache_request_dirties('HEAD', 'edit_page.php', true, false));
	pg_assert_false(pg_page_cache_request_dirties('OPTIONS', 'integration.php', false, true));
	pg_assert_false(pg_page_cache_request_dirties('POST', 'submit_form.php', false, false), 'a visitor');

	foreach (array('page_view.php', 'api.php', 'chat.php', 'workspace_tasks.php', 'workspace.php', 'software_update_check.php', 'wishlist.php', 'stock_notify.php', 'address_suggest.php', 'consent_answer.php', 'track_shipment.php', 'withdraw.php', 'proof.php', 'course_action.php', 'privacy_request.php', 'comment_like.php', 'record_like.php', 'form_values.php') as $script) {
		pg_assert_false(pg_page_cache_request_dirties('POST', $script, true, false), $script);
	}
}

// An API rehearsal (X-Dry-Run or ?dry_run, read as api_dry_run_value()
// reads them) writes nothing, so it leaves the stored pages as they are, as
// the MCP server's dry run does (pg_page_cache_mcp_dirties()).
function test_page_cache_api_rehearsal_keeps_pages()
{
	pg_assert_true(pg_page_cache_api_rehearsal('true', ''), 'the header');
	pg_assert_true(pg_page_cache_api_rehearsal('', ' YES '), 'the query, any case');
	pg_assert_true(pg_page_cache_api_rehearsal('on', '1'));
	pg_assert_false(pg_page_cache_api_rehearsal('', ''), 'neither');
	pg_assert_false(pg_page_cache_api_rehearsal('false', 'no'));
	pg_assert_false(pg_page_cache_api_rehearsal('maybe', ''), 'refused with 400 before any write');
	pg_assert_false(pg_page_cache_api_rehearsal(array('true'), null));

	pg_assert_false(pg_page_cache_request_dirties('POST', 'integration.php', false, true, '/products', true), 'an API rehearsal');
	pg_assert_true(pg_page_cache_request_dirties('POST', 'integration.php', false, true, '/products', false), 'an API write');
	pg_assert_true(pg_page_cache_request_dirties('POST', 'edit_page.php', true, false, '', true), 'not an API request');

	$init = (string) file_get_contents(PG_FUNCTIONS_DIR . '/init.php');
	pg_assert_true(strpos($init, "pg_page_cache_api_rehearsal(") !== false, 'init.php passes the rehearsal');
}

function test_page_cache_panel_action_dirties()
{
	pg_assert_true(pg_page_cache_panel_dirties('update_style', array('file' => 'designer.php', 'write' => true)));
	pg_assert_true(pg_page_cache_panel_dirties('sort_menu_items', array('file' => 'content.php', 'write' => true)));
	pg_assert_true(pg_page_cache_panel_dirties('update_product_status', array('file' => 'commerce.php', 'write' => true)));
	pg_assert_false(pg_page_cache_panel_dirties('add_to_cart', array('file' => 'commerce.php', 'write' => true)), 'a cart');
	pg_assert_false(pg_page_cache_panel_dirties('user_online_check', array('file' => 'dashboard.php', 'write' => true)), 'a poll');
	pg_assert_false(pg_page_cache_panel_dirties('get_widget_data', array('file' => 'designer.php', 'write' => false)), 'a read');
	pg_assert_false(pg_page_cache_panel_dirties('x', null));
}

// A crawler joins no experiment, so its draw of a page under a running
// experiment came out without a variant and went out public: a CDN kept
// the live page for every visitor until the lifetime ran out.
function test_page_cache_experiment_page_never_shared()
{
	pg_assert_false(pg_page_cache_shared_private(null, false, array()), 'a plain page');
	pg_assert_true(pg_page_cache_shared_private(array('experiment_id' => 3), false, array()), 'a variant served');
	pg_assert_true(pg_page_cache_shared_private(null, true, array()), 'running, this request served none');
	pg_assert_true(pg_page_cache_shared_private(null, false, array('country')), 'kept per country');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');
	$apply = substr($source, (int) strpos($source, 'function pg_page_cache_apply('), 6000);
	pg_assert_contains('pg_page_cache_shared_private(', $apply, 'the gate asks the rule');
	pg_assert_contains('pg_experiment_for_page(', $apply, 'the gate asks whether the page runs one');

	$get_page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$call = substr($get_page, (int) strpos($get_page, 'pg_page_cache_apply($content'), 400);
	pg_assert_contains("'page_id' => \$page_id", $call, 'get_page.php names the page');
}

// A visitor's action on a public page (the express order's tax totals,
// asked again on every address change) emptied every stored page of the
// site: no visitor action changes what a stored page shows.
function test_page_cache_public_panel_action_never_dirties()
{
	pg_assert_false(pg_page_cache_panel_dirties('eo_tax_totals', array('file' => 'commerce.php', 'write' => true, 'public' => true)), 'tax totals');
	pg_assert_false(pg_page_cache_panel_dirties('any_new_one', array('file' => 'content.php', 'write' => true, 'public' => true)), 'a later public row');

	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	foreach (pg_panel_actions() as $action => $entry) {
		if (!empty($entry['public'])) {
			pg_assert_false(pg_page_cache_panel_dirties($action, $entry), 'public ' . $action);
		}
	}
}

// The editor, the shared components and the file explorer each carry reads,
// polls and writes on one write row; only a sub-action that changes what a
// visitor may see makes stored pages old. The presence heartbeat runs every
// twenty seconds in every open editor.
function test_page_cache_panel_sub_action_dirties()
{
	$designer = array('file' => 'designer.php', 'write' => true);

	foreach (array('presence', 'leave', 'lock_release', 'notes_fetch', 'note_save', 'page_load', 'preview_widgets', 'widget_ghosts', 'seo_check', 'revisions_list', 'revision_get', 'tab_layout', 'ai_status', '', 'nope') as $sub) {
		pg_assert_false(pg_page_cache_panel_dirties('designer', $designer, array('sub_action' => $sub)), 'designer ' . $sub);
	}

	foreach (array('page_delete', 'page_detach', 'design_publish', 'design_delete', 'form_adopt', 'theme_look_save') as $sub) {
		pg_assert_true(pg_page_cache_panel_dirties('designer', $designer, array('sub_action' => $sub)), 'designer ' . $sub);
	}

	pg_assert_false(pg_page_cache_panel_dirties('designer', $designer), 'no sub-action');
	pg_assert_false(pg_page_cache_panel_dirties('designer', $designer, array('sub_action' => array('page_delete'))), 'not a string');

	$file = array('file' => 'designer.php', 'write' => true);
	pg_assert_false(pg_page_cache_panel_dirties('designer_file', $file, array('sub_action' => 'read')));
	pg_assert_false(pg_page_cache_panel_dirties('designer_file', $file, array('sub_action' => 'list_folders')));
	pg_assert_true(pg_page_cache_panel_dirties('designer_file', $file, array('sub_action' => 'save')));

	$shared = array('file' => 'shared_component.php', 'write' => true);
	pg_assert_false(pg_page_cache_panel_dirties('shared_component', $shared, array('sub_action' => 'get')));
	pg_assert_false(pg_page_cache_panel_dirties('shared_component', $shared, array('sub_action' => 'list_all_pages')));
	pg_assert_true(pg_page_cache_panel_dirties('shared_component', $shared, array('sub_action' => 'content_update')));

	$explorer = array('file' => 'explorer.php', 'write' => true);

	foreach (array('explorer_list', 'explorer_tree', 'get_breadcrumb', 'get_tables', 'explorer_file_get', 'explorer_catalog_list') as $type) {
		pg_assert_false(pg_page_cache_panel_dirties('file_explorer', $explorer, array('type' => $type)), $type);
	}

	foreach (array('explorer_upload', 'explorer_file_save', 'delete_file', 'explorer_catalog_quick_edit', 'explorer_short_link_update') as $type) {
		pg_assert_true(pg_page_cache_panel_dirties('file_explorer', $explorer, array('type' => $type)), $type);
	}
}

// Every sub-action those handlers answer is sorted into one of the two lists,
// so a new one is decided on rather than left out.
function test_page_cache_panel_sub_actions_are_all_sorted()
{
	$handlers = array(
		'designer' => array('includes/panel/designer.php', 'pg_panel_designer'),
		'designer_file' => array('includes/panel/designer.php', 'pg_panel_designer_file'),
		'shared_component' => array('includes/panel/shared_component.php', 'pg_panel_shared_component'),
		'file_explorer' => array('includes/panel/explorer.php', 'pg_panel_file_explorer'),
	);

	$lists = pg_page_cache_panel_sub_actions();

	foreach ($handlers as $action => $where) {
		$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $where[0]));
		$start = strpos($source, 'function ' . $where[1] . '(');
		pg_assert_true($start !== false, $where[1]);
		$next = strpos($source, "\nfunction ", (int) $start + 10);
		$body = ($next === false) ? (string) substr($source, (int) $start) : (string) substr($source, (int) $start, $next - (int) $start);

		// The handler's own switch is indented once inside the function;
		// nested switches are indented deeper.
		preg_match_all('/^        case \'([a-z0-9_]+)\':/m', $body, $found);
		$cases = $found[1];

		// The assistant's sub-actions are answered before the switch.
		if ($action === 'designer') {
			preg_match('/array\(\'ai_state\'[^)]*\)/', $body, $ai);
			preg_match_all('/\'([a-z_]+)\'/', isset($ai[0]) ? $ai[0] : '', $ai_names);
			pg_assert_true(count($ai_names[1]) > 0, 'the assistant sub-actions are found');
			$cases = array_merge($cases, $ai_names[1]);
		}

		pg_assert_true(count($cases) > 3, $action . ' has sub-actions');

		$sorted = array_merge($lists[$action]['dirty'], $lists[$action]['clean']);

		pg_assert_same(array(), array_values(array_diff(array_unique($cases), $sorted)), $action . ': sub-actions in neither list');
		pg_assert_same(array(), array_values(array_intersect($lists[$action]['dirty'], $lists[$action]['clean'])), $action . ': in both lists');
	}
}

// A tool call of the MCP server runs an API route inside one POST; only a
// write that went through makes stored pages old.
function test_page_cache_mcp_dirties()
{
	pg_assert_true(pg_page_cache_mcp_dirties('PUT', false, 200));
	pg_assert_true(pg_page_cache_mcp_dirties('post', false, 201));
	pg_assert_true(pg_page_cache_mcp_dirties('DELETE', false, 204));
	pg_assert_false(pg_page_cache_mcp_dirties('GET', false, 200), 'a read');
	pg_assert_false(pg_page_cache_mcp_dirties('PATCH', true, 200), 'a rehearsal');
	pg_assert_false(pg_page_cache_mcp_dirties('PATCH', null, 200), 'an invalid rehearsal flag');
	pg_assert_false(pg_page_cache_mcp_dirties('DELETE', false, 404), 'a refusal');
	pg_assert_false(pg_page_cache_mcp_dirties('POST', false, 422));
}

// api.php hands the request to the dirty rule; the MCP server asks once the
// route has answered, before the result leaves.
function test_page_cache_panel_and_mcp_wiring()
{
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains('pg_page_cache_panel_dirties($action, $entry, is_array($request) ? $request : array())', $actions);

	$tools = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
	$hook = strpos($tools, 'api_send_hook(function');
	$dirty = strpos($tools, 'pg_page_cache_mcp_dirties($route[\'method\'], $split[\'dry_run\'], $status_code)');
	$answer = strpos($tools, 'call_user_func($answer, $status_code, $body,');
	pg_assert_true(($hook !== false) && ($dirty !== false) && ($answer !== false) && ($hook < $dirty) && ($dirty < $answer), 'in the send hook, before the answer is written');
}

function test_page_cache_announce_dirties()
{
	foreach (array('page.updated', 'page.created', 'product.updated', 'product.deleted', 'product_group.updated', 'file.created') as $event) {
		pg_assert_true(pg_page_cache_announce_dirties($event), $event);
	}

	foreach (array('order.created', 'inventory.changed', 'stock.low', 'customer.created', 'workspace.task.created') as $event) {
		pg_assert_false(pg_page_cache_announce_dirties($event), $event);
	}
}

// A Workspace proposal applied from workspace*.php (left out of the request
// rule) binned a page or a file, or changed an offer, a record or an event,
// announcing nothing the cache hears: the deleted page stayed served.
function test_page_cache_ws_change_dirties()
{
	// A comment published, hidden or answered by an assistant, and a form's
	// page taken back to the bin, stayed as before on the stored pages: the
	// writers of the assistant modules were sorted nowhere.
	$dirty = array('page', 'file', 'product', 'product_group', 'variant_set', 'product_attribute', 'offer', 'form', 'calendar_event', 'calendar', 'calendar_day', 'event_location',
		'comment', 'form_new', 'page_publish', 'page_text', 'translation', 'record_translation', 'setting', 'menu_item', 'short_link',
		'page_restore', 'page_times', 'bundle_publish', 'ad', 'ad_region', 'auto_dialog', 'common_region');

	foreach ($dirty as $type) {
		pg_assert_true(pg_page_cache_ws_change_dirties($type, array('ok' => true, 'id' => 4)), $type);
		pg_assert_false(pg_page_cache_ws_change_dirties($type, array('ok' => false, 'error' => 'x')), $type . ' refused');
	}

	// A new page or record is saved as a draft, a new product is not on
	// sale, a review date is the panel's, a redirect stands on an address
	// that answered 404 (never stored); a return request and a gift card are
	// shown on no page a visitor is served from the store. The Workspace's own
	// records (a table row, a flow, a plan item, a memory entry, a mail) are
	// written as their screens write them, which leave the stored pages alone;
	// so are a mail campaign, a contact group, a booking (its free times are
	// asked for as the visitor picks a day), a file of a channel or a message,
	// a commission and a quote made of a cart; a glossary term and an update
	// started change no translation yet, and a page's texts mark the pages when
	// they are written. The maintenance page is asked for before a stored page
	// is served.
	$clean = array('maintenance_page', 'stock', 'order', 'contact', 'erp_account', 'erp_quote', 'erp_invoice', 'erp_make', 'channel', 'user', 'task', 'task_note', 'task_file', 'note',
		'page_new', 'record_new', 'product_new', 'review_date', 'record_review_date', 'redirect', 'return', 'gift_card',
		'table_row', 'flow_state', 'keeper_rhythm', 'plan_item', 'memory', 'mail_reply', 'mail_state', 'folder',
		'booking', 'booking_room', 'booking_needs', 'campaign', 'contact_group', 'channel_file', 'message_file', 'commission', 'cart_quote', 'subscription',
		'note_keep', 'note_copy', 'channel_note', 'channel_message', 'note_word', 'note_group', 'own_status', 'own_quiet_hours', 'own_plan',
		'task_note_edit', 'task_restore', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_time', 'task_timer', 'message_mark', 'message_task', 'approval', 'memory_record',
		'board_column', 'board_statuses', 'board_field', 'board_import',
		'glossary_term', 'translation_update', 'group_members');

	// The store's settings mark the pages old in their own writer
	// (ws_ai_setting_pages_old()).
	$clean = array_merge($clean, array('shipping_method', 'shipping_zone', 'tax_zone', 'country', 'state',
		'arrival_date', 'ship_date_adjustment', 'verified_address', 'referral_source', 'currency', 'exchange_rates'));

	foreach (array_merge($clean, array('')) as $type) {
		pg_assert_false(pg_page_cache_ws_change_dirties($type, array('ok' => true, 'id' => 4)), $type);
	}

	pg_assert_false(pg_page_cache_ws_change_dirties('page', null), 'no answer');

	// Every kind the Workspace writes, in any of its modules, is sorted on purpose.
	$writers = array();

	foreach ((array) glob(dirname(__DIR__) . '/pinegrap/includes/workspace/*.php') as $file) {
		preg_match_all('/^function ws_change_write_([a-z_]+)\(/m', (string) file_get_contents($file), $m);
		$writers = array_merge($writers, $m[1]);
	}

	pg_assert_true(count($writers) > 20, 'writers found');
	pg_assert_same(array(), array_values(array_diff($writers, $dirty, $clean)), 'a new Workspace writer is sorted in the test and the rule');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/workspace/changes.php');

	$write = strstr(substr($source, (int) strpos($source, 'function ws_change_write(')), "\n}\n", true);
	pg_assert_true(strpos($write, 'pg_page_cache_ws_change_dirties($type, $done)') !== false, 'ws_change_write() asks the rule');
}

// The router answers from the file cache before any page or file lookup and
// lets get_page.php store only on the two paths
// where the address it was asked for is the page it draws.
function test_page_cache_router_wiring()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');

	$serve = strpos($router, 'router_page_cache_serve();');
	$home = strpos($router, "|| (\$item_name == 'index.php')");
	$files = strpos($router, 'SELECT id FROM files WHERE name');

	pg_assert_true(($serve !== false) && ($home !== false) && ($files !== false) && ($serve < $home) && ($home < $files), 'before the home page and the file lookup');
	pg_assert_same(2, substr_count($router, 'router_page_cache_store_here();'), 'the home page and the page fall-through only');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$apply = strpos($page, '$content = pg_page_cache_apply(');
	$store = strpos($page, 'pg_page_cache_store_page(');
	$echo = strpos($page, 'echo $content;');
	pg_assert_true(($apply !== false) && ($store !== false) && ($echo !== false) && ($apply < $store) && ($store < $echo));
}

// A stored file is written whole, read back, locked once at a time and
// deleted by age.
function test_page_cache_write_lock_and_remove()
{
	$root = rtrim(sys_get_temp_dir(), '/\\') . '/pg_page_cache_test_' . getmypid() . '_' . mt_rand(1000, 9999);
	$key = sha1('page');
	$file = pg_page_cache_file_path($root, 3, $key);

	pg_assert_true(pg_page_cache_write($file, pg_page_cache_pack(array('created' => 100, 'headers' => array()), '<p>x</p>')), 'written');
	pg_assert_same('<p>x</p>', pg_page_cache_unpack((string) file_get_contents($file))['body']);
	pg_assert_true(pg_page_cache_write($file, pg_page_cache_pack(array('created' => 200, 'headers' => array()), '<p>y</p>')), 'over the old copy');
	pg_assert_same(200, pg_page_cache_unpack((string) file_get_contents($file))['meta']['created']);
	pg_assert_same(array(), glob(dirname($file) . '/*.tmp'), 'no half-written file left');
	pg_assert_false(pg_page_cache_write($file, ''), 'nothing to write');

	pg_assert_true(pg_page_cache_lock($file), 'the first takes the lock');
	pg_page_cache_held_lock('');
	pg_assert_false(pg_page_cache_lock($file), 'the second does not');
	touch($file . '.lock', time() - PG_PAGE_CACHE_LOCK_SECONDS - 5);
	pg_assert_true(pg_page_cache_lock($file), 'a dead request\'s lock is taken over');
	pg_page_cache_unlock();
	pg_assert_false(is_file($file . '.lock'), 'given back');

	touch($file, time() - 1000);
	$kept = pg_page_cache_file_path($root, 3, sha1('other'));
	pg_page_cache_write($kept, 'x');
	$removed = pg_page_cache_remove_tree($root, microtime(true) + 5, time() - 500);
	pg_assert_same(1, $removed['files'], 'only the old one');
	pg_assert_true(is_file($kept) && !is_file($file));

	pg_page_cache_remove_tree($root, microtime(true) + 5);
	@rmdir($root);
	pg_assert_false(is_dir($root), 'all gone');
}
