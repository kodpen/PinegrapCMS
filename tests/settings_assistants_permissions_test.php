<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - Site Settings > Assistants and agents, the row "Permissions"
 * (includes/workspace/assistants_permissions.php): the level of each area
 * from the scopes, the standing permissions and the Site keeper's duties,
 * the lines and their words, five lines before "Show all N".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

if (!defined('PATH')) {
	define('PATH', '/');
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permissions.php');

// Workspace and Tasks are rows of the picker once their tables are there.
function settings_assistants_permissions_test_reach($scopes, $kinds = array())
{
	return ws_assistants_permissions_reach($scopes, $kinds, array(
		'workspace' => array('label' => 'Workspace', 'read' => 'workspace:read', 'write' => 'workspace:write'),
		'tasks'     => array('label' => 'Tasks', 'read' => 'tasks:read', 'write' => 'tasks:write'),
	) + api_scope_groups());
}

function settings_assistants_permissions_test_list($keys)
{
	return array_map(function ($key) {
		return array('key' => $key, 'face' => '<i class="face"></i>', 'name' => 'Name ' . $key, 'handle' => 'h-' . $key, 'drawer' => 'pgset-ws-' . $key);
	}, $keys);
}

function settings_assistants_permissions_test_facts($more = array())
{
	return $more + array('own' => array('ai' => 1, 'claude' => 2), 'apps' => array(), 'leaves' => array(), 'wide' => array(), 'groups' => api_scope_groups());
}

function test_settings_assistants_permissions_levels()
{
	$reach = settings_assistants_permissions_test_reach(array('products:write', 'pages:read', 'tasks:read', 'workspace:write'), array('product'));

	pg_assert_same(array('store', 'storefront', 'content', 'design', 'workspace', 'accounting', 'site'), array_keys($reach['areas']), 'the areas of Application Access in its order');
	pg_assert_same(array('alone', 'off', 'read', 'off', 'propose', 'off', 'off'), array_values($reach['areas']), 'the highest level of each area');
	pg_assert_same(array(4, 1), array($reach['permissions'], $reach['alone']), 'the count and what it does without asking');

	$none = settings_assistants_permissions_test_reach(array(), array('product', 'offer'));
	pg_assert_same(array('off'), array_values(array_unique($none['areas'])), 'a standing permission gives nothing without the scope');
	pg_assert_same(array(0, 0), array($none['permissions'], $none['alone']), 'nor is it counted');
	pg_assert_same('read', settings_assistants_permissions_test_reach(array('products:read'), array('product'))['areas']['store'], 'nor with reading alone');
	pg_assert_same(2, settings_assistants_permissions_test_reach(array('products:write', 'offers:write'), array('product', 'offer', 'offer'))['alone'], 'a kind counts once');
}

function test_settings_assistants_permissions_every_standing_kind_has_a_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

	foreach (array_keys(ws_change_standing_kinds()) as $kind) {
		pg_assert_true(isset(api_scope_groups()[$kind . 's']), $kind . ' has a row in the permission picker');
	}
}

function test_settings_assistants_permissions_every_duty_area_has_a_row()
{
	pg_assert_same(array_keys(ws_assist_area_rows()), array_keys(ws_assistants_permissions_duty_rows()), 'each area of a duty');

	foreach (ws_assistants_permissions_duty_rows() as $area => $row) {
		pg_assert_true(isset(api_app_permission_area_keys()[$row]), $area . ' names a row whose area is known');
	}
}

function test_settings_assistants_permissions_duties()
{
	$duties = array(
		array('can' => true, 'areas' => array('page_text' => 'apply', 'comments' => 'propose', 'products' => 'read'), 'reads' => array('invoice')),
		array('can' => true, 'areas' => array('page_info' => 'read', 'redirects' => 'propose', 'files' => 'off'), 'reads' => array()),
		array('can' => false, 'areas' => array('page_design' => 'apply'), 'reads' => array('order')),
	);
	$told = ws_assistants_permissions_duties($duties, true, 'ws_ai_type_scope');

	pg_assert_same(array('store' => 'read', 'storefront' => 'off', 'content' => 'alone', 'design' => 'off', 'workspace' => 'off', 'accounting' => 'read', 'site' => 'propose'), $told['areas'], 'the highest level of any duty it can do');
	pg_assert_same(array(2, 1), array($told['duties'], $told['alone']), 'a duty it cannot do is not counted');

	$asks = ws_assistants_permissions_duties($duties, false, 'ws_ai_type_scope');
	pg_assert_same(array('propose', 0), array($asks['areas']['content'], $asks['alone']), 'it proposes while it does not act alone');
	pg_assert_same('Paused · 2 duties', ws_assistants_permissions_duties_text($asks, true), 'the line of a paused keeper');
	pg_assert_same('1 duty · 1 job without asking', ws_assistants_permissions_duties_text(array('duties' => 1, 'alone' => 1), false), 'one duty');
}

