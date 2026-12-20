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

// The lock never binds administrators and designers, so Share with the
// team offers it only for Everyone, Manager and User; a lock stored for
// roles 0-1 before is shown as a plain default.
function test_dashboard_v2_share_lock_only_where_it_binds()
{
	pg_assert_same(array(9, 2, 3), array_values(array_filter(array(9, 0, 1, 2, 3), 'pg_dashboard_v2_share_lockable')), 'lockable roles');
	pg_assert_same(false, pg_dashboard_v2_share_lockable('x'), 'not a role');

	$states = pg_dashboard_v2_share_states(array(
		array('role' => '0', 'locked' => '1'),
		array('role' => '1', 'locked' => '1'),
		array('role' => '9', 'locked' => '1'),
	));
	pg_assert_same(array('has_default' => true, 'locked' => false), $states[0], 'administrator: never shown locked');
	pg_assert_same(array('has_default' => true, 'locked' => false), $states[1], 'designer: never shown locked');
	pg_assert_same(array('has_default' => true, 'locked' => true), $states[9], 'everyone: locked');

	$config = pg_dashboard_v2_share_config(array('role' => 0), array());
	pg_assert_same(array(9, 2, 3), $config['lockable'], 'the script is told where the lock binds');
}

// An administrator or designer is not bound by a locked Everyone default,
// so the default made for their own role is the one drawn for them; for a
// manager or user the locked one still wins.
function test_dashboard_v2_role_default_pick()
{
	$rows = array(
		array('role' => '9', 'layout' => 'everyone', 'look' => '', 'locked' => '1'),
		array('role' => '0', 'layout' => 'admins', 'look' => '', 'locked' => '0'),
	);
	pg_assert_same('admins', pg_dashboard_v2_role_default_pick($rows, 0)['layout'], 'administrator: own role first');
	pg_assert_same(0, (int) pg_dashboard_v2_role_default_pick($rows, 0)['locked'], 'not locked for them');

	$rows = array(
		array('role' => '9', 'layout' => 'everyone', 'look' => '', 'locked' => '1'),
		array('role' => '3', 'layout' => 'users', 'look' => '', 'locked' => '0'),
	);
	pg_assert_same('everyone', pg_dashboard_v2_role_default_pick($rows, 3)['layout'], 'user: the locked one wins');

	$rows = array(
		array('role' => '9', 'layout' => 'everyone', 'look' => '', 'locked' => '0'),
		array('role' => '3', 'layout' => 'users', 'look' => '', 'locked' => '0'),
	);
	pg_assert_same('users', pg_dashboard_v2_role_default_pick($rows, 3)['layout'], 'unlocked: the role\'s own first');
	pg_assert_same('everyone', pg_dashboard_v2_role_default_pick(array($rows[0]), 1)['layout'], 'only everyone');
	pg_assert_same(0, (int) pg_dashboard_v2_role_default_pick(array(array('role' => '9', 'layout' => 'e', 'look' => '', 'locked' => '1')), 1)['locked'], 'designer: everyone row unlocked for them');
	pg_assert_same(null, pg_dashboard_v2_role_default_pick(array(), 2), 'none');
}

// Edit mode's Save keeps the greeting's shortcuts and tiles of a module
// switched off for now at their stored places, as stored cards the person
// may not see keep theirs; a tile the person changed takes their choice,
// and a key no longer known at all leaves.
function test_dashboard_v2_layout_clean_keeps_hidden_greeting_keys()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

	$known_shortcuts = array('orders', 'products', 'forms', 'campaign', 'add_user', 'comments', 'write_post', 'newsletter');
	$known_figures = array('orders', 'visits', 'online', 'seo', 'inbox', 'subscribers');
	$allowed_shortcuts = array('forms', 'campaign', 'add_user', 'comments', 'write_post', 'newsletter');
	$allowed_figures = array('visits', 'online', 'seo', 'inbox', 'subscribers');

	$old = array(
		'cards'   => array(),
		'actions' => array('orders', 'forms', 'products', 'campaign', 'gone'),
		'tiles'   => array('orders', 'visits', 'online', 'seo'),
	);

	// The page shows what it may: the hidden shortcuts left out, the hidden
	// tile filled with the first spare figure.
	$filler = pg_dashboard_v2_tiles_resolve($old['tiles'], $allowed_figures);
	pg_assert_same(array('inbox', 'visits', 'online', 'seo'), $filler, 'the page draws a filler');

	$sent = array('cards' => array(), 'actions' => array('forms', 'campaign', 'comments'), 'tiles' => $filler);
	$got = pg_dashboard_v2_layout_clean($sent, $old, array(), $allowed_shortcuts, $allowed_figures, false, $known_shortcuts, $known_figures);
	pg_assert_same(array('orders', 'forms', 'products', 'campaign', 'comments'), $got['actions'], 'hidden shortcuts at their places, a deleted key gone');
	pg_assert_same(array('orders', 'visits', 'online', 'seo'), $got['tiles'], 'the filler left untouched keeps the stored tile');

	// Back on: the stored ones are drawn where they were.
	pg_assert_same(array('orders', 'forms', 'products', 'campaign', 'comments'), pg_dashboard_v2_shortcuts_pick($got['actions'], $known_shortcuts), 'shortcuts back');
	pg_assert_same(array('orders', 'visits', 'online', 'seo'), pg_dashboard_v2_tiles_resolve($got['tiles'], $known_figures), 'tile back');

	// The person changed the first tile while the shop was off: their choice stays.
	$sent['tiles'] = array('subscribers', 'visits', 'online', 'seo');
	$got = pg_dashboard_v2_layout_clean($sent, $old, array(), $allowed_shortcuts, $allowed_figures, false, $known_shortcuts, $known_figures);
	pg_assert_same(array('subscribers', 'visits', 'online', 'seo'), $got['tiles'], 'the person\'s own pick wins');

	// Six shortcuts the person may use, the hidden ones beside them: hidden
	// ones do not count toward six; repeats are dropped.
	$old['actions'] = array('orders', 'orders', 'products');
	$sent['actions'] = array('forms', 'campaign', 'add_user', 'comments', 'write_post', 'newsletter', 'forms');
	$got = pg_dashboard_v2_layout_clean($sent, $old, array(), $allowed_shortcuts, $allowed_figures, false, $known_shortcuts, $known_figures);
	pg_assert_same(array('orders', 'products', 'forms', 'campaign', 'add_user', 'comments', 'write_post', 'newsletter'), $got['actions'], 'six drawn, two kept');
	pg_assert_same(6, count(pg_dashboard_v2_shortcuts_pick($got['actions'], $allowed_shortcuts)), 'six drawn');

	// Without the known pools nothing hidden is kept, as before.
	$got = pg_dashboard_v2_layout_clean($sent, $old, array(), $allowed_shortcuts, $allowed_figures, false);
	pg_assert_same(array('forms', 'campaign', 'add_user', 'comments', 'write_post', 'newsletter'), $got['actions'], 'no pools: allowed only');
}
