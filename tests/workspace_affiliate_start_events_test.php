<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the affiliate program's events as starts of a flow or a scheduled
 * action: affiliate.applied and affiliate.approved reach the Workspace, are
 * about the contact, give the code and the name, sit in the quick setup's
 * Customers area, and are listed while the affiliate program is on. Also
 * that Create Contact announces a contact saved as approved.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

function test_workspace_affiliate_events_reach_the_workspace()
{
	$outputs = ws_flow_event_outputs();
	$catalog = pg_test_function_source('ws_events_catalog');
	$starts = ws_flow_quick_areas()['customers']['starts'];

	foreach (array('affiliate.applied', 'affiliate.approved') as $event) {
		pg_assert_true(in_array($event, pg_event_workspace_events(), true), $event . ' is kept for the Workspace');
		pg_assert_same(array('contact', 41), ws_events_record_of($event, array('id' => 41, 'affiliate_code' => 'ADA01')), $event . ' is about the contact');
		pg_assert_same(array('affiliate_code', 'affiliate_name'), array_column($outputs[$event] ?? array(), 'key'), $event . ': the values a step may use');
		pg_assert_true(in_array('event:' . $event, $starts, true), $event . ' in the Customers area');
		pg_assert_false(ws_events_watched($event), $event . ' is not written into watching channels');
		pg_assert_same(1, preg_match("/\\['" . preg_quote($event, '/') . "'\\] = array\\(.*'record' => 'contact', 'right' => 'contacts', 'filter' => ''\\);/", $catalog), $event . ' for the contacts right');
	}

	pg_assert_same(1, preg_match("/if \\(defined\\('AFFILIATE_PROGRAM'\\) && AFFILIATE_PROGRAM\\) \\{\\s+\\\$catalog\\['affiliate\\.applied'\\]/", $catalog), 'listed while the program is on');
}

// The outputs are values both events carry.
function test_workspace_affiliate_outputs_are_carried()
{
	$payloads = array(
		'affiliate.applied'  => pg_affiliate_applied_event(41, 'ADA01', 'Ada Blog'),
		'affiliate.approved' => pg_affiliate_approved_event(41, 'ADA01', 'Ada Blog'),
	);

	foreach ($payloads as $event => $payload) {
		foreach (ws_flow_event_outputs()[$event] ?? array() as $output) {
			pg_assert_true(is_string($payload[$output['key']] ?? null), $event . ' carries ' . $output['key']);
		}
	}
}

// A run that waits goes on about the contact that stays after a merge.
function test_workspace_affiliate_event_follows_a_merge()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');

	foreach (array('affiliate.applied', 'affiliate.approved') as $event) {
		pg_assert_same(array('id' => 3, 'affiliate_code' => 'ADA01'), pg_contact_flow_payload_moved($event, array('id' => 7, 'affiliate_code' => 'ADA01'), array(7), 3), $event);
	}
}

// Create Contact: once, inside the branch of a contact saved as approved,
// after its key codes stand and before the screen moves on.
function test_create_contact_announces_an_approved_affiliate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_contact.php');
	$call = "pg_announce('affiliate.approved', pg_affiliate_approved_event(\$contact_id, \$affiliate_code, \$columns['affiliate_name']));";

	pg_assert_same(1, substr_count($source, 'affiliate.approved'), 'once');
	pg_assert_same(1, preg_match("/if \\(\\(AFFILIATE_PROGRAM == TRUE\\) && \\(\\(\\\$_POST\\['affiliate_approved'\\] \\?\\? ''\\) == 1\\)\\) \\{([^}]*)\\}/", $source, $branch), 'the approved branch');
	pg_assert_contains($call, $branch[1] ?? '', 'only for an approved contact');
	pg_assert_true(strpos($source, 'pg_affiliate_codes_switch(') < strpos($source, $call), 'after the key codes');
	pg_assert_true(strpos($source, 'pg_announce_contact_created(') < strpos($source, $call), 'the new contact first');
}
