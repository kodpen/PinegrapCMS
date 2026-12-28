<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the walk-in queue's places as staff set them up
 * (includes/fn/walk_in_queue_places.php): services and their keys and
 * letters, the settings' defaults and bounds, the Set-up form read back,
 * what keeps a place from opening and the desk's drawer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_walk_in_queue_places_service_keys_stay_and_new_rows_get_the_next()
{
	$services = pg_waiting_services_clean(array(
		array('key' => 's3', 'name' => 'Teller', 'letter' => 'a', 'minutes' => '6'),
		array('key' => '', 'name' => 'Loans', 'letter' => 'B', 'minutes' => ''),
		array('key' => 's3', 'name' => 'Copy', 'letter' => 'C', 'minutes' => '999'),
		array('key' => 's9', 'name' => '  ', 'letter' => 'D'),
	));

	// A row without a name goes; its key still counts, so a new row never
	// takes a key that numbers may name.
	pg_assert_same(3, count($services));
	pg_assert_same(array('key' => 's3', 'name' => 'Teller', 'letter' => 'A', 'minutes' => 6), $services[0]);
	pg_assert_same(array('key' => 's10', 'name' => 'Loans', 'letter' => 'B', 'minutes' => 10), $services[1]);
	pg_assert_same('s11', $services[2]['key'], 'a taken key is given anew');
	pg_assert_same(240, $services[2]['minutes'], 'minutes are capped');
	pg_assert_same(array(), pg_waiting_services_clean('not json'));
}

function test_walk_in_queue_places_free_letter_is_the_first_not_taken()
{
	pg_assert_same('A', pg_waiting_free_letter(array()));
	pg_assert_same('C', pg_waiting_free_letter(array(array('letter' => 'A'), array('letter' => 'B'), array('letter' => 'D'))));

	$all = array();

	foreach (range('A', 'Z') as $letter) {
		$all[] = array('letter' => $letter);
	}

	pg_assert_same('', pg_waiting_free_letter($all));
}

function test_walk_in_queue_places_settings_fall_back_to_defaults_within_bounds()
{
	$defaults = pg_waiting_place_settings(null);

	pg_assert_same(pg_waiting_place_defaults(), $defaults);
	pg_assert_same(array('qr' => 1, 'site' => 1, 'kiosk' => 0), $defaults['ways']);
	pg_assert_same(3, $defaults['notices']['ahead']);
	pg_assert_same(30, $defaults['keep_days']);

	$settings = pg_waiting_place_settings(json_encode(array(
		'cap' => 50000, 'ways' => array('qr' => 0), 'notices' => array('ahead' => 0, 'texts' => array('taken' => str_repeat('x', 600))),
		'grace_minutes' => 'soon', 'not_here_minutes' => 0, 'keep_days' => 900, 'staff' => array(7, 9),
		'booking_staff' => array('4', 4, 0, 'x'),
	)));

	pg_assert_same(9999, $settings['cap']);
	pg_assert_same(array('qr' => 0, 'site' => 1, 'kiosk' => 0), $settings['ways'], 'a way not given keeps its default');
	pg_assert_same(1, $settings['notices']['ahead']);
	pg_assert_same(500, mb_strlen($settings['notices']['texts']['taken']));
	pg_assert_same(10, $settings['grace_minutes']);
	pg_assert_same(1, $settings['not_here_minutes']);
	pg_assert_same(365, $settings['keep_days']);
	pg_assert_same(array(7, 9), $settings['staff'], 'the staff list is kept as stored');
	pg_assert_same(array(4), $settings['booking_staff']);
}

