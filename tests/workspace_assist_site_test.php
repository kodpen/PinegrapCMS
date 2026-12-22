<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's settings of the assistant jobs in flows
 * (includes/workspace/assist_site.php): the defaults, what the normalize
 * function makes of missing keys, wrong types and unknown values, who may
 * add the box, and the places the settings are read. Read from the source
 * where a function runs a query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assist_site_defaults()
{
	$expected = array(
		'on'          => true,
		'ceiling'     => 'apply',
		'tier3'       => false,
		'builders'    => 'managers',
		'changes_day' => 200,
		'ai_share'    => 50,
		'outside'     => 'all',
		'outside_areas' => array(),
		'never'       => array(),
	);

	pg_assert_same($expected, ws_assist_site_defaults());
	pg_assert_same($expected, ws_assist_site_normalize(null), 'nothing saved');
	pg_assert_same($expected, ws_assist_site_normalize('text'), 'not an array');
	pg_assert_same($expected, ws_assist_site_normalize(array()), 'every key missing');
}

function test_workspace_assist_site_normalize_keeps_valid_values()
{
	$saved = array(
		'on'          => false,
		'ceiling'     => 'propose',
		'tier3'       => true,
		'builders'    => 'designers',
		'changes_day' => 30,
		'ai_share'    => 10,
		'outside'     => 'none',
		'never'       => array(array('type' => 'page', 'id' => 4), array('type' => 'form', 'id' => '9')),
	);
	$out = ws_assist_site_normalize($saved);

	pg_assert_false($out['on']);
	pg_assert_same('propose', $out['ceiling']);
	pg_assert_true($out['tier3']);
	pg_assert_same('designers', $out['builders']);
	pg_assert_same(30, $out['changes_day']);
	pg_assert_same(10, $out['ai_share']);
	pg_assert_same('none', $out['outside']);
	pg_assert_same(array(array('type' => 'page', 'id' => 4), array('type' => 'form', 'id' => 9)), $out['never']);

	pg_assert_same('read', ws_assist_site_normalize(array('ceiling' => 'read'))['ceiling']);
	pg_assert_same('areas', ws_assist_site_normalize(array('outside' => 'areas'))['outside']);
	pg_assert_same(7, ws_assist_site_normalize(array('changes_day' => '7'))['changes_day'], 'digits as text');
}

function test_workspace_assist_site_normalize_wrong_types()
{
	$out = ws_assist_site_normalize(array(
		'on'          => 0,
		'tier3'       => 'yes',
		'ceiling'     => array('apply'),
		'builders'    => 1,
		'changes_day' => 3.5,
		'ai_share'    => '-5',
		'outside'     => null,
		'never'       => 'page:4',
	));

	pg_assert_same(ws_assist_site_defaults(), $out, 'each wrong type takes its default');
}

function test_workspace_assist_site_normalize_unknown_values()
{
	$out = ws_assist_site_normalize(array(
		'ceiling'  => 'off',
		'builders' => 'members',
		'outside'  => 'web',
		'extra'    => 'kept nowhere',
	));

	pg_assert_same('apply', $out['ceiling'], 'off is not a ceiling');
	pg_assert_same('managers', $out['builders']);
	pg_assert_same('all', $out['outside']);
	pg_assert_false(isset($out['extra']), 'an unknown key is dropped');
}

function test_workspace_assist_site_normalize_ranges()
{
	pg_assert_same(10000, ws_assist_site_normalize(array('changes_day' => 999999))['changes_day']);
	pg_assert_same(0, ws_assist_site_normalize(array('changes_day' => 0))['changes_day']);
	pg_assert_same(100, ws_assist_site_normalize(array('ai_share' => 250))['ai_share']);
	pg_assert_same(0, ws_assist_site_normalize(array('ai_share' => 0))['ai_share']);
}

