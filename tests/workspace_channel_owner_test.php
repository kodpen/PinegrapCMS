<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for handing a Workspace channel over ("Make the owner" in Channel
 * settings, POST /workspace/channels/{id}/owner): who may hand it over, who
 * may be made the owner, the line the channel gets and the notification the
 * new owner gets.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');

// The body of one function of a Workspace file.
function workspace_channel_owner_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is in ' . $file);

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// A channel of the given kind owned by user 2.
function workspace_channel_owner_test_channel($kind, $archived = 0)
{
	return array('id' => 9, 'kind' => $kind, 'owner_user_id' => 2, 'archived_at' => $archived);
}

// A manager may hand a public or a private channel to a member of the team.
function test_workspace_channel_owner_allowed()
{
	foreach (array('public', 'private') as $kind) {
		pg_assert_same('', ws_channel_owner_refusal(workspace_channel_owner_test_channel($kind), true, 5, true, true), $kind);
	}
}

// Only somebody who manages the channel may hand it over.
function test_workspace_channel_owner_who_may()
{
	pg_assert_same('forbidden', ws_channel_owner_refusal(workspace_channel_owner_test_channel('private'), false, 5, true, true));
	pg_assert_same('forbidden', ws_channel_owner_refusal(workspace_channel_owner_test_channel('public'), false, 5, true, true));
}

// A direct message, a mailbox's room and a talk with an assistant have no
// owner to hand over; a discussion keeps its starter; an archived channel
// is not changed.
function test_workspace_channel_owner_which_channels()
{
	foreach (array('direct', 'mailbox', 'assistant') as $kind) {
		pg_assert_same('kind', ws_channel_owner_refusal(workspace_channel_owner_test_channel($kind), true, 5, true, true), $kind);
	}

	pg_assert_same('thread', ws_channel_owner_refusal(workspace_channel_owner_test_channel('thread'), true, 5, true, true));
	pg_assert_same('archived', ws_channel_owner_refusal(workspace_channel_owner_test_channel('private', 1700000000), true, 5, true, true));

	// The kind is told before the right: nobody may, so it is not a 403.
	pg_assert_same('kind', ws_channel_owner_refusal(workspace_channel_owner_test_channel('direct'), false, 5, true, true));
}

// Only a member of the channel who is on the team, and not its owner
// already, may be made the owner.
function test_workspace_channel_owner_who_may_be_made()
{
	$channel = workspace_channel_owner_test_channel('private');

	pg_assert_same('owner', ws_channel_owner_refusal($channel, true, 2, true, true));
	pg_assert_same('not_member', ws_channel_owner_refusal($channel, true, 5, false, true));
	pg_assert_same('not_team', ws_channel_owner_refusal($channel, true, 5, true, false));
	pg_assert_same('not_member', ws_channel_owner_refusal($channel, true, 0, false, false));
}

// Every refusal says something, and the API answers each with its status.
function test_workspace_channel_owner_refusal_words()
{
	foreach (array('kind', 'thread', 'archived', 'forbidden', 'owner', 'not_member', 'not_team') as $code) {
		pg_assert_true(ws_channel_owner_refusal_text($code) !== '', $code . ' has words');
	}

	pg_assert_same(lang('Only the owner of the channel can change it.'), ws_channel_owner_refusal_text('forbidden'));

	$api = workspace_channel_owner_test_body('api_resources.php', 'ws_api_channels_owner');

	pg_assert_contains("api_fail(403, 'forbidden'", $api);
	pg_assert_contains("api_fail(409, 'not_member'", $api);
	pg_assert_true(strpos($api, 'ws_channel_owner_check(') < strpos($api, 'api_dry_run_stop('), 'the dry run stops after the check');
	pg_assert_true(strpos($api, 'api_dry_run_stop(') < strpos($api, 'ws_channel_make_owner('), 'and before the write');
}

// The line names who did it and the new owner, by their mentions.
function test_workspace_channel_owner_line()
{
	pg_assert_same('<@user:2> made <@user:5> the owner of this channel.', ws_channel_owner_line(2, 5));
}

// The write: the channel row and both roles, the line, and the owner
// notification unless the new owner did it themselves.
function test_workspace_channel_make_owner_writes()
{
	$make = workspace_channel_owner_test_body('channels.php', 'ws_channel_make_owner');

	pg_assert_contains('ws_channel_owner_check($viewer, $channel, $user_id)', $make);
	pg_assert_contains("UPDATE ws_channels SET owner_user_id", $make);
	pg_assert_contains("SET role = 'member'", $make);
	pg_assert_contains("SET role = 'owner'", $make);
	pg_assert_contains('ws_message_system($channel[\'id\'], ws_channel_owner_line(', $make);
	pg_assert_contains("ws_notify(\$user_id, 'owner'", $make);
	pg_assert_true(strpos($make, '$user_id !== (int) $viewer[\'id\']') !== false, 'the actor is not told');
	pg_assert_true(strpos($make, 'ws_channel_membership_forget()') !== false, 'roles are read again');
}

// The panel's action and the API route call the same function.
function test_workspace_channel_owner_doors()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_channel_owner':");

	pg_assert_true($start !== false, 'the panel has the action');
	pg_assert_contains('ws_channel_make_owner($viewer, $channel', substr($actions, $start, 600));
	pg_assert_contains("'ws_channel_owner'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'), 'the panel lets the action through');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

	pg_assert_contains("'path'        => '/workspace/channels/{id}/owner'", $api);
	pg_assert_contains("'handler'     => 'ws_api_channels_owner'", $api);
}

// The People tab's row menu holds Make the owner and Remove, with a confirm.
function test_workspace_channel_owner_people_tab()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($js, 'function channelPeople(');
	$body = substr($js, $start, strpos($js, "\n    function ", $start + 10) - $start);

	pg_assert_contains("api('ws_channel_owner'", $body);
	pg_assert_contains("t('make_owner_confirm'", $body);
	pg_assert_contains('ctxMenu(', $body);
	pg_assert_contains("api('ws_channel_member_remove'", $body);
}
