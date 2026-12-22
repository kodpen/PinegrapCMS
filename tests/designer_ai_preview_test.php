<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the preview of an Assistant proposal (includes/designer_ai.php):
 * pg_design_ai_apply_plan() works out what Apply would give without writing
 * anything, and Apply, its preview (ai_preview, ai_preview_page) and the
 * API's dry run all go through it, so the tree a preview shows is the tree
 * Apply writes, and a refusal reads the same in both.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function _designer_ai_preview_tree()
{
	return pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array(
				'type'     => 'semantic',
				'_id'      => 'sd_2',
				'props'    => array('tag' => 'section'),
				'children' => array(
					array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'h2', 'text' => 'Our team'), 'children' => array()),
					array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'We meet on Monday.'), 'children' => array()),
				),
			),
		),
	));
}

function _designer_ai_preview_row($ops, $extra = array())
{
	return array_merge(array(
		'id'           => 7,
		'page_id'      => 12,
		'node_id'      => '',
		'status'       => 'pending',
		'applied_to'   => '',
		'requested_by' => 3,
		'base_hash'    => pg_design_ai_hash(_designer_ai_preview_tree()),
		'ops'          => json_encode($ops),
		'steps'        => '',
	), $extra);
}

function _designer_ai_preview_designer()
{
	return array('id' => 3, 'role' => 1);
}

function _designer_ai_preview_page_target($extra = array())
{
	return array_merge(array(
		'to'      => 'page',
		'page'    => array('page_id' => 12, 'style_id' => 2, 'tree_json' => pg_designer_tree_encode(_designer_ai_preview_tree())),
		'missing' => 'The page was not found.',
		'fields'  => null,
		'free'    => true,
	), $extra);
}

function _designer_ai_preview_ops()
{
	return array(array('op' => 'update', 'node' => 'sd_3', 'text' => 'Meet the team'));
}

// The source of a function without its comments, to show what it never
// calls.
function _designer_ai_preview_source($name)
{
	$fn = new ReflectionFunction($name);
	$lines = pg_test_read_source_lines($fn->getFileName());
	$code = implode('', array_slice($lines, $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));
	$out = '';

	foreach (token_get_all('<?php ' . $code) as $token) {
		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG), true)) {
			continue;
		}

		$out .= is_array($token) ? $token[1] : $token;
	}

	return $out;
}

// The text of one case of pg_design_ai_panel()'s switch.
function _designer_ai_preview_case($sub)
{
	$source = _designer_ai_preview_source('pg_design_ai_panel');
	$start = strpos($source, "case '" . $sub . "':");

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n        case '", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_designer_ai_preview_editor_gives_the_apply_tree()
{
	$tree = _designer_ai_preview_tree();
	$row = _designer_ai_preview_row(_designer_ai_preview_ops());
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), $row, pg_design_ai_apply_target_editor(json_encode($tree), ''));
	$direct = pg_design_ai_apply_ops($tree, pg_design_ai_ops_in($row['ops']));

	pg_assert_true($plan['ok'], $plan['error']);
	pg_assert_same('', $plan['code']);
	pg_assert_same($direct['tree'], $plan['tree'], 'the operations\' own tree');
	pg_assert_same($direct['lines'], $plan['steps']);
	pg_assert_same($tree, $plan['before'], 'the tree now');
	pg_assert_false($plan['unchanged']);
}

function test_designer_ai_preview_page_gives_the_apply_tree()
{
	$tree = _designer_ai_preview_tree();
	$row = _designer_ai_preview_row(_designer_ai_preview_ops());
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), $row, _designer_ai_preview_page_target());
	$direct = pg_design_ai_apply_ops($tree, pg_design_ai_ops_in($row['ops']));

	pg_assert_true($plan['ok'], $plan['error']);
	pg_assert_same($direct['tree'], $plan['tree']);
	pg_assert_same($tree, $plan['before'], 'the page as it is saved');
	pg_assert_same(array(), $plan['details']);
}

function test_designer_ai_preview_page_details_before_and_after()
{
	$ops = array(array('op' => 'page_details', 'title' => 'Our people'));
	$row = _designer_ai_preview_row($ops);
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), $row, _designer_ai_preview_page_target(array('fields' => array('page_id' => 12, 'page_title' => 'Our team'))));

	pg_assert_true($plan['ok'], $plan['error']);
	pg_assert_same(array('page_title' => 'Our people'), $plan['details']);
	pg_assert_same(array('page_title' => 'Our team'), $plan['details_before']);
	pg_assert_false($plan['unchanged'], 'the details change');
}

