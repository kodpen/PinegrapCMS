<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - Site Settings > Assistants and agents, an assistant's permission
 * window (includes/workspace/assistants_permission_window.php) and its save
 * (assistants_permission_save.php): the four stops of each permission, what
 * a stop writes, who is refused, and what a save leaves alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PG_SETTINGS_ENTRY' => true, 'PG_SETTINGS_MENU' => true, 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'PG_API_PANEL' => true) as $name => $value) {
	if (!defined($name)) {
		define($name, $value);
	}
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_save.php');

function settings_permission_window_test_groups()
{
	return array(
		'products'  => array('label' => 'Products', 'read' => 'products:read', 'write' => 'products:write'),
		'offers'    => array('label' => 'Offers', 'read' => 'offers:read', 'write' => 'offers:write'),
		'orders'    => array('label' => 'Orders', 'read' => 'orders:read', 'write' => 'orders:write'),
		'inventory' => array('label' => 'Stock', 'read' => '', 'write' => 'inventory:write'),
		'pages'     => array('label' => 'Pages', 'read' => 'pages:read', 'write' => 'pages:write'),
	);
}

function settings_permission_window_test_values($more = array())
{
	$groups = settings_permission_window_test_groups();
	$none = array('may' => true, 'line' => '');

	return $more + array(
		'key' => 'claude', 'id' => 'ws_permission_claude', 'form' => 'the-form', 'may' => true, 'groups' => $groups,
		'app' => array('id' => 2, 'active' => true), 'money' => array(),
		'levels' => ws_permission_window_levels(array('products:write', 'offers:write', 'orders:read'), array('product'), $groups),
		'alone' => array('products' => $none, 'offers' => $none),
		'asked' => array('on' => false, 'may' => true, 'lines' => array('A line')), 'where' => 'In #shop',
	);
}

// One permission's row of the window.
function settings_permission_window_test_row($html, $key)
{
	return preg_match('~<div class="api-perm" data-group="' . $key . '".*?role="radiogroup".*?</div>~s', $html, $match) ? $match[0] : '';
}

function test_settings_permission_window_levels()
{
	$levels = ws_permission_window_levels(array('products:write', 'offers:read', 'orders:read', 'orders:write'), array('product', 'offer'), settings_permission_window_test_groups());

	pg_assert_same(array('products' => 'alone', 'offers' => 'read', 'orders' => 'write', 'inventory' => '', 'pages' => ''), $levels, 'a standing permission lies over the write scope alone');
	pg_assert_same(array('products' => 'product', 'offers' => 'offer'), ws_permission_window_kinds(), 'the kinds that may stand, each under its permission');
}

// Each stop's write.
function test_settings_permission_window_scopes_of_each_stop()
{
	$groups = settings_permission_window_test_groups();
	$stored = array('offers:write', 'workspace:write');

	pg_assert_same(array('offers:write', 'products:read', 'workspace:write'), ws_permission_window_scopes($stored, array('products' => 'read'), $groups), 'Reads');
	pg_assert_same(array('offers:write', 'products:write', 'workspace:write'), ws_permission_window_scopes($stored, array('products' => 'write'), $groups), 'Proposes');
	pg_assert_same(array('offers:write', 'products:write', 'workspace:write'), ws_permission_window_scopes($stored, array('products' => 'alone'), $groups), 'Without asking is the write scope');
	pg_assert_same(array('workspace:write'), ws_permission_window_scopes($stored, array('offers' => ''), $groups), 'Off, and a scope the picker does not offer now stays');
	pg_assert_same($stored, ws_permission_window_scopes($stored, array(), $groups), 'nothing moved');
}

