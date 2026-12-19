<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one scheme helper (includes/fn/request_scheme.php):
 * pg_forwarded_https() reads the forwarded-protocol headers a proxy in front
 * of this server may set, and pg_https_peer_trusted() says whether the peer
 * that sent them is one whose word on the scheme counts (the config
 * constant, a Trusted Proxies entry or a Cloudflare edge address).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each recognised header on its own says https; one is enough.
function test_request_scheme_forwarded_header_matrix()
{
	$says_https = array(
		'X-Forwarded-Proto' => array('HTTP_X_FORWARDED_PROTO' => 'https'),
		'X-Forwarded-Proto case and spaces' => array('HTTP_X_FORWARDED_PROTO' => ' HTTPS '),
		'Forwarded' => array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=https'),
		'Forwarded quoted' => array('HTTP_FORWARDED' => 'for="[2001:db8::1]";proto="https";by=203.0.113.43'),
		'X-Forwarded-Ssl' => array('HTTP_X_FORWARDED_SSL' => 'on'),
		'X-Forwarded-Ssl case' => array('HTTP_X_FORWARDED_SSL' => 'On'),
		'Front-End-Https' => array('HTTP_FRONT_END_HTTPS' => 'on'),
		'X-ARR-SSL' => array('HTTP_X_ARR_SSL' => '2048|256|C=US, O=Example CA|CN=www.example.com'),
		'CF-Visitor' => array('HTTP_CF_VISITOR' => '{"scheme":"https"}'),
		'X-Forwarded-Port' => array('HTTP_X_FORWARDED_PORT' => '443'),
	);

	foreach ($says_https as $name => $server) {
		pg_assert_true(pg_forwarded_https($server), $name);
	}

	$says_nothing = array(
		'no header' => array(),
		'direct https only' => array('HTTPS' => 'on', 'SERVER_PORT' => '443'),
		'X-Forwarded-Proto http' => array('HTTP_X_FORWARDED_PROTO' => 'http'),
		'X-Forwarded-Proto other' => array('HTTP_X_FORWARDED_PROTO' => 'httpsx'),
		'X-Forwarded-Proto empty' => array('HTTP_X_FORWARDED_PROTO' => ''),
		'Forwarded http' => array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=http'),
		'Forwarded without proto' => array('HTTP_FORWARDED' => 'for=192.0.2.1'),
		'X-Forwarded-Ssl off' => array('HTTP_X_FORWARDED_SSL' => 'off'),
		'Front-End-Https off' => array('HTTP_FRONT_END_HTTPS' => 'off'),
		'X-ARR-SSL empty' => array('HTTP_X_ARR_SSL' => ''),
		'CF-Visitor http' => array('HTTP_CF_VISITOR' => '{"scheme":"http"}'),
		'X-Forwarded-Port other' => array('HTTP_X_FORWARDED_PORT' => '8443'),
		'not a string' => array('HTTP_X_FORWARDED_PROTO' => array('https')),
	);

	foreach ($says_nothing as $name => $server) {
		pg_assert_false(pg_forwarded_https($server), $name);
	}
}

// A chain of proxies: X-Forwarded-Proto lists one value per hop and the
// left-most is the visitor's. An inner proxy may rewrite the header to http
// while another header still carries the visitor's https, and that request
// stays https.
function test_request_scheme_forwarded_chain()
{
	pg_assert_true(pg_forwarded_https(array('HTTP_X_FORWARDED_PROTO' => 'https, http')), 'visitor https, inner hop http');
	pg_assert_false(pg_forwarded_https(array('HTTP_X_FORWARDED_PROTO' => 'http, https')), 'visitor http, inner hop https');
	pg_assert_true(pg_forwarded_https(array('HTTP_X_FORWARDED_PROTO' => 'http', 'HTTP_CF_VISITOR' => '{"scheme":"https"}')), 'Cloudflare Flexible to nginx on port 80');
	pg_assert_true(pg_forwarded_https(array('HTTP_X_FORWARDED_PROTO' => 'http', 'HTTP_FORWARDED' => 'proto=https')), 'Forwarded kept');
}

