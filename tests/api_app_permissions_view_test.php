<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the permission picker of Application Access: every scope group,
 * the core's and the modules', has its area, icon and line; the bulk rule
 * (api_app_bulk_choice()) and an area's level (api_app_area_choice()) on rows
 * with read alone, write alone and both, and the money count; the script's
 * twins against the PHP; what a save stores, for old applications too; the
 * picker's markup.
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

if (!function_exists('lang')) {
	function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
}

if (!function_exists('h')) {
	function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_site_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

// Every scope group a site can show: the core's and every module's.
function api_app_permissions_test_groups()
{
	return api_scope_groups() + erp_scope_groups() + ws_scope_groups() + translate_scope_groups();
}

// Three rows: read alone, write alone, both.
function api_app_permissions_test_shapes()
{
	return array(
		'seo'       => array('read' => 'seo:read', 'write' => ''),
		'inventory' => array('read' => '', 'write' => 'inventory:write'),
		'orders'    => array('read' => 'orders:read', 'write' => 'orders:write')
	);
}

function test_every_scope_group_has_its_area_icon_and_line()
{
	$areas = api_app_permission_areas();
	$known = api_app_permission_area_keys();

	pg_assert_same(array('store', 'storefront', 'content', 'design', 'workspace', 'accounting', 'site'), array_keys($areas), 'the areas and their order');

	foreach ($areas as $key => $area) {
		pg_assert_true($area[0] !== '' && strpos($area[1], 'bi-') === 0 && $area[2] !== '', $key . ': title, icon and tone');
		pg_assert_true($area[3] !== '', $key . ': a line of what it covers');
	}

	foreach (api_app_permissions_test_groups() as $key => $group) {
		pg_assert_true(isset($known[$key]), $key . ': named in api_app_permission_area_keys()');
		pg_assert_true(isset($areas[api_app_permission_area($key, $group)]), $key . ': a known area');

		$text = api_settings_group_text($key, $group);
		pg_assert_true(is_string($text[0]) && $text[0] !== '', $key . ': a name');
		pg_assert_true(is_string($text[1]) && $text[1] !== '', $key . ': a line');
		pg_assert_same(0, strpos($text[2], 'bi-'), $key . ': an icon');
	}

	foreach (array_keys($known) as $key) {
		pg_assert_true(isset($areas[$known[$key]]), $key . ': its area exists');
	}

	pg_assert_same('accounting', api_app_permission_area('erp_cash', array()));
	pg_assert_same('site', api_app_permission_area('unknown_module', array()), 'an unknown group sits under Site');
	pg_assert_same('store', api_app_permission_area('unknown_module', array('area' => 'store')), 'a module may name its area');
	pg_assert_same('site', api_app_permission_area('unknown_module', array('area' => 'orders')), 'a group\'s key is no area');
	pg_assert_same('content', api_app_permission_area('campaigns_sms', array('read' => '', 'write' => 'campaigns:sms')), 'a scope named after a group sits beside it');
}

function test_api_app_bulk_choice_on_read_alone_write_alone_and_both()
{
	$groups = api_app_permissions_test_shapes();

	pg_assert_same(array('seo' => '', 'inventory' => '', 'orders' => ''), api_app_bulk_choice($groups, 'none'), 'None');
	pg_assert_same(array('seo' => 'read', 'inventory' => '', 'orders' => 'read'), api_app_bulk_choice($groups, 'read'), 'All read: nothing on a write-only row');
	pg_assert_same(array('seo' => 'read', 'inventory' => 'write', 'orders' => 'write'), api_app_bulk_choice($groups, 'write'), 'All write: a read-only row stops at Read');
	pg_assert_same(array('seo' => '', 'inventory' => '', 'orders' => ''), api_app_bulk_choice($groups, 'other'), 'an unknown button chooses nothing');
}

// The states an area's rail is tested in: choices => where it stands.
function api_app_permissions_test_area_states()
{
	return array(
		array(array(), ''),
		array(array('seo' => '', 'inventory' => '', 'orders' => ''), ''),
		array(array('seo' => 'read', 'inventory' => '', 'orders' => 'read'), 'read'),
		array(array('seo' => 'read', 'inventory' => 'write', 'orders' => 'write'), 'write'),
		array(array('seo' => 'read', 'inventory' => '', 'orders' => ''), 'custom'),
		array(array('seo' => 'read', 'inventory' => 'write', 'orders' => 'read'), 'custom'),
		array(array('seo' => '', 'inventory' => 'write', 'orders' => 'write'), 'custom')
	);
}

function test_api_app_area_choice()
{
	$groups = api_app_permissions_test_shapes();

	foreach (api_app_permissions_test_area_states() as $state) {
		pg_assert_same($state[1], api_app_area_choice($groups, $state[0]), json_encode($state[0]));
	}

	pg_assert_same('read', api_app_area_choice(array('seo' => $groups['seo']), array('seo' => 'read')), 'rows that only read stand at Read, the last stop they have');
	pg_assert_same('write', api_app_area_choice(array('inventory' => $groups['inventory']), array('inventory' => 'write')), 'rows that only write');

	// Moving an area's rail and reading it back agree, area by area.
	$areas = array();

	foreach (api_app_permissions_test_groups() as $key => $group) {
		$areas[api_app_permission_area($key, $group)][$key] = $group;
	}

	foreach ($areas as $area => $rows) {
		$has = array_filter(array_column($rows, 'write')) !== array();
		pg_assert_same('', api_app_area_choice($rows, api_app_bulk_choice($rows, 'none')), $area . ' at None');
		pg_assert_same($has ? 'write' : 'read', api_app_area_choice($rows, api_app_bulk_choice($rows, 'write')), $area . ' at its last stop');
	}
}

// How the screen turned the posted rows into scopes before the rails.
function api_app_permissions_test_old_save($groups, $posted)
{
	$scopes = array();

	foreach ($groups as $key => $group) {
		$choice = isset($posted[$key]) ? $posted[$key] : '';

		if ($choice === 'read' && $group['read'] !== '') {
			$scopes[] = $group['read'];
		} elseif ($choice === 'write' && $group['write'] !== '') {
			$scopes[] = $group['write'];
		}
	}

	return api_scopes_normalise($scopes);
}

// The same picks store the same permissions as before the rails, and an
// application made before them is opened and saved with nothing moved.
function test_the_same_picks_store_the_same_permissions()
{
	$groups = api_scope_groups();
	$picks = array(api_app_bulk_choice($groups, 'none'), api_app_bulk_choice($groups, 'read'), api_app_bulk_choice($groups, 'write'));

	$mixed = array();

	foreach (array_keys($groups) as $index => $key) {
		$picks[] = array($key => 'read');
		$picks[] = array($key => 'write');
		$mixed[$key] = array('', 'read', 'write')[$index % 3];
	}

	$picks[] = $mixed;
	$picks[] = array('orders' => 'manage', 'seo' => 'write', 'gone' => 'read', 'pages' => array('write'));

	foreach ($picks as $pick) {
		$stored = api_app_permissions_test_old_save($groups, $pick);
		pg_assert_same($stored, api_app_posted_scopes($groups, $pick), 'stored as before: ' . json_encode($pick));

		// Opened: the row each stored scope puts its rail on; saved as it stands.
		$opened = array();

		foreach ($groups as $key => $group) {
			$opened[$key] = api_app_reach_choice($stored, $group);
		}

		pg_assert_same($stored, api_app_posted_scopes($groups, $opened), 'opened and saved: nothing moves');
	}

	pg_assert_same(array(), api_app_posted_scopes($groups, null), 'nothing posted');
	pg_assert_same(array(), api_app_posted_scopes($groups, 'orders'), 'a text in place of the rows');
}

function test_api_app_bulk_money_count()
{
	$money = array('seo' => '', 'inventory' => 'write', 'orders' => 'read');

	pg_assert_same(2, api_app_bulk_money_count(array('seo' => 'read', 'inventory' => 'write', 'orders' => 'write'), $money));
	pg_assert_same(1, api_app_bulk_money_count(array('seo' => 'read', 'inventory' => '', 'orders' => 'read'), $money), 'a read that moves money counts');
	pg_assert_same(0, api_app_bulk_money_count(array('seo' => 'read', 'inventory' => '', 'orders' => ''), $money));

	pg_assert_same('write', api_app_permission_money(array('read' => 'orders:read', 'write' => 'orders:write'), array('orders:write')));
	pg_assert_same('read', api_app_permission_money(array('read' => 'gift_cards:read', 'write' => 'gift_cards:write'), array('gift_cards:read')));
	pg_assert_same('', api_app_permission_money(array('read' => 'seo:read', 'write' => ''), array('orders:write')));
}

// The script's bulkChoice(), areaChoice() and moneyCount() answer as the PHP does.
function test_the_script_twin_matches_the_php()
{
	$out = array();
	$status = 1;

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$groups = api_app_permissions_test_shapes() + array('both_off' => array('read' => '', 'write' => ''), 'handed' => array('read' => '', 'write' => 'a:b', 'by_hand' => true));
	$money = array('seo' => '', 'inventory' => 'write', 'orders' => 'read', 'both_off' => '', 'handed' => '');
	$shape = array();

	foreach ($groups as $key => $group) {
		$shape[$key] = array('read' => $group['read'] !== '', 'write' => $group['write'] !== '', 'by_hand' => !empty($group['by_hand']));
	}

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/api_app_access.js');
	$code = $script . "\nvar shape = " . json_encode($shape) . ";\nvar money = " . json_encode($money) . ";\nvar states = " . json_encode(array_map(function ($state) { return (object) $state[0]; }, api_app_permissions_test_area_states())) . ";\nvar out = {};\n"
		. "['none', 'read', 'write', 'other'].forEach(function (w) { var c = globalThis.pgAppAccess.bulkChoice(shape, w); out[w] = {choices: c, money: globalThis.pgAppAccess.moneyCount(c, money)}; });\n"
		. "out.areas = states.map(function (choices) { return globalThis.pgAppAccess.areaChoice(shape, choices); });\n"
		. "console.log(JSON.stringify(out));";

	$file = @tempnam(sys_get_temp_dir(), 'pgappaccess');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $code);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the script runs in Node: ' . implode("\n", array_slice($out, 0, 8)));

	$script_answers = json_decode(implode("\n", $out), true);

	foreach (api_app_permissions_test_area_states() as $index => $state) {
		pg_assert_same(api_app_area_choice($groups, $state[0]), $script_answers['areas'][$index], 'the area stands where the PHP says: ' . json_encode($state[0]));
	}

	foreach (array('none', 'read', 'write', 'other') as $which) {
		$choices = api_app_bulk_choice($groups, $which);
		pg_assert_same($choices, $script_answers[$which]['choices'], $which . ': the same choices');
		pg_assert_same(api_app_bulk_money_count($choices, $money), $script_answers[$which]['money'], $which . ': the same money count');
	}
}

