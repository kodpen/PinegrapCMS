<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's presets and layout save (includes/dashboard/
 * v2/presets.php, layout.php): every preset card is a known card, the first
 * default, and the clean-up a saved layout and look go through.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/presets.php');

// Every preset names known cards with a width, none twice, and recommends
// known cards (the gallery tags one only while it is not on the dashboard).
function test_dashboard_v2_presets_name_known_cards()
{
	$cards = pg_dashboard_v2_cards();

	foreach (pg_dashboard_v2_presets() as $key => $preset) {
		$ids = array();
		foreach (pg_dashboard_v2_preset_cards($key) as $entry) {
			pg_assert_true(isset($cards[$entry['id']]), $key . ': ' . $entry['id']);
			pg_assert_true(in_array($entry['w'], array('S', 'M', 'L'), true), $key . ': ' . $entry['id'] . ' width');
			$ids[] = $entry['id'];
		}
		pg_assert_same(count($ids), count(array_unique($ids)), $key . ' repeats');

		foreach ($preset['recommended'] as $id) {
			pg_assert_true(isset($cards[$id]), $key . ' recommends ' . $id);
		}
	}
}

// The first default follows the shop switch; Simple takes the first
// default's shortcuts and tiles.
function test_dashboard_v2_preset_layout()
{
	pg_assert_same('ecommerce', pg_dashboard_v2_preset_layout('bogus', true)['preset']);
	pg_assert_same('corporate', pg_dashboard_v2_preset_layout('bogus', false)['preset']);

	$simple = pg_dashboard_v2_preset_layout('simple', false);
	pg_assert_same(pg_dashboard_v2_greeting_preset('corporate')['actions'], $simple['actions']);
	pg_assert_same(array('ai', 'goals', 'queue', 'activity', 'visitors'), array_column($simple['cards'], 'id'));
	pg_assert_same('L', $simple['cards'][4]['w']);
	pg_assert_same(0, $simple['cards'][4]['per']);
	pg_assert_same(array('since' => 1, 'actions' => 1, 'tiles' => 1, 'status' => 1, 'brief' => 1), $simple['top']);
}

// Unknown and unseen ids, repeats and bad values are dropped or defaulted;
// keys outside the pools go; a card the person may not see keeps its
// stored place; goals, pins and notes come from the stored layout.
function test_dashboard_v2_layout_clean()
{
	pg_assert_same(null, pg_dashboard_v2_layout_clean('x', null, array(), array(), array(), false));
	pg_assert_same(null, pg_dashboard_v2_layout_clean(array('cards' => 'x'), null, array(), array(), array(), false));

	$old = array(
		'cards' => array(array('id' => 'visitors'), array('id' => 'firewall', 'w' => 'M'), array('id' => 'engagement')),
		'goals' => array(array('figure' => 'visits', 'target' => 10)),
		'notes' => 'kept',
	);

	$clean = pg_dashboard_v2_layout_clean(array(
		'preset'  => 'blog',
		'cards'   => array(
			array('id' => 'engagement', 'w' => 'L', 'per' => 7, 'cmp' => 1, 'badge' => 0),
			array('id' => 'engagement'),
			array('id' => 'nope'),
			array('id' => 'firewall'),
			array('id' => 'visitors', 'w' => 'X', 'per' => 2),
		),
		'top'     => array('since' => 0, 'status' => false, 'extra' => 1),
		'actions' => array('forms', 'forms', 'add_user', 'nope', 5),
		'tiles'   => array('visits', 'orders', 'seo', 'tasks', 'inbox', 'online'),
		'goals'   => array('dropped'),
		'notes'   => 'dropped',
	), $old, array('visitors', 'engagement'), array('forms', 'edit_page'), array('visits', 'seo', 'tasks', 'inbox', 'online'), false);

	pg_assert_same('blog', $clean['preset']);
	pg_assert_same(array(
		array('id' => 'engagement', 'w' => 'L', 'per' => 0, 'cmp' => 1, 'badge' => 0),
		array('id' => 'firewall', 'w' => 'M'),
		array('id' => 'visitors', 'w' => 'M', 'per' => 2, 'cmp' => 0, 'badge' => 1),
	), $clean['cards']);
	pg_assert_same(array('since' => 0, 'actions' => 1, 'tiles' => 1, 'status' => 0, 'brief' => 1), $clean['top']);
	pg_assert_same(array('forms'), $clean['actions']);
	pg_assert_same(array('visits', 'seo', 'tasks', 'inbox'), $clean['tiles']);
	pg_assert_same($old['goals'], $clean['goals']);
	pg_assert_same(array(), $clean['pins']);
	pg_assert_same('kept', $clean['notes']);

	$clean = pg_dashboard_v2_layout_clean(array('preset' => 'nope', 'cards' => array()), null, array(), array(), array(), true);
	pg_assert_same('ecommerce', $clean['preset']);
	pg_assert_same(array(), $clean['cards']);
}

