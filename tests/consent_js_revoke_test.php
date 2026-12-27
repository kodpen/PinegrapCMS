<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cookie notice's script (assets/js/pg_consent.js) run in Node against a
 * small stand-in for the page: a refused category's cookies are deleted
 * whatever the answer before it was, and only a withdrawal of a category
 * that was allowed reloads the page. Skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the script with the given cookies and held scripts (category per
// script), presses one of the notice's buttons (none for null) and returns
// the cookies left, whether the page reloaded, the categories of the held
// scripts it started, the type each started script got and the close
// button's label and title; null when Node cannot run. The button 'fab'
// presses the corner button. A held script is its category, or an array of
// extra attributes with the category under 'data-pg-consent'. $players are
// the page's iframes, each an array of attributes; 'players' in the result
// holds, per iframe, its attributes afterwards and the order of the writes.
// $line tests the record of the answer: array(stored values, JavaScript run
// after the press), on a page that is offline and has an address for the
// record; 'posted' and 'stored' in the result hold what went out and what
// the browser keeps. $staff draws the notice as for staff who act as a
// customer; 'signals' in the result are the Consent Mode updates sent.
function consent_js_revoke_test_run($cookies, $button, $held = array(), $players = array(), $line = null, $staff = false)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$revoke = pg_consent_revoke_names();

	$script = 'var jar = ' . json_encode($cookies) . ";\n"
		. 'var reloaded = false;' . "\n"
		. 'function el(attrs) {' . "\n"
		. '    return { attrs: attrs || {}, hidden: true, checked: false,' . "\n"
		. '        getAttribute: function (n) { return this.attrs.hasOwnProperty(n) ? this.attrs[n] : null; },' . "\n"
		. '        setAttribute: function (n, v) { this.attrs[n] = String(v); },' . "\n"
		. '        removeAttribute: function (n) { delete this.attrs[n]; },' . "\n"
		. '        hasAttribute: function (n) { return this.attrs.hasOwnProperty(n); },' . "\n"
		. '        querySelector: function () { return null; }, querySelectorAll: function () { return []; },' . "\n"
		. '        addEventListener: function () {}, contains: function () { return false; }, focus: function () {},' . "\n"
		. '        closest: function () { return this; }, classList: { add: function () {}, remove: function () {}, contains: function () { return false; } } };' . "\n"
		. '}' . "\n"
		. 'var switches = [' . "\n"
		. '    el({ "data-pg-cc-category": "analytics", "data-pg-cc-revoke": ' . json_encode(implode(' ', $revoke['analytics'])) . ' }),' . "\n"
		. '    el({ "data-pg-cc-category": "marketing", "data-pg-cc-revoke": ' . json_encode(implode(' ', $revoke['marketing'])) . ' })' . "\n"
		. '];' . "\n"
		. 'var started = [], types = [];' . "\n"
		. 'var held = ' . json_encode(array_values($held)) . '.map(function (given) {' . "\n"
		. '    var attrs = { type: "text/plain", "data-pg-src": "/held.js" }, extra = (typeof given === "string") ? { "data-pg-consent": given } : given;' . "\n"
		. '    Object.keys(extra).forEach(function (n) { attrs[n] = extra[n]; });' . "\n"
		. '    var category = attrs["data-pg-consent"], node = el(attrs);' . "\n"
		. '    node.attributes = Object.keys(node.attrs).map(function (n) { return { name: n, value: node.attrs[n] }; });' . "\n"
		. '    node.parentNode = { replaceChild: function (live) { node.live = true; started.push(category); types.push(live.attrs.hasOwnProperty("type") ? live.attrs.type : null); } };' . "\n"
		. '    return node;' . "\n"
		. '});' . "\n"
		. 'var players = ' . json_encode(array_values($players)) . '.map(function (attrs) {' . "\n"
		. '    var node = el(attrs), set = node.setAttribute;' . "\n"
		. '    node.writes = [];' . "\n"
		. '    node.setAttribute = function (n, v) { node.writes.push(n); set.call(node, n, v); };' . "\n"
		. '    return node;' . "\n"
		. '});' . "\n"
		. 'var fab = el(), card = el(), intro = el(), prefs = el(), onclick = null;' . "\n"
		. 'var x = el({ "aria-label": "ask", title: "ask", "data-pg-cc-label-ask": "ask", "data-pg-cc-label-answered": "answered" });' . "\n"
		. 'var root = el({ "data-path": "/", "data-categories": "analytics,marketing" });' . "\n"
		. ($staff ? 'root.attrs["data-staff"] = "1";' . "\n" : '')
		. 'root.querySelector = function (s) { return s === ".pg-cc-fab" ? fab : s === ".pg-cc-card" ? card : s === ".pg-cc-x" ? x : s.indexOf("intro") !== -1 ? intro : s.indexOf("prefs") !== -1 ? prefs : null; };' . "\n"
		. 'root.querySelectorAll = function (s) { return s === ".pg-cc-switch" ? switches : []; };' . "\n"
		. 'root.addEventListener = function (type, fn) { if (type === "click") { onclick = fn; } };' . "\n"
		. 'var document = { activeElement: null,' . "\n"
		. '    getElementById: function () { return root; },' . "\n"
		. '    querySelector: function () { return null; },' . "\n"
		. '    querySelectorAll: function (s) { return s === "iframe[data-pg-consent]" ? players : s.indexOf("script") === 0 ? held.filter(function (n) { return !n.live; }) : []; },' . "\n"
		. '    createElement: function () { return el(); },' . "\n"
		. '    addEventListener: function () {}, dispatchEvent: function () {}, contains: function () { return false; } };' . "\n"
		. 'Object.defineProperty(document, "cookie", {' . "\n"
		. '    get: function () { return Object.keys(jar).map(function (n) { return n + "=" + jar[n]; }).join("; "); },' . "\n"
		. '    set: function (v) { var first = v.split(";")[0], at = first.indexOf("="), name = first.slice(0, at);' . "\n"
		. '        if (/Max-Age=0(;|$)/.test(v)) { delete jar[name]; } else { jar[name] = first.slice(at + 1); } }' . "\n"
		. '});' . "\n"
		. 'var window = { addEventListener: function () {} };' . "\n"
		. 'var location = { hostname: "www.example.com", protocol: "https:", hash: "", reload: function () { reloaded = true; } };' . "\n"
		. 'var navigator = {}, posted = [], stored = ' . json_encode((object) (($line === null) ? array() : $line[0])) . ', online = [], shown = [];' . "\n"
		. (($line === null) ? '' : 'root.attrs["data-log"] = "/consent_answer.php";' . "\n"
		. 'function Blob(parts) { this.text = parts.join(""); }' . "\n"
		. 'navigator = { onLine: false, sendBeacon: function (url, blob) { posted.push(blob.text); return true; } };' . "\n"
		. 'function back() { navigator.onLine = true; online.forEach(function (fn) { fn(); }); }' . "\n"
		. 'window.addEventListener = function (type, fn) { if (type === "online") { online.push(fn); } if (type === "pageshow") { shown.push(fn); } };' . "\n"
		. 'window.localStorage = { getItem: function (n) { return stored.hasOwnProperty(n) ? stored[n] : null; }, setItem: function (n, v) { stored[n] = String(v); }, removeItem: function (n) { delete stored[n]; } };' . "\n")
		. 'function CustomEvent() {}' . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js') . "\n"
		. (($button === null) ? '' : (($button === 'fab') ? 'onclick({ target: fab });' : 'onclick({ target: el({ "data-pg-cc": ' . json_encode($button) . ' }) });') . "\n")
		. (($line === null) ? '' : $line[1] . "\n")
		. 'console.log(JSON.stringify({ posted: posted, stored: stored, cookies: jar, reloaded: reloaded, signals: (window.dataLayer || []).map(function (a) { return a[2]; }), started: started, types: types, players: players.map(function (n) { return { attrs: n.attrs, writes: n.writes }; }), close: [x.attrs["aria-label"], x.attrs.title] }));';

	$file = @tempnam(sys_get_temp_dir(), 'pgcc');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A visitor who never answered still carries the tracking and affiliate
// cookies set while the site did not ask (before the notice was switched on,
// or on an older version). Refusing must delete them, or the server keeps
// reading them (get_tracking_code(), get_affiliate_code()). Nothing ran
// under a consent, so the page does not reload.
function test_consent_js_refusal_deletes_cookies_set_before_any_answer()
{
	$leftovers = array('software[tracking_code]' => 'spring', 'software[affiliate_code]' => 'partner1', '_ga' => 'GA1.1.1', 'PHPSESSID' => 'abc');

	foreach (array('reject', 'close') as $button) {
		$result = consent_js_revoke_test_run($leftovers, $button);

		if ($result === null) {
			return;
		}

		pg_assert_same(array('PHPSESSID' => 'abc', 'pg_consent' => '1.a0.m0'), $result['cookies'], $button . ': only the necessary cookies stay');
		pg_assert_same(false, $result['reloaded'], $button . ': no reload');
	}
}

// Withdrawing what was allowed still deletes its cookies and reloads, so a
// script that already ran stops; the category that stays allowed keeps its
// cookies.
function test_consent_js_withdrawal_deletes_and_reloads()
{
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1', 'software[affiliate_code]' => 'partner1', '_ga' => 'GA1.1.1'), 'reject');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('pg_consent' => '1.a0.m0'), $result['cookies'], 'both categories withdrawn');
	pg_assert_same(true, $result['reloaded'], 'reloaded');

	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1', '_ga' => 'GA1.1.1'), 'accept');

	pg_assert_same(array('pg_consent' => '1.a1.m1', '_ga' => 'GA1.1.1'), $result['cookies'], 'accepting keeps them');
	pg_assert_same(false, $result['reloaded'], 'no reload on accept');
}

// A page that asks about a category the visitor has not answered yet (a map
// block brings marketing to a visitor who answered statistics only): closing
// the notice refuses the new category and keeps the earlier yes, with no
// reload. Before, closing refused every category, deleted the statistics
// cookies and reloaded the page.
function test_consent_js_closing_a_new_question_keeps_the_earlier_answers()
{
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1', '_ga' => 'GA1.1.1'), 'close');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('pg_consent' => '1.a1.m0', '_ga' => 'GA1.1.1'), $result['cookies'], 'statistics kept, marketing refused');
	pg_assert_same(false, $result['reloaded'], 'no reload');

	// Reject all still refuses everything.
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1', '_ga' => 'GA1.1.1'), 'reject');

	pg_assert_same(array('pg_consent' => '1.a0.m0'), $result['cookies'], 'reject all');
	pg_assert_same(true, $result['reloaded'], 'withdrawal reloads');
}

// While the notice asks about the new category, the scripts held for a
// category already allowed start, as on any other page; nothing starts for
// the unanswered one or for a refused one.
function test_consent_js_allowed_scripts_start_while_a_new_question_waits()
{
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1'), null, array('analytics', 'marketing'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('analytics'), $result['started'], 'statistics started, marketing waits');

	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a0'), null, array('analytics', 'marketing'));

	pg_assert_same(array(), $result['started'], 'nothing for a refusal');

	$result = consent_js_revoke_test_run(array(), null, array('analytics', 'marketing'));

	pg_assert_same(array(), $result['started'], 'nothing before any answer');
}

// The close button refuses only while the page's question is unanswered;
// once the visitor answered, reopening the notice and closing it keeps the
// answer, so its label must not say it keeps only the necessary cookies.
function test_consent_js_close_label_follows_the_answer()
{
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), 'fab');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('answered', 'answered'), $result['close'], 'reopened after an answer: it only closes');

	$result = consent_js_revoke_test_run(array(), null);

	pg_assert_same(array('ask', 'ask'), $result['close'], 'unanswered: closing refuses');

	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1'), null);

	pg_assert_same(array('ask', 'ask'), $result['close'], 'a new question: closing refuses it');
}