// The picker: one section per area in use, its rail first and its rows shut;
// each row with its icon, line and a rail offering only the levels the row
// has; the posted names stay scope[group]; money rows carry the pill.
function test_the_picker_markup()
{
	$groups = api_app_permissions_test_shapes();
	$html = api_app_permission_picker_html($groups, 'scope', 'n_scope', array('orders:write'));

	pg_assert_same(2, substr_count($html, 'class="api-pick-area"'), 'store and site only');
	pg_assert_contains('data-area="store"', $html);
	pg_assert_contains('data-area="site"', $html);
	pg_assert_false(strpos($html, 'data-area="design"') !== false, 'an empty area is left out');

	pg_assert_contains('name="scope[orders]" value="write" id="n_scope_orders_write"', $html);
	pg_assert_contains('name="scope[orders]" value="read" id="n_scope_orders_read"', $html);
	pg_assert_false(strpos($html, 'n_scope_seo_write') !== false, 'a read-only row offers no write');
	pg_assert_false(strpos($html, 'n_scope_inventory_read') !== false, 'a write-only row offers no read');
	pg_assert_same(1, substr_count($html, 'class="pg-reach-gap"'), 'and keeps the Read column empty, so Write stands under its head');
	pg_assert_same(5, substr_count($html, ' value="" checked'), 'three rows and two areas start at None');

	pg_assert_same(1, substr_count($html, 'data-money="write"'), 'one money row');
	pg_assert_contains('<span data-perm-name>Orders</span> <small class="pg-pill pg-tone-amber api-pick-money">Moves money</small>', $html, 'its pill');

	foreach (array('none', 'read', 'write') as $which) {
		pg_assert_same(1, substr_count($html, 'data-bulk="' . $which . '"'), $which . ': in the bar alone');
	}

	pg_assert_false(strpos($html, 'data-bulk="all"') !== false, 'All did what All write does');
	pg_assert_contains('data-pick-search', $html);
	pg_assert_contains('What this application can do', $html);
	pg_assert_false(strpos($html, 'btn btn-') !== false, 'no old button');
	pg_assert_false(strpos($html, ' name="search') !== false, 'the search box is never posted');
}

