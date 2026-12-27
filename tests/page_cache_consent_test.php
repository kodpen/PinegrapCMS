<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kept page of a visitor who answered the cookie notice: the
 * gate and the router let the answer's cookie pass, the page is drawn the
 * same whatever the answer, the line at the top of its <head> reads the
 * cookie as pg_consent_parse() does (run in Node), a browser's own copy
 * opened with Back follows an answer given since, and what a visitor's yes
 * writes into the session keeps it anonymous.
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

// Runs JavaScript in Node and reads back the JSON it prints; null without Node.
function _test_pcc_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpcc');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the script runs: ' . implode("\n", array_slice($out, 0, 6)));

	return json_decode(implode("\n", $out), true);
}

// The states the head's line queues for a list of document.cookie values.
function _test_pcc_head_states(array $cookies)
{
	$line = preg_replace('#^<script[^>]*>|</script>$#', '', pg_consent_mode_script(array(), true));

	return _test_pcc_node('var out = ' . json_encode(array_values($cookies)) . '.map(function (cookie) {'
		. ' var window = {}, document = { cookie: cookie }, dataLayer;'
		. ' (new Function("window", "document", "with (window) {" + ' . json_encode($line) . ' + "}"))(window, document);'
		. ' return [window.dataLayer.length, window.dataLayer[0][0], window.dataLayer[0][1], window.dataLayer[0][2]]; });'
		. 'console.log(JSON.stringify(out));');
}

// A tag added to the page by hand reads the answer at its first command: it
// never hears a refusal first. The line and pg_consent_mode_states() agree on
// every value, a broken one included.
function test_page_cache_consent_head_line_reads_the_answer_itself()
{
	$values = array('', '1.a1.m0', '1.a0.m1', '1.a1.m1', '1.a0.m0', '1.a1', '1.m1', '1', '2.a1.m1', '1.a2.m1', '1.a11', '1.x1.a1', '1.a1.a0', 'a1.m1', '1..a1', 'nonsense');
	$cookies = array();

	foreach ($values as $value) {
		$cookies[] = 'PHPSESSID=x; pg_consent=' . $value . '; other=1.a1.m1';
	}

	// No cookie, one whose name only ends like it, and the cookie standing first.
	$cookies[] = '';
	$cookies[] = 'my_pg_consent=1.a1.m1';
	$cookies[] = 'pg_consent=1.a1.m1';
	$values[] = '';
	$values[] = '';
	$values[] = '1.a1.m1';
	$states = _test_pcc_head_states($cookies);

	if ($states === null) {
		return;
	}

	foreach ($values as $i => $value) {
		pg_assert_same(array(1, 'consent', 'default', pg_consent_mode_states(pg_consent_parse($value))), $states[$i], 'cookie ' . $cookies[$i]);
	}
}

// A frame that may not read cookies throws: nothing is granted.
function test_page_cache_consent_head_line_without_cookies_grants_nothing()
{
	$line = preg_replace('#^<script[^>]*>|</script>$#', '', pg_consent_mode_script(array(), true));
	$out = _test_pcc_node('var window = {}, document = { get cookie() { throw new Error("no"); } };'
		. '(new Function("window", "document", "with (window) {" + ' . json_encode($line) . ' + "}"))(window, document);'
		. 'console.log(JSON.stringify(window.dataLayer[0][2]));');

	if ($out !== null) {
		pg_assert_same(pg_consent_mode_states(array()), $out);
	}
}

// With the page cache on no answer goes into the page; with it off the page
// is drawn for the visitor, as ever.
function test_page_cache_consent_page_is_drawn_without_the_answer()
{
	$kept = $_COOKIE;
	$_COOKIE['pg_consent'] = '1.a1.m1';

	try {
		pg_assert_same(array(), pg_consent_drawn_choices(true), 'cache on');
		pg_assert_same(array('analytics' => true, 'marketing' => true), pg_consent_drawn_choices(false), 'cache off');
		pg_assert_same(array('analytics' => true, 'marketing' => true), pg_consent_choices(), 'the server still knows the answer');
	} finally {
		$_COOKIE = $kept;
	}

	$page = '<html><head></head><body><p>x</p></body></html>';
	pg_assert_contains(pg_consent_mode_script(array(), true), pg_consent_place($page, array(), true));
	pg_assert_contains(pg_consent_mode_script(array('analytics' => true)), pg_consent_place($page, array('analytics' => true)));
}