function test_walk_in_queue_places_set_up_form_is_read_back()
{
	$post = array(
		'name' => ' Main branch ', 'address' => 'Main street 1',
		'service_key' => array('s1', ''), 'service_name' => array('Teller', 'Loans'), 'service_letter' => array('A', 'b'), 'service_minutes' => array('5', '20'),
		'hours' => array('h1a' => '09:00', 'h1b' => '17:00'),
		'x_from' => array('2030-01-01'), 'x_to' => array(''), 'x_open' => array(''), 'x_close' => array(''),
		'way_qr' => '1', 'way_kiosk' => '1', 'cap' => '', 'notice_email' => '1', 'notice_ahead' => '4',
		'notice_text' => array('called' => 'Go to {desk}'),
		'priority_key' => array('p2', ''), 'priority_name' => array('Elderly', 'Veterans'),
		'grace_minutes' => '15', 'not_here_minutes' => '5', 'move_back' => '1', 'keep_days' => '60',
	);
	$read = pg_waiting_place_input($post, array('settings' => array('staff' => array(3))), '2029-12-01');
	$place = $read['place'];

	pg_assert_same(array(), $read['errors']);
	pg_assert_same('Main branch', $place['name']);
	pg_assert_same(array('s1', 's2'), array_column($place['services'], 'key'));
	pg_assert_same('B', $place['services'][1]['letter']);
	pg_assert_same(array(1 => array(array('09:00', '17:00'))), $place['hours']);
	pg_assert_same(array('2030-01-01' => array()), $place['exceptions'], 'a row without hours is a day off');
	pg_assert_same(array('qr' => 1, 'site' => 0, 'kiosk' => 1), $place['settings']['ways'], 'a switch left off is off');
	pg_assert_same(0, $place['settings']['cap']);
	pg_assert_same(array('sms' => 0, 'whatsapp' => 0, 'email' => 1), array_slice($place['settings']['notices'], 0, 3));
	pg_assert_same('Go to {desk}', $place['settings']['notices']['texts']['called']);
	pg_assert_same(array(array('key' => 'p2', 'name' => 'Elderly'), array('key' => 'p3', 'name' => 'Veterans')), $place['settings']['priority']);
	pg_assert_same(array(3), $place['settings']['staff']);
	pg_assert_same(60, $place['settings']['keep_days']);
}

function test_walk_in_queue_places_set_up_form_refuses_letters_hours_and_no_name()
{
	$read = pg_waiting_place_input(array(
		'name' => '',
		'service_name' => array('Teller', 'Loans', 'Cards'), 'service_letter' => array('A', 'a', '7'),
		'hours' => array('h2a' => '18:00', 'h2b' => '09:00'),
	), array(), '2029-12-01');

	// The same letter twice, a letter that is no letter, a range ending
	// before it starts, no name.
	pg_assert_same(4, count($read['errors']));
}

function test_walk_in_queue_places_missing_lists_what_keeps_a_place_closed()
{
	pg_assert_same(array('services', 'hours', 'desks'), pg_waiting_place_missing(array('services' => array(), 'hours' => array(), 'settings' => null), array()));

	$ready = array(
		'services' => array(array('key' => 's1', 'name' => 'Teller', 'letter' => 'A', 'minutes' => 5), array('key' => 's2', 'name' => 'Loans', 'letter' => 'B', 'minutes' => 5)),
		'hours'    => array(1 => array(array('09:00', '17:00'))),
		'settings' => array('ways' => array('qr' => 0, 'site' => 0, 'kiosk' => 0)),
	);
	$desks = array(array('services' => array('s1')), array('services' => array('s1')));

	pg_assert_same(array('ways'), pg_waiting_place_missing($ready, $desks));

	// One desk serving one present service is enough; a service left
	// uncovered is told on the Desks tab, not refused.
	$ready['settings'] = null;
	pg_assert_same(array(), pg_waiting_place_missing($ready, array(array('services' => array('s2')))));

	// Desks that serve only removed services serve nothing: the place had
	// passed "Open the queue" with desks that never call anyone.
	pg_assert_same(array('desks'), pg_waiting_place_missing($ready, array(array('services' => array('s7')), array('services' => array()))));
}

