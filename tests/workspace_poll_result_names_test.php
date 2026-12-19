<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a poll's result line (ws_poll_close()): the line is posted for
 * every reader of the channel, so a # tag in the question (a private
 * channel, a page, an order, a file) stays a tag drawn by each reader's
 * rights and is never named as the asker may read it.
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

function test_workspace_poll_result_names_hash_tags_stay_tags()
{
	$body = 'Ship it to <#channel:7>? See <#page:12>, <#order:3> and <#cart_quote:5>, ask <@user:4>';
	$refs = ws_plain_refs_kept_as_tags(ws_tokens($body));

	pg_assert_same(array('channel:7', 'page:12', 'order:3', 'cart_quote:5'), array_keys($refs), 'every # tag is kept; an @ tag is left to be resolved');
	pg_assert_same('<#channel:7>', $refs['channel:7']['plain']);

	$refs['user:4'] = array('label' => '@Ayşe', 'plain' => '@Ayşe');

	pg_assert_same('Ship it to <#channel:7>? See <#page:12>, <#order:3> and <#cart_quote:5>, ask @Ayşe', ws_plain_line(array(), $body, $refs),
		'the stored line holds the tags, so a reader who may not open the private channel or the page reads it hidden');
}

function test_workspace_poll_result_names_marks_come_off_around_kept_tags()
{
	$body = "**Which** _one_?\n- <#file:2>\n- <#erp_quote:9>";

	pg_assert_same('Which one? - <#file:2> - <#erp_quote:9>', ws_plain_line(array(), $body, ws_plain_refs_kept_as_tags(ws_tokens($body))));
}

function test_workspace_poll_result_names_close_keeps_tags()
{
	$source = pg_test_function_source('ws_poll_close');

	pg_assert_true(strpos($source, 'ws_plain_refs_kept_as_tags($question_tokens)') !== false,
		'the result, tie and no-vote lines are drawn per reader: no # tag is resolved with the asker\'s rights');
	pg_assert_true(strpos($source, '$question = ws_plain_line($asker, $question_body)') === false);
}