// A header a proxy sets to one value arrives as a list when a second hop
// sets it again: the web server joins repeated headers with a comma. The
// left-most value is the visitor's, as in X-Forwarded-Proto.
function test_request_scheme_single_value_headers_joined()
{
	pg_assert_true(pg_forwarded_https(array('HTTP_X_FORWARDED_SSL' => 'on, on')), 'X-Forwarded-Ssl set by two hops');
	pg_assert_true(pg_forwarded_https(array('HTTP_FRONT_END_HTTPS' => 'On,On')), 'Front-End-Https set by two hops');
	pg_assert_true(pg_forwarded_https(array('HTTP_X_FORWARDED_PORT' => '443, 80')), 'visitor port 443, inner hop 80');
	pg_assert_false(pg_forwarded_https(array('HTTP_X_FORWARDED_PORT' => '80, 443')), 'visitor port 80, inner hop 443');
	pg_assert_false(pg_forwarded_https(array('HTTP_X_FORWARDED_SSL' => 'off, on')), 'visitor off, inner hop on');
}

// The test page names the header that decided, so it is the parser's own
// answer: every header that makes pg_forwarded_https() true has a name, and
// none is named when it is false.
function test_request_scheme_forwarded_header_named()
{
	$named = array(
		'X-Forwarded-Proto' => array('HTTP_X_FORWARDED_PROTO' => 'https, http'),
		'Forwarded' => array('HTTP_FORWARDED' => 'proto=https'),
		'X-Forwarded-Ssl' => array('HTTP_X_FORWARDED_SSL' => 'on, on'),
		'Front-End-Https' => array('HTTP_FRONT_END_HTTPS' => 'on'),
		'X-ARR-SSL' => array('HTTP_X_ARR_SSL' => '0'),
		'CF-Visitor' => array('HTTP_CF_VISITOR' => '{"scheme":"https"}'),
		'X-Forwarded-Port' => array('HTTP_X_FORWARDED_PORT' => ' 443 '),
	);

	foreach ($named as $name => $server) {
		pg_assert_same($name, pg_forwarded_https_header($server), $name);
		pg_assert_true(pg_forwarded_https($server), $name . ' decides');
	}

	pg_assert_same('X-Forwarded-Proto', pg_forwarded_https_header(array('HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_CF_VISITOR' => '{"scheme":"https"}')), 'the first in reading order');
	pg_assert_same('CF-Visitor', pg_forwarded_https_header(array('HTTP_X_FORWARDED_PROTO' => 'http', 'HTTP_CF_VISITOR' => '{"scheme":"https"}')), 'Cloudflare Flexible to nginx');
	pg_assert_same('', pg_forwarded_https_header(array('HTTP_X_FORWARDED_PROTO' => 'http')), 'nothing says https');
	pg_assert_same('', pg_forwarded_https_header('not an array'), 'no server array');
}

