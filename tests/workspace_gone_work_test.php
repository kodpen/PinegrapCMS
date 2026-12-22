<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the work that waits for a person who is gone: the e-mail
 * conversations they hold and the approval requests only they could settle.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Whoever is deleted, disabled or taken out of the team lets go of the
// e-mail conversations they hold; a closed one keeps its holder's name
// while the account exists.
function test_workspace_gone_mail_is_let_go()
{
	pg_assert_contains('ws_gone_mail_release($user_id, true)', pg_test_function_source('ws_channels_user_deleted'), 'a deleted account');
	pg_assert_contains('ws_gone_mail_release($user_id, false)', pg_test_function_source('ws_channels_user_left_team'), 'a disabled one or one out of the team');

	$release = pg_test_function_source('ws_gone_mail_release');

	pg_assert_contains("(\$deleted ? '' : \" AND status <> 'closed'\")", $release);
	pg_assert_contains('SET assignee_id = 0', $release);
	pg_assert_contains('ws_message_touch(', $release, 'open screens draw the card again');
}

// A disabled account stays in its channels, so it is asked for by itself.
function test_workspace_gone_disabled_is_not_asked_to_approve()
{
	$eligible = pg_test_function_source('ws_approval_eligible');

	pg_assert_contains('$disabled = ws_disabled_ids($user_ids)', $eligible);
	pg_assert_contains('in_array($user_id, $disabled, true)', $eligible);
}

// A request is said to wait in vain only when nobody else can approve it.
function test_workspace_gone_approval_stuck()
{
	pg_assert_true(ws_gone_approval_stuck('any', array('user:7' => 'pending'), 7, array(7, 8)), 'the only one asked');
	pg_assert_true(ws_gone_approval_stuck('all', array('user:7' => 'pending', 'user:8' => 'approved'), 7, array(7, 8)), 'everybody has to approve');
	pg_assert_true(ws_gone_approval_stuck('all', array('user:7' => 'pending', 'user:8' => 'pending'), 7, array(7, 8)));
	pg_assert_false(ws_gone_approval_stuck('any', array('user:7' => 'pending', 'user:8' => 'pending'), 7, array(7, 8)), 'somebody else may still approve');
	pg_assert_false(ws_gone_approval_stuck('any', array('user:7' => 'pending', 'guest:2' => 'pending'), 7, array(7, 8)), 'a customer too');
	pg_assert_false(ws_gone_approval_stuck('all', array('user:7' => 'approved', 'user:8' => 'pending'), 7, array(7, 8)), 'their answer is in');
	pg_assert_false(ws_gone_approval_stuck('any', array('user:8' => 'pending'), 7, array(7, 8)), 'not asked');
	pg_assert_true(ws_gone_approval_stuck('any', array('user:7' => 'pending', 'user:8' => 'pending'), 7, array(7)), 'the other one asked left before');
}

function test_workspace_gone_approval_is_said()
{
	pg_assert_same('Ada is no longer on the team and will not answer this approval request: Budget. Take it back and ask somebody else.', ws_gone_approval_line('<Ada>', 'Budget'));
	pg_assert_contains('ws_gone_approvals_tell($user_id, $name)', pg_test_function_source('ws_channels_user_deleted'));
	pg_assert_contains('ws_gone_approvals_tell($user_id, $name, $quiet)', pg_test_function_source('ws_channels_user_left_team'));
	pg_assert_contains("'actor_id' => 0", substr(strstr((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php'), "'approval_answered'"), 0, 200), 'an answer from outside names no account, so the two lines are told apart');
}