// An area's rail is a radio group of its own that no form posts, described
// by its "Custom" line; its chevron says what it opens.
function test_an_area_rail_is_named_and_never_posted()
{
	$html = api_app_permission_picker_html(api_app_permissions_test_shapes(), 'scope', 'd_scope', array());

	pg_assert_same(5, substr_count($html, 'data-area-level'), 'three stops for Store, two for Site, whose rows only read');
	pg_assert_same(5, preg_match_all('/<input type="radio" name="d_scope_area_[a-z]+" [^>]*form=""[^>]*data-area-level/', $html), 'outside every form');
	pg_assert_contains('role="radiogroup" aria-labelledby="d_scope_area_store" aria-describedby="d_scope_area_store_state"', $html);
	pg_assert_contains('aria-expanded="false" aria-controls="d_scope_area_store_rows"', $html);
	pg_assert_contains('id="d_scope_area_store_rows" hidden', $html, 'its rows are shut at first');

	preg_match_all('/ id="([^"]+)"/', $html, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'no id twice');
}

// Permissions a module or a later version adds, a write that costs money
// among them, are drawn without a line of this screen being changed.
function test_a_later_permission_is_drawn_in_its_area()
{
	$html = api_app_permission_picker_html(
		array('campaigns' => array('read' => 'campaigns:read', 'write' => 'campaigns:write'), 'campaigns_sms' => array('label' => 'Send SMS campaigns', 'read' => '', 'write' => 'campaigns:sms')),
		'scope', 'd_scope', array('campaigns:sms')
	);

	pg_assert_same(1, substr_count($html, 'class="api-pick-area"'), 'beside Campaigns');
	pg_assert_contains('name="scope[campaigns_sms]" value="write"', $html);
	pg_assert_contains('<span data-perm-name>Send SMS campaigns</span> <small class="pg-pill pg-tone-amber api-pick-money">', $html);
}

