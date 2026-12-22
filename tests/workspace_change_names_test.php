<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a proposed change's card and decision call its record and
 * who reads its values (includes/workspace/change_names.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A booking's decision names it without the customer, new or moved, and
// says the status it stands in.
function test_workspace_change_names_booking_keeps_the_customer()
{
	$types = ws_ai_agenda_kinds(true);
	$record = array('id' => 12, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'phone' => '0555 111', 'status' => 'requested');
	$new = array();

	foreach (array('service_id' => 3, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'phone' => '0555 111', 'notes' => 'Allergic to nuts', 'status' => 'confirmed') as $name => $value) {
		$new[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	$moved = array(array('name' => 'status', 'from' => 'requested', 'to' => 'cancelled'), array('name' => 'reason', 'from' => '', 'to' => 'Ada is ill'));

	foreach (array('create' => $new, 'update' => $moved) as $action => $fields) {
		$values = array_column($fields, 'to', 'name');
		$body = ws_change_decision_text($types, 'booking', $action, $fields, $values, ($action === 'create') ? null : $record, 12, array('ok' => true), '#12 · Haircut')['body'];

		foreach (array('Ada', 'ada@example.com', '0555 111', 'Allergic') as $private) {
			pg_assert_false(strpos($body, $private) !== false, $action . ': ' . $private . ' is not posted');
		}

		pg_assert_contains('“#12 · Haircut” (' . lang('Booking') . ')', $body, $action . ' names the booking');
		pg_assert_contains(lang('Status') . ': “', $body, $action . ' says its status');
	}

	pg_assert_same(lang('Confirmed'), ws_change_enum_label('booking', 'confirmed'), 'in the agenda\'s words');

	pg_assert_contains(lang('Booking') . ' #12', ws_change_decision_text($types, 'booking', 'update', $moved, array(), $record, 12, array('ok' => true))['body'], 'by its number without a label');
}

// The values are shown to whoever may see the booking; a kind with a right
// of its own asks that right alone.
function test_workspace_change_names_who_sees()
{
	$row = array('record_id' => 12, 'requested_by' => 5);

	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3, 'contacts' => 1), 'contact', 'contacts', $row));
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3), 'contact', 'contacts', $row));
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'task', '', $row));
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'booking', '', array('record_id' => 0) + $row), 'the one who asked for a new booking');

	$sees = pg_test_function_source('ws_change_sees');
	pg_assert_contains("ws_change_allowed(\$viewer, 'booking', (int) \$row['record_id'])", $sees, 'a booking that is there: whoever reaches it');
	pg_assert_contains('ws_ai_agenda_booking_scope($viewer) === null', $sees, 'a new one: whoever reaches them all');

	$map = pg_test_function_source('ws_changes_map');
	pg_assert_contains('$sees = ws_change_sees($viewer, $type, $right, $row);', $map);
	pg_assert_contains('if (!$sees && ws_change_decision_private($type)) {', $map, 'nor is the customer\'s name the card\'s title');
}