function test_settings_permission_window_moved()
{
	$groups = settings_permission_window_test_groups();
	$was = array('products' => 'write', 'offers' => '', 'orders' => 'read', 'inventory' => '');

	pg_assert_same(array(), ws_permission_window_moved($groups, $was, $was), 'a save that moves nothing');
	pg_assert_same(array('products' => 'alone'), ws_permission_window_moved($groups, $was, array('products' => 'alone', 'offers' => '')), 'only the moved one');
	pg_assert_same(null, ws_permission_window_moved($groups, $was, array('orders' => 'alone')), 'no fourth stop where nothing may stand');
	pg_assert_same(null, ws_permission_window_moved($groups, $was, array('inventory' => 'read')), 'no read scope, no Reads');
	pg_assert_same(null, ws_permission_window_moved($groups, $was, array('products' => 'all')), 'an odd stop');
	pg_assert_same(null, ws_permission_window_moved($groups, $was, array('erp' => 'read')), 'an odd permission');
	pg_assert_same(null, ws_permission_window_moved($groups, array(), array('products' => 'read')), 'one that was not drawn');
	pg_assert_same(null, ws_permission_window_moved($groups, $was, array('products' => array('alone'))), 'not a text');
}

function test_settings_permission_window_who_may()
{
	pg_assert_true(ws_permission_window_may(array('id' => 1, 'role' => 0), 0));
	pg_assert_true(ws_permission_window_may(array('id' => 2, 'role' => 2), 2), 'a manager, their own application');
	pg_assert_false(ws_permission_window_may(array('id' => 2, 'role' => 2), 0), 'an administrator\'s application');
	pg_assert_false(ws_permission_window_may(array('id' => 3, 'role' => 3), 3), 'a user');
	pg_assert_false(ws_permission_window_may(array(), null), 'nobody');
}

