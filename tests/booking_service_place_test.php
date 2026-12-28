<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place a booking names (2026.11.0, 11.0.449;
 * includes/fn/booking_messages.php): its service's Place, else the
 * organization address, in the messages' context, the mail's field and the
 * .ics file; how a service's drawer posts it, and what the Site API answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function booking_service_place_test_row($values = array())
{
	return $values + array(
		'id' => 7, 'service_id' => 3, 'staff_id' => 1, 'start_at' => 1793005200, 'end_at' => 1793007000,
		'status' => 'confirmed', 'name' => 'Ada', 'email' => '', 'manage_token' => '', 'source' => 'site',
		'created_at' => 1792000000, 'updated_at' => 1792000000, 'service_name' => 'Haircut', 'staff_name' => 'Jo',
	);
}

// In a process of its own: the organization address is a set of constants.
function test_booking_service_place_else_the_organization_address()
{
	$answer = pg_test_php_run(<<<'PHP'
define('ORGANIZATION_ADDRESS_1', 'Main St 1');
define('ORGANIZATION_CITY', 'Istanbul');
define('ORGANIZATION_ZIP_CODE', '34000');
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/organization_address.php';
require $pg_dir . '/includes/fn/booking_messages.php';
$answer = array();
foreach (array(
	'own'     => array('service_place' => ' Quay Rd 9, Izmir '),
	'spaces'  => array('service_place' => '   '),
	'empty'   => array('service_place' => ''),
	'gone'    => array('service_place' => null),
	'no key'  => array('id' => 0),
) as $name => $row) {
	$answer[$name] = pg_booking_place($row);
}
echo json_encode($answer);
PHP
	);

	if ($answer === null) {
		return;
	}

	$office = 'Main St 1, 34000 Istanbul';

	pg_assert_same(array('own' => 'Quay Rd 9, Izmir', 'spaces' => $office, 'empty' => $office, 'gone' => $office, 'no key' => $office), $answer);
}

function test_booking_service_place_reaches_every_message()
{
	$row = booking_service_place_test_row(array('service_place' => 'Quay Rd 9, Izmir'));
	$context = pg_booking_message_context($row);

	pg_assert_same('Quay Rd 9, Izmir', $context['place'], 'the context the manage page reads');
	pg_assert_contains('LOCATION:Quay Rd 9\, Izmir', pg_booking_ics($row, $context, 1793000600));

	$other = pg_booking_message_context(booking_service_place_test_row());
	pg_assert_same(pg_booking_organization_place(), $other['place'], 'a service without a place');
}

function test_booking_service_place_beside_a_meeting_address()
{
	$row = booking_service_place_test_row();
	$context = array('meeting_url' => 'https://meet.example.com/a') + pg_booking_message_context($row);

	$ics = pg_booking_ics($row, array('place' => 'Quay Rd 9') + $context, 1793000600);
	pg_assert_contains('LOCATION:Quay Rd 9', $ics);
	pg_assert_contains('CONFERENCE;VALUE=URI:https://meet.example.com/a', $ics);

	pg_assert_contains('LOCATION:https://meet.example.com/a', pg_booking_ics($row, array('place' => '') + $context, 1793000600));
}

function test_booking_service_place_is_posted_by_its_box()
{
	$row = array('name' => 'Haircut', 'length' => '30');

	pg_assert_same(false, array_key_exists('place', pg_booking_settings_service_clean($row)['values']), 'a drawer without the box leaves the stored place');
	pg_assert_same('', pg_booking_settings_service_clean($row + array('place' => '  '))['values']['place']);
	pg_assert_same('Quay Rd 9, Izmir', pg_booking_settings_service_clean($row + array('place' => " Quay Rd 9, Izmir\n"))['values']['place']);
	pg_assert_same(255, mb_strlen(pg_booking_settings_service_clean($row + array('place' => str_repeat('ş', 300)))['values']['place'], 'UTF-8'));
	pg_assert_same('', pg_booking_settings_service_clean($row + array('place' => array('x')))['values']['place']);
}

function test_booking_service_place_in_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');

	$service = array('id' => '3', 'name' => 'Haircut', 'length_minutes' => '30', 'enabled' => '1');

	pg_assert_same('Quay Rd 9', api_booking_service_present($service + array('place' => 'Quay Rd 9'), array(), array())['place']);
	pg_assert_same('', api_booking_service_present($service, array(), array())['place'], 'before the step');
	pg_assert_same('string', api_booking_service_schema()['place']);
}