// A script held for consent keeps the type it was written with: a module
// (type="module", kept as data-pg-type by pg_consent_hold_marked()) starts as
// a module. Before, the type was dropped and a module started as a classic
// script, where its import statements are a syntax error.
function test_consent_js_started_script_keeps_its_type()
{
	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), null, array(
		array('data-pg-consent' => 'marketing', 'data-pg-type' => 'module'),
		'analytics',
	));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('marketing', 'analytics'), $result['started'], 'both started');
	pg_assert_same(array('module', null), $result['types'], 'the module stays a module, a classic script gets no type');
}

// A held player starts in place once its category is allowed: the same
// element gets its address back, its own document first (a frame with both
// must not ask for the address), and keeps its other attributes. Nothing is
// touched for a category unanswered or refused, nor on a withdrawal, which
// reloads the page.
function test_consent_js_starts_a_held_player_in_place()
{
	$video = array('data-pg-consent' => 'Marketing', 'title' => 'Video', 'allow' => 'autoplay', 'data-pg-src' => 'https://v.example/1');
	$both = array('data-pg-consent' => 'analytics', 'data-pg-src' => '/2', 'data-pg-srcdoc' => '<p>2</p>');
	$other = array('data-pg-consent' => 'constructor', 'data-pg-src' => '/3');
	$players = array($video, $both, $other);

	$result = consent_js_revoke_test_run(array(), 'accept', array(), $players);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('data-pg-consent' => 'Marketing', 'title' => 'Video', 'allow' => 'autoplay', 'src' => 'https://v.example/1'), $result['players'][0]['attrs'], 'address back');
	pg_assert_same(array('srcdoc', 'src'), $result['players'][1]['writes'], 'document before address');
	pg_assert_same(array('data-pg-consent' => 'analytics', 'srcdoc' => '<p>2</p>', 'src' => '/2'), $result['players'][1]['attrs'], 'both back');
	pg_assert_same($other, $result['players'][2]['attrs'], 'no known category');

	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1'), null, array(), $players);

	pg_assert_same($video, $result['players'][0]['attrs'], 'unanswered marketing waits');
	pg_assert_same(array('srcdoc', 'src'), $result['players'][1]['writes'], 'allowed statistics starts on load');

	foreach (array(array(array(), null), array(array(), 'reject'), array(array(), 'close'), array(array('pg_consent' => '1.a0.m0'), null)) as $case) {
		$result = consent_js_revoke_test_run($case[0], $case[1], array(), $players);

		pg_assert_same($players, array_column($result['players'], 'attrs'), 'held: ' . json_encode($case));
	}

	$result = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), 'reject', array(), $players);

	pg_assert_same(true, $result['reloaded'], 'a withdrawal reloads');
}

