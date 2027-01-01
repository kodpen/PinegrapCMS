<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of volunteer programmes
 * (includes/fn/volunteer_programmes.php): the Set-up form read and cleaned,
 * what a programme still misses, who sees it, an application's answers,
 * the age, the documents pill, the state moves and the messages.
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

function _volunteer_programme_test_post($overrides = array())
{
	return $overrides + array(
		'name'             => '  Food bank  ',
		'page_id'          => '40',
		'field_skills'     => 'skills',
		'field_birth_date' => 'birth',
		'field_free_days'  => 'unknown_field',
		'role_row'         => array('r2', 'n1', 'n2'),
		'role_name'        => array('Driver', 'Packer', ''),
		'role_skills'      => array('driving, first aid, driving', '', 'x'),
		'role_documents'   => array('Criminal record certificate', '', ''),
		'role_trainings'   => array('r2' => array('12', '99'), 'n1' => array('13')),
		'cutoff_hours'     => '48',
		'min_age'          => '16',
		'swap_approval'    => '1',
		'call_days'        => '99',
		'call_channels'    => array('sms', 'fax', 'email'),
		'text'             => array('welcome' => array('subject' => 'Welcome, {name}', 'body' => 'Hello')),
		'coordinators'     => array('7', '8', '7', '1000'),
	);
}

function test_volunteer_programme_input_cleans_the_set_up_form()
{
	$read = pg_volunteer_programme_input(_volunteer_programme_test_post(), array(40, 41), array('skills', 'birth', 'days'), array(12, 13), array(7, 8));
	$programme = $read['programme'];

	pg_assert_same(array(), $read['errors']);
	pg_assert_same('Food bank', $programme['name']);
	pg_assert_same(40, $programme['page_id']);
	pg_assert_same(array('skills' => 'skills', 'birth_date' => 'birth', 'free_days' => ''), $programme['form_fields'], 'a field not on the form is dropped');
	pg_assert_same(array('r2', 'r3'), array_keys($programme['roles']), 'the stored key stays, a new row takes the next free one, a row with no name goes');
	pg_assert_same(array('name' => 'Driver', 'skills' => array('driving', 'first aid'), 'trainings' => array(12), 'documents' => array('Criminal record certificate')), $programme['roles']['r2']);
	pg_assert_same(array(13), $programme['roles']['r3']['trainings']);
	pg_assert_same(48, $programme['cutoff_hours']);
	pg_assert_same(16, $programme['min_age']);
	pg_assert_same(1, $programme['swap_approval']);
	pg_assert_same(14, $programme['call_days'], 'held to its top');
	pg_assert_same(array('email', 'sms'), $programme['call_channels']);
	pg_assert_same(array(7, 8), $programme['coordinators'], 'a panel user once, an unknown id dropped');
	pg_assert_same('Welcome, {name}', $programme['texts']['welcome']['subject']);
	pg_assert_same('', $programme['texts']['call']['body']);
}

function test_volunteer_roles_input_never_gives_a_removed_role_key_to_a_new_role()
{
	// r3 was removed in an earlier save, but shifts and sign-ups still carry
	// it: a new role must not take its key and inherit its places.
	$post = array('role_row' => array('r1', 'n1'), 'role_name' => array('Packer', 'Cook'), 'role_trainings' => array());
	$roles = pg_volunteer_roles_input($post, array(), array('r1', 'r3', 'x'));
	pg_assert_same(array('r1', 'r4'), array_keys($roles), 'a new role takes a key past every key used before');

	$read = pg_volunteer_programme_input(_volunteer_programme_test_post(), array(40), array(), array(), array(), array('r2', 'r5'));
	pg_assert_same(array('r2', 'r6'), array_keys($read['programme']['roles']), 'the Set-up form passes the used keys on');

	pg_assert_same(array('r1', 'r2'), array_keys(pg_volunteer_roles_input($post, array())), 'with no used keys the next free one is taken');
}

function test_volunteer_programme_input_refuses_a_missing_name_and_a_foreign_form()
{
	$read = pg_volunteer_programme_input(_volunteer_programme_test_post(array('name' => ' ', 'page_id' => '99')), array(40), array(), array(), array());

	pg_assert_same(2, count($read['errors']));
	pg_assert_same(0, $read['programme']['page_id']);
	pg_assert_same(PG_VOLUNTEER_CUTOFF_HOURS, pg_volunteer_programme_input(array('cutoff_hours' => 'x'), array(), array(), array(), array())['programme']['cutoff_hours']);
}

function test_volunteer_programme_missing_names_what_is_not_set()
{
	pg_assert_same(array('form', 'roles', 'coordinators'), pg_volunteer_programme_missing(array('page_id' => 0, 'roles' => array(), 'coordinators' => array())));
	pg_assert_same(array(), pg_volunteer_programme_missing(array('page_id' => 4, 'roles' => array('r1' => array('name' => 'A')), 'coordinators' => array(3))));
}

