<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task made of a reply (/task typed as a reply without a text,
 * ws_command_task()): its title reads every non-message # tag as a word of
 * its kind, since people who cannot read the tagged channel, page, order or
 * contact can open the task. A message tag reads as its number and an @ tag
 * by name; the description keeps the tags, drawn for each reader.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/language_map.php');

function workspace_command_task_neutral_tags_test_body()
{
	return 'Ask <@user:4> about <#channel:7>: <#page:12>, <#order:3>, <#contact:5> and <#message:42>';
}

function workspace_command_task_neutral_tags_test_people()
{
	return array('user:4' => array('type' => 'user', 'id' => 4, 'label' => '@Ayşe', 'plain' => '@Ayşe'));
}

function test_workspace_command_task_neutral_tags_title_reads_neutral()
{
	$title = pg_tr_hold_language('en', function () {
		return ws_command_task_reply_title(array('id' => 1), workspace_command_task_neutral_tags_test_body(), workspace_command_task_neutral_tags_test_people());
	});

	pg_assert_same('Ask @Ayşe about a channel: a page, an order, a contact and Message #42', $title,
		'no # tag is named by the writer\'s rights; the message tag keeps its number, the @ tag its name');
}

function test_workspace_command_task_neutral_tags_win_over_resolved_names()
{
	$refs = workspace_command_task_neutral_tags_test_people() + array(
		'channel:7' => array('type' => 'channel', 'id' => 7, 'label' => '#board-secret', 'plain' => '#board-secret'),
		'contact:5' => array('type' => 'contact', 'id' => 5, 'label' => 'Jane Roe', 'plain' => 'Jane Roe'),
	);

	$title = pg_tr_hold_language('en', function () use ($refs) {
		return ws_command_task_reply_title(array('id' => 1), workspace_command_task_neutral_tags_test_body(), $refs);
	});

	pg_assert_true(strpos($title, 'board-secret') === false && strpos($title, 'Jane') === false, 'the private names never reach the title');
}

function test_workspace_command_task_neutral_tags_title_is_cut_at_200()
{
	$title = ws_command_task_reply_title(array('id' => 1), str_repeat('ğ', 250), array());

	pg_assert_same(200, mb_strlen($title, 'UTF-8'));
}

function test_workspace_command_task_neutral_tags_turkish()
{
	if (!pg_test_language_map('tr')) {
		return;
	}

	$title = pg_tr_hold_language('tr', function () {
		return ws_command_task_reply_title(array('id' => 1), workspace_command_task_neutral_tags_test_body(), workspace_command_task_neutral_tags_test_people());
	});

	pg_assert_same('Ask @Ayşe about bir kanal: bir sayfa, bir sipariş, bir kişi and Mesaj #42', $title);
}

// The reply path takes its title from the helper and keeps the writer's own
// message as the description, tags and all.
function test_workspace_command_task_neutral_tags_reply_path_uses_them()
{
	$source = pg_test_function_source('ws_command_task');

	pg_assert_contains("ws_command_task_reply_title(\$viewer, (string) \$message['body'])", $source, 'the title of a task made of a reply');
	pg_assert_contains("\$description = (string) \$message['body'];", $source, 'the description keeps the tags, drawn for each reader');
}
