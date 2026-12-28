<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Removed keeper" on the Site keeper's screen (includes/workspace/
 * site_keeper_left.php): that what it left is drawn as text, that its
 * notebook is offered to the keeper after it alone and says first what
 * happens, and which removed keeper each act reaches.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_left.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_setup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_left_test_left($more = array())
{
	return $more + array('id' => 4, 'assistant' => '<b>Writer</b>', 'created_at' => 1000, 'created_by' => 'Ann', 'allowed_at' => 0, 'allowed_by' => '', 'removed_at' => 9000, 'removed_by' => '<i>Bo</i>', 'until' => 99000,
		'duties' => array(array('key' => 'a1', 'ready' => '', 'name' => '<i>Watch</i>', 'text' => "Look\n<b>daily</b>", 'rights' => array('It may <b>publish</b>'))),
		'history' => array(array('at' => 2000, 'by' => 'Ann', 'code' => 'narrowed', 'lines' => array(array('side' => 'went', 'code' => 'publish', 'duty' => '<i>Watch</i>', 'text' => 'It <b>went</b>')))),
		'pages' => array(array('key' => 'a1', 'name' => '<i>Watch</i>', 'lines' => array(array('text' => 'Shelf <b>4</b>', 'at' => 3000, 'outside' => true)))), 'notebook_taken' => false, 'runs' => 1);
}

function site_keeper_left_test_run($id)
{
	return array('id' => $id, 'at' => 5000, 'ended_at' => 5100, 'duty' => '<i>Watch</i>', 'trial' => false, 'outcome' => 'Made changes', 'figures' => array(array('label' => 'applied', 'value' => '2')), 'lines' => array(array('at' => 5001, 'text' => 'Read <b>Order #4</b>')));
}

function test_site_keeper_left_is_drawn_as_text()
{
	pg_assert_same('', ws_keeper_left_html(array()));
	$card = ws_keeper_left_html(array(site_keeper_left_test_left()));
	pg_assert_contains('data-ws-keeper-left-one="4"', $card);
	pg_assert_contains('&lt;i&gt;Bo&lt;/i&gt;', $card);

	$html = ws_keeper_left_one_html(site_keeper_left_test_left(), array(site_keeper_left_test_run(7)), false);

	foreach (array('<b>Writer', '<i>Watch', '<b>daily', '<b>publish', '<b>went', '<b>4', '<b>Order') as $raw) {
		pg_assert_same(false, strpos($html, $raw), $raw);
		pg_assert_contains(h($raw), $html);
	}

	pg_assert_contains('pg-effect-go', $html);
	pg_assert_contains(h(lang(array('string' => 'Taken away: {var:1}', 'vars' => 'It <b>went</b>'))), $html);
	pg_assert_contains(h(lang('A duty was taken away')), ws_keeper_left_one_html(site_keeper_left_test_left(array('history' => array(array('at' => 1, 'by' => '', 'code' => 'narrowed', 'lines' => array(array('side' => 'went', 'code' => 'duty', 'duty' => 'Watch', 'text' => lang('A new duty'))))))), array(), false));
	pg_assert_contains(h(lang('Written after reading words from outside your team')), $html);
	pg_assert_contains('ws_site_keeper_left_file', $html);
	pg_assert_same(array(false, false), array(strpos($html, 'ws_site_keeper_left_keep'), strpos($html, 'data-ws-keeper-left-older')));

	$offer = ws_keeper_left_one_html(site_keeper_left_test_left(), array(), true);
	pg_assert_contains('data-ws-keeper-left-do="ws_site_keeper_left_keep" aria-describedby="ws-keeper-left-keep"', $offer);
	pg_assert_contains('id="ws-keeper-left-keep"', $offer, 'what it does stands beside it');

	$taken = ws_keeper_left_one_html(site_keeper_left_test_left(array('notebook_taken' => true)), array(), false);
	pg_assert_same(false, strpos($taken, 'Shelf'));
	pg_assert_contains('data-ws-keeper-left-runs="' . (31 - WS_KEEPER_LEFT_RUNS) . '"', ws_keeper_left_runs_html(array_map('site_keeper_left_test_run', range(30, 31 - WS_KEEPER_LEFT_RUNS))));
}

