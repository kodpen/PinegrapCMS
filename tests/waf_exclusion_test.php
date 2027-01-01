<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the path an operator's excluded path is matched against
 * (waf_exclusion_path(), waf_path_to_script(), waf.php), for how an entry is
 * matched with it (waf_excluded_path_covers()) and for the script a
 * request names for the API exemptions (waf_names_script_in()): both follow
 * the script the server resolved, so PATH_INFO, a percent-encoded script
 * segment or a dot segment written by the caller cannot claim an exemption.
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
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// PATH_INFO after a script is cut off; the script's own path stays.
function test_waf_exclusion_path_stops_at_the_script()
{
	pg_assert_same('/pinegrap/index.php', waf_path_to_script('/pinegrap/index.php/iyzico_callback'), 'appended to the sign-in screen');
	pg_assert_same('/pinegrap/forgot_password.php', waf_path_to_script('/pinegrap/forgot_password.php/x/iyzico_callback'), 'several segments');
	pg_assert_same('/PINEGRAP/INDEX.PHP', waf_path_to_script('/PINEGRAP/INDEX.PHP/iyzico_callback'), 'IIS letter case');
	pg_assert_same('/pinegrap/iyzipay_callback.php', waf_path_to_script('/pinegrap/iyzipay_callback.php'), 'the callback script itself');
}

// An address the router serves has no script in it and is kept whole.
function test_waf_exclusion_path_keeps_router_addresses()
{
	pg_assert_same('/odeme/iyzico_callback', waf_path_to_script('/odeme/iyzico_callback'), 'a page address');
	pg_assert_same('/', waf_path_to_script('/'), 'the home page');
	pg_assert_same('', waf_path_to_script(''), 'no path');
}

// Does the path an exclusion is matched against name this pattern?
function waf_exclusion_test_claims($script_name, $request_uri, $pattern)
{
	return stripos(waf_exclusion_path($script_name, $request_uri), $pattern) !== false;
}

// A script the server resolved is matched by its own name: an encoded script
// segment, a dot segment or a query cannot add the excluded name to it.
function test_waf_exclusion_path_uses_the_resolved_script()
{
	$bypasses = array(
		'/pinegrap/index.ph%70/iyzico_callback' => 'encoded letter in the script segment',
		'/pinegrap/index%2ephp/iyzico_callback' => 'encoded dot in the script segment',
		'/pinegrap/index.php%2Fiyzico_callback' => 'encoded slash after the script',
		'/pinegrap/iyzico_callback/../index.php' => 'dot segment before the script',
		'/pinegrap/index.php/iyzico_callback?x=iyzico_callback' => 'PATH_INFO and query',
	);

	foreach ($bypasses as $request_uri => $label) {
		pg_assert_false(waf_exclusion_test_claims('/pinegrap/index.php', $request_uri, 'iyzico_callback'), $label);
	}

	pg_assert_same('/pinegrap/iyzipay_callback.php', waf_exclusion_path('/pinegrap/iyzipay_callback.php', '/pinegrap/iyzipay_callback.php?token=1'), 'the callback script itself');
	pg_assert_same('/pinegrap/index.php', waf_exclusion_path('/pinegrap/index.php/iyzico_callback', '/pinegrap/index.php/iyzico_callback'), 'a script name that carries PATH_INFO');
}

// A router address is matched by its request path, decoded once and cut at
// the first script segment; a dot segment matches nothing.
function test_waf_exclusion_path_reads_router_addresses_decoded()
{
	pg_assert_false(waf_exclusion_test_claims('/pinegrap/router.php', '/pinegrap/index.ph%70/iyzico_callback', 'iyzico_callback'), 'encoded script segment');
	pg_assert_false(waf_exclusion_test_claims('/pinegrap/router.php', '/pinegrap/index.php%2Fiyzico_callback', 'iyzico_callback'), 'encoded slash');
	pg_assert_false(waf_exclusion_test_claims('/pinegrap/router.php', '/pinegrap/index.php%5Ciyzico_callback', 'iyzico_callback'), 'encoded backslash');
	pg_assert_same('', waf_exclusion_path('/pinegrap/router.php', '/iyzico_callback/../x'), 'dot segment');
	pg_assert_same('', waf_exclusion_path('/pinegrap/router.php', '/iyzico_callback/%2e%2e/x'), 'encoded dot segment');
	pg_assert_same('/odeme/iyzico_callback', waf_exclusion_path('/pinegrap/router.php', '/odeme/iyzico_callback?a=1'), 'a page address');
	pg_assert_same('/odeme/iyzico callback', waf_exclusion_path('/pinegrap/router.php', '/odeme/iyzico%20callback'), 'an encoded page address');
	pg_assert_true(waf_exclusion_test_claims('/pinegrap/router.php', '/pinegrap/integration.php/products/138', 'integration.php'), 'the IIS rewrite of an API address');
	pg_assert_same('/odeme/iyzico_callback', waf_exclusion_path('', '/odeme/iyzico_callback'), 'no script name');
}

