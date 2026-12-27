<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant job that is cut by its token budget or its turns says so
 * (ws_assist_turn_verdict(), ws_assist_stopped_said()), one that applied its
 * change says that (ws_assist_answer_words()), and a list of a kind without a
 * tag is read with that kind's own scope (ws_step_assist_untagged()).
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
require_once(__DIR__ . '/helpers/function_text.php');

function test_workspace_flow_assist_cut_verdict()
{
	pg_assert_same('budget', ws_assist_turn_verdict(2, 12, 10000, 10000, false));
	pg_assert_same('', ws_assist_turn_verdict(2, 12, 9999, 10000, false));
	pg_assert_same('', ws_assist_turn_verdict(2, 12, 999999, 0, false), 'a box without a budget goes on');
	pg_assert_same('', ws_assist_turn_verdict(0, 12, 10000, 10000, false), 'the first turn is taken');
	pg_assert_same('steps', ws_assist_turn_verdict(11, 12, 5, 0, false));
	pg_assert_same('', ws_assist_turn_verdict(5, 6, 5, 0, true), 'a record of a list ends alone');
	pg_assert_same('budget', ws_assist_turn_verdict(1, 6, 10, 10, true), 'the budget is the whole list\'s');
}

function test_workspace_flow_assist_cut_is_told()
{
	$job = function ($why) {
		return array('id' => 1, 'mode' => 'single', 'applied' => 1, 'summary' => 'Two pages done.', 'log' => ($why === '') ? '' : ws_assist_log_line(array('t' => 1, 'kind' => 'stopped', 'values' => array('why' => $why), 'tokens' => 0, 'item' => 0)));
	};

	pg_assert_same('Two pages done.', ws_assist_result_data($job(''), array())['summary'], 'a job that was not cut');
	pg_assert_same('Two pages done. The job reached its token budget.', ws_assist_result_data($job('budget'), array())['summary']);
	pg_assert_same('Two pages done. The job used up its turns.', ws_assist_result_data($job('steps'), array())['summary']);
	pg_assert_same('The job reached its token budget.', ws_assist_result_data(array('summary' => 'The job reached its token budget.') + $job('budget'), array())['summary'], 'said once');
}

function test_workspace_flow_assist_cut_words_of_an_applied_change()
{
	pg_assert_same('Applied 1 change. I changed the title.', ws_assist_answer_words('I changed the title.', 1, 1, true));
	pg_assert_same('Applied 1 of 3 changes; the rest is on the work card.', ws_assist_answer_words('I changed three.', 3, 1, true));
	pg_assert_same('The changes are proposed on the work card; nothing is changed until they are applied.', ws_assist_answer_words('I changed the title.', 1, 0, true));
	pg_assert_same('I propose a title.', ws_assist_answer_words('I propose a title.', 1, 0, false));
}

function test_workspace_flow_assist_cut_kinds_without_a_tag()
{
	$types = array('comment' => array('label' => 'Comment', 'tag' => '', 'scope' => 'comments:read'), 'redirect' => array('label' => 'Redirection', 'tag' => ''),
		'page' => array('label' => 'Page', 'tag' => 'page'));

	pg_assert_same(array('comment' => 'Comment'), ws_step_assist_untagged($types, array('comments:read', 'pages:read')));
	pg_assert_same(array('redirect' => 'Redirection'), ws_step_assist_untagged($types, array('workspace:read')), 'refused without the scope');
	pg_assert_same(array('comment' => 'Comment', 'redirect' => 'Redirection'), ws_step_assist_untagged($types, null));
	pg_assert_same('', ws_step_assist_source_refusal('Pinegrap AI', 'Comments', 'comment', ws_step_assist_untagged($types, array('comments:read'))));
}

// A comment's turn is given the fields its list reads, for whoever may
// change it; a kind with a tag is read as any record.
function test_workspace_flow_assist_cut_comment_is_handed_over()
{
	if (!function_exists('PgTestAssistItem\\ws_assist_item_present')) {
		$own = '
			class S { public static $may = true; }
			function ws_change_types() { return array("comment" => array("tag" => ""), "page" => array("tag" => "page")); }
			function ws_change_allowed() { return S::$may; }
			function ws_ai_record_present($asker, $type, $id) { return array("fields" => array("read" => $type . $id)); }
			function ws_assist_sources() {
				return array("page" => array("type" => "page", "fields" => function () { return array("read" => "list"); }),
					"comments" => array("type" => "comment", "fields" => function ($asker, $id) { return ($id === 4) ? array("comment" => "Hello") : null; }));
			}
		';
		eval('namespace PgTestAssistItem;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_item_present'), $own)));
	}

	pg_assert_same(array('fields' => array('comment' => 'Hello')), \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 4));
	pg_assert_same(array('error' => 'gone'), \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 5));
	pg_assert_same(array('fields' => array('read' => 'page4')), \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'page', 4));
	\PgTestAssistItem\S::$may = false;
	pg_assert_same(array('error' => 'gone'), \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 4), 'refused to whoever may not change it');
}