// A page of a kept notebook is matched by its duty's key, so the duties of
// the keeper before are offered with theirs.
function test_site_keeper_left_duties_are_offered_with_their_keys()
{
	$old = array('id' => 2, 'living' => false, 'permission' => array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1, 'allowed' => array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(
		array('key' => 'kold1', 'ready' => 'orders', 'name' => '<b>Orders</b>', 'text' => 'Look "daily"', 'can' => true), array('key' => 'kold2', 'ready' => 'of_another_version', 'text' => 'Own words', 'can' => true), array('key' => 'kold3', 'text' => 'Never could', 'can' => false)))));

	$again = ws_keeper_setup_again($old, array(array('key' => 'kold2')));
	pg_assert_same(array('kold1' => 'orders', 'kold2' => ''), array_column($again, 'ready', 'key'), 'one it could not do is not offered, a ready duty that is no more is a person\'s own');
	pg_assert_same(array('<b>Orders</b>', 'Own words'), array_column($again, 'name'));
	pg_assert_same(array(false, true), array_column($again, 'taken'));
	pg_assert_same(array(), ws_keeper_setup_again(null, array()));
	pg_assert_same(array(), ws_keeper_setup_again(array('permission' => array()) + $old, array()));

	$html = ws_keeper_setup_again_html($again);
	pg_assert_contains('data-ws-keeper-again="kold1" data-ready="orders" aria-pressed="false"', $html);
	pg_assert_contains('<template id="ws-keeper-again-kold1"><div class="ws-keeper-duty" data-ws-keeper-duty data-key="kold1" data-ready="orders">', $html, 'its box comes whole');
	pg_assert_contains('>Look &quot;daily&quot;</textarea>', $html);
	pg_assert_same(false, strpos($html, '<b>Orders'));
	pg_assert_contains('data-ws-keeper-again="kold2" data-ready="" aria-pressed="true"', $html);
	pg_assert_same('', ws_keeper_setup_again_html(array()));
}

function test_site_keeper_left_acts_reach_the_one_that_was_removed()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_action_ok($data) { return array('ok' => $data); }
function ws_action_error($message) { return $message; }
function ws_site_keeper() { return array('living' => $GLOBALS['living']); }
function ws_keeper_removed_list($viewer, $now) { return array(array('id' => 4), array('id' => 2)); }
function ws_keeper_removed($viewer, $id, $now) { return in_array($id, array(2, 4), true) ? array('id' => $id, 'pages' => array(1), 'notebook_taken' => false) : null; }
function ws_keeper_removed_runs($viewer, $id, $now, $before, $limit) { $GLOBALS['calls'][] = array('runs', $id, $before, $limit); return ($id === 9) ? null : array(); }
function ws_keeper_removed_file($viewer, $id, $now) { return ($id === 4) ? array('name' => 'a.txt', 'text' => 'x') : null; }
function ws_keeper_notebook_keep($viewer, $now) { $GLOBALS['calls'][] = 'keep'; return array('ok' => true, 'error' => ''); }
PHP
	. "\n" . str_replace('function ws_keeper_left_one_html(', 'function ws_keeper_left_one_html_real(', preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_left.php'))) . "\n" . <<<'PHP'
function ws_keeper_left_one_html($left, $runs, $offer) { return $left['id'] . ($offer ? ' offered' : ''); }
$living = true; $out = array();
foreach (array(array('', 4), array('', 2), array('', 9), array('', array(4)), array('_file', 4), array('_file', 9), array('_runs', 4), array('_runs', 9), array('_keep', 2), array('_keep', 4)) as $one) {
	$out[] = ws_keeper_left_action('ws_site_keeper_left' . $one[0], array(), array('key' => $one[1], 'before' => '30'), 5);
}
$living = false; $out[] = ws_keeper_left_action('ws_site_keeper_left', array(), array('key' => 4), 5);
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	$gone = 'What this keeper left is no longer there.';
	$html = function ($text) {
		return array('ok' => array('html' => $text));
	};
	pg_assert_same(array($html('4 offered'), $html('2'), $gone, $gone, array('ok' => array('name' => 'a.txt', 'text' => 'x')), $gone, $html(''), $gone, $gone, array('ok' => array('url' => 'site_keeper.php')), $html('4')), $ran[0] ?? $ran, 'the notebook of the last one, and only while there is a keeper');
	pg_assert_same(array(array('runs', 4, 0, 20), array('runs', 2, 0, 20), array('runs', 4, 30, 20), array('runs', 9, 30, 20), 'keep', array('runs', 4, 0, 20)), $ran[1] ?? null);
}