// Four stops a track, the fourth a lock wherever nothing may stand.
function test_settings_permission_window_four_stops()
{
	$html = ws_permission_window_body_html(settings_permission_window_test_values());
	$products = settings_permission_window_test_row($html, 'products');

	pg_assert_same(4, substr_count($products, 'type="radio"'), 'four stops');
	pg_assert_true(preg_match('/value="alone"[^>]* checked/', $products) === 1, 'stands without asking');

	foreach (array('orders' => 3, 'pages' => 3, 'inventory' => 2) as $key => $stops) {
		$row = settings_permission_window_test_row($html, $key);
		pg_assert_same($stops, substr_count($row, 'type="radio"'), $key);
		pg_assert_contains('pg-reach-gap is-lock', $row, $key . ': the fourth is a lock');
		pg_assert_false(strpos($row, 'value="alone"') !== false, $key . ': and no field');
	}

	pg_assert_same(2, substr_count($html, 'name="ws_permission[claude][products]" value="alone"') + substr_count($html, 'name="ws_permission[claude][offers]" value="alone"'), 'two permissions may stand');
	pg_assert_contains('Custom · 3 of 4', $html, 'a mixed area says so');
	pg_assert_contains('is-mixed', $html, 'on a striped track');
	pg_assert_contains('name="ws_permission_app[claude]" value="2"', $html);
	pg_assert_same(1, substr_count($html, 'name="ws_permission_asked[claude]"'), 'one switch');
	pg_assert_same(1, substr_count($html, h(lang('Works only on what it is asked'))), 'under its one name');
	pg_assert_contains(lang('Works only on what it is asked'), (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/app_agent_view.php'), 'as Application Access names it');
	pg_assert_contains('data-sum-level="alone"', $html, 'three plain lines');
}

// A stop the person may not give is a lock with its reason.
function test_settings_permission_window_a_stop_not_theirs()
{
	$row = settings_permission_window_test_row(ws_permission_window_body_html(settings_permission_window_test_values(array('alone' => array(
		'products' => array('may' => true, 'line' => ''), 'offers' => array('may' => false, 'line' => 'You may not change offers.'),
	)))), 'offers');

	pg_assert_contains('is-lock" title="You may not change offers."', $row);
	pg_assert_same(3, substr_count($row, 'type="radio"'));
}

function test_settings_permission_window_only_looked_at()
{
	$html = ws_permission_window_body_html(settings_permission_window_test_values(array('may' => false)));

	pg_assert_same(substr_count($html, 'type="radio"'), preg_match_all('/<input[^>]*type="radio"[^>]*disabled/', $html), 'no stop can be chosen');
	pg_assert_false(strpos($html, 'form="the-form"') !== false, 'nothing is posted');
	pg_assert_false(strpos($html, 'data-bulk=') !== false, 'no None, All read, All propose');

	$row = array('key' => 'claude', 'name' => '<b>', 'may' => false);
	pg_assert_false(strpos(ws_settings_permission_drawer($row, 'the-form', true), 'ws_permission_save') !== false, 'no Save');
	$drawer = ws_settings_permission_drawer(array('may' => true) + $row, 'the-form', true);
	pg_assert_same(1, substr_count($drawer, 'pg-button-fill'), 'one filled button');
	pg_assert_contains('name="ws_permission_save" value="claude" form="the-form"', $drawer);
	pg_assert_contains('&lt;b&gt;', $drawer, 'the name is escaped');
	pg_assert_false(strpos($drawer, 'api-perm') !== false, 'its body is not in the pane\'s first request');
}

// Runs the save against stubs: $app is the application, $ran the statements.
function settings_permission_window_test_run($script)
{
	$code = '';

	foreach (array('ws_permission_window_kinds', 'ws_permission_window_may', 'ws_permission_window_moved', 'ws_permission_window_scopes', 'ws_permission_window_check', 'ws_permission_window_write', 'ws_permission_window_leaves',
		'ws_standing_site_may', 'api_app_row_locked') as $name) {
		$code .= str_replace('mysqli_affected_rows(', 'affected(', pg_test_function_source($name)) . "\n";
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
class db { public static $con = null; }
$out = array(); $ran = array(); $hits = array(); $stored = '["offers:write","orders:read"]'; $cards = array(); $asked = array('on' => false, 'may' => true, 'lines' => array('why'));
$groups = array('products' => array('read' => 'products:read', 'write' => 'products:write'), 'offers' => array('read' => 'offers:read', 'write' => 'offers:write'), 'orders' => array('read' => 'orders:read', 'write' => 'orders:write'));
$subject = array('key' => 'claude', 'name' => 'Claude', 'agent' => null, 'leave_key' => 'claude', 'app' => array('id' => 2, 'name' => 'App', 'api_key' => 'k', 'owner_role' => 0));
$admin = array('id' => 1, 'role' => 0, 'can' => array('product', 'offer')); $manager = array('id' => 2, 'role' => 2, 'can' => array('product'));
function pg_api_panel_require($name) { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function db($sql) { $GLOBALS['ran'][] = $sql; return true; }
function db_value($sql) { return $GLOBALS['stored']; }
function affected($con) { return $GLOBALS['hits'] ? array_shift($GLOBALS['hits']) : 1; }
function pg_audit_fetch() { return array(); } function pg_audit_record() { $GLOBALS['ran'][] = 'audit'; } function log_activity() {}
function ws_standing_ready() { return true; } function ws_assistants() { return array('claude' => 1); }
function ws_change_standing_kinds() { return array('product' => array(), 'offer' => array()); }
function ws_change_allowed($viewer, $kind) { return in_array($kind, $viewer['can'], true); }
function ws_permission_window_asked() { return $GLOBALS['asked']; }
function ws_standing_site_follow($viewer, $app_id, $before) { return true; }
function api_scopes_for_kind($scopes, $kind) { return $scopes; }
function ws_standing_site_card_save($viewer, $was, $on) { $GLOBALS['cards'][] = array($was, $on); return true; }
function check($viewer, $was, $choices, $more = array(), $subject = null) {
	$done = ws_permission_window_check($viewer, $subject ?: $GLOBALS['subject'], $more + array('was' => $was, 'choices' => $choices, 'app_id' => 2, 'asked_was' => null, 'asked' => null), $GLOBALS['groups']);
	return $done['error'] !== '' ? 'refused ' . $done['field'] : array($done['moved'], $done['asked']);
}

PHP
		. $code . $script . "\necho json_encode(\$out);");
}

function test_settings_permission_window_check_and_its_refusals()
{
	$ran = settings_permission_window_test_run(<<<'PHP'
$was = array('products' => 'write', 'offers' => 'write', 'orders' => 'read');
$own = $subject; $own['app']['owner_role'] = 2; $off = $subject; $off['leave_key'] = 'agent:9';
$out['none'] = check($admin, $was, $was);
$out['alone'] = check($admin, $was, array('products' => 'alone') + $was);
$out['no fourth'] = check($admin, $was, array('orders' => 'alone') + $was);
$out['outranked'] = check($manager, $was, array('orders' => 'write') + $was);
$out['user'] = check(array('role' => 3) + $manager, $was, array('orders' => 'write') + $was, array(), $own);
$out['manager may'] = check($manager, $was, array('products' => 'alone') + $was, array(), $own);
$out['not theirs'] = check($manager, $was, array('offers' => 'alone') + $was, array(), $own);
$out['back'] = check($manager, array('offers' => 'alone'), array('offers' => 'write'), array(), $own);
$out['switched off'] = check($admin, $was, array('products' => 'alone') + $was, array(), $off);
$out['other app'] = check($admin, $was, array('orders' => 'write'), array('app_id' => 3));
$out['asked'] = check($admin, $was, $was, array('asked_was' => '0', 'asked' => '1'));
$out['as drawn'] = check($admin, $was, $was, array('asked_was' => '0'));
$asked['may'] = false;
$out['asked refused'] = check($admin, $was, $was, array('asked_was' => '0', 'asked' => '1'));
$out['gone'] = ws_permission_window_check($admin, null, array(), $groups)['error'] !== '';
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(), null), $ran['none']);
	pg_assert_same(array(array('products' => 'alone'), null), $ran['alone']);
	pg_assert_same('refused ', $ran['no fourth'], 'a permission nothing may stand for');
	pg_assert_same('refused ', $ran['outranked'], 'an application of an account above');
	pg_assert_same('refused ', $ran['user'], 'a user');
	pg_assert_same(array(array('products' => 'alone'), null), $ran['manager may']);
	pg_assert_same('refused offers', $ran['not theirs'], 'a change they may not make themself');
	pg_assert_same(array(array('offers' => 'write'), null), $ran['back'], 'but they may take it back');
	pg_assert_same('refused products', $ran['switched off'], 'an assistant that is not switched on');
	pg_assert_same('refused ', $ran['other app'], 'another application since');
	pg_assert_same(array(array(), true), $ran['asked']);
	pg_assert_same(array(array(), null), $ran['as drawn']);
	pg_assert_same('refused ', $ran['asked refused']);
	pg_assert_same(true, $ran['gone']);
}

function test_settings_permission_window_write()
{
	$ran = settings_permission_window_test_run(<<<'PHP'
$app = $subject['app'];
$out['same'] = array(ws_permission_window_write($admin, $app, array('offers' => 'alone'), $groups, 'ada'), $ran);
$out['read'] = array(ws_permission_window_write($admin, $app, array('orders' => 'write'), $groups, 'ada'), $ran); $ran = array();
$out['none'] = array(ws_permission_window_write($admin, $app, array('offers' => '', 'orders' => ''), $groups, 'ada'), $ran[0]); $ran = array();
$hits = array(0, 1);
$out['again'] = array(ws_permission_window_write($admin, $app, array('orders' => 'write'), $groups, 'ada'), count($ran)); $ran = array();
$hits = array(0, 0);
$out['lost'] = array(ws_permission_window_write($admin, $app, array('orders' => 'write'), $groups, 'ada'), in_array('audit', $ran, true));
ws_permission_window_leaves($admin, 'claude', array('orders' => 'write'));
$out['no leave'] = count($cards);
ws_permission_window_leaves($admin, 'claude', array('products' => 'alone', 'offers' => ''));
$out['leaves'] = $cards;
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(true, array()), $ran['same'], 'Proposes to Without asking leaves the scopes as they are stored');
	pg_assert_true($ran['read'][0]);
	pg_assert_contains(addslashes('["offers:write","orders:write"]'), $ran['read'][1][0]);
	pg_assert_contains("COALESCE(scopes, '') = '" . addslashes('["offers:write","orders:read"]') . "'", $ran['read'][1][0], 'over what was read');
	pg_assert_same('audit', $ran['read'][1][1]);
	pg_assert_contains("SET scopes = '[]'", $ran['none'][1], 'None on an assistant that works');
	pg_assert_same(array(true, 3), $ran['again'], 'changed in between: read once more');
	pg_assert_same(array(false, false), $ran['lost'], 'and told when it was changed again');
	pg_assert_same(0, $ran['no leave'], 'a permission nothing may stand for touches no standing permission');
	pg_assert_same(array(array(array('claude' => array('product' => '0', 'offer' => '1')), array('claude' => array('product' => '1')))), $ran['leaves'], 'the moved stop gives, None takes back');
}

// What was the row "Changes without asking" opens Permissions.
function test_settings_permission_window_old_row()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

	pg_assert_contains("'pgset-ws-standing' => array('workspace_assistants', 'pgset-ws-permissions')", $source);
	pg_assert_false(in_array('ws-standing', ws_assistants_fold_order(), true));
}

// A window shut with its X keeps what was moved in it, as every drawer of the
// pane does: whichever Save comes next writes it, or says why not.
function test_settings_permission_window_any_save_writes_a_moved_stop()
{
	$post = array(
		'ws_permission_was' => array('ai' => array('products' => 'alone', 'offers' => ''), 'claude' => array('products' => 'read'), 'agent-3' => array('orders' => 'read')),
		'ws_permission'     => array('ai' => array('products' => 'write', 'offers' => ''), 'claude' => array('products' => 'read'), 'agent-3' => array('orders' => 'read')),
	);

	pg_assert_same(array('ai'), ws_permission_window_sent($post, null), 'the pane\'s own Save, a stop moved in one window');
	pg_assert_same(array('claude', 'ai'), ws_permission_window_sent($post, 'claude'), 'another window\'s Save, that window first');
	pg_assert_same(array('ai'), ws_permission_window_sent($post, 'ai'), 'its own, once');
	pg_assert_same(array(), ws_permission_window_sent(array(), null), 'no window was opened');
	pg_assert_same(array(), ws_permission_window_sent(array('ws_permission_was' => 'x', 'ws_permission' => array('ai' => 'x')), null), 'not a window\'s fields');

	$asked = array('ws_permission_asked_was' => array('claude' => '0', 'agent-3' => '1'), 'ws_permission_asked' => array('claude' => '1', 'agent-3' => '1'));
	pg_assert_same(array('claude'), ws_permission_window_sent($asked, null), 'the switch turned on');
	unset($asked['ws_permission_asked']);
	pg_assert_same(array('agent-3'), ws_permission_window_sent($asked, null), 'and off');
}

// The fourth stop of an assistant that is switched off says so, not that the
// change is asked for good.
function test_settings_permission_window_fourth_stop_of_a_paused_assistant()
{
	pg_assert_same(array('may' => false, 'line' => lang('This assistant is not switched on.')), ws_permission_window_alone(false, null, false));
	pg_assert_same(array('may' => true, 'line' => lang('This assistant is not switched on.')), ws_permission_window_alone(true, null, false), 'given before: it can be taken back');
	pg_assert_same(array('may' => true, 'line' => 'Allowed by Ada'), ws_permission_window_alone(true, array('may' => true, 'line' => 'Allowed by Ada'), true));
	pg_assert_same(array('may' => false, 'line' => 'Not yours'), ws_permission_window_alone(false, array('may' => false, 'line' => 'Not yours'), true));
	pg_assert_same(array('may' => false, 'line' => ''), ws_permission_window_alone(false, null, true));
}