function test_walk_in_queue_places_uncovered_services_are_those_no_desk_serves()
{
	$services = array(
		array('key' => 's1', 'name' => 'Teller', 'letter' => 'A', 'minutes' => 5),
		array('key' => 's2', 'name' => 'Loans', 'letter' => 'B', 'minutes' => 5),
		array('key' => 's3', 'name' => 'Cards', 'letter' => 'C', 'minutes' => 5),
	);

	// A service added after the desks: no desk calls its numbers.
	pg_assert_same(array($services[1], $services[2]), pg_waiting_services_uncovered($services, array(array('services' => array('s1')), array('services' => array('s1', 's9')))));
	pg_assert_same(array(), pg_waiting_services_uncovered($services, array(array('services' => array('s1', 's3')), array('services' => array('s2')))));
	pg_assert_same($services, pg_waiting_services_uncovered($services, array()));
	pg_assert_same(array(), pg_waiting_services_uncovered(array(), array(array('services' => array('s1')))));
}

function test_walk_in_queue_places_desk_needs_a_name_and_a_known_service()
{
	$services = array(array('key' => 's1'), array('key' => 's2'));

	pg_assert_same(array('name' => 'Desk 1', 'services' => array('s2'), 'error' => ''), pg_waiting_desk_input(array('desk_name' => 'Desk 1', 'desk_services' => array('s2', 's9')), $services));
	pg_assert_true(pg_waiting_desk_input(array('desk_name' => 'Desk 1', 'desk_services' => array('s9')), $services)['error'] !== '');
	pg_assert_true(pg_waiting_desk_input(array('desk_name' => ' ', 'desk_services' => array('s1')), $services)['error'] !== '');
}

function test_walk_in_queue_places_a_desk_is_edited_in_any_state()
{
	// A service added while the place is open was never called: a desk's
	// services could not be changed (#14342). Edit saves in any state.
	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_places.php');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	pg_assert_contains("UPDATE waiting_desks SET name = ?, services = ?, updated_at = ? WHERE id = ? AND place_id = ?\"", $module, 'the save names no state');
	pg_assert_contains("pg_waiting_desk_save(\$qp_id, \$qp_desk_id", $screen, 'the drawer saves through the module');
	pg_assert_contains("pg_waiting_place_missing(\$qp_place, \$qp_desks)", $screen, 'Open the queue reads the desks\' services');
}

function test_walk_in_queue_places_only_a_closed_desk_is_removed()
{
	// A paused desk still has its staff member and may have a number called
	// to it: removed, that number stayed called to a desk that no longer
	// exists, and nobody could finish it.
	pg_assert_true(pg_waiting_desk_removable('closed'));
	pg_assert_false(pg_waiting_desk_removable('paused'));
	pg_assert_false(pg_waiting_desk_removable('open'));

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_places.php');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	pg_assert_contains("AND place_id = ? AND state = 'closed'", $module, 'the delete keeps the desk unless closed');
	pg_assert_contains("pg_waiting_desk_removable(\$desk['state']) || \$desk['left']", $screen, 'Remove is offered only on a closed desk');
}

