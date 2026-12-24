<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an application may reach, area by area (api_app_reach()):
 * nothing granted, one read, a mixed area, a row that moves money, every
 * permission, a permission name no longer known, a sign-in application and
 * a team device; and for the tiles, the counts line, the details and the
 * legend the Application Access list draws from it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

// A small set of rows: a store of four (one without a read, one whose write
// moves money), accounting whose read moves money, a row that only reads.
function api_app_reach_test_groups()
{
	return array(
		'products'  => array('read' => 'products:read', 'write' => 'products:write'),
		'inventory' => array('read' => '', 'write' => 'inventory:write'),
		'orders'    => array('read' => 'orders:read', 'write' => 'orders:write'),
		'gift_cards' => array('read' => 'gift_cards:read', 'write' => 'gift_cards:write'),
		'pages'     => array('read' => 'pages:read', 'write' => 'pages:write'),
		'erp_cash'  => array('read' => 'erp_cash:read', 'write' => 'erp_cash:write'),
		'meta'      => array('read' => 'meta:read', 'write' => '')
	);
}

function api_app_reach_test_of($granted)
{
	return api_app_reach($granted, api_app_reach_test_groups(), array('gift_cards:write', 'erp_cash:read'));
}

function test_api_app_reach_of_nothing()
{
	$reach = api_app_reach_test_of(array());

	pg_assert_same(array('store', 'storefront', 'content', 'design', 'workspace', 'accounting', 'site'), array_keys($reach['areas']), 'the seven areas in the order of the picker');
	pg_assert_same(array('level' => '', 'money' => false, 'on' => 0, 'total' => 4), $reach['areas']['store'], 'nothing in the store');
	pg_assert_same(array('level' => '', 'money' => false, 'on' => 0, 'total' => 0), $reach['areas']['design'], 'an area this site has no row of');
	pg_assert_same(0, $reach['permissions'], 'no permission');
	pg_assert_same(0, $reach['writes'], 'no write');
	pg_assert_same($reach, api_app_reach_test_of(null), 'a list that could not be read is nothing');
}

function test_api_app_reach_of_one_read()
{
	$reach = api_app_reach_test_of(array('products:read'));

	pg_assert_same(array('level' => 'read', 'money' => false, 'on' => 1, 'total' => 4), $reach['areas']['store'], 'the store is read');
	pg_assert_same('', $reach['areas']['content']['level'], 'the other areas stay closed');
	pg_assert_same(array(1, 0), array($reach['permissions'], $reach['writes']), 'one permission, no write');
}

function test_api_app_reach_of_a_mixed_area_is_its_highest_row()
{
	$reach = api_app_reach_test_of(array('products:read', 'products:write', 'orders:read', 'pages:read', 'meta:read'));

	pg_assert_same(array('level' => 'write', 'money' => false, 'on' => 2, 'total' => 4), $reach['areas']['store'], 'one row writes, so the area does');
	pg_assert_same('read', $reach['areas']['content']['level'], 'pages are read');
	pg_assert_same('read', $reach['areas']['site']['level'], 'a row that only reads');
	pg_assert_same(array(4, 1), array($reach['permissions'], $reach['writes']), 'a row counts once, written or read');
	pg_assert_same('write', api_app_reach_test_of(array('inventory:write', 'products:read'))['areas']['store']['level'], 'a row with no read of its own');
}

function test_api_app_reach_marks_the_rows_that_move_money()
{
	pg_assert_same(false, api_app_reach_test_of(array('gift_cards:read'))['areas']['store']['money'], 'only its write moves money');
	pg_assert_same(true, api_app_reach_test_of(array('gift_cards:write'))['areas']['store']['money'], 'the write does');
	pg_assert_same(array('level' => 'read', 'money' => true, 'on' => 1, 'total' => 1), api_app_reach_test_of(array('erp_cash:read'))['areas']['accounting'], 'a read that moves money');
	pg_assert_same(true, api_app_reach_test_of(array('erp_cash:write'))['areas']['accounting']['money'], 'a write holds the read');
	pg_assert_same(false, api_app_reach_test_of(array('gift_cards:write'))['areas']['content']['money'], 'the mark stays in its area');
}

function test_api_app_reach_of_every_permission()
{
	$groups = api_scope_groups() + erp_scope_groups();
	$granted = array();
	$writes = 0;

	foreach ($groups as $group) {
		foreach (array('read', 'write') as $level) {
			if ($group[$level] !== '') { $granted[] = $group[$level]; }
		}

		$writes += ($group['write'] !== '') ? 1 : 0;
	}

	$reach = api_app_reach($granted, $groups, api_app_money_scopes(api_schema()));

	pg_assert_same(count($groups), $reach['permissions'], 'every row');
	pg_assert_same($writes, $reach['writes'], 'every row that has a write');
	pg_assert_same(count($groups), array_sum(array_column($reach['areas'], 'total')), 'every row sits in one area');

	foreach ($reach['areas'] as $key => $area) {
		pg_assert_same($area['total'], $area['on'], $key . ' is whole');
	}

	pg_assert_same(true, $reach['areas']['store']['money'], 'the store has a row that moves money');
}

