<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kinds of change whose record stands alone
 * (includes/workspace/ai_standing.php): a site setting is proposed without
 * an id that a search gave, every other kind is refused as before, and the
 * settings told beside the answer reach only a person who may change them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_standing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * Every kind of ws_change_types(), read in a process of its own.
 */
function _ai_standing_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php')), true);
	}

	return $kinds;
}

/**
 * The product's functions in a namespace whose kinds, rights and whole check
 * are stand-ins, so each kind passes the tool's own road alone.
 */
function _ai_standing_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$code = '';

	foreach (array('ai.php' => array('ws_ai_propose_change', 'ws_ai_propose_refusal'), 'ai_standing.php' => array('ws_ai_standing_told')) as $file => $names) {
		foreach ($names as $name) {
			$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
			$at = strpos($source, "\nfunction " . $name . '(');
			$code .= substr($source, $at, strpos($source, "\n}\n", $at) + 3 - $at);
		}
	}

	eval('namespace pg_test_standing;
		class S { public static $kinds = array(); public static $may = true; }
		function ws_change_types() { return S::$kinds; }
		function ws_change_fields_misread() { return ""; }
		function ws_change_field_unknown($type, $action, $name) { return "no field " . $name; }
		function ws_change_fields_for($kind) { return $kind["fields"]; }
		function ws_change_allowed() { return S::$may; }
		function ws_changes_input($changes) { return S::$may ? array("ok" => true, "error" => "", "rows" => array(array("fields" => array())))
			: array("ok" => false, "error" => "changes[0]: may not change", "rows" => array()); }
		function ws_change_card_told() { return array(); }
		function ws_change_told_to_others() { return false; }
		function ws_change_fields_typed() { return array(); }
		function ws_change_twins_told() { return ""; }
		function ws_off_sale_told() { return array(); }
		function ws_ai_viewer() { return null; }
		function ws_booking_move_half() { return ""; }
		function pg_settings_fields_offered() { return pg_settings_field_catalogue(); }
		function ws_ai_store_scope_refusal() { return ""; }
		function ws_ai_wk_scope_refusal() { return ""; }
		function ws_ai_pk_place_refusal() { return ""; }
		function ws_ai_wf_scope_refusal() { return ""; }
		function ws_talk_screens_base() { return "/panel/"; }
		function pg_settings_fields_read($names) { return array_fill_keys($names, "month_day"); }
		' . $code);
}

function _ai_standing_propose($type, $action, $id, $field, &$state)
{
	_ai_standing_load();

	return \pg_test_standing\ws_ai_propose_change(array('requested_by' => 1, 'channel_id' => 0), $state, array('type' => $type, 'action' => $action, 'id' => $id, 'fields' => array($field => '1')));
}

function test_ws_ai_standing_each_kind_is_proposed_once_through_the_tool()
{
	_ai_standing_load();
	$kinds = _ai_standing_kinds();
	pg_assert_true(is_array($kinds) && (count($kinds) > 50), 'the kinds are read');
	$proposed = array();

	// A job's kind is read as the person's one here.
	foreach (array_diff_key($kinds, ws_ai_change_kinds_job()) as $type => $kind) {
		$action = current(array_diff((array) ($kind['actions'] ?? array('update')), array('create')));

		if ($action === false) {
			pg_assert_same(0, ws_ai_standing_id($type), $type . ' is only made');
			continue;
		}

		$field = (string) (key($kind['fields']) ?? 'name');
		\pg_test_standing\S::$kinds = array($type => array('label' => $type, 'fields' => array($field => array('text', 100, $field, $field))) + $kind);
		$state = array('seen' => array());
		$told = _ai_standing_propose($type, $action, ws_ai_standing_id($type) ? 0 : 7, $field, $state);

		// The memory has tools of its own, and the change tool names them.
		if ($type === 'memory_record') {
			pg_assert_contains('correct_memory', (string) ($told['error'] ?? ''), $type);
			continue;
		}

		if (strpos((string) ($told['error'] ?? ''), 'Do not guess ids') === false) {
			$proposed[] = $type;
		}
	}

	pg_assert_same(array('setting', 'maintenance_page'), $proposed, 'only a record that stands alone needs no reading');
}