// A look keeps only values among the choices; the rest stands for the
// site's Appearance value.
function test_dashboard_v2_look_clean()
{
	pg_assert_same(array('dense' => 0, 'calm' => 0), pg_dashboard_v2_look_clean('x'));
	pg_assert_same(
		array('style' => 'glass', 'dense' => 1, 'calm' => 0),
		pg_dashboard_v2_look_clean(array('style' => 'glass', 'backdrop' => 'neon', 'dense' => true, 'extra' => 1))
	);
	pg_assert_same(
		array('style' => 'sunset', 'backdrop' => 'ember', 'dense' => 0, 'calm' => 1),
		pg_dashboard_v2_look_clean(array('style' => 'sunset', 'backdrop' => 'ember', 'calm' => 1)),
		'a style of the new dashboard alone is kept'
	);
	pg_assert_same(
		array('dense' => 0, 'calm' => 0),
		pg_dashboard_v2_look_clean(array('style' => 'velvet', 'backdrop' => 'sunset')),
		'an unknown style is dropped, and a style is no backdrop'
	);
}

// The edit mode's script reads only texts the page sends, and is in the
// dashboard's bundle after the grid it arranges.
function test_dashboard_v2_edit_script_texts_and_bundle()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_edit.js');
	preg_match_all('/\bS(?:\.([a-z_]+)|\["([a-z_]+)"\])/', $source, $found);
	$used = array_unique(array_filter(array_merge($found[1], $found[2])));
	$strings = pg_dashboard_v2_edit_strings();

	pg_assert_true(count($used) > 20, 'texts found');
	foreach ($used as $key) {
		pg_assert_true(isset($strings[$key]), 'edit text ' . $key);
	}

	$bundle = pg_js_bundles()['assets/js/pg_dash.min.js'];
	pg_assert_true(array_search('assets/js/pg_dash_edit.js', $bundle, true) > array_search('assets/js/pg_dash.js', $bundle, true), 'bundle order');
}

// In edit mode the bar sticks under the top bar, the side panel sticks
// under the bar while it stands beside the cards, and the line under the
// title turns to "Unsaved changes" by the leave warning's own test.
function test_dashboard_v2_edit_bar_and_side_panel_stay()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_edit.js');

	pg_assert_true((bool) preg_match('/\.pg-dash > \.pg-dash-bar \{\s*position: sticky;\s*top: calc\(var\(--pg-navbar-h\) \+ \.5rem\);/', $css), 'the bar sticks 8 px under the top bar');
	pg_assert_contains('.pg-dash > .pg-dash-bar.is-stuck {', $css, 'stuck, it has its own ground');
	pg_assert_true((bool) preg_match('/@container pgdash \(min-width: 60\.5rem\) \{\s*\.pg-dash \.pg-dash-side \{\s*position: sticky;[^}]*overflow-y: auto;/', $css), 'the side panel sticks and scrolls inside itself beside the cards');
	pg_assert_contains('scroll-margin-top: calc(var(--pg-dash-bar-h, 0px)', $css, 'a focused card clears the bar');

	pg_assert_true((bool) preg_match('/function showStatus\(\) \{[^}]*\}\s*var changed = dirty\(\);/', $js), 'the status line reads the leave warning\'s test');
	pg_assert_contains('root.style.setProperty("--pg-dash-bar-h"', $js, 'the bar\'s height is measured');
	pg_assert_contains('bar.after(presetRow);', $js, 'on a phone the preset row leaves the band');
	$strings = pg_dashboard_v2_edit_strings();
	pg_assert_true(isset($strings['unsaved'], $strings['editing_short']), 'the status and short title texts');
}
