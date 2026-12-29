<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "This week" on the Site keeper's screen (includes/workspace/
 * site_keeper_week_screen.php): what a duty's fold says in each state, which
 * wake its button names, and that a skipped start is no next wake.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week_screen.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_week_screen_test_line($more = array())
{
	return $more + array('key' => 'a:1', 'name' => '<i>Watch</i>', 'does' => 'Looks & tells.', 'paused' => false, 'made' => true, 'often' => false, 'wakes' => array(array('at' => 1000000, 'skipped' => false), array('at' => 1086400, 'skipped' => true)), 'events' => array());
}

function test_site_keeper_week_screen_names_each_wake()
{
	$html = ws_keeper_week_html(array(site_keeper_week_screen_test_line()), array(), true);

	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $html);
	pg_assert_contains('Looks &amp; tells.', $html);
	pg_assert_contains('data-ws-keeper-part="week"', $html);
	pg_assert_contains('id="ws-keeper-week-a:1"', $html, 'the fold is found again after the card is drawn anew');
	pg_assert_contains('data-ws-keeper-do="ws_site_keeper_week_skip" data-key="a:1:1000000"', $html);
	pg_assert_contains('data-ws-keeper-do="ws_site_keeper_week_start" data-key="a:1:1086400"', $html);
	pg_assert_contains(h(lang(array('string' => '{var:1} skipped', 'vars' => 1))), $html);

	pg_assert_contains(h(lang('It has no duty now, so it does nothing.')), ws_keeper_week_html(array(), array(), true));
}

function test_site_keeper_week_screen_says_that_the_changes_of_the_day_are_used_up()
{
	$week = array(site_keeper_week_screen_test_line());
	pg_assert_contains('Used &lt;b&gt;', ws_keeper_week_html($week, array(), true, array(), 'Used <b>'));
	pg_assert_same(false, strpos(ws_keeper_week_html($week, array(), false, array(), 'Used'), 'Used'), 'paused, it starts nothing at all');
	pg_assert_same(false, strpos(ws_keeper_week_html(array(), array(), true, array(), 'Used'), 'Used'), 'no duty, nothing to wait for');
}

// What starts nothing has nothing to skip.
function test_site_keeper_week_screen_offers_no_skip_where_nothing_starts()
{
	foreach (array(ws_keeper_week_html(array(site_keeper_week_screen_test_line()), array(), false), ws_keeper_week_html(array(site_keeper_week_screen_test_line(array('paused' => true))), array(), true)) as $html) {
		pg_assert_same(false, strpos($html, 'data-ws-keeper-do'));
		pg_assert_contains(h(lang('Paused')), $html);
	}

	$html = ws_keeper_week_html(array(site_keeper_week_screen_test_line(array('made' => false))), array(), true);
	pg_assert_same(false, strpos($html, 'data-ws-keeper-do'));
	pg_assert_contains(h(lang('Not started')), $html);
}

function test_site_keeper_week_screen_says_the_week_in_few_words()
{
	$said = function ($more, $over = false) {
		return ws_keeper_week_state(site_keeper_week_screen_test_line($more), true, $over);
	};
	$one = array(array('at' => 1000000, 'skipped' => false));

	pg_assert_same(lang(array('string' => '{var:1} time{suffix:1}', 'vars' => 1, 'suffix' => '')), $said(array('wakes' => $one)));
	pg_assert_same(lang(array('string' => 'More than {var:1} times', 'vars' => 1)), $said(array('wakes' => $one, 'often' => true)));
	pg_assert_same(lang('When something happens'), $said(array('wakes' => array(), 'events' => array('form.submitted'))));
	pg_assert_same(lang('Not in these days'), $said(array('wakes' => array())));
	pg_assert_contains(lang('takes more than expected'), $said(array(), true));

	$event = ws_keeper_week_wakes_html(site_keeper_week_screen_test_line(array('wakes' => array(), 'events' => array('form.submitted', 'gone'))), true);
	pg_assert_contains(h(ws_events_catalog()['form.submitted']['label']), $event);
	pg_assert_same(false, strpos($event, 'gone'), 'an event the site does not know any more has no name');
}

function test_site_keeper_week_screen_warns_of_twice_the_estimate_alone()
{
	$cost = array('runs' => 30, 'tokens' => 60000, 'spent' => 90000, 'over' => false);

	pg_assert_same(false, strpos(ws_keeper_week_cost_html($cost), 'theme-warning'));
	pg_assert_contains(pg_format_number(90000, 0), ws_keeper_week_cost_html($cost));
	pg_assert_contains('theme-warning', ws_keeper_week_cost_html(array('over' => true) + $cost));
}

// The first start that stands is the next one, over all rhythms of a duty.
function test_site_keeper_week_screen_a_skipped_start_is_no_next_one()
{
	$noon = mktime(8, 0, 0, 3, 10, 2026);
	$daily = array('rule' => array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '08:00', 'date' => '2026-03-01'), 'next_at' => $noon);
	$later = array('next_at' => $noon + 3 * 86400) + $daily;

	pg_assert_same($noon, ws_keeper_wake_unskipped(array($daily), array()));
	pg_assert_same($noon + 2 * 86400, ws_keeper_wake_unskipped(array($daily), array($noon, $noon + 86400)));
	pg_assert_same($noon + 86400, ws_keeper_wake_unskipped(array($later, $daily), array($noon)));
	pg_assert_same(0, ws_keeper_wake_unskipped(array(), array($noon)));
}

function test_site_keeper_week_screen_takes_the_button_apart()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
function lang($text) { return $text; }
function ws_action_ok($data) { return $data; }
function ws_action_error($message) { return $message; }
function ws_site_keeper() { return null; }
function ws_keeper_skip($viewer, $key, $at, $skip, $now) { $GLOBALS['calls'][] = array($viewer, $key, $at, $skip, $now); return array('ok' => $key !== '', 'error' => 'no'); }
PHP
	. "\n" . str_replace('ws_keeper_week_card($viewer, ws_site_keeper(), $now)', '"card"', preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week_screen.php'))) . "\n" . <<<'PHP'
$out = array();
foreach (array('a:1:50', '', '50') as $key) { $out[] = ws_keeper_week_action('ws_site_keeper_week_skip', 'v', $key, 7); }
$out[] = ws_keeper_week_action('ws_site_keeper_week_start', 'v', 'b:60', 7)['part'];
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('part' => 'week', 'html' => 'card', 'said' => 'This start is skipped.'), $ran[0][0] ?? $ran);
	pg_assert_same(array('no', 'no', 'week'), array_slice($ran[0], 1));
	pg_assert_same(array(array('v', 'a:1', 50, true, 7), array('v', 'b', 60, false, 7)), array($ran[1][0], $ran[1][3]));
}

// The browser can only call what both lists name.
function test_site_keeper_week_screen_acts_are_reachable()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	foreach (array('ws_site_keeper_week_skip', 'ws_site_keeper_week_start') as $action) {
		pg_assert_true(in_array($action, ws_keeper_screen_actions(), true), $action);
		pg_assert_contains("'" . $action . "'", $panel);
	}
}