function test_walk_in_queue_places_a_removed_key_is_never_given_again()
{
	// The screen posts only the rows left: a removed service's key went to
	// the next new row, so today's numbers of the removed service, the
	// desks that served it and its report rows moved to the new service.
	$place = array(
		'services' => array(array('key' => 's1', 'name' => 'Teller', 'letter' => 'A'), array('key' => 's2', 'name' => 'Loans', 'letter' => 'B'), array('key' => 's3', 'name' => 'Cards', 'letter' => 'C')),
		'settings' => array('priority' => array(array('key' => 'p1', 'name' => 'Elderly'), array('key' => 'p2', 'name' => 'Disabled person'), array('key' => 'p3', 'name' => 'Pregnant'))),
	);
	$post = array(
		'name' => 'Main branch',
		'service_key' => array('s1', 's2', ''), 'service_name' => array('Teller', 'Loans', 'Exchange'), 'service_letter' => array('A', 'B', 'D'),
		'priority_key' => array('p1', 'p2', ''), 'priority_name' => array('Elderly', 'Disabled person', 'Veterans'),
	);
	$read = pg_waiting_place_input($post, $place, '2029-12-01');

	pg_assert_same(array(), $read['errors']);
	pg_assert_same(array('s1', 's2', 's4'), array_column($read['place']['services'], 'key'), 'the removed s3 is not given again');
	pg_assert_same(array('p1', 'p2', 'p4'), array_column($read['place']['settings']['priority'], 'key'), 'the removed p3 is not given again');

	// A later save, after the removal was stored: the highest key given is
	// kept with the settings.
	$stored = array('services' => $read['place']['services'], 'settings' => $read['place']['settings']);
	$stored['services'] = array_slice($stored['services'], 0, 2);
	$stored['settings']['priority'] = array_slice($stored['settings']['priority'], 0, 2);
	$again = pg_waiting_place_input(array(
		'name' => 'Main branch',
		'service_key' => array('s1', 's2', ''), 'service_name' => array('Teller', 'Loans', 'Cash'), 'service_letter' => array('A', 'B', 'E'),
		'priority_key' => array('p1', 'p2', ''), 'priority_name' => array('Elderly', 'Disabled person', 'Children'),
	), pg_waiting_place_decode(array('id' => 1, 'name' => 'Main branch', 'address' => '', 'status' => 'closed', 'services' => json_encode($stored['services']), 'hours' => '{}', 'exceptions' => '{}', 'settings' => json_encode($stored['settings']))), '2029-12-01');

	pg_assert_same(array('s1', 's2', 's5'), array_column($again['place']['services'], 'key'), 's4, removed in an earlier save, is not given again');
	pg_assert_same(array('p1', 'p2', 'p5'), array_column($again['place']['settings']['priority'], 'key'), 'p4, removed in an earlier save, is not given again');
}

// A desk whose person was deleted or disabled with it open can be closed by
// nobody: the next staff member opens it, and it can be removed.
function test_waiting_desk_left_by_a_person_who_is_gone()
{
	pg_assert_true(pg_waiting_desk_left('open', null, 0), 'the account was deleted');
	pg_assert_true(pg_waiting_desk_left('paused', 'ada', 1700000000), 'the account is disabled');
	pg_assert_false(pg_waiting_desk_left('open', 'ada', 0), 'somebody works at it');
	pg_assert_false(pg_waiting_desk_left('closed', null, 0), 'closed as it should be');

	pg_assert_true(pg_waiting_desk_free(array('state' => 'open', 'left' => true)));
	pg_assert_true(pg_waiting_desk_free(array('state' => 'closed', 'left' => false)));
	pg_assert_false(pg_waiting_desk_free(array('state' => 'paused', 'left' => false)));

	$open = pg_test_function_source('pg_waiting_desk_open');
	pg_assert_true(strpos($open, 'pg_waiting_desk_release_left(') !== false && strpos($open, 'pg_waiting_desk_release_left(') < strpos($open, 'UPDATE waiting_desks'), 'freed before it is opened');
	pg_assert_contains('pg_waiting_desk_release_left(', pg_test_function_source('pg_waiting_desk_remove'));
	pg_assert_contains('pg_waiting_desk_free($desk)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/queue_desk.php'), 'the screen offers it');
}