// An answer given while the browser is offline: a beacon would be taken and
// dropped, so the record waits in the browser and goes out as the line
// comes back, or from the next page.
function test_consent_js_offline_answer_is_recorded_later()
{
	$given = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), 'reject', array(), array(), array(array(), ''));

	if ($given === null) {
		return;
	}

	pg_assert_same(array(), $given['posted'], 'nothing is thrown at a dead line');
	pg_assert_same(array('pg_consent_unsent' => '1.a1.m1'), $given['stored'], 'the value before is kept');
	pg_assert_same('1.a0.m0', $given['cookies']['pg_consent'], 'the answer holds at once');

	$back = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), 'reject', array(), array(), array(array(), 'back(); back();'));
	pg_assert_same(array('before=1.a1.m1&answer=1.a0.m0'), $back['posted'], 'sent once, as the line comes back');
	pg_assert_same(array(), $back['stored'], 'nothing kept');

	$next = consent_js_revoke_test_run(array('pg_consent' => '1.a0.m0'), null, array(), array(), array(array('pg_consent_unsent' => '1.a1.m1'), 'back();'));
	pg_assert_same(array('before=1.a1.m1&answer=1.a0.m0'), $next['posted'], 'from another page');

	$view = consent_js_revoke_test_run(array('pg_consent' => '1.a0.m0'), null, array(), array(), array(array(), 'back();'));
	pg_assert_same(array(), $view['posted'], 'a page view with nothing waiting posts nothing');
}

