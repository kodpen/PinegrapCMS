<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's pin actions (includes/workspace/pins.php): pinning
 * the message pinned already, taking off or closing a pin the reader did
 * not see change nothing, as the API's routes do; the channel screen names
 * the pin it acts on.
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

function test_workspace_pin_panel_pinning_the_pinned_message_changes_nothing()
{
	pg_assert_false(ws_pin_change_due(7, 7, 0), 'the pinned message pinned again writes no second line');
	pg_assert_true(ws_pin_change_due(7, 9, 0), 'another message takes the place of the pin');
	pg_assert_true(ws_pin_change_due(0, 9, 0), 'a message is pinned in a channel with none');
}

function test_workspace_pin_panel_takes_off_only_the_pin_shown()
{
	pg_assert_true(ws_pin_change_due(7, 0, 7), 'the pin the reader saw is taken off');
	pg_assert_false(ws_pin_change_due(9, 0, 7), 'a newer pin the reader has not seen stays');
	pg_assert_false(ws_pin_change_due(0, 0, 7), 'nothing pinned: no line about a pin taken off');
	pg_assert_true(ws_pin_change_due(7, 0, 0), 'a caller naming no pin takes off the one there');
}

function test_workspace_pin_panel_closes_only_the_pin_shown()
{
	pg_assert_true(ws_pin_close_due(7, 7), 'the pin the reader saw is closed');
	pg_assert_false(ws_pin_close_due(9, 7), 'a newer pin is not closed unseen');
	pg_assert_true(ws_pin_close_due(7, 0), 'a caller naming no pin closes the one there');
}

function test_workspace_pin_panel_screen_names_the_pin()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "api('ws_pin_hide', { channel_id: self.channel.id, message_id: pin.id })") !== false, 'the close button names the pin it closes');
	pg_assert_true(strpos($source, "shown: (!message && channel.pin) ? channel.pin.id : 0") !== false, 'Take the pin off names the pin it takes off');
}

function test_workspace_pin_panel_template_sees_a_deleted_pin_as_none()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');

	pg_assert_true(strpos($source, '$pin_free = (ws_channel_pinned_message($channel) === null);') !== false, 'a channel whose pinned message was deleted takes the template\'s pin');
	pg_assert_false(strpos($source, "\$pin_free = ((int) (\$channel['pinned_message_id'] ?? 0) === 0);") !== false, 'not the bare column');
}

// A reader who closed a pin sees it again once it is pinned anew: after
// another message was pinned in between, or after the pin was taken off.
// The closed pin is kept as its message id, so a pin of that same message
// must clear it, or the reader never sees the new pin.
function test_workspace_pin_panel_pinning_again_reopens_a_closed_pin()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/pins.php');
	$pin = strpos($source, "db(\"UPDATE ws_channels SET pinned_message_id = '\" . \$message_id . \"'");
	$reopen = strpos($source, "db(\"UPDATE ws_channel_members SET pin_hidden = 0 WHERE channel_id = '\" . (int) \$channel['id'] . \"' AND pin_hidden = '\" . \$message_id . \"'\");");

	pg_assert_true($pin !== false, 'the pin is written');
	pg_assert_true($reopen !== false, 'the readers who closed this message before see it again');
	pg_assert_true(($pin !== false) && ($reopen !== false) && ($reopen > $pin), 'cleared with the new pin, not before the checks');
}