// The API exemptions follow the same rule: the resolved script, and the
// request path only for router.php.
function test_waf_names_script_in_reads_the_path_only_for_the_router()
{
	$api = array('integration.php', 'api.php');

	pg_assert_false(waf_names_script_in('/pinegrap/index.php', '/pinegrap/index.ph%70/integration.php/x', $api), 'encoded script segment before the endpoint');
	pg_assert_false(waf_names_script_in('/pinegrap/index.php', '/pinegrap/index.php/integration.php/x', $api), 'endpoint as PATH_INFO');
	pg_assert_true(waf_names_script_in('/pinegrap/integration.php', '/pinegrap/integration.php/products/138', $api), 'the endpoint itself');
	pg_assert_true(waf_names_script_in('/pinegrap/router.php', '/pinegrap/integration.php/products/138', $api), 'the IIS rewrite of an API address');
	pg_assert_true(waf_names_script_in('/pinegrap/router.php', '/pinegrap/integration%2ephp/products/138', $api), 'the IIS rewrite, encoded');
	pg_assert_false(waf_names_script_in('/pinegrap/router.php', '/pinegrap/index.ph%70/integration.php/x', $api), 'router, encoded script segment before the endpoint');
	pg_assert_false(waf_names_script_in('/pinegrap/router.php', '/x/../pinegrap/integration.php/x', $api), 'router, dot segment');
	pg_assert_false(waf_names_script_in('/pinegrap/router.php', '/odeme?x=/integration.php', $api), 'endpoint in the query');
}

// The allow list and the hand-written block list are asked before an excluded
// path: a blocked address is refused on every path, an allowed one is served
// even inside a blocked range.
function test_waf_list_gate_block_list_holds_on_excluded_paths()
{
	$yes = function () { return true; };
	$no = function () { return false; };

	pg_assert_same('block', waf_list_gate($no, $yes, $yes), 'a blocked address on an excluded path is refused');
	pg_assert_same('allow', waf_list_gate($yes, $yes, $yes), 'an allowed address inside a blocked range is served');
	pg_assert_same('allow', waf_list_gate($yes, $no, $no), 'an allowed address elsewhere is served');
	pg_assert_same('exclude', waf_list_gate($no, $no, $yes), 'an excluded path from an unlisted address skips inspection');
	pg_assert_same('inspect', waf_list_gate($no, $no, $no), 'everything else is inspected');
}

// The allow list is asked first and the block list is not asked for an
// allowed address, as before.
function test_waf_list_gate_asks_the_block_list_only_when_not_allowed()
{
	$asked = array();
	$allowed = function () use (&$asked) { $asked[] = 'allow'; return true; };
	$blocked = function () use (&$asked) { $asked[] = 'block'; return true; };
	$excluded = function () use (&$asked) { $asked[] = 'exclude'; return true; };

	waf_list_gate($allowed, $blocked, $excluded);
	pg_assert_same(array('allow'), $asked, 'an allowed address answers alone');
}

// In waf_run() the gate stands before the bot policy, the country
// restriction, every rate limit and the signature scan, so an excluded path
// still skips them; the exclusion is asked nowhere else in it.
function test_waf_run_asks_the_gate_before_the_inspections()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');
	$start = strpos($source, "\nfunction waf_run(");
	$end = strpos($source, "\nfunction ", $start + 1);
	$body = substr($source, $start, $end - $start);

	$gate = strpos($body, 'waf_list_gate(');
	pg_assert_true($gate !== false, 'waf_run() asks the gate');
	pg_assert_same(1, substr_count($body, 'waf_is_excluded'), 'the exclusion is asked once, through the gate');
	pg_assert_true($gate < strpos($body, 'waf_is_excluded'), 'the exclusion is passed to the gate');

	foreach (array('waf_handle_bot(', 'waf_handle_country(', 'waf_handle_rate_global(', 'waf_handle_rate_sensitive(', 'waf_handle_inflight(', 'waf_handle_scan(') as $call) {
		$at = strpos($body, $call);
		pg_assert_true($at !== false && $gate < $at, $call . ' comes after the gate');
	}
}

// Is the request excluded by this entry, on a site in this folder?
function waf_exclusion_test_covers($request_uri, $pattern, $folder = '/', $script_name = null)
{
	if ($script_name === null) {
		$script_name = $folder . 'pinegrap/router.php';
	}

	return waf_excluded_path_covers($script_name, $request_uri, $folder, $pattern);
}

// On an address the router serves, an entry that begins with "/" is matched
// from the start of the path; what begins with it is covered.
function test_waf_excluded_path_is_matched_from_the_root()
{
	pg_assert_true(waf_exclusion_test_covers('/odeme/donus', '/odeme/donus'), 'the address itself');
	pg_assert_true(waf_exclusion_test_covers('/odeme/donus/12', '/odeme/donus'), 'an address under it');
	pg_assert_true(waf_exclusion_test_covers('/odeme/donus?a=1', '/odeme/donus'), 'a query after it');
	pg_assert_true(waf_exclusion_test_covers('/Odeme/Donus', '/odeme/donus'), 'letter case');
	pg_assert_true(waf_exclusion_test_covers('/%6Fdeme%2Fdonus', '/odeme/donus'), 'an encoded address is read decoded');
	pg_assert_true(waf_exclusion_test_covers('/shopping', '/shop'), 'a longer name that begins with the entry');
	pg_assert_false(waf_exclusion_test_covers('/shopping', '/shop/'), 'a closing slash ends the name');
	pg_assert_true(waf_exclusion_test_covers('/', '/'), 'the root covers the home page');
	pg_assert_true(waf_exclusion_test_covers('/hakkimizda', '/'), 'the root covers every address');
}