function test_designer_ai_preview_says_when_nothing_changes()
{
	$ops = array(array('op' => 'update', 'node' => 'sd_3', 'text' => 'Our team'));
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), _designer_ai_preview_row($ops), _designer_ai_preview_page_target());

	pg_assert_true($plan['ok'], $plan['error']);
	pg_assert_true($plan['unchanged']);
}

function test_designer_ai_preview_editor_refusals_read_as_apply()
{
	$tree_json = json_encode(_designer_ai_preview_tree());
	$ops = _designer_ai_preview_ops();
	$cases = array(
		'content user'  => array(array('id' => 3, 'role' => 2), _designer_ai_preview_row($ops), $tree_json, 'refused', 'Only designers can apply a page change an assistant proposes.'),
		'not found'     => array(_designer_ai_preview_designer(), null, $tree_json, 'closed', 'The proposal was not found.'),
		'closed'        => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops, array('status' => 'dismissed')), $tree_json, 'closed', 'This proposal is closed.'),
		'applied page'  => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops, array('status' => 'applied', 'applied_to' => 'page')), $tree_json, 'closed', 'This proposal is closed.'),
		'component'     => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops, array('page_id' => 0, 'node_id' => PG_DESIGN_AI_COMPONENT . '5')), $tree_json, 'refused', 'This change is for a shared component: apply it from its card.'),
		'unreadable'    => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops), 'not json', 'failed', 'The page could not be read.'),
	);

	foreach ($cases as $label => $case) {
		$plan = pg_design_ai_apply_plan($case[0], $case[1], pg_design_ai_apply_target_editor($case[2], ''));

		pg_assert_false($plan['ok'], $label);
		pg_assert_same($case[3], $plan['code'], $label);
		pg_assert_same($case[4], $plan['error'], $label);
		pg_assert_same(null, $plan['tree'], $label);
	}

	$stale = pg_design_ai_apply_plan(_designer_ai_preview_designer(), _designer_ai_preview_row(array(array('op' => 'update', 'node' => 'sd_99', 'text' => 'x'))), pg_design_ai_apply_target_editor($tree_json, ''));

	pg_assert_same('stale', $stale['code']);
	pg_assert_contains('The proposal no longer fits the page as it is now; ask again.', $stale['error']);
	pg_assert_same('', $stale['stale'], 'the editor\'s Apply keeps the proposal pending');
}

function test_designer_ai_preview_page_refusals_read_as_apply()
{
	$ops = _designer_ai_preview_ops();
	$whole = array(array('op' => 'page', 'tree' => _designer_ai_preview_tree()));
	$cases = array(
		'content user'  => array(array('id' => 3, 'role' => 2), _designer_ai_preview_row($ops), array(), 'refused', 'Only designers can apply a page change an assistant proposes.'),
		'not found'     => array(_designer_ai_preview_designer(), null, array(), 'closed', 'The proposal was not found.'),
		'not asker'     => array(array('id' => 4, 'role' => 1), _designer_ai_preview_row($ops), array(), 'refused', 'Only the person who asked can apply this change to the page. Anybody who designs pages can preview it in the editor.'),
		'closed'        => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops, array('status' => 'applied')), array(), 'closed', 'This proposal is closed.'),
		'gone'          => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops), array('page' => null), 'gone', 'The page was not found.'),
		'unreadable'    => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops), array('page' => array('page_id' => 12, 'tree_json' => '')), 'failed', 'The page could not be read.'),
		'design'        => array(_designer_ai_preview_designer(), _designer_ai_preview_row(array(array('op' => 'design_details', 'name' => 'Spring'))), array(), 'refused', 'This change has design details: open the page in the Page Design Studio and apply it there.'),
		'whole changed' => array(_designer_ai_preview_designer(), _designer_ai_preview_row($whole, array('base_hash' => 'other')), array(), 'stale', 'The page was changed after this proposal was made. Open it in the editor, or ask again.'),
		'no longer fits' => array(_designer_ai_preview_designer(), _designer_ai_preview_row(array(array('op' => 'update', 'node' => 'sd_99', 'text' => 'x'))), array(), 'stale', 'The proposal no longer fits the page as it is now; ask again.'),
		'held'          => array(_designer_ai_preview_designer(), _designer_ai_preview_row($ops), array('free' => false), 'held', 'Somebody has this page open in the Page Design Studio. Open the proposal in the Studio instead, or try again when they are done.'),
	);

	foreach ($cases as $label => $case) {
		$plan = pg_design_ai_apply_plan($case[0], $case[1], _designer_ai_preview_page_target($case[2]));

		pg_assert_false($plan['ok'], $label);
		pg_assert_same($case[3], $plan['code'], $label);
		pg_assert_same($case[4], $plan['error'], $label);
	}

	// Apply keeps a stale verdict on the row; the preview hands it back.
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), _designer_ai_preview_row($whole, array('base_hash' => 'other')), _designer_ai_preview_page_target());
	pg_assert_same('page changed', $plan['stale']);
}