// Forwarded (RFC 7239) lists one element per hop as well, and the left-most
// is the visitor's: an https leg between two proxies does not make a plain
// http visitor's request https.
function test_request_scheme_forwarded_first_hop()
{
	pg_assert_false(pg_forwarded_https(array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=http, for=10.0.0.1;proto=https')), 'visitor http, inner hop https');
	pg_assert_true(pg_forwarded_https(array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=https, for=10.0.0.1;proto=http')), 'visitor https, inner hop http');
	pg_assert_true(pg_forwarded_https(array('HTTP_FORWARDED' => 'for="[2001:db8::1]:4711";proto=https, for=10.0.0.1;proto=http')), 'quoted first hop');
	pg_assert_false(pg_forwarded_https(array('HTTP_FORWARDED' => 'for=192.0.2.1;proto=httpsx')), 'another scheme');
}

// Whose word counts: the config constant from any peer, a peer in the
// Trusted Proxies list, a Cloudflare edge address; nobody else, loopback
// included, since shared hosts and container networks share those addresses.
function test_request_scheme_peer_trust_matrix()
{
	$list = "10.0.0.0/8, 192.0.2.5 true-client-ip\n2001:db8::/32 x-forwarded-for";

	pg_assert_true(pg_https_peer_trusted('203.0.113.9', '', true), 'constant');
	pg_assert_true(pg_https_peer_trusted('', '', true), 'constant without a peer');

	pg_assert_true(pg_https_peer_trusted('10.20.30.40', $list, false), 'listed range');
	pg_assert_true(pg_https_peer_trusted('192.0.2.5', $list, false), 'listed address with a header name');
	pg_assert_true(pg_https_peer_trusted('2001:db8:1::7', $list, false), 'listed IPv6 range');
	pg_assert_true(pg_https_peer_trusted('::ffff:10.20.30.40', $list, false), 'listed range, mapped peer');

	pg_assert_true(pg_https_peer_trusted('104.16.1.1', '', false), 'Cloudflare edge');
	pg_assert_true(pg_https_peer_trusted('2606:4700::1', '', false), 'Cloudflare edge IPv6');

	pg_assert_false(pg_https_peer_trusted('203.0.113.9', $list, false), 'unlisted');
	pg_assert_false(pg_https_peer_trusted('127.0.0.1', $list, false), 'loopback not listed');
	pg_assert_false(pg_https_peer_trusted('::1', $list, false), 'loopback IPv6 not listed');
	pg_assert_false(pg_https_peer_trusted('127.0.0.1', '', false), 'loopback, empty list');
	pg_assert_false(pg_https_peer_trusted('', $list, false), 'no peer');
	pg_assert_false(pg_https_peer_trusted('not-an-address', $list, false), 'not an address');

	pg_assert_true(pg_https_peer_trusted('127.0.0.1', '127.0.0.1, ::1', false), 'loopback listed');
	pg_assert_true(pg_https_peer_trusted('::1', '127.0.0.1, ::1', false), 'loopback IPv6 listed');
}

// Without the third argument the constant decides, and it is not defined
// here: the list alone is read.
function test_request_scheme_peer_trust_reads_constant()
{
	pg_assert_same(defined('TRUST_PROXY_SSL_HEADERS') && TRUST_PROXY_SSL_HEADERS === true, pg_https_peer_trusted('203.0.113.9', ''));
	pg_assert_true(pg_https_peer_trusted('10.1.1.1', '10.0.0.0/8'));
}

// What the Firewall screen offers to add for the peer that sent the https
// claim: the peer's own address, never its network. A loopback peer (a local
// tunnel may use either family) gets both loopback addresses, and its own
// when it is another one (127.0.0.53, 127.0.1.1); a private or
// ULA peer its one address; a public peer nothing, since a CDN or load
// balancer is listed with its published ranges by hand.
function test_request_scheme_peer_offer()
{
	pg_assert_same(array('kind' => 'loopback', 'entries' => array('127.0.0.1', '::1')), pg_https_peer_offer('127.0.0.1'));
	pg_assert_same(array('kind' => 'loopback', 'entries' => array('127.0.0.1', '::1', '127.0.0.53')), pg_https_peer_offer('127.0.0.53'), 'another loopback address is offered as well');
	pg_assert_same(array('kind' => 'loopback', 'entries' => array('127.0.0.1', '::1', '127.0.0.2')), pg_https_peer_offer('::ffff:127.0.0.2'), 'mapped loopback, another address');
	pg_assert_same(array('kind' => 'loopback', 'entries' => array('127.0.0.1', '::1')), pg_https_peer_offer('::1'));
	pg_assert_same(array('kind' => 'loopback', 'entries' => array('127.0.0.1', '::1')), pg_https_peer_offer('::ffff:127.0.0.1'), 'mapped loopback');

	pg_assert_same(array('kind' => 'private', 'entries' => array('10.0.0.5')), pg_https_peer_offer('10.0.0.5'));
	pg_assert_same(array('kind' => 'private', 'entries' => array('172.18.0.2')), pg_https_peer_offer('172.18.0.2'), 'docker network');
	pg_assert_same(array('kind' => 'private', 'entries' => array('192.168.1.10')), pg_https_peer_offer(' 192.168.1.10 '), 'trimmed');
	pg_assert_same(array('kind' => 'private', 'entries' => array('10.0.0.5')), pg_https_peer_offer('::ffff:10.0.0.5'), 'mapped private');
	pg_assert_same(array('kind' => 'private', 'entries' => array('fd12:3456::1')), pg_https_peer_offer('fd12:3456::1'), 'ULA');

	pg_assert_same(array('kind' => 'public', 'entries' => array()), pg_https_peer_offer('203.0.113.9'));
	pg_assert_same(array('kind' => 'public', 'entries' => array()), pg_https_peer_offer('2a00:1450:4001:800::200e'));
	pg_assert_same(array('kind' => 'public', 'entries' => array()), pg_https_peer_offer('104.16.1.1'), 'a Cloudflare edge is trusted before the offer is asked');

	pg_assert_same(array('kind' => 'other', 'entries' => array()), pg_https_peer_offer('169.254.1.1'), 'link-local');
	pg_assert_same(array('kind' => 'other', 'entries' => array()), pg_https_peer_offer('fe80::1'), 'link-local IPv6');

	pg_assert_same(array('kind' => '', 'entries' => array()), pg_https_peer_offer(''));
	pg_assert_same(array('kind' => '', 'entries' => array()), pg_https_peer_offer('not-an-address'));
	pg_assert_same(array('kind' => '', 'entries' => array()), pg_https_peer_offer('10.0.0.0/8'), 'a range is no peer');
}

// The offered entries make the peer trusted once stored, and a listed
// loopback entry trusts the other loopback address only because both are
// offered together.
function test_request_scheme_peer_offer_trusts_the_peer()
{
	foreach (array('127.0.0.1', '127.0.0.53', '127.0.1.1', '::ffff:127.0.0.2', '::1', '10.0.0.5', 'fd12:3456::1', '::ffff:192.168.1.10') as $peer) {
		$offer = pg_https_peer_offer($peer);
		pg_assert_true(pg_https_peer_trusted($peer, implode(',', $offer['entries']), false), $peer);
	}

	pg_assert_false(pg_https_peer_trusted('::1', '127.0.0.1', false), 'IPv6 loopback not covered by the IPv4 entry alone');
}


// The Secure Mode loop guard's 500 answer (init.php, get_file.php): every
// panel page answers it, so it points to the test page, which reads no
// database, and names no constant or file as the fix.
function test_request_scheme_loop_guard_text_points_to_test_page()
{
	$seen = array();
	$text = pg_secure_mode_loop_guard_text('/cms/test_secure_mode.php?a=1&b=2', function ($key) use (&$seen) {
		$seen[] = $key;
		return $key;
	});

	pg_assert_true(strpos($text, '<a href="/cms/test_secure_mode.php?a=1&amp;b=2">') !== false, 'the test page is a link, its address escaped');
	pg_assert_true(strpos($text, 'Secure Mode test page</a>') !== false, 'the link names the test page');
	pg_assert_true(strpos($text, 'list the proxy there, or turn off Secure Mode') !== false, 'the way out once the panel answers stays');
	pg_assert_true(stripos($text, 'control panel can be reached') !== false, 'the way out is worded as what to do once the panel answers');

	foreach (array('REQUIRE_SECURE_MODE', 'TRUST_PROXY_SSL_HEADERS', 'config.php') as $name) {
		pg_assert_true(strpos($text, $name) === false, 'the text names no ' . $name);
	}

	// Each sentence is a translation key with its Turkish wording.
	require_once(__DIR__ . '/helpers/language_map.php');
	$turkish = pg_test_language_map('tr');
	pg_assert_true(count($seen) >= 3, 'the sentences go through the translator');
	foreach ($seen as $key) {
		pg_assert_true(isset($turkish[$key]), 'Turkish for: ' . $key);
	}
}

// The loop guard's 500 page in get_file.php speaks one language from its
// first word to its last: the title and the "Error:" label in the language
// the message is in, chosen without the database (the config file's, else
// the browser's), never the site's front-end language.
function test_request_scheme_loop_guard_page_in_one_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
	require_once(__DIR__ . '/helpers/language_map.php');

	// The config file's language wins over the browser's; without one the
	// browser's is taken.
	pg_assert_same('tr', pg_software_language_without_database('tr', '', 'de-DE,de;q=0.9'), 'the config file language first');
	pg_assert_same('tr', pg_software_language_without_database('', '', 'tr-TR,en;q=0.5'), 'else the browser language');

	$turkish = pg_test_language_map('tr');
	$translate = function ($english) use ($turkish) {
		return isset($turkish[$english]) ? $turkish[$english] : $english;
	};

	$page = pg_secure_mode_loop_guard_page('/cms/test_secure_mode.php', 'tr', $translate);

	pg_assert_true(strpos($page, '<html lang="tr">') !== false, 'the page names its language');
	pg_assert_true(strpos($page, '<title>' . $turkish['Error'] . '</title>') !== false, 'the title is in the page language');
	pg_assert_true(strpos($page, '>' . $turkish['Error'] . ': ') !== false, 'the label is in the page language');
	pg_assert_true(strpos($page, pg_secure_mode_loop_guard_text('/cms/test_secure_mode.php', $translate)) !== false, 'the message is in the page language');
	pg_assert_true(strpos($page, 'Error') === false, 'no English word is left on the page');

	// An unreadable code never reaches the lang attribute.
	$english = pg_secure_mode_loop_guard_page('/cms/test_secure_mode.php', 'x"><script>', function ($s) { return $s; });
	pg_assert_true(strpos($english, '<html lang="en">') !== false, 'a code that is not a language tag falls back to en');
}
