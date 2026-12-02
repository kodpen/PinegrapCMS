<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which proposals an application applies itself
 * (POST /design/proposals/{id}/apply, includes/designer_ai.php): words only,
 * its own, pending; everything else waits for a designer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A pending words-only proposal application 7 of owner 3 made over the API.
function _designer_ai_app_apply_row($changes = array())
{
	return array_merge(array(
		'app_id'       => 7,
		'agent'        => 'app',
		'request_id'   => 0,
		'requested_by' => 3,
		'status'       => 'pending',
		'ops'          => json_encode(array(array('op' => 'replace_text', 'find' => 'Hello', 'replace' => 'Hi'))),
	), $changes);
}

function test_designer_ai_words_only_accepts_replace_text_and_bare_text_update()
{
	pg_assert_true(pg_design_ai_ops_words_only(array(array('op' => 'replace_text', 'find' => 'a', 'replace' => 'b', 'node' => 'sd_3', 'match_case' => false))), 'replace_text');
	pg_assert_true(pg_design_ai_ops_words_only(array(array('op' => 'update', 'node' => 'sd_3', 'text' => 'New words'))), 'update with text alone');
	pg_assert_true(pg_design_ai_ops_words_only('[{"op":"update","node":"sd_3","text":"x"},{"op":"replace_text","find":"a","replace":"b"}]'), 'both, as stored JSON');
	pg_assert_true(pg_design_ai_ops_words_only(array('op' => 'update', 'node' => 'sd_3', 'text' => 'x')), 'one operation on its own');
}

function test_designer_ai_words_only_refuses_layout_changes()
{
	$refused = array(
		'classes'        => array('op' => 'update', 'node' => 'sd_3', 'text' => 'x', 'classes' => 'h1'),
		'empty classes'  => array('op' => 'update', 'node' => 'sd_3', 'text' => 'x', 'classes' => ''),
		'style'          => array('op' => 'update', 'node' => 'sd_3', 'text' => 'x', 'style' => 'color:red'),
		'attrs'          => array('op' => 'update', 'node' => 'sd_3', 'text' => 'x', 'attrs' => array('href' => '/a')),
		'name'           => array('op' => 'update', 'node' => 'sd_3', 'text' => 'x', 'name' => 'Title'),
		'update no text' => array('op' => 'update', 'node' => 'sd_3', 'add_classes' => 'h1'),
		'replace'        => array('op' => 'replace', 'node' => 'sd_3', 'html' => '<p>x</p>'),
		'set_props'      => array('op' => 'set_props', 'node' => 'sd_3', 'props' => array()),
		'insert'         => array('op' => 'insert', 'parent' => 'sd_1', 'index' => 0, 'html' => '<p>x</p>'),
		'remove'         => array('op' => 'remove', 'node' => 'sd_3'),
		'page'           => array('op' => 'page', 'html' => '<p>x</p>'),
		'css'            => array('op' => 'css', 'css' => ''),
		'not an object'  => 'replace_text',
	);

	foreach ($refused as $label => $op) {
		pg_assert_false(pg_design_ai_ops_words_only(array(array('op' => 'replace_text', 'find' => 'a', 'replace' => 'b'), $op)), $label);
	}

	pg_assert_false(pg_design_ai_ops_words_only(array()), 'no operations');
	pg_assert_false(pg_design_ai_ops_words_only('not json'), 'unreadable');
}

function test_designer_ai_app_apply_refusal()
{
	pg_assert_same('', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(), 7, 3), 'its own words-only pending proposal');

	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(), 8, 3), 'another application');
	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(), 0, 3), 'no application');
	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('agent' => 'claude', 'request_id' => 12)), 7, 3), 'a workspace request');
	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('agent' => 'ai')), 7, 3), 'the built-in assistant');
	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('requested_by' => 4)), 7, 3), 'another owner');

	pg_assert_same('proposal_closed', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('status' => 'applied')), 7, 3), 'applied');
	pg_assert_same('proposal_closed', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('status' => 'stale')), 7, 3), 'stale');

	$layout = json_encode(array(array('op' => 'update', 'node' => 'sd_3', 'classes' => 'h1')));
	pg_assert_same('proposal_not_words', pg_design_ai_app_apply_refusal(_designer_ai_app_apply_row(array('ops' => $layout)), 7, 3), 'a class change');
}
