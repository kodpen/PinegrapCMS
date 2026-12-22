<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's customer saved from the panel: a person with the
 * user role may name only a contact filed in a contact group given to them
 * (ws_viewer_contacts_open()), as the Workspace API asks, on the channel
 * settings form, New channel and a note made a channel. A channel keeping
 * its contact is not asked again. The lead step of flows is left out. No
 * database: a user role without the contacts right opens no contact, staff
 * open every one.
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

// The body of a function with its comment lines left out.
function workspace_channel_customer_groups_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = pg_test_read_source_lines($reflection->getFileName());

	return preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// One case of the panel's action switch, up to the next case.
function workspace_channel_customer_groups_test_action($action)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($source, "case '" . $action . "':");

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n        case '", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

function workspace_channel_customer_groups_test_input($type, $id)
{
	return array('ok' => true, 'error' => '', 'field' => '', 'type' => $type, 'id' => $id, 'contact_id' => ($type === 'contact') ? $id : 0);
}

// A user role holding no contact group opens no contact: refused as missing.
function test_ws_channel_customer_contact_outside_groups_refused()
{
	$viewer = array('id' => 7, 'role' => 3, 'contacts' => false);

	pg_assert_same(lang('That contact could not be found.'), ws_channel_customer_refusal($viewer, workspace_channel_customer_groups_test_input('contact', 42)), 'a new channel about it');
	pg_assert_same(lang('That contact could not be found.'), ws_channel_customer_refusal($viewer, workspace_channel_customer_groups_test_input('contact', 42), array('id' => 3, 'customer_type' => 'contact', 'customer_id' => 41)), 'a channel moved to it');
}

// Staff open every contact; a contact the channel keeps is not asked again.
function test_ws_channel_customer_contact_allowed()
{
	$user = array('id' => 7, 'role' => 3, 'contacts' => false);

	pg_assert_same('', ws_channel_customer_refusal(array('id' => 2, 'role' => 2, 'contacts' => true), workspace_channel_customer_groups_test_input('contact', 42)), 'a manager');
	pg_assert_same('', ws_channel_customer_refusal($user, workspace_channel_customer_groups_test_input('contact', 42), array('id' => 3, 'customer_type' => 'contact', 'customer_id' => 42)), 'kept');
	pg_assert_same('', ws_channel_customer_refusal($user, workspace_channel_customer_groups_test_input('contact', 42), array('id' => 3, 'contact_id' => 42)), 'kept from contact_id');
}

// Other kinds, a clear, no customer sent and an input already refused are
// not this check's to answer.
function test_ws_channel_customer_refusal_other_inputs()
{
	$user = array('id' => 7, 'role' => 3, 'contacts' => false);

	pg_assert_same('', ws_channel_customer_refusal($user, workspace_channel_customer_groups_test_input('user_account', 42)), 'a user account');
	pg_assert_same('', ws_channel_customer_refusal($user, workspace_channel_customer_groups_test_input('', 0)), 'a clear');
	pg_assert_same('', ws_channel_customer_refusal($user, null), 'nothing sent');
	pg_assert_same('', ws_channel_customer_refusal($user, array('ok' => false, 'error' => 'x', 'field' => 'customer', 'type' => '', 'id' => 0, 'contact_id' => 0)), 'refused before');
}

// Channel settings always ask; New channel and a note made a channel ask
// through the flag; the lead step of flows does not send it.
function test_ws_channel_customer_groups_wired_to_panel()
{
	pg_assert_true(strpos(workspace_channel_customer_groups_test_source('ws_channel_update'), 'ws_channel_customer_refusal(') !== false, 'ws_channel_update asks');

	$create = workspace_channel_customer_groups_test_source('ws_channel_create');

	pg_assert_true(strpos($create, 'ws_channel_customer_refusal(') !== false, 'ws_channel_create asks');
	pg_assert_true(strpos($create, "'contact_groups'") !== false, 'behind the flag');

	foreach (array('ws_channel_create', 'ws_note_channel') as $action) {
		pg_assert_true(strpos(workspace_channel_customer_groups_test_action($action), "'contact_groups' => true") !== false, $action . ' sends the flag');
	}

	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php'), "'contact_groups'") === false, 'the lead step is left as it is');
}
