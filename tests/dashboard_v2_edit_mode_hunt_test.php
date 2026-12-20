<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the new dashboard's edit mode and the
 * settings a person keeps (includes/dashboard/v2/layout.php,
 * assets/js/pg_dash_edit.js).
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

function dashboard_v2_hunt_ids($layout)
{
	return array_map(function ($entry) {
		return $entry['id'];
	}, $layout['cards']);
}

// A card's own save (period pill, Card settings, Remove and its Undo) from
// a tab opened before another tab saved a new arrangement changes only that
// card: the stored order, the other cards and the greeting stay.
function test_dashboard_v2_layout_card_save_keeps_the_rest()
{
	$visible = array('visitors', 'firewall', 'engagement', 'goals');
	$old = array(
		'v'       => 1,
		'preset'  => 'blog',
		'cards'   => array(
			array('id' => 'goals', 'w' => 'S', 'per' => 0, 'cmp' => 0, 'badge' => 1),
			array('id' => 'firewall', 'w' => 'M', 'per' => 0, 'cmp' => 0, 'badge' => 1),
			array('id' => 'visitors', 'w' => 'L', 'per' => 1, 'cmp' => 0, 'badge' => 1),
		),
		'top'     => array('since' => 1, 'actions' => 0, 'tiles' => 1, 'status' => 1, 'brief' => 1),
		'actions' => array('forms', 'orders'),
		'tiles'   => array('visits', 'orders', 'seo', 'inbox'),
		'goals'   => array(array('figure' => 'visits', 'target' => 10)),
		'pins'    => array(),
		'notes'   => '',
	);

	// The stale tab still has the order it loaded and the preset's greeting.
	$stale = array(
		'preset'  => 'corporate',
		'cards'   => array(
			array('id' => 'visitors', 'w' => 'M', 'per' => 2, 'cmp' => 1, 'badge' => 0),
			array('id' => 'firewall', 'w' => 'S', 'per' => 0, 'cmp' => 0, 'badge' => 1),
			array('id' => 'goals', 'w' => 'S', 'per' => 0, 'cmp' => 0, 'badge' => 1),
			array('id' => 'engagement', 'w' => 'S', 'per' => 0, 'cmp' => 0, 'badge' => 1),
		),
		'top'     => array('since' => 1, 'actions' => 1, 'tiles' => 1, 'status' => 1, 'brief' => 1),
		'actions' => array('forms'),
		'tiles'   => array('visits', 'seo', 'inbox', 'online'),
	);

	// orders is a shortcut and tile of the shop, switched off for now.
	$shortcuts = array('forms');
	$figures = array('visits', 'seo', 'inbox', 'online');

	$got = pg_dashboard_v2_layout_card_save($stale, $old, 'visitors', $visible, $shortcuts, $figures, false);
	pg_assert_same(array('goals', 'firewall', 'visitors'), dashboard_v2_hunt_ids($got), 'stored order kept');
	pg_assert_same(array('id' => 'visitors', 'w' => 'M', 'per' => 2, 'cmp' => 1, 'badge' => 0), $got['cards'][2], 'the card takes what was sent');
	pg_assert_same('M', $got['cards'][1]['w'], 'another card keeps its stored width');
	pg_assert_same('blog', $got['preset'], 'preset kept');
	pg_assert_same($old['top'], $got['top'], 'top kept');
	pg_assert_same(array('forms', 'orders'), $got['actions'], 'a shortcut of a module switched off is kept');
	pg_assert_same(array('visits', 'orders', 'seo', 'inbox'), $got['tiles'], 'tiles kept');
	pg_assert_same($old['goals'], $got['goals'], 'goals kept');

	// Remove from dashboard: only that card leaves.
	$sent = $stale;
	array_shift($sent['cards']);
	$got = pg_dashboard_v2_layout_card_save($sent, $old, 'visitors', $visible, $shortcuts, $figures, false);
	pg_assert_same(array('goals', 'firewall'), dashboard_v2_hunt_ids($got), 'removed alone');

	// Undo puts it back before the card that follows it on the page and
	// is stored too.
	$back = $old;
	array_splice($back['cards'], 2, 1);
	$sent = array('cards' => array(
		array('id' => 'goals', 'w' => 'S'),
		array('id' => 'visitors', 'w' => 'L', 'per' => 1),
		array('id' => 'firewall', 'w' => 'M'),
	));
	$got = pg_dashboard_v2_layout_card_save($sent, $back, 'visitors', $visible, $shortcuts, $figures, false);
	pg_assert_same(array('goals', 'visitors', 'firewall'), dashboard_v2_hunt_ids($got), 'put back at its place');

	// A card the stored layout lacks joins before the next stored card the
	// page shows after it, else at the end.
	$sent = array('cards' => array(array('id' => 'engagement', 'w' => 'S')));
	$got = pg_dashboard_v2_layout_card_save($sent, $old, 'engagement', $visible, $shortcuts, $figures, false);
	pg_assert_same(array('goals', 'firewall', 'visitors', 'engagement'), dashboard_v2_hunt_ids($got), 'joins at the end');

	// A stored card the person may not see stays where it is.
	$hidden = $old;
	array_unshift($hidden['cards'], array('id' => 'perf', 'w' => 'S'));
	$got = pg_dashboard_v2_layout_card_save($stale, $hidden, 'visitors', $visible, $shortcuts, $figures, false);
	pg_assert_same(array('perf', 'goals', 'firewall', 'visitors'), dashboard_v2_hunt_ids($got), 'hidden card kept at its place');
}

// With nothing stored yet the save is the page's whole layout, as before.
function test_dashboard_v2_layout_card_save_without_stored_layout()
{
	$sent = array('preset' => 'blog', 'cards' => array(
		array('id' => 'firewall', 'w' => 'S'),
		array('id' => 'visitors', 'w' => 'M', 'per' => 2),
	), 'actions' => array('forms'), 'tiles' => array('visits'));

	$whole = pg_dashboard_v2_layout_clean($sent, null, array('visitors', 'firewall'), array('forms'), array('visits'), false);
	pg_assert_same($whole, pg_dashboard_v2_layout_card_save($sent, null, 'visitors', array('visitors', 'firewall'), array('forms'), array('visits'), false), 'no row');
	pg_assert_same($whole, pg_dashboard_v2_layout_card_save($sent, array('goals' => array()), 'visitors', array('visitors', 'firewall'), array('forms'), array('visits'), false), 'no cards stored');
	pg_assert_same(null, pg_dashboard_v2_layout_card_save('x', null, 'visitors', array(), array(), array(), false), 'not a layout');
}