function test_ws_ai_standing_every_id_makes_the_same_card()
{
	_ai_standing_load();
	$kinds = _ai_standing_kinds();
	\pg_test_standing\S::$kinds = array('setting' => array('label' => 'setting', 'fields' => array('date_format' => array('text', 100, 'Date Format', 'date_format'))) + $kinds['setting']);
	$state = array();

	foreach (array(0, 1, 9) as $id) {
		$told = _ai_standing_propose('setting', 'update', $id, 'date_format', $state);
		pg_assert_true(!empty($told['ok']), json_encode($told));
	}

	pg_assert_same(array('setting:update:1'), array_keys($state['proposals']['changes']));

	// Without the right to the settings: no card.
	\pg_test_standing\S::$may = false;
	$state = array();
	$told = _ai_standing_propose('setting', 'update', 1, 'date_format', $state);
	\pg_test_standing\S::$may = true;
	pg_assert_contains('may not change', $told['error']);
	pg_assert_true(empty($state['proposals']['changes']), 'nothing is kept');
}

function test_ws_ai_standing_a_chain_step_needs_no_id()
{
	$steps = ws_ai_chain_steps(array(
		array('type' => 'setting', 'action' => 'update', 'fields' => array('title' => 'X')),
		array('type' => 'product', 'action' => 'update', 'id' => 7, 'fields' => array('price' => '5')),
	));

	pg_assert_same(array(1, 7), array_column($steps, 'id'));
}

function test_ws_ai_standing_told_holds_the_values_and_the_screen()
{
	_ai_standing_load();
	$args = array('type' => 'setting', 'action' => 'update', 'field' => 'date_format', 'value' => 'month_day');
	$told = \pg_test_standing\ws_ai_standing_told(array('role' => 1), $args);

	pg_assert_same(1, count($told['settings']));
	pg_assert_same('/panel/settings_general.php#pgset-datetime', $told['settings'][0]['address']);
	pg_assert_same(lang('Site Settings') . ' > ' . lang('General') . ' > ' . pg_settings_field_cards()['pgset-datetime'], $told['settings'][0]['screen']);
	pg_assert_same(ws_change_show('setting', 'date_format', 'month_day'), $told['settings'][0]['now'][pg_settings_field_catalogue()['date_format']['label']]);

	// A chain names its settings the same way; another kind names none.
	$chain = array('chain' => array(array('type' => 'setting', 'action' => 'update', 'fields' => array('title' => 'X'))));
	pg_assert_same('/panel/settings_seo.php#pgset-seo', \pg_test_standing\ws_ai_standing_told(array('role' => 1), $chain)['settings'][0]['address']);
	pg_assert_same(array(), \pg_test_standing\ws_ai_standing_told(array('role' => 1), array('type' => 'product', 'field' => 'title', 'value' => 'x')));

	// Nothing of the settings for a person who may not change them.
	\pg_test_standing\S::$may = false;
	$told = \pg_test_standing\ws_ai_standing_told(array('role' => 3), $args);
	\pg_test_standing\S::$may = true;
	pg_assert_same(array(), $told);
}

function test_ws_ai_standing_screens_are_the_registrys()
{
	$registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	pg_assert_contains("return 'settings_' . \$key . '.php';", $registry, 'the address');
	$screens = ws_ai_standing_screens();
	$panes = array();

	foreach (pg_settings_field_catalogue() as $field) {
		$panes[$field['pane']] = true;
	}

	pg_assert_same(array(), array_diff_key($panes, $screens), 'every pane has its name');

	foreach ($screens as $pane => $label) {
		pg_assert_same(1, preg_match("/\n        '" . $pane . "' => array\(\s+'label' => (?:lang\()?'([^']+)'/", $registry, $name), $pane);
		pg_assert_same(lang($name[1]), $label);
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/settings_' . $pane . '.php'));
	}
}

function test_ws_ai_standing_gives_a_job_nothing_new()
{
	// No area of a job's box holds the settings, so its gate stays at reading.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');

	pg_assert_same('read', ws_assist_area_level(array_fill_keys(array_keys(ws_assist_areas()), 'apply'), 'setting', 'update'));
}