function test_volunteer_programme_is_seen_by_staff_and_its_coordinators()
{
	$programme = array('coordinators' => array(7, 8));

	pg_assert_true(pg_volunteer_user_sees($programme, array('id' => 1, 'role' => 2)));
	pg_assert_true(pg_volunteer_user_sees($programme, array('id' => '8', 'role' => 3)));
	pg_assert_false(pg_volunteer_user_sees($programme, array('id' => 9, 'role' => 3)));
}

function test_volunteer_application_values_read_skills_birth_date_and_free_days()
{
	$answers = array('skills' => array('Driving', ' first aid '), 'birth' => '2010-05-20', 'days' => array('Monday', 'sat', '3', 'someday'));
	$values = pg_volunteer_application_values($answers, array('skills' => 'skills', 'birth_date' => 'birth', 'free_days' => 'days'));

	pg_assert_same(array('Driving', 'first aid'), $values['skills']);
	pg_assert_same('2010-05-20', $values['birth_date']);
	pg_assert_same(array(1, 3, 6), array_keys($values['hours']), 'days by name, short name or number');
	pg_assert_same(array(array('00:00', '24:00')), $values['hours'][1], 'a free day is free all day');

	$none = pg_volunteer_application_values(array('birth' => '20 May'), array('birth_date' => 'birth'));

	pg_assert_same(array(), $none['skills']);
	pg_assert_same('', $none['birth_date'], 'an unreadable date is not kept');
	pg_assert_same(array(), $none['hours'], 'no free days given: no limit');
}

function test_volunteer_age_counts_whole_years()
{
	pg_assert_same(16, pg_volunteer_age('2010-05-20', '2026-05-20'));
	pg_assert_same(15, pg_volunteer_age('2010-05-20', '2026-05-19'));
	pg_assert_same(null, pg_volunteer_age('', '2026-05-19'));
}

function test_volunteer_documents_state_for_the_applications_pill()
{
	$kinds = array('Criminal record certificate');
	$today = '2026-11-22';

	pg_assert_same('', pg_volunteer_documents_state(array(), array(), $today), 'no document needed');
	pg_assert_same('missing', pg_volunteer_documents_state(array(), $kinds, $today));
	pg_assert_same('missing', pg_volunteer_documents_state(array(array('kind' => 'Criminal record certificate', 'valid_until' => '2026-11-21')), $kinds, $today), 'ended yesterday');
	pg_assert_same('running_out', pg_volunteer_documents_state(array(array('kind' => 'Criminal record certificate', 'valid_until' => '2026-12-22')), $kinds, $today), 'ends within 30 days');
	pg_assert_same('valid', pg_volunteer_documents_state(array(array('kind' => 'Criminal record certificate', 'valid_until' => '2026-12-23')), $kinds, $today));

	// A kind the 60-character cut left with a space at its end is stored
	// trimmed by the upload; the pill matches it as the fit rule does.
	$cut = pg_volunteer_list_text(str_repeat('a', 59) . ' b');
	pg_assert_same(' ', mb_substr($cut[0], -1), 'the cut leaves a space');
	$upload = pg_volunteer_doc_input_check(array('kind' => $cut[0], 'valid_until' => '2027-03-01'), $cut, $today);
	pg_assert_same('valid', pg_volunteer_documents_state(array(array('kind' => $upload['kind'], 'valid_until' => '2027-03-01')), $cut, $today), 'the stored kind counts');
}

function test_volunteer_state_moves()
{
	pg_assert_true(pg_volunteer_state_move_allowed('applied', 'active'));
	pg_assert_true(pg_volunteer_state_move_allowed('active', 'paused'));
	pg_assert_true(pg_volunteer_state_move_allowed('paused', 'active'));
	pg_assert_true(pg_volunteer_state_move_allowed('paused', 'left'));
	pg_assert_false(pg_volunteer_state_move_allowed('left', 'active'), 'a volunteer who left applies again');
	pg_assert_false(pg_volunteer_state_move_allowed('applied', 'paused'));
}

function test_volunteer_message_fills_the_names_or_takes_the_standard_text()
{
	$texts = array('welcome' => array('subject' => 'Welcome to {programme}', 'body' => ''));
	$message = pg_volunteer_message($texts, 'welcome', array('name' => 'Ada', 'programme' => 'Food bank'));

	pg_assert_same('Welcome to Food bank', $message['subject']);
	pg_assert_true(strpos($message['body'], 'Ada') !== false, 'the standard text names the volunteer');
}

