<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page's address, folder, search engine fields and styles as a
 * Workspace proposal changes them (includes/workspace/change_page.php): the
 * fields in the page kind of ws_change_types(), the address cleaned as the
 * page screen cleans a name, the folder move held to the external API's
 * rule (access kept or narrowed), and who may open the page as the card
 * says it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_page.php');

// Every field this file writes is a field of the page kind, with the column
// the page screen writes it to.
function test_workspace_change_page_fields_are_in_the_page_kind()
{
	$fields = pg_test_ws_change_types()['page']['fields'] ?? array();
	$columns = array(
		'address'       => 'page_name',
		'folder_id'     => '__page_folder',
		'nofollow'      => 'nofollow',
		'canonical_url' => 'canonical_url',
		'noarchive'     => 'noarchive',
		'max_snippet'   => 'max_snippet',
		'style'         => 'page_style',
		'mobile_style'  => 'mobile_style_id',
		'share_image'   => '__share_image',
	);

	pg_assert_same(array_keys($columns), ws_page_reach_names(), 'the fields of change_page.php');

	foreach ($columns as $name => $column) {
		pg_assert_same($column, $fields[$name][3] ?? null, 'page.' . $name);
	}

	pg_assert_same('page_address', $fields['address'][0] ?? null, 'the address is cleaned as a page name');
	pg_assert_same(100, $fields['address'][1] ?? null, 'the address fits page.page_name');
	pg_assert_same(array(-1, 10000, 0, true), $fields['max_snippet'][1] ?? null, 'the snippet length: -1 to the screen\'s limit, or empty');
}

// The address as the page screen saves a name.
function test_workspace_change_page_address_is_cleaned()
{
	pg_assert_same('about_us', ws_page_reach_address_value(' /about us '), 'leading slash and space');
	pg_assert_same('a/__/b', ws_page_reach_address_value('a/../b'), 'a parent part');
	pg_assert_same('q_a_', ws_page_reach_address_value('q&a?'), 'characters an address cannot carry');
	pg_assert_same('', ws_page_reach_address_value('/'), 'nothing left: refused by the check');
	pg_assert_same(null, ws_page_reach_address_value(array('x')), 'a list');
	pg_assert_same(null, ws_page_reach_address_value(true), 'a switch');
	pg_assert_same('about_us', ws_change_value(array('page_address', 100, 'Address', 'page_name'), 'about us'), 'through ws_change_value()');
}

// A move keeps or narrows who may open the page, as the API's page update.
function test_workspace_change_page_move_never_widens_access()
{
	pg_assert_same('', ws_page_reach_access_widens('public', 'public', null, null), 'public to public');
	pg_assert_same('', ws_page_reach_access_widens('public', 'private', null, array(7 => '9999-12-31')), 'public to private');
	pg_assert_same('type', ws_page_reach_access_widens('private', 'public', array(7 => '9999-12-31'), null), 'private to public');
	pg_assert_same('type', ws_page_reach_access_widens('membership', 'registration', array(), null), 'membership to registration');
	pg_assert_same('', ws_page_reach_access_widens('private', 'private', array(7 => '9999-12-31', 8 => '9999-12-31'), array(7 => '9999-12-31')), 'a shorter reader list');
	pg_assert_same('viewers', ws_page_reach_access_widens('private', 'private', array(7 => '9999-12-31'), array(7 => '9999-12-31', 8 => '9999-12-31')), 'a reader more');
	pg_assert_same('viewers', ws_page_reach_access_widens('private', 'private', array(7 => '2027-01-01'), array(7 => '9999-12-31')), 'a reader for longer');
	pg_assert_same('type', ws_page_reach_access_widens('private', 'no such type', array(), null), 'an unknown type counts as open');
}

// The card names who may open the page after the move.
function test_workspace_change_page_access_text()
{
	foreach (array('public', 'guest', 'registration', 'membership', 'private') as $type) {
		pg_assert_true(ws_page_reach_access_text($type) !== '', $type . ' is said');
	}

	pg_assert_same('', ws_page_reach_access_text('nothing'), 'an unknown type is not guessed');
}

// The address and the folder are tier 3 (visitors' links and who may open
// the page); the search engine fields and the styles tier 2.
function test_workspace_change_page_tiers()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');

	$types = pg_test_ws_change_types();

	pg_assert_same(3, ws_change_tier('page', 'update', array('address'), $types), 'address');
	pg_assert_same(3, ws_change_tier('page', 'update', array('title', 'folder_id'), $types), 'folder');

	foreach (array('nofollow', 'canonical_url', 'noarchive', 'max_snippet', 'style', 'mobile_style', 'share_image', 'title') as $name) {
		pg_assert_same(2, ws_change_tier('page', 'update', array($name), $types), $name);
	}
}

// An assistant's job reads the same tiers: a box set to apply page
// information still asks before a page's address or folder changes.
function test_workspace_change_page_tiers_for_a_job()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');

	$types = pg_test_ws_change_types();

	pg_assert_same(3, ws_assist_change_tier('page', 'update', array('address'), $types), 'address for a job');
	pg_assert_same(3, ws_assist_change_tier('page', 'update', array('title', 'folder_id'), $types), 'folder for a job');

	foreach (array('nofollow', 'canonical_url', 'noarchive', 'max_snippet', 'style', 'mobile_style', 'share_image', 'title') as $name) {
		pg_assert_same(2, ws_assist_change_tier('page', 'update', array($name), $types), $name . ' for a job');
	}
}
