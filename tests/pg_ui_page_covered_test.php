<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page covered by a window stands still (assets/js/pg_ui.js): while a
 * dialog or drawer is open <html> carries pg-page-covered, counted per
 * element so a second window does not clear it early, and the page behind
 * pauses its endless animations and draws no backdrop-filter
 * (assets/css/backend.src.css). The counter runs under Node against a fake
 * document whose events bubble from the element to the document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenarios' JSON; null without Node, array('error' => output) when the
// script fails.
function pg_ui_page_covered_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pguicover');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. pg_ui_page_covered_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_ui_page_covered_test_harness()
{
	return <<<'JS'
function classes() {
    var list = [];
    return {
        add: function (c) { if (list.indexOf(c) === -1) { list.push(c); } },
        remove: function (c) { list = list.filter(function (x) { return x !== c; }); },
        contains: function (c) { return list.indexOf(c) !== -1; }
    };
}
var doc = { listeners: {} };
doc.documentElement = { classList: classes() };
doc.body = { classList: classes() };
doc.addEventListener = function (t, f) { (doc.listeners[t] = doc.listeners[t] || []).push(f); };
doc.querySelectorAll = function () { return []; };
doc.querySelector = function () { return null; };
function El() { this.isConnected = true; this.classList = classes(); }
// A bubbling event reaching the document's listeners; a screen may prevent it.
El.prototype.trigger = function (type, prevent) {
    var ev = { type: type, target: this, defaultPrevented: !!prevent };
    (doc.listeners[type] || []).slice().forEach(function (f) { f(ev); });
};
var win = { document: doc, setTimeout: setTimeout, clearTimeout: clearTimeout };
new Function('window', 'document', SOURCE)(win, doc);
var ui = win.pgUI, out = {};
function covered() { return doc.documentElement.classList.contains('pg-page-covered'); }

// The pure counter.
var set = ui.coverSet(), a = new El(), b = new El();
out.set = [set.add(a), set.add(a), set.add(b), set.remove(a), set.remove(a), set.remove(b)];
var gone = new El();
set.add(gone);
gone.isConnected = false;
out.pruned = set.add(a);

// Through the events: the Settings window, a drawer over it, a dialog.
var settings = new El(), drawer = new El(), dialog = new El();
out.start = covered();
settings.trigger('show.bs.dialog');
out.oneOpen = covered();
drawer.trigger('show.bs.drawer');
drawer.trigger('hidden.bs.drawer');
out.drawerClosed = covered();
settings.trigger('hidden.bs.dialog');
out.allClosed = covered();
dialog.trigger('show.bs.dialog', true);
out.prevented = covered();
dialog.trigger('show.bs.modal');
out.v5 = covered();
dialog.trigger('hidden.bs.modal');
out.count = ui.covered();
out.end = covered();
console.log(JSON.stringify(out));
JS;
}

function test_pg_ui_page_covered_counter()
{
	$r = pg_ui_page_covered_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	pg_assert_true(!isset($r['error']), 'harness ran: ' . (isset($r['error']) ? $r['error'] : ''));
	pg_assert_same(array(1, 1, 2, 1, 1, 0), $r['set'], 'an element counts once; closing it twice does not go below its others');
	pg_assert_same(1, $r['pruned'], 'a window taken out of the page drops out at the next change');
	pg_assert_same(false, $r['start'], 'no mark on a page without windows');
	pg_assert_same(true, $r['oneOpen'], 'the Settings window marks the page');
	pg_assert_same(true, $r['drawerClosed'], 'a drawer closing over it leaves the mark');
	pg_assert_same(false, $r['allClosed'], 'the last window closing clears it');
	pg_assert_same(false, $r['prevented'], 'a show a screen prevented does not mark');
	pg_assert_same(true, $r['v5'], 'Bootstrap 5 event names count too');
	pg_assert_same(0, $r['count'], 'nothing left open');
	pg_assert_same(false, $r['end'], 'mark cleared at the end');
}

// The endless animations that go on under a window, by selector.
function pg_ui_page_covered_test_going_on()
{
	return array(
		'.pg-preloader-bar i' => 'the page is loading',
		'.pg-preloader-dots i' => 'the page is loading',
		'.pg-leave-bar i' => 'the next page is on its way',
	);
}

// The rule that pauses the covered page: its selectors, without spaces that
// carry no meaning.
function pg_ui_page_covered_test_rule()
{
	$css = (string) preg_replace('#/\*.*?\*/#s', ' ', file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css'));

	if (!preg_match('/(html\.pg-page-covered [^{}]*)\{\s*animation-play-state: paused !important;\s*\}/', $css, $m)) {
		return '';
	}

	return trim((string) preg_replace('/\s+/', ' ', $m[1]));
}

function test_pg_ui_page_covered_css()
{
	$rule = pg_ui_page_covered_test_rule();
	pg_assert_true($rule !== '', 'the covered page rule exists');
	pg_assert_same(3, preg_match_all('/:not\((?:dialog, \.drawer, )?dialog \*, \.drawer \*\)/', $rule), 'the open window\'s content is left alone');
	pg_assert_same(0, preg_match('/html\.pg-page-covered (?::not\(|\*)/', $rule), 'only what is named pauses: an entrance played once would stay at its unseen start');

	$css = file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');
	pg_assert_true(preg_match('/html\.pg-page-covered \.pg-dash-card[^{]*\{[^}]*backdrop-filter: none !important/s', $css) === 1, 'the cards draw no backdrop-filter');
}

// Every endless animation of the panel, the Workspace and the designer is
// named in the rule, the part drawn before or after an element too.
function test_pg_ui_page_covered_names_every_endless_animation()
{
	require_once __DIR__ . '/panel_light_draw_census_test.php';

	$rule = pg_ui_page_covered_test_rule();
	$parts = array('' => '', '::before' => '', '::after' => '');

	foreach (explode('html.pg-page-covered ', $rule) as $piece) {
		$piece = rtrim($piece, ', ');
		$at = preg_match('/::(?:before|after)$/', $piece, $m) ? $m[0] : '';
		$parts[$at] .= ', ' . preg_replace(array('/^:is\( /', '/ ?\)?:not\([^()]*\)(?:::\w+)?$/'), '', $piece) . ',';
	}

	$site = panel_light_draw_census_site_output();
	$going = pg_ui_page_covered_test_going_on();
	$missing = array();

	foreach (panel_light_draw_census_sources(array('infinite')) as $path => $source) {
		if (isset($site[$path])) {
			continue;
		}

		foreach (panel_light_draw_census_effects($source) as $effect) {
			$names = panel_light_draw_census_keyframes($effect[2]);

			if ($effect[0] !== 'animation' || isset($site[$names[0]])) {
				continue;
			}

			foreach (panel_light_draw_census_split($effect[1]) as $selector) {
				$at = preg_match('/::(?:before|after)$/', $selector, $m) ? $m[0] : '';
				$name = substr($selector, 0, strlen($selector) - strlen($at));
				// The panel stylesheet names no chat root (tests/chat_page_test.php).
				$name = (string) preg_replace('/^#pg-chat-root /', '', $name);

				if (!isset($going[$selector]) && strpos($parts[$at], ', ' . $name . ',') === false) {
					$missing[] = $path . ': ' . $selector;
				}
			}
		}
	}

	pg_assert_same('', implode("\n", $missing), 'an endless animation pauses under a window (html.pg-page-covered in backend.src.css, docs/memory/ui/panel-covered-page-still.md) or is listed here with its reason');
}
