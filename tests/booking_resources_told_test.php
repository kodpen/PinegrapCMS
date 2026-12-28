<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a booking's room or device is named: the names read with
 * the booking (pg_booking_rows_took()), the customer's mail, text, calendar
 * file, manage page and My bookings only where it is named to customers, the
 * Workspace's record always.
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

// A booking as pg_booking_message_row() gives it.
function booking_resources_told_test_row($values = array())
{
	return $values + array(
		'id' => 42, 'name' => 'Ann Lee', 'email' => 'ann@example.com', 'phone' => '', 'user_id' => 0, 'status' => 'confirmed', 'manage_token' => '',
		'start_at' => 1793343600, 'end_at' => 1793346300, 'created_at' => 1793000000, 'updated_at' => 1793000000,
		'service_name' => 'Laser session', 'staff_name' => 'Deniz Kaya', 'order_id' => 0, 'paid_at' => 0,
	);
}

// One question for a whole list, none where nothing was taken.
function test_booking_resources_told_are_read_once()
{
	$out = pg_test_php_run('
		$asked = array();
		function pg_booking_resources_ready() { return true; }
		function db_items($sql) {
			$GLOBALS["asked"][] = $sql;
			$rows = array();
			foreach (range(1, 200, 2) as $id) {
				$rows[] = array("booking_id" => (string) $id, "id" => "1", "name" => "Room 1", "customer_sees" => "1");
				$rows[] = array("booking_id" => (string) $id, "id" => "2", "name" => "Laser", "customer_sees" => ($id === 3) ? "1" : "0");
			}
			return $rows;
		}
		' . pg_test_function_source('pg_booking_resource_uses') . pg_test_function_source('pg_booking_rows_took') . pg_test_function_source('pg_booking_row_took_sql') . '
		$rows = array();
		foreach (range(1, 200) as $id) { $rows[] = array("id" => (string) $id, "took_resources" => (string) ($id % 2)); }
		$plain = pg_booking_rows_took(array(array("id" => "2", "took_resources" => "0"), array("id" => "4")));
		$none = count($asked);
		$rows = pg_booking_rows_took($rows);
		echo json_encode(array($plain, $none, count($asked), $rows[0], $rows[1], $rows[2], pg_booking_row_took_sql("b")));');

	if ($out === null) {
		return;
	}

	$out = is_array($out) ? $out : json_decode((string) $out, true);
	pg_assert_same(array(array('id' => '2'), array('id' => '4')), $out[0], 'a booking that took nothing is as it was');
	pg_assert_same(0, $out[1], 'and costs no query');
	pg_assert_same(1, $out[2], '200 bookings, one query');
	pg_assert_same(array('id' => '1', 'resources' => 'Room 1, Laser', 'resources_told' => 'Room 1'), $out[3], 'the staff read both, the customer one');
	pg_assert_same(array('id' => '2'), $out[4]);
	pg_assert_same('Room 1, Laser', $out[5]['resources_told'], 'the switch of today counts');
	pg_assert_contains('booking_id = b.id) AS took_resources', $out[6]);
}

// The reader is loaded on the path that names it, before its first call.
function test_booking_resources_told_reader_is_loaded()
{
	foreach (array('pg_booking_message_row', 'pg_booking_customer_rows', 'ws_step_record_get_read', 'ws_ai_agenda_rows', 'ws_refs_resolve') as $name) {
		$source = pg_test_function_source($name);
		$load = strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');");
		pg_assert_true(($load !== false) && ($load < strpos($source, 'pg_booking_row_took_sql(')), $name);
	}
}

function test_booking_resources_told_to_the_customer_only_where_named()
{
	$row = booking_resources_told_test_row();
	$named = $row + array('resources' => 'Room 2, Laser', 'resources_told' => 'Room 2');
	$hidden = $row + array('resources' => 'Laser', 'resources_told' => '');
	$context = array('zone' => 'UTC', 'host' => 'example.com', 'store' => 'Clinic');

	pg_assert_same('Room 2', pg_booking_message_values($named, $context)['resource']);
	pg_assert_same('', pg_booking_message_values($hidden, $context)['resource']);
	pg_assert_same('', pg_booking_message_values($row, $context)['resource']);
	pg_assert_same('', pg_booking_resources_told(array('status' => 'cancelled') + $named), 'a cancelled booking has no room');

	$plain = pg_booking_ics($row, $context, 1793000100);
	pg_assert_same($plain, pg_booking_ics($hidden, $context, 1793000100), 'a hidden one is not hinted at');
	$ics = pg_booking_ics($named, $context, 1793000100);
	pg_assert_contains('DESCRIPTION:Deniz Kaya\nRoom 2' . "\r\n", $ics);
	pg_assert_same(str_replace('DESCRIPTION:Deniz Kaya', 'DESCRIPTION:Deniz Kaya\nRoom 2', $plain), $ics, 'the UID and the rest stay');

	$html = function ($row) {
		return pg_booking_customer_section_html(array($row), 1793000000);
	};
	pg_assert_same($html($row), $html($hidden), 'My bookings');
	pg_assert_contains(' · Deniz Kaya · Room &lt;b&gt;2&lt;/b&gt;</div>', $html($row + array('resources_told' => 'Room <b>2</b>')));

	foreach (array('booking_manage.php', 'book_with.php') as $file) {
		pg_assert_contains("lang('Room or device') => pg_booking_resources_told(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The built-in mail names it on a line of its own, which drops out.
function test_booking_resources_told_in_the_built_in_mail()
{
	$fill = function ($body, $resource) {
		$row = booking_resources_told_test_row(array('resources_told' => $resource));

		return replace_variables(array('content' => $body, 'fields' => pg_booking_mail_fields(pg_booking_message_values($row, array('zone' => 'UTC'))), 'format' => 'plain_text'));
	};

	foreach (array_keys(pg_software_languages()) as $code) {
		pg_tr_hold_language($code, function () use ($fill, $code) {
			$label = lang('Room or device');
			pg_assert_same($code !== 'en', $label !== 'Room or device', $code . ' has its own words');

			foreach (pg_booking_mail_actions() as $action) {
				$body = pg_booking_mail_words($action)['body'];
				$before = pg_booking_mail_words($action, false)['body'];
				pg_assert_same($fill($before, 'Room 2'), $fill($body, ''), $code . ' ' . $action . ': without a room the mail of before, to the letter');
				$line = "\n" . $label . ": Room [2] ^^x^^ <b>\n";
				pg_assert_same($action !== 'booking_cancelled', strpos($fill($body, 'Room [2] ^^x^^ <b>'), $line) !== false, $code . ' ' . $action);
			}
		});
	}
}

// A profile made before the line existed still holds the built-in text.
function test_booking_resources_told_by_an_earlier_profile()
{
	$words = pg_booking_mail_words('booking_reminder');
	$profile = array('subject' => $words['subject'], 'format' => 'plain_text', 'body' => str_replace("\n", "\r\n", pg_booking_mail_words('booking_reminder', false)['body']));

	pg_assert_same($words['body'], pg_booking_mail_words_read('booking_reminder', $profile)['body'], 'read as the built-in one of today');

	$profile['body'] .= ' See you.';
	pg_assert_same($profile, pg_booking_mail_words_read('booking_reminder', $profile), 'a text the site wrote stays');
}

// A text message: beside the service in the built-in one, a field in a text
// the site wrote, and short.
function test_booking_resources_told_in_a_text_message()
{
	pg_assert_same('Haircut', pg_booking_service_for('Haircut', '', ''));
	pg_assert_same('Haircut (Ann Lee)', pg_booking_service_for('Haircut', 'Ann Lee'));
	pg_assert_same('Haircut (Room 2)', pg_booking_service_for('Haircut', '', 'Room 2'));
	pg_assert_same('Haircut (Ann Lee, Room 2)', pg_booking_service_for('Haircut', 'Ann Lee', 'Room 2'));

	pg_assert_same('Room 2', pg_booking_resource_short(" Room \n 2 "));
	pg_assert_same(str_repeat('ş', 40), pg_booking_resource_short(str_repeat('ş', 40)));
	pg_assert_same(str_repeat('ş', 40) . '...', pg_booking_resource_short(str_repeat('ş', 100)));
	pg_assert_same('The large treatment room on the first...', pg_booking_resource_short('The large treatment room on the first floor, Laser'));

	$fields = array('service' => 'Haircut', 'resource' => 'Room 2', 'date' => '1/2', 'time' => '10:00', 'manage_url' => '', 'store' => 'Clinic',
		'built_in' => array('service' => pg_booking_service_for('Haircut', '', 'Room 2')));

	foreach (pg_booking_mail_actions() as $action) {
		$definition = pg_sms_message_events()[$action];
		pg_assert_same($action !== 'booking_cancelled', in_array('resource', $definition['fields'], true), $action);
		pg_assert_contains('Haircut (Room 2)', pg_sms_message_text($action, $fields, array($action => array('text' => ''))));
	}

	pg_assert_same('Haircut in Room 2', pg_sms_message_text('booking_confirmed', $fields, array('booking_confirmed' => array('text' => '^^service^^ in ^^resource^^'))));
	pg_assert_contains('pg_booking_resource_short($values[\'resource\'])', pg_test_function_source('pg_booking_message_write'));
}

// Who may read the record reads every name, also a hidden one.
function test_booking_resources_told_to_the_workspace()
{
	pg_assert_contains("isset(\$row['resources']) ? ' · ' . \$row['resources']", pg_test_function_source('ws_refs_resolve'));
	pg_assert_contains("'resources'  => array('text', 'resources'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flow_record_get.php'));
	pg_assert_contains("\$rows[\$i]['resources_told']", pg_test_function_source('ws_ai_agenda_rows'));
}