// Several answers offline are one change, from the first value to the last;
// an answer taken back is none.
function test_consent_js_offline_answers_are_one_change()
{
	$first = consent_js_revoke_test_run(array(), 'reject', array(), array(), array(array(), "onclick({ target: el({ 'data-pg-cc': 'accept' }) }); back();"));

	if ($first === null) {
		return;
	}

	pg_assert_same(array('before=&answer=1.a1.m1'), $first['posted'], 'a first answer changed before the line came back');

	$undone = consent_js_revoke_test_run(array('pg_consent' => '1.a1.m1'), 'reject', array(), array(), array(array(), "onclick({ target: el({ 'data-pg-cc': 'accept' }) }); back();"));
	pg_assert_same(array(), $undone['posted'], 'taken back');
	pg_assert_same(array(), $undone['stored'], 'nothing kept');
}

// Staff who act as a customer: the page's Google tags hear "denied" whatever
// this browser stored, the stored answer stands, and the next page without
// the mark sends it again.
function test_consent_js_staff_session_sends_denied_and_keeps_the_answer()
{
	$jar = array('pg_consent' => '1.a1.m1');
	$staff = consent_js_revoke_test_run($jar, null, array(), array(), null, true);

	if ($staff === null) {
		return;
	}

	$states = function ($value) {
		return array(array('ad_storage' => $value, 'ad_user_data' => $value, 'ad_personalization' => $value, 'analytics_storage' => $value));
	};

	pg_assert_same($states('denied'), $staff['signals'], 'denied in the staff session');
	pg_assert_same($jar, $staff['cookies'], 'the stored answer is unchanged');
	pg_assert_same(false, $staff['reloaded'], 'no reload');

	$after = consent_js_revoke_test_run($staff['cookies'], null);

	pg_assert_same($states('granted'), $after['signals'], 'after the session the answer is sent as before');
	pg_assert_same($jar, $after['cookies'], 'and still stands');
}