// The add drawer says what a service is, why a place needs one and how its
// numbers begin; the sentence of a refused add says the first of it.
function test_queue_add_place_says_what_a_service_is()
{
	$drawer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_queue_places.php');
	$hint = 'What people take a number for, such as payments or returns. A place needs at least one to give numbers; you can add more later. Its numbers start with A: A-001, A-002.';

	pg_assert_contains('aria-describedby="queue_add_service_help"><div class="pg-field-help" id="queue_add_service_help">\' . h(lang(\'' . $hint . '\'))', $drawer);
	pg_assert_contains('placeholder="\' . h(lang(\'For example: Payments\'))', $drawer);
	pg_assert_contains('placeholder="\' . h(lang(\'For example: City centre shop\'))', $drawer);

	$refused = 'Give the place a name and at least one service: what people take a number for.';
	pg_assert_contains("lang('" . $refused . "')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php'));

	// The label follows the word a booked service has in each language.
	foreach (array('tr' => 'hizmet', 'de' => 'leistung', 'es' => 'servicio', 'fr' => 'service') as $language => $word) {
		pg_assert_contains($word, strtolower((string) lang(array('string' => 'First service', 'language' => $language, 'if_known' => true))), $language);

		foreach (array($hint, $refused) as $text) {
			pg_assert_true(lang(array('string' => $text, 'language' => $language, 'if_known' => true)) !== null, $language . ': ' . $text);
		}
	}
}

// Spaces pass the browser's own check, so the add is refused on the server.
function test_queue_refused_add_keeps_what_was_typed()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_queue_places.php');

	$refused = substr($save, (int) strpos($save, 'if ($qp_new_id === 0) {'));
	$refused = substr($refused, 0, (int) strpos($refused, "go(\$qp_list . '?add=1');"));

	foreach (array('name' => '$qp_new_name', 'service' => '$qp_new_service') as $field => $value) {
		pg_assert_contains("\$qp_list_form->assign_field_value('" . $field . "', " . $value . ');', $refused);
		pg_assert_same(1, preg_match('~id="queue_add_' . $field . '" name="' . $field . '" value="\' \. h\(\$places_add\[\'' . $field . '\'\]\) \. \'"~', $list), 'drawn escaped: ' . $field);
	}

	pg_assert_contains("\$places_add[\$field] = isset(\$_GET['add']) ? (string) \$liveform->get_field_value(\$field) : '';", $list, 'only on the screen the refused add opens');
}

// The desk's drawer and the number's: every refusal leaves its boxes in the
// form before the redirect, and the screen it opens draws them escaped.
function test_queue_refused_desk_and_number_keep_what_was_typed()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	$part = function ($from, $to) use ($screen) {
		$start = strpos($screen, $from);
		pg_assert_true($start !== false, $from);
		$end = strpos($screen, $to, (int) $start);
		pg_assert_true($end !== false, $to);

		return substr($screen, (int) $start, (int) $end - (int) $start);
	};

	foreach (array(
		$part("isset(\$_POST['submit_desk_add'])", "'&add=1');"),
		$part("isset(\$_POST['submit_desk_save'])", "'&edit=' . \$qp_desk_id);"),
	) as $refused) {
		pg_assert_contains("\$liveform->assign_field_value('desk_name', \$qp_desk['name']);", $refused);
		pg_assert_contains("\$liveform->assign_field_value('desk_services', \$qp_desk['services']);", $refused);
	}

	pg_assert_contains("name=\"desk_name\" maxlength=\"100\" required placeholder=\"' . h(lang('Desk 1')) . '\" value=\"' . h(\$qp_desk_shown['name']) . '\"", $screen);
	pg_assert_contains("in_array(\$service['key'], \$qp_desk_shown['services'], true)", $screen);

	$number = $part("isset(\$_POST['submit_number_add'])", "'&number=1');");
	pg_assert_contains('foreach (pg_waiting_number_typed($_POST) as $field => $value) {', $number);
	pg_assert_contains('$liveform->assign_field_value($field, $value);', $number);
	pg_assert_contains("isset(\$_GET['number']) ? (string) \$liveform->get_field_value(\$field) : '';", $screen, 'only on the screen the refused number opens');
	pg_assert_contains("value=\"' . h(\$qp_number_typed[\$name]) . '\"", $screen);
}

// What a refused desk shows: the typed name and choice over the stored desk,
// none ticked included; without a refusal the desk, or every service.
function test_queue_desk_drawer_shows_the_typed_over_the_stored()
{
	$services = array(array('key' => 's1'), array('key' => 's2'));
	$desk = array('id' => 4, 'name' => 'Till', 'services' => array('s2'));

	pg_assert_same(array('name' => '', 'services' => array('s1', 's2')), pg_waiting_desk_shown(null, null, $services, null));
	pg_assert_same(array('name' => 'Till', 'services' => array('s2')), pg_waiting_desk_shown(null, null, $services, $desk));
	pg_assert_same(array('name' => 'Desk "9"', 'services' => array()), pg_waiting_desk_shown('Desk "9"', array(), $services, null), 'none ticked stays none');
	pg_assert_same(array('name' => '', 'services' => array('s1')), pg_waiting_desk_shown('', array('s1'), $services, $desk));
}