// The entry anywhere else in the address covers nothing.
function test_waf_excluded_path_added_at_the_end_covers_nothing()
{
	$addresses = array(
		'/hesabim/odeme/donus'       => 'at the end',
		'/hesabim%2Fodeme%2Fdonus'   => 'at the end, encoded slashes',
		'/hesabim%5Codeme%5Cdonus'   => 'at the end, encoded backslashes',
		'/hesabim//odeme/donus'      => 'after a doubled slash',
		'//odeme/donus'              => 'a doubled slash in front',
		'/%2Fodeme/donus'            => 'a doubled slash in front, encoded',
		'/odeme/donus/../../hesabim' => 'dot segments',
		'/odeme/donus/%2e%2e/x'      => 'encoded dot segment',
		'/hesabim?x=/odeme/donus'    => 'in the query',
		'/hesabim'                   => 'another page',
	);

	foreach ($addresses as $request_uri => $label) {
		pg_assert_false(waf_exclusion_test_covers($request_uri, '/odeme/donus'), $label);
	}
}

// A site in a subfolder: the folder is taken off the address first, and the
// entry may be typed with the whole folder or without it.
function test_waf_excluded_path_in_a_subfolder()
{
	pg_assert_true(waf_exclusion_test_covers('/magaza/odeme/donus', '/odeme/donus', '/magaza/'), 'typed without the folder');
	pg_assert_true(waf_exclusion_test_covers('/magaza/odeme/donus', '/magaza/odeme/donus', '/magaza/'), 'typed with the folder');
	pg_assert_true(waf_exclusion_test_covers('/Magaza/odeme/donus', '/odeme/donus', '/magaza/'), 'the folder in another case');
	pg_assert_true(waf_exclusion_test_covers('/a/b/odeme', '/odeme', '/a/b/'), 'two folders deep');
	pg_assert_false(waf_exclusion_test_covers('/magaza/hesabim/odeme/donus', '/odeme/donus', '/magaza/'), 'at the end');
	pg_assert_false(waf_exclusion_test_covers('/magaza/hesabim/magaza/odeme/donus', '/magaza/odeme/donus', '/magaza/'), 'at the end, with the folder');
	pg_assert_false(waf_exclusion_test_covers('/magaza/hesabim', '/magaza', '/magaza/'), 'the folder name without its slash is a page');
	pg_assert_true(waf_exclusion_test_covers('/magaza/magaza', '/magaza', '/magaza/'), 'a page named as the folder');
	pg_assert_false(waf_exclusion_test_covers('/magaza//odeme/donus', '/odeme/donus', '/magaza/'), 'a doubled slash after the folder');
}

// A script the server resolved is matched anywhere in its own path, with a
// leading slash or without.
function test_waf_excluded_path_keeps_the_script_match()
{
	$script = '/magaza/pinegrap/iyzipay_callback.php';

	foreach (array('iyzipay_callback.php', '/iyzipay_callback.php', '/pinegrap/iyzipay_callback.php', '/magaza/pinegrap/', 'iyzipay') as $pattern) {
		pg_assert_true(waf_exclusion_test_covers($script . '?token=1', $pattern, '/magaza/', $script), $pattern);
	}

	pg_assert_false(waf_exclusion_test_covers('/magaza/pinegrap/index.php/iyzipay_callback.php', '/iyzipay_callback.php', '/magaza/', '/magaza/pinegrap/index.php'), 'the name after another script');
}

// An entry without a leading slash is matched as it always was.
function test_waf_excluded_path_without_a_slash_stays()
{
	pg_assert_true(waf_exclusion_test_covers('/odeme/iyzico_callback', 'iyzico_callback'), 'inside the address');
	pg_assert_true(waf_exclusion_test_covers('/pinegrap/integration.php/products/138', 'integration.php'), 'the IIS rewrite of an API address');
	pg_assert_true(waf_exclusion_test_covers('/magaza/odeme/donus', 'odeme/donus', '/magaza/'), 'in a subfolder');
	pg_assert_false(waf_exclusion_test_covers('/odeme?x=iyzico_callback', 'iyzico_callback'), 'never the query');
	pg_assert_false(waf_exclusion_test_covers('/odeme', ''), 'an empty entry');
}

// waf_is_excluded() itself asks the rule above.
function test_waf_is_excluded_asks_the_rule()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');
	$start = strpos($source, "\nfunction waf_is_excluded(");
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_true(strpos($body, 'waf_excluded_path_covers(') !== false, 'the rule is asked');
	pg_assert_false(strpos($body, 'stripos(') !== false, 'no match of its own');
}
