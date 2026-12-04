<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's card parts: the registry, the clean of what a layout
 * or a request sends, the state of each part (stored value or default), the
 * layout clean keeping a switched part, and the card request carrying them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

// Every card of the registry exists, every part has a label, a default of
// 0 or 1 and a read interval.
function test_dashboard_v2_parts_registry_shape()
{
	$cards = pg_dashboard_v2_cards();
	$parts = pg_dashboard_v2_card_parts();

	pg_assert_true(isset($parts['engagement']['people']), 'Online Engagement holds Users');

	foreach ($parts as $id => $list) {
		pg_assert_true(isset($cards[$id]), 'a card of the list: ' . $id);
		pg_assert_true(is_array($list) && (count($list) > 0), 'a card in the registry has parts: ' . $id);

		foreach ($list as $key => $part) {
			pg_assert_true(is_string($key) && preg_match('/^[a-z_]+$/', $key) === 1, 'a plain key: ' . $key);
			pg_assert_true(is_string($part['label']) && ($part['label'] !== ''), 'a label: ' . $key);
			pg_assert_true(in_array($part['default'], array(0, 1), true), 'a default of 0 or 1: ' . $key);
			pg_assert_true(is_int($part['every']) && ($part['every'] >= 0), 'seconds between reads: ' . $key);
		}
	}

	pg_assert_same(1, $parts['engagement']['people']['default'], 'Users on from the start');
	pg_assert_same(60, $parts['engagement']['people']['every'], 'Users read once a minute');
}

function test_dashboard_v2_parts_clean()
{
	pg_assert_same(array('people' => 0), pg_dashboard_v2_parts_clean('engagement', array('people' => 0)));
	pg_assert_same(array('people' => 1), pg_dashboard_v2_parts_clean('engagement', array('people' => 1)));
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', array('nope' => 1)), 'an unknown key is dropped');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('visitors', array('people' => 1)), 'a key of another card is dropped');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', array('people' => 2)), 'a value not 0 or 1 is dropped');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', array('people' => '1')), 'a string is not a switch');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', array('people' => true)), 'nor a boolean');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', 'people'), 'not a map');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('engagement', null), 'nothing sent');
	pg_assert_same(array(), pg_dashboard_v2_parts_clean('nope', array('people' => 1)), 'an unknown card');
}

function test_dashboard_v2_parts_on()
{
	pg_assert_same(array('people' => true), pg_dashboard_v2_parts_on('engagement', null), 'the default');
	pg_assert_same(array('people' => true), pg_dashboard_v2_parts_on('engagement', array()), 'nothing switched');
	pg_assert_same(array('people' => false), pg_dashboard_v2_parts_on('engagement', array('people' => 0)), 'switched off');
	pg_assert_same(array('people' => true), pg_dashboard_v2_parts_on('engagement', array('people' => 'x')), 'a bad value takes the default');
	pg_assert_same(array(), pg_dashboard_v2_parts_on('visitors', array('people' => 0)), 'a card with no part');
}

// The layout keeps a switched part and drops an empty or bad map.
function test_dashboard_v2_parts_layout_clean()
{
	$clean = pg_dashboard_v2_layout_clean(array('cards' => array(
		array('id' => 'engagement', 'w' => 'S', 'parts' => array('people' => 0, 'nope' => 1)),
		array('id' => 'visitors', 'w' => 'M', 'per' => 1, 'parts' => array('people' => 0)),
	)), null, array('engagement', 'visitors'), array(), array(), false);

	pg_assert_same(array(
		array('id' => 'engagement', 'w' => 'S', 'per' => 0, 'cmp' => 0, 'badge' => 1, 'parts' => array('people' => 0)),
		array('id' => 'visitors', 'w' => 'M', 'per' => 1, 'cmp' => 0, 'badge' => 1),
	), $clean['cards']);

	$clean = pg_dashboard_v2_layout_clean(array('cards' => array(
		array('id' => 'engagement', 'parts' => array()),
	)), null, array('engagement'), array(), array(), false);

	pg_assert_false(isset($clean['cards'][0]['parts']), 'an empty map is dropped');
}

// The drawn layout hands the page the stored parts, cleaned; the config
// lists each card's parts.
function test_dashboard_v2_parts_grid_layout()
{
	$visible = array(
		'engagement' => array('width' => 'S', 'period' => null),
		'visitors'   => array('width' => 'M', 'period' => 0),
	);

	$out = pg_dashboard_v2_grid_layout(array(
		array('id' => 'engagement', 'parts' => array('people' => 0, 'x' => 1)),
		array('id' => 'visitors', 'parts' => array('people' => 0)),
	), $visible);

	pg_assert_same(array('people' => 0), $out[0]['parts']);
	pg_assert_false(isset($out[1]['parts']), 'nothing switched, no parts');

	$parts = pg_dashboard_v2_parts_config('engagement');
	pg_assert_same(array(array('key' => 'people', 'label' => pg_dashboard_v2_card_parts()['engagement']['people']['label'], 'default' => 1, 'every' => 60)), $parts);
	pg_assert_same(array(), pg_dashboard_v2_parts_config('visitors'));
}

// A request without parts runs the card at its defaults; one with parts
// carries their state.
function test_dashboard_v2_parts_request()
{
	$asked = pg_dashboard_v2_cards_asked(array(
		array('id' => 'engagement'),
		array('id' => 'visitors', 'per' => 1, 'parts' => array('people' => 0)),
	));

	pg_assert_same(array('people' => true), $asked['engagement']['parts'], 'the defaults');
	pg_assert_same(array(), $asked['visitors']['parts'], 'a card with no part');

	$asked = pg_dashboard_v2_cards_asked(array(array('id' => 'engagement', 'parts' => array('people' => 0))));
	pg_assert_same(array('people' => false), $asked['engagement']['parts'], 'switched off');
}

// The card function gets the parts as its fourth argument.
function test_dashboard_v2_parts_card_run_passes_them()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');

	pg_assert_contains('$function($user, (int) $per, (int) $cmp, $parts)', $source, 'the fourth argument');
	pg_assert_contains("\$asked['parts']", $source, 'from the request');
}

// Runs pgDash.partFresh() from pg_dash.js in Node for each case of
// at, every, now; null without Node.
function dashboard_v2_parts_fresh(array $cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n"
		. "global.window = global;\n"
		. "global.document = { readyState: 'complete', getElementById: function () { return null; }, addEventListener: function () {} };\n"
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash.js') . "\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. "console.log(JSON.stringify(cases.map(function (c) { return (typeof pgDash.partFresh === 'function') ? pgDash.partFresh(c[0], c[1], c[2]) : 'missing'; })));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgparts');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The Users part (every 60) on the default 60-second refresh is read on
// each refresh, a timer firing a few milliseconds early too; on a shorter
// refresh it is kept from the last answer. Stamped on the answer, the
// stamp fell inside the minute and the part was read every two minutes.
function test_dashboard_v2_parts_timed_refresh_reads_once_a_minute()
{
	$at = 1700000000000;
	$fresh = dashboard_v2_parts_fresh(array(
		array($at, 60, $at + 60000),
		array($at, 60, $at + 59990),
		array($at, 60, $at + 30000),
		array(0, 60, $at),
		array($at, 0, $at + 10000),
	));
	if ($fresh === null) {
		return;
	}

	pg_assert_same(array(false, false, true, false, false), $fresh);

	$grid = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash.js');
	pg_assert_contains('read[part.key] = {at: sent, data: data[part.key]};', $grid, 'stamped when asked');
	pg_assert_contains('pgDash.partFresh(last.at, part.every, sent)', $grid, 'the refresh asks the same rule');
}