// The phone and the e-mail come back as typed: a cleaned one is empty when
// it could not be read.
function test_queue_number_typed_is_what_was_posted()
{
	$typed = pg_waiting_number_typed(array('service' => 's2', 'name' => ' Ada ', 'phone' => 'five five', 'email' => 'ada@', 'party_size' => '3', 'priority' => 'p1', 'booking' => '1', 'token' => 'x'));

	pg_assert_same(array('service' => 's2', 'party_size' => '3', 'name' => 'Ada', 'phone' => 'five five', 'email' => 'ada@', 'priority' => 'p1', 'booking' => '1'), $typed);
	pg_assert_same(array('service' => '', 'party_size' => '', 'name' => '', 'phone' => '', 'email' => '', 'priority' => '', 'booking' => ''), pg_waiting_number_typed(array('name' => array('a'))));
}

function test_queue_refused_set_up_draws_the_hours_as_posted()
{
	$typed = pg_waiting_place_typed_hours(array(
		'hours'   => array('h1a' => '17:00', 'h1b' => '09:00', 'h3c' => '13:00', 'h3d' => array('x')),
		'x_from'  => array('2027-02-10', '', '2027-03-01'),
		'x_to'    => array('2027-02-01', '', ''),
		'x_open'  => array('', '', '12:00'),
		'x_close' => array('', '', '10:00'),
	));

	pg_assert_same(array('17:00', '09:00', '', ''), $typed['week'][1], 'the wrong range is the one to mend');
	pg_assert_same(array('', '', '13:00', ''), $typed['week'][3]);
	pg_assert_same(7, count($typed['week']));
	pg_assert_same(array(
		array('from' => '2027-02-10', 'to' => '2027-02-01', 'open' => '', 'close' => ''),
		array('from' => '2027-03-01', 'to' => '', 'open' => '12:00', 'close' => '10:00'),
	), $typed['rows'], 'an empty row goes, a wrong one stays');

	$empty = pg_waiting_place_typed_hours(array('hours' => 'x', 'x_from' => 'x'));
	pg_assert_same(array('', '', '', ''), $empty['week'][7]);
	pg_assert_same(array(), $empty['rows']);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	pg_assert_contains('$qp_typed_hours = ($qp_input !== null) ? pg_waiting_place_typed_hours($_POST) : null;', $screen);
}

// A drawer opened from its button is empty: what a refusal left goes with Cancel.
function test_queue_drawers_open_empty_from_their_buttons()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/queue_place.js');

	pg_assert_contains("target.hasAttribute('data-pg-queue-empty')", $script);
	pg_assert_same(1, preg_match('~id="qp_number_add"[^>]* data-pg-queue-empty~', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php')));
	pg_assert_same(1, preg_match('~id="queue_add"[^>]* data-pg-queue-empty~', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_queue_places.php')));
}

// After a refused save the row holding the wrong value is the open one.
function test_queue_refused_set_up_opens_the_row_to_mend()
{
	$wrong = function ($post) {
		return pg_waiting_place_input($post + array('name' => 'Shop'), array(), '2027-01-01')['wrong'];
	};

	pg_assert_same(array(), $wrong(array('name' => '')));
	pg_assert_same(array('hours'), $wrong(array('hours' => array('h1a' => '17:00', 'h1b' => '09:00'), 'x_from' => array('2027-02-10'), 'x_to' => array('2027-02-01'))));
	pg_assert_same(array('services', 'hours'), $wrong(array('service_name' => array('Till'), 'service_letter' => array('5'), 'x_from' => array('x'))));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_queue_place.php');
	pg_assert_contains('$qp_attention = empty($qp_input[\'wrong\']) ? $qp_missing : $qp_input[\'wrong\'];', $screen);
	pg_assert_same(3, substr_count($screen, ", \$qp_attention, true), 'html' => "));
}
