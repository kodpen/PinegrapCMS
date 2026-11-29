<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Users part of the new dashboard's Online Engagement card: the order,
 * six rows at most, never signed in left out, the count of those seen in
 * the last twenty minutes ("30+" when every row read was), the three notes,
 * and no chat for a pair that may not talk.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/engagement.php');

function dashboard_v2_people_row($id, $seen, $presence, $chat_ok = true)
{
	return array(
		'id'      => $id,
		'seen'    => $seen,
		'person'  => array('name' => 'P' . $id, 'initials' => 'P', 'theme' => '', 'photo' => '', 'presence' => $presence),
		'title'   => 'at:' . $seen,
		'chat_ok' => $chat_ok,
	);
}

function dashboard_v2_people_pick($rows, $most = 6)
{
	return pg_dashboard_v2_people_pick($rows, $most, function ($ts) {
		return 'ago:' . $ts;
	});
}

function test_dashboard_v2_people_order_and_most()
{
	$rows = array();
	for ($i = 1; $i <= 9; $i++) {
		$rows[] = dashboard_v2_people_row($i, 1000 + $i, 'offline');
	}
	$rows[] = dashboard_v2_people_row(20, 0, 'offline');

	$out = dashboard_v2_people_pick($rows);

	pg_assert_same(6, count($out['rows']), 'six at most');
	pg_assert_same(array('P9', 'P8', 'P7', 'P6', 'P5', 'P4'), array_map(function ($row) {
		return $row['person']['name'];
	}, $out['rows']), 'the newest first');
	pg_assert_same(0, $out['online'], 'nobody seen lately');
	pg_assert_same('', $out['count'], 'no count at zero');
}

function test_dashboard_v2_people_never_signed_in_left_out()
{
	$out = dashboard_v2_people_pick(array(dashboard_v2_people_row(1, 0, 'offline'), dashboard_v2_people_row(2, -5, 'offline')));

	pg_assert_same(array(), $out['rows'], 'nobody ever signed in');
}

function test_dashboard_v2_people_notes()
{
	$out = dashboard_v2_people_pick(array(
		dashboard_v2_people_row(1, 900, 'online'),
		dashboard_v2_people_row(2, 800, 'away'),
		dashboard_v2_people_row(3, 100, 'offline'),
	));

	pg_assert_same(lang('Online'), $out['rows'][0]['note'], 'online');
	pg_assert_same(lang('Away') . ' · ago:800', $out['rows'][1]['note'], 'away and how long ago');
	pg_assert_same('ago:100', $out['rows'][2]['note'], 'offline: the last seen');
	pg_assert_same('at:100', $out['rows'][2]['title'], 'the full date as the title');
	pg_assert_same(2, $out['online'], 'online and away are counted');
	pg_assert_same(lang(array('string' => '{var:1} online', 'vars' => '2')), $out['count']);
}

function test_dashboard_v2_people_count_thirty_plus()
{
	$rows = array();
	for ($i = 1; $i <= PG_DASHBOARD_V2_PEOPLE_READ; $i++) {
		$rows[] = dashboard_v2_people_row($i, 1000 + $i, 'online');
	}

	$out = dashboard_v2_people_pick($rows);

	pg_assert_same(30, PG_DASHBOARD_V2_PEOPLE_READ, 'thirty read');
	pg_assert_same(lang(array('string' => '{var:1} online', 'vars' => '30+')), $out['count'], 'all thirty seen lately');
}

function test_dashboard_v2_people_chat()
{
	$out = dashboard_v2_people_pick(array(
		dashboard_v2_people_row(7, 900, 'online', true),
		dashboard_v2_people_row(8, 800, 'online', false),
	));

	pg_assert_same(7, $out['rows'][0]['chat'], 'the user id');
	pg_assert_same(0, $out['rows'][1]['chat'], 'a pair that may not talk');
}

// The one read: only while the part is on, the old widget's rule, the
// reader left out, never signed in skipped, thirty at most.
function test_dashboard_v2_people_read_and_gate()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/engagement.php');

	pg_assert_contains("user.user_role >= '\" . e((int) \$user['role']) . \"'", $source, 'nobody above the reader');
	pg_assert_contains('user.user_online_timestamp > 0', $source, 'signed in once');
	pg_assert_contains("user.user_id != '\" . e((int) \$user['id']) . \"'", $source, 'the reader left out');
	pg_assert_contains('ORDER BY user.user_online_timestamp DESC LIMIT " . PG_DASHBOARD_V2_PEOPLE_READ', $source, 'thirty newest');
	pg_assert_contains("if (!empty(\$parts['people']))", $source, 'read only while the part is on');
	pg_assert_false(strpos($source, 'email') !== false, 'no e-mail address is read');
}
