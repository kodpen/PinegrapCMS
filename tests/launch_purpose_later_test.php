<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Later" on the set-up card's question "What is this site for?": every way
 * of closing the dialog without a choice is told to the server, which keeps
 * it with the sign-in, and the card does not ask again until the next one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

defined('PG_DASHBOARD_V2') || define('PG_DASHBOARD_V2', true);
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/launch.php');

function test_launch_purpose_later_holds_for_the_sign_in()
{
	pg_assert_true(pg_dashboard_v2_launch_asks('', array('token' => 'a')), 'no purpose, nothing said: asked');
	pg_assert_false(pg_dashboard_v2_launch_asks('', array('token' => 'a', 'launch_ask_later' => 'a')), '"Later" in this sign-in: not asked');
	pg_assert_true(pg_dashboard_v2_launch_asks('', array('token' => 'b', 'launch_ask_later' => 'a')), 'the token of the next sign-in: asked again');
	pg_assert_true(pg_dashboard_v2_launch_asks('', array('launch_ask_later' => '')), 'an empty mark says nothing');
	pg_assert_false(pg_dashboard_v2_launch_asks('shop', array('token' => 'a')), 'a stored purpose ends the question');
}

// The handler keeps "Later" in the session and never in the site's row.
function test_launch_purpose_later_is_kept_with_the_sign_in()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/dashboard.php');
	$start = strpos($source, 'function pg_panel_launch_journey_save(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$later = strpos($body, "\$_SESSION['software']['launch_ask_later'] = ");

	pg_assert_true($later !== false, 'kept in the session');
	pg_assert_true($later > strpos($body, "(int) \$user['role'] !== 0"), 'behind the role check');
	pg_assert_true($later < strpos($body, 'pg_launch_journey_store('), 'before anything of the site is written');
}

// Runs the card in Node with a stub DOM: what is posted when the dialog
// closes with no choice, and after a saved one. Skipped without Node.
function test_launch_purpose_later_is_posted_on_every_closing()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$script = <<<'JS'
'use strict';
function fake() {
    var node = {
        hidden: false, id: '', on: {}, dataset: {},
        appendChild: function (c) { return c; }, setAttribute: function () {}, remove: function () {}, focus: function () {},
        addEventListener: function (type, fn) { node.on[type] = fn; },
        querySelector: function (q) { return (q === 'input:checked') ? { value: 'shop' } : null; }
    };
    return node;
}
var posts = [], buttons = [], hidden = null;
global.window = global;
global.location = { hash: '' };
global.document = { body: fake(), createElement: fake, addEventListener: function () {} };
global.$ = { ajax: function (o) {
    posts.push(JSON.parse(o.data));
    return { done: function (fn) { fn({ status: 'success' }); return { fail: function () {} }; } };
} };
global.pgUI = {
    anyOpen: function () { return false; },
    dialog: {
        build: function () { return { body: fake(), title: { id: 't' }, footer: fake(), root: fake() }; },
        show: function () {},
        hide: function () { hidden(); return { then: function (fn) { fn(); } }; },
        on: function (root, type, fn) { if (type === 'hidden') { hidden = fn; } }
    }
};
global.pgDash = {
    el: function (tag) { var n = fake(); if (tag === 'button') { buttons.push(n); } return n; },
    cardMenu: function () {}, menu: fake, reload: function () {}, frame: function () { return true; }
};
JS;
	$script .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_launch.js') . "\n" . <<<'JS'
var data = { ask: true, labels: {}, status: { tone: 'amber', text: '' }, rows: [], purposes: [] };
pgDash.renderers.launch(fake(), data, { id: 'launch' });
if (process.argv[2] === 'escape') { hidden(); }
if (process.argv[2] === 'later') { buttons[0].on.click(); }
if (process.argv[2] === 'choose') { buttons[1].on.click(); }
console.log(JSON.stringify(posts.map(function (p) { return p.later ? 'later' : p.purpose; })));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pglaunchlater');
	file_put_contents($file, $script);
	foreach (array('escape' => '["later"]', 'later' => '["later"]', 'choose' => '["shop"]') as $way => $posted) {
		$out = array();
		exec('node ' . escapeshellarg($file) . ' ' . $way . ' 2>&1', $out, $code);
		pg_assert_same(0, $code, implode("\n", $out));
		pg_assert_same($posted, (string) end($out), 'closed by ' . $way);
	}
	unlink($file);
}