// The three places that draw by the answer ask for the drawn one; what the
// server itself decides keeps the visitor's own.
function test_page_cache_consent_who_reads_which_answer()
{
	$consent = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
	pg_assert_contains('$staff ? array() : pg_consent_drawn_choices(), !$staff && pg_consent_drawn_for_all()', $consent, 'the head');
	pg_assert_contains('($choices === null) ? pg_consent_drawn_choices() : $choices', $consent, 'the held players');
	pg_assert_contains("pg_consent_drawn_allows('analytics')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php'), 'the Google tag');

	foreach (array('includes/fn/lead_journey_store.php', 'includes/fn/page_audience.php', 'includes/fn/ad_conversions.php', 'includes/fn/ad_click_ids.php', 'includes/fn/page_clicks.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_consent_drawn_'), $file);
	}
}

// What a yes to marketing keeps in the session is read by no page; anything
// else that is a list still makes the session personal.
function test_page_cache_consent_journey_keeps_the_session_anonymous()
{
	$journey = array('browser_id' => 3, 'visitor_id' => 9, 'visit_id' => 4, 'pages' => array(array('n' => 'blog', 't' => 1)));

	pg_assert_true(pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'lead_journey' => $journey))));
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('token' => 'x', 'lead_journey' => $journey, 'form_sent' => 1))), 'a form was sent');
	pg_assert_false(pg_page_cache_session_anonymous(array('software' => array('token' => array('x')))), 'a list under another key');
}

// A visit answered from a copy moves the returning visitor's cookie on.
function test_page_cache_consent_beacon_sends_the_returning_cookie()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/page_view.php');
	$at = strpos($source, 'pg_audience_returning_touch();');

	pg_assert_true($at !== false);
	pg_assert_true($at > strpos($source, "if (\$page_view['exp_only'])"), 'not for a page only prefetched');
}

// Back from the browser's own cache: a script that runs cannot be stopped in
// place, so what was withdrawn meanwhile loads the page anew; what was
// allowed meanwhile starts.
function test_page_cache_consent_back_follows_a_later_answer()
{
	require_once(__DIR__ . '/consent_js_revoke_test.php');
	$back = function ($cookies, $then, $persisted = true) {
		return consent_js_revoke_test_run($cookies, null, array('analytics', 'marketing'), array(), array(array(),
			'navigator.onLine = true; ' . $then . ' shown.forEach(function (fn) { fn({ persisted: ' . ($persisted ? 'true' : 'false') . ' }); });'));
	};
	$result = $back(array('pg_consent' => '1.a1.m1'), 'jar.pg_consent = "1.a0.m1";');

	if ($result === null) {
		return;
	}

	pg_assert_true($result['reloaded'], 'statistics withdrawn on another page');
	pg_assert_true($back(array('pg_consent' => '1.a1.m1'), 'delete jar.pg_consent;')['reloaded'], 'the cookie is gone');
	pg_assert_false($back(array('pg_consent' => '1.a1.m1'), '')['reloaded'], 'nothing changed');
	pg_assert_false($back(array('pg_consent' => '1.a1.m1'), 'jar.pg_consent = "1.a0.m1";', false)['reloaded'], 'an ordinary load reads the cookie by itself');

	$later = $back(array(), 'jar.pg_consent = "1.a1.m0";');
	pg_assert_false($later['reloaded'], 'nothing was running');
	pg_assert_same(array('analytics'), $later['started'], 'allowed on another page: starts here, what was refused does not');
}