function test_designer_ai_preview_answer_carries_the_refusal()
{
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), null, pg_design_ai_apply_target_editor('', ''));
	$answer = pg_design_ai_preview_answer($plan, true);

	pg_assert_same('success', $answer['status']);
	pg_assert_same('closed', $answer['outcome']);
	pg_assert_same('The proposal was not found.', $answer['message']);

	$tree = _designer_ai_preview_tree();
	$plan = pg_design_ai_apply_plan(_designer_ai_preview_designer(), _designer_ai_preview_row(_designer_ai_preview_ops()), pg_design_ai_apply_target_editor(json_encode($tree), ''));
	$answer = pg_design_ai_preview_answer($plan, true);

	pg_assert_same('would_apply', $answer['outcome']);
	pg_assert_same(pg_designer_tree_encode($plan['tree']), $answer['tree']);
	pg_assert_false($answer['unchanged']);
}

// Apply and its preview go through the one plan; the preview's path writes
// nothing and leaves the proposal as it is.
function test_designer_ai_preview_shares_the_plan_and_writes_nothing()
{
	foreach (array('pg_design_ai_apply_to_editor', 'pg_design_ai_apply_to_page') as $fn) {
		$source = _designer_ai_preview_source($fn);
		pg_assert_contains('pg_design_ai_apply_plan(', $source, $fn);
		pg_assert_false(strpos($source, 'pg_design_ai_apply_ops(') !== false, $fn . ' applies only through the plan');
	}

	$read_only = array(
		'pg_design_ai_apply_plan'          => _designer_ai_preview_source('pg_design_ai_apply_plan'),
		'pg_design_ai_apply_target_editor' => _designer_ai_preview_source('pg_design_ai_apply_target_editor'),
		'pg_design_ai_apply_target_page'   => _designer_ai_preview_source('pg_design_ai_apply_target_page'),
		'pg_design_ai_preview_answer'      => _designer_ai_preview_source('pg_design_ai_preview_answer'),
		'ai_preview'                       => _designer_ai_preview_case('ai_preview'),
		'ai_preview_page'                  => _designer_ai_preview_case('ai_preview_page'),
	);

	foreach ($read_only as $label => $source) {
		pg_assert_true($source !== '', $label . ' is there');
		pg_assert_same(0, preg_match('~\bdb\(|\b(UPDATE|INSERT|DELETE|REPLACE)\s|file_put_contents|fwrite|unlink|pg_design_ai_mark_stale|pg_design_ai_write_|pg_design_ai_apply_to_~', $source), $label . ' writes nothing');
	}

	pg_assert_contains('pg_design_ai_apply_plan(', $read_only['ai_preview']);
	pg_assert_contains('pg_design_ai_apply_plan(', $read_only['ai_preview_page']);

	// The API's dry run reads the same plan.
	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');
	$start = strpos($api, 'function api_design_proposals_apply(');
	pg_assert_contains('pg_design_ai_apply_plan(', substr($api, $start, strpos($api, 'api_dry_run_stop(', $start) - $start));
}

// The panel lets the preview actions in, as clean actions.
function test_designer_ai_preview_actions_are_routed()
{
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_contains("'ai_preview', 'ai_preview_page'", $panel);

	$subs = pg_page_cache_panel_sub_actions();
	pg_assert_true(in_array('ai_preview', $subs['designer']['clean'], true));
	pg_assert_true(in_array('ai_preview_page', $subs['designer']['clean'], true));
}