// A volunteer without a first name leaves no space before the comma, in the
// standard text and in the programme's own; {name} stays in the Set-up form.
function test_volunteer_message_without_a_name()
{
	foreach (array('welcome', 'call', 'reminder', 'thanks') as $kind) {
		$message = pg_volunteer_message(array(), $kind, array('name' => ' ', 'programme' => 'Food bank'));
		pg_assert_same(0, strpos($message['body'], "Hello,\n\n"), $kind);
	}

	$own = array('welcome' => array('subject' => 'Welcome {name}!', 'body' => "Dear {name},\nsee you at {programme}."));
	$message = pg_volunteer_message($own, 'welcome', array('name' => '', 'programme' => 'Food bank'));
	pg_assert_same('Welcome!', $message['subject']);
	pg_assert_same("Dear,\nsee you at Food bank.", $message['body']);

	$message = pg_volunteer_message($own, 'welcome', array('name' => 'Ada', 'programme' => 'Food bank'));
	pg_assert_same('Welcome Ada!', $message['subject']);
	$message = pg_volunteer_message(array(), 'welcome', array('name' => '{name}', 'programme' => '{programme}'));
	pg_assert_same(0, strpos($message['body'], "Hello {name},\n\n"), 'the placeholder of the Set-up form');
}

// The profile leads to a contact only when the volunteer is still that
// number's, and the reader may open it.
function test_volunteer_person_links_open_their_own_contact_alone()
{
	$person = array('contact_id' => 7, 'card_id' => 7, 'form_id' => 12);

	pg_assert_contains('href="edit_contact.php?id=7"', pg_volunteer_person_links($person, true, true));
	pg_assert_contains('href="edit_submitted_form.php?id=12"', pg_volunteer_person_links($person, true, true));

	foreach (array(array(array('card_id' => null) + $person, true), array($person, false)) as $case) {
		$links = pg_volunteer_person_links($case[0], $case[1], true);
		pg_assert_false(strpos($links, 'edit_contact.php'));
		pg_assert_same(0, strpos($links, '<a class="pg-link" href="edit_submitted_form.php?id=12"'), 'the application stays');
	}

	pg_assert_same('', pg_volunteer_person_links(array('card_id' => null, 'form_id' => 0) + $person, true, true));
	pg_assert_contains('contacts.id AS card_id', pg_test_function_source('pg_volunteer_people'), 'the contact of the join, which asks for the day');
	pg_assert_contains("pg_can_open_contact(\$user, (int) \$vp_person['card_id'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_volunteer_programme.php'));
}

// A coordinator runs a programme without the right to manage forms: the
// application's link, which Edit Submitted Form would refuse, is not drawn.
function test_volunteer_person_links_leave_out_an_application_the_reader_may_not_open()
{
	$person = array('contact_id' => 7, 'card_id' => 7, 'form_id' => 12);

	$links = pg_volunteer_person_links($person, true, false);
	pg_assert_contains('href="edit_contact.php?id=7"', $links);
	pg_assert_false(strpos($links, 'edit_submitted_form.php'));
	pg_assert_same('', pg_volunteer_person_links($person, false, false), 'neither: no row in the drawer');

	pg_assert_true(pg_volunteer_application_opens(array('role' => 2), 12), 'a manager opens every submission');
	pg_assert_false(pg_volunteer_application_opens(array('role' => 3, 'manage_forms' => false), 12), 'without the right to manage forms');
	pg_assert_false(pg_volunteer_application_opens(array('role' => 3, 'manage_forms' => true), 0), 'no application');
	pg_assert_contains("pg_volunteer_application_opens(\$user, (int) \$vp_person['form_id'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_volunteer_programme.php'));
}

function test_volunteer_roles_live_drops_deleted_courses_from_trainings()
{
	$roles = array(
		'driver' => array('name' => 'Driver', 'skills' => array('driving'), 'trainings' => array(12, 99, '13'), 'documents' => array()),
		'packer' => array('name' => 'Packer', 'skills' => array(), 'trainings' => array(99), 'documents' => array()),
		'helper' => array('name' => 'Helper', 'skills' => array(), 'documents' => array()),
	);
	$live = pg_volunteer_roles_live($roles, array(12, 13, 14));

	pg_assert_same(array(12, 13), $live['driver']['trainings'], 'course 99 was deleted');
	pg_assert_same(array(), $live['packer']['trainings'], 'only a deleted course: no training needed');
	pg_assert_same('Driver', $live['driver']['name']);
	pg_assert_same(array('driving'), $live['driver']['skills']);
	pg_assert_false(isset($live['helper']['trainings']), 'a role without trainings is left as it is');
	pg_assert_same(array(), pg_volunteer_fit_reasons(array('state' => 'active', 'trainings' => array()), $live['packer'], array('id' => 1, 'start' => '2026-12-20 09:00:00', 'end' => '2026-12-20 12:00:00')), 'nobody is asked for a deleted course');
}