function test_api_app_reach_leaves_out_a_name_no_longer_known()
{
	pg_assert_same(api_app_reach_test_of(array('products:read')), api_app_reach_test_of(array('gone:write', 'products:read', 'gone:read')), 'a permission no row has');
	pg_assert_same(api_app_reach_test_of(array()), api_app_reach_test_of(array('')), 'an empty name never matches a row without that level');
}

function test_api_app_reach_tiles_say_the_areas_in_words()
{
	$reach = api_app_reach_test_of(array('products:read', 'gift_cards:write', 'pages:read', 'erp_cash:read'));
	$html = api_app_reach_html($reach);

	pg_assert_same(4, substr_count($html, '<span class="pg-area-tile'), 'a tile an area the site has rows of, no tile for the others');
	pg_assert_same(1, substr_count($html, '<button'), 'the tiles are one stop');
	pg_assert_contains('no-popover', $html, 'its details have a binding of their own');
	pg_assert_contains('pg-area-tile is-write has-money"><i class="bi bi-bag"', $html, 'the store writes and moves money');
	pg_assert_contains('pg-area-tile is-read"><i class="bi bi-file-earmark-text"', $html, 'the content is read');
	pg_assert_contains('pg-area-tile is-read has-money"><i class="bi bi-calculator"', $html, 'accounting is read and moves money');
	pg_assert_contains('pg-area-tile"><i class="bi bi-globe2"', $html, 'the site is closed');
	pg_assert_true(strpos($html, 'Gift Cards') === false, 'no permission name');
	pg_assert_contains('<template>', $html, 'the details wait outside the text of the row, which the search reads');
}

function test_api_app_reach_words_of_an_area()
{
	pg_assert_same('Store: no permission', api_app_reach_words('Store', array('level' => '', 'money' => false)));
	pg_assert_same('Store: reads', api_app_reach_words('Store', array('level' => 'read', 'money' => false)));
	pg_assert_same('Store: writes', api_app_reach_words('Store', array('level' => 'write', 'money' => false)));
	pg_assert_same('Store: reads, moves money', api_app_reach_words('Store', array('level' => 'read', 'money' => true)));
	pg_assert_same('Store: writes, moves money', api_app_reach_words('Store', array('level' => 'write', 'money' => true)));
}

function test_api_app_reach_counts_line()
{
	pg_assert_same('No permission yet', api_app_reach_count_text(array('permissions' => 0, 'writes' => 0)));
	pg_assert_same('3 permissions', api_app_reach_count_text(array('permissions' => 3, 'writes' => 0)), 'no "0 write"');
	pg_assert_same('1 permission', api_app_reach_count_text(array('permissions' => 1, 'writes' => 0)), 'one');
	pg_assert_same('3 permissions · 1 write', api_app_reach_count_text(array('permissions' => 3, 'writes' => 1)));
}

function test_api_app_reach_details_say_at_most_for_an_application_people_sign_in_to()
{
	$reach = api_app_reach_test_of(array('orders:write'));

	foreach (array('server' => 'What it may do', 'oauth' => 'What it may ask for at most', 'device' => 'What it may ask for at most') as $kind => $title) {
		pg_assert_contains($title, api_app_reach_details_html($reach, $kind), $kind);
	}

	pg_assert_same(4, substr_count(api_app_reach_details_html($reach), '<li'), 'a line an area the site has');
}

function test_api_app_reach_legend_says_the_four_states()
{
	$html = api_app_reach_legend_html();

	foreach (array('No permission', 'Reads', 'Writes', 'Moves money') as $word) {
		pg_assert_contains($word, $html, $word);
	}
}

// The groups and the scopes that move money are worked out once for the
// screen, never for each application.
function test_api_settings_list_draws_the_tiles_once_worked_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');
	$start = strpos($source, 'foreach ($apps as $app) {', strpos($source, "\$app_rows = '';"));
	$loop = substr($source, $start, strpos($source, "if (\$app_rows === '')") - $start);

	pg_assert_contains('api_app_reach(', $loop, 'each row reads the function');
	pg_assert_true(strpos($loop, 'api_scope_groups()') === false, 'the groups come from before the loop');
	pg_assert_true(strpos($loop, 'api_app_permission_money_scopes()') === false, 'so do the money scopes');
	pg_assert_true(strpos($loop, 'role="button"') === false, 'a row holds two controls, so it is none itself');
}