// The reach scale's mixed state: no stop chosen and the rail striped.
function test_the_reach_scale_without_a_value_is_mixed()
{
	$stops = array(array('value' => '', 'label' => 'None', 'icon' => 'bi-a'), null, array('value' => 'write', 'label' => 'Write', 'icon' => 'bi-b'));
	$mixed = pg_reach_scale('f', $stops, null, 'n', 'd');

	pg_assert_contains('class="pg-reach is-mixed" role="radiogroup" aria-labelledby="n" aria-describedby="d"', $mixed);
	pg_assert_false(strpos($mixed, ' checked') !== false, 'no stop is chosen');
	pg_assert_false(strpos($mixed, 'is-passed') !== false, 'and none passed');

	$write = pg_reach_scale('f', $stops, 'write', 'n');
	pg_assert_contains('--pg-reach-at: 2; --pg-reach-stops: 3;', $write, 'the empty column counts');
	pg_assert_contains('class="pg-reach-gap is-passed"', $write);
	pg_assert_contains('value="write" checked', $write);
	pg_assert_contains('.pg-reach.is-mixed::before', pg_reach_style());
}

// The Automation platform note names each ticked row as the picker does: a
// module's row by its own label ("ERP", "Tasks"), never by its key ("Erp").
function test_the_start_note_names_rows_by_their_label()
{
	$groups = array(
		'orders'   => array('read' => 'orders:read', 'write' => 'orders:write'),
		'webhooks' => array('read' => '', 'write' => 'webhooks:manage'),
		'erp'      => array('label' => 'ERP', 'read' => 'erp:read', 'write' => 'erp:write'),
		'tasks'    => array('label' => 'Tasks', 'read' => 'tasks:read', 'write' => 'tasks:write')
	);

	pg_assert_same(
		array('Orders (Read)', 'Webhooks (Manage)', 'ERP (Read)', 'Tasks (Write)'),
		api_app_start_names(array('orders' => 'read', 'webhooks' => 'write', 'erp' => 'read', 'tasks' => 'write', 'gone' => 'read'), $groups)
	);
}
