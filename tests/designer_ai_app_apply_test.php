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

// A page whose paragraph sd_3 holds a link and sd_4 plain words, and a
// heading sd_5 whose words are plain text.
function _designer_ai_app_apply_tree()
{
	return pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'paragraph', 'text' => 'Read <a href="/about">about us</a>.'), 'children' => array()),
			array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'Plain words.'), 'children' => array()),
			array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'h2', 'text' => 'Title'), 'children' => array()),
		),
	));
}

// An update's text that brings a link, a class or a style of its own
// changes the layout, not the words: a designer applies it.
function test_designer_ai_words_only_update_keeps_the_markup()
{
	$tree = _designer_ai_app_apply_tree();
	$kept = function ($id, $text) use ($tree) {
		return pg_design_ai_ops_keep_markup($tree, array(array('op' => 'update', 'node' => $id, 'text' => $text)));
	};

	pg_assert_true($kept('sd_4', 'Other plain words.'), 'plain words for plain words');
	pg_assert_true($kept('sd_3', 'Go to <a href="/about">our team</a> now.'), 'the same link, other words');
	pg_assert_true($kept('sd_5', '<b>New</b> title'), 'a heading drops tags itself');
	pg_assert_true($kept('sd_9', 'x'), 'an unknown node is left to the check (stale)');
	pg_assert_true(pg_design_ai_ops_keep_markup($tree, array(array('op' => 'replace_text', 'find' => 'Plain', 'replace' => '<b>x</b>'))), 'replace_text writes words only');

	pg_assert_false($kept('sd_4', 'Plain <a href="https://example.com">words</a>.'), 'a new link');
	pg_assert_false($kept('sd_4', '<span style="position:fixed;inset:0">Plain words.</span>'), 'a new style');
	pg_assert_false($kept('sd_4', '<span class="stretched-link">Plain words.</span>'), 'a new class');
	pg_assert_false($kept('sd_3', 'Read <a href="https://example.com">about us</a>.'), 'another link address');
	pg_assert_false($kept('sd_3', 'Read about us.'), 'the link taken away');
}

// A real apply whose operations no longer fit the page marks the proposal
// stale, as a designer's Apply does; the dry run leaves it pending. The
// route needs a database, so its source is read.
function test_designer_ai_app_apply_marks_a_stale_proposal()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');
	$start = strpos($src, 'function api_design_proposals_apply(');
	$body = substr($src, $start, strpos($src, 'api_dry_run_stop(', $start) - $start);
	$fail = strpos($body, "'proposal_stale'");

	pg_assert_true($fail !== false, 'the stale refusal before the dry run stop');
	pg_assert_contains('pg_design_ai_mark_stale(', substr($body, 0, $fail), 'marked stale before it answers');
	pg_assert_contains('pg_design_ai_job_told(', substr($body, 0, $fail), 'the channel card is drawn again and the job goes on');
	pg_assert_contains('api_dry_run_requested()', substr($body, 0, $fail), 'not on a dry run');
	pg_assert_true(function_exists('pg_design_ai_mark_stale'), 'pg_design_ai_mark_stale()');
}