function test_settings_assistants_permissions_words()
{
	pg_assert_same('No permission yet', ws_assistants_permissions_count_text(array('permissions' => 0, 'alone' => 0)));
	pg_assert_same('1 permission', ws_assistants_permissions_count_text(array('permissions' => 1, 'alone' => 0)));
	pg_assert_same('31 permissions · 2 jobs without asking', ws_assistants_permissions_count_text(array('permissions' => 31, 'alone' => 2)));

	$html = ws_assistants_permissions_tiles_html(array('store' => 'alone', 'site' => 'read'), '<3>');
	pg_assert_same(7, preg_match_all('/class="pg-area-tile[" ]/', $html), 'seven tiles');
	pg_assert_contains('role="img" aria-label="Store: Does without asking; Storefront: Off;', $html, 'the picture says every level');
	pg_assert_contains('pg-area-tile is-write has-money" title="Store: Does without asking"', $html, 'the dot');
	pg_assert_contains('pg-area-tile is-outline"', $html, 'reads is an outline');
	pg_assert_contains('&lt;3&gt;', $html, 'the count is escaped');
	pg_assert_false(strpos($html, '<button') !== false, 'the tiles take no click');
}

function test_settings_assistants_permissions_rows()
{
	$agents = array(
		array('id' => 5, 'kind' => 'app', 'app_id' => 9, 'handle' => 'h-agent-5'),
		array('id' => 6, 'kind' => 'model', 'app_id' => 8, 'handle' => 'h-agent-6'),
	);
	$rows = array_column(ws_assistants_permissions_rows(settings_assistants_permissions_test_list(array('ai', 'claude', 'agent-5', 'agent-6', 'mcp-3')), $agents, settings_assistants_permissions_test_facts(array(
		'apps'   => array(1 => array('scopes' => array('offers:write'), 'active' => true), 9 => array('scopes' => array('products:write'), 'active' => true), 8 => array('scopes' => array('products:write'), 'active' => false)),
		'leaves' => array('ai' => array('offer'), 'agent:5' => array('product'), 'model:6' => array('product')),
		'wide'   => array('agent-5', 'agent-6'),
	))), null, 'key');

	pg_assert_same(array('ai', 'claude', 'agent-5', 'agent-6', 'mcp-3'), array_keys($rows), 'the list\'s order');
	pg_assert_same(array('alone', 'off', 'alone', 'off', 'off'), array_column(array_column($rows, 'areas'), 'store'), 'each from its own application and its own standing permission');
	pg_assert_same('', $rows['ai']['note']);
	pg_assert_same('', $rows['claude']['note'], 'no application: the count says it');
	pg_assert_contains('works when nobody asks', $rows['agent-5']['note'], 'a key that works by itself');
	pg_assert_contains('is not active', $rows['agent-6']['note'], 'an application that does not work');
	pg_assert_contains('its own server', $rows['mcp-3']['note']);
	pg_assert_same('pgset-ws-permission-agent-5', $rows['agent-5']['drawer'], 'Edit opens its permission window');
	pg_assert_same(array(true, false, true, true, false), array_column($rows, 'window'), 'a window where there is an application');
	pg_assert_same(array('pgset-ws-claude', 'pgset-ws-mcp-3'), array($rows['claude']['drawer'], $rows['mcp-3']['drawer']), 'else Edit opens the list\'s drawer');

	$reads = ws_assistants_permissions_rows(settings_assistants_permissions_test_list(array('claude')), array(), settings_assistants_permissions_test_facts(array(
		'apps' => array(2 => array('scopes' => array('pages:read'), 'active' => true)), 'wide' => array('claude'))));
	pg_assert_same('', $reads[0]['note'], 'a key that only reads changes nothing');
}

function test_settings_assistants_permissions_card()
{
	$rows = ws_assistants_permissions_rows(settings_assistants_permissions_test_list(array('ai', 'mcp-1', 'mcp-2', 'mcp-3', 'mcp-4', 'mcp-5')), array(), settings_assistants_permissions_test_facts());
	$keeper = array('key' => 'keeper', 'face' => '', 'name' => 'Site keeper', 'handle' => '', 'areas' => array('content' => 'alone'), 'count' => '1 duty', 'note' => '', 'link' => 'site_keeper.php', 'label' => 'Open the Site keeper');
	$html = ws_assistants_permissions_card_html($rows, array('keeper' => $keeper, 'people' => '<p>people</p>', 'bulk' => '<p>bulk</p>'), $all);

	pg_assert_same(6, substr_count($html, 'data-ws-permission-row'), 'five lines and the keeper');
	pg_assert_same(7, substr_count($all, 'data-ws-permission-row'), 'every line in the drawer');
	pg_assert_contains('data-ws-permission-row="keeper"', substr($html, strrpos($html, 'data-ws-permission-row')), 'the keeper last');
	pg_assert_contains('Show all 7<', $html, 'Show all says how many');
	pg_assert_same(1, substr_count($html . $all, 'pg-area-legend'), 'one legend');
	pg_assert_contains('aria-label="Edit: @h-ai"', $html, 'each button names its assistant');
	pg_assert_contains('href="site_keeper.php"', $html);
	pg_assert_contains('<p>people</p><p>bulk</p>', $html, 'the lines under the list');
	pg_assert_false(strpos($html, '<input') !== false, 'nothing is set here');

	ws_assistants_permissions_card_html(array_slice($rows, 0, 5), array('keeper' => $keeper, 'people' => '', 'bulk' => ''), $all);
	pg_assert_same('', $all, 'no drawer while all fit');

	pg_assert_same('Every change is asked first', ws_assistants_fold_permissions($rows, null)['line']);
	pg_assert_same('1 of them does something without asking', ws_assistants_fold_permissions($rows, $keeper)['line']);
}

function test_settings_assistants_permissions_reads_once()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permissions.php');

	pg_assert_same(1, substr_count($source, 'db_items('), 'the applications in one query');
	pg_assert_contains('ws_site_keeper_offered()', $source, 'the keeper asks whether it is offered');
}