function test_workspace_assist_site_normalize_never()
{
	$out = ws_assist_site_normalize(array('never' => array(
		array('type' => 'page', 'id' => 4),
		array('type' => 'page', 'id' => '4'),
		array('type' => 'Page', 'id' => 5),
		array('type' => 'page', 'id' => 0),
		array('type' => 'page', 'id' => -2),
		array('type' => 'page'),
		array('id' => 3),
		array('type' => 'form; DROP', 'id' => 3),
		array('type' => 'product', 'id' => 'x'),
		'page:6',
		array('type' => 'product_group', 'id' => 8),
	)));

	pg_assert_same(array(array('type' => 'page', 'id' => 4), array('type' => 'product_group', 'id' => 8)), $out['never'], 'only valid entries, each once');

	$many = array();

	for ($i = 1; $i <= 250; $i++) {
		$many[] = array('type' => 'page', 'id' => $i);
	}

	pg_assert_same(200, count(ws_assist_site_normalize(array('never' => $many))['never']), 'held to the limit');
}

function test_workspace_assist_site_builder_allows()
{
	$managers = ws_assist_site_normalize(array());
	$designers = ws_assist_site_normalize(array('builders' => 'designers'));

	pg_assert_true(ws_assist_site_builder_allows($managers, 0));
	pg_assert_true(ws_assist_site_builder_allows($managers, 1));
	pg_assert_true(ws_assist_site_builder_allows($managers, 2));
	pg_assert_false(ws_assist_site_builder_allows($managers, 3), 'a role-3 member never');

	pg_assert_true(ws_assist_site_builder_allows($designers, 1));
	pg_assert_false(ws_assist_site_builder_allows($designers, 2), 'designers only');
	pg_assert_false(ws_assist_site_builder_allows($designers, 3));

	pg_assert_false(ws_assist_site_builder(null));
}

function test_workspace_assist_site_read_and_written_through_normalize()
{
	pg_assert_same('ws_assist_settings', WS_ASSIST_SITE_ROW);

	$read = pg_test_function_source('ws_assist_site_settings');
	$save = pg_test_function_source('ws_assist_site_save');

	pg_assert_contains('ws_assist_site_normalize(json_decode(pg_config_text(WS_ASSIST_SITE_ROW), true))', $read, 'the config_text row, normalized');
	pg_assert_contains('ws_assist_site_normalize($settings)', $save);
	pg_assert_contains('pg_config_text_save(WS_ASSIST_SITE_ROW, $json)', $save);
	pg_assert_false(stripos($save . $read, 'UPDATE config ') !== false, 'no column of config');

	// A save replaces what the request holds, normalized.
	pg_assert_same('designers', ws_assist_site_settings(array('builders' => 'designers', 'on' => 'no'))['builders']);
	pg_assert_true(ws_assist_site_settings()['on']);
	pg_assert_same('designers', ws_assist_site_settings()['builders']);
	ws_assist_site_settings(array());
}

function test_workspace_assist_site_used_by_the_box()
{
	$start = pg_test_function_source('ws_assist_job_start');

	pg_assert_contains("ws_assist_site_settings()['on']", $start);
	pg_assert_contains("lang('Assistant jobs are turned off in Site Settings')", $start);
	pg_assert_true(strpos($start, "ws_assist_site_settings()['on']") < strpos($start, 'INSERT INTO ws_assist_jobs'), 'turned off before any job is written');

	pg_assert_contains('ws_assist_site_builder($viewer)', pg_test_function_source('ws_step_assist_form'));
	pg_assert_contains('ws_assist_site_builder($viewer)', pg_test_function_source('ws_step_assist_check'));
}

function test_workspace_assist_site_migration_step()
{
	$version = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = preg_match('/^function upgrade_2026_11_0_ws_assist_applied_kind\(\) \{\n(.*?)\n\}\n/ms', $version, $match) ? $match[1] : '';

	pg_assert_true($step !== '', 'the step is there');
	pg_assert_contains("install_column_info('ws_ai_changes', 'applied_by_kind')", $step, 'the enum is read before it is widened');
	pg_assert_contains("\$values[] = \"'assist'\";", $step);
	pg_assert_contains("install_modify_column('ws_ai_changes', 'applied_by_kind'", $step);
	pg_assert_contains('install_note(', $step);
	pg_assert_false(stripos($step, 'db("ALTER') !== false);
	pg_assert_false(stripos($step, "'config'") !== false, 'no column of config');

	pg_assert_same(1, preg_match_all('#^\tupgrade_2026_11_0_ws_assist_applied_kind\(\); +// 11\.0\.315$#m', $version), 'called once under 11.0.315');
	pg_assert_same(1, preg_match_all('#// 11\.0\.315\n#', $version), 'no other step carries 11.0.315');
}
