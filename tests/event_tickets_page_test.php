<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the holder's tickets page and the my account tickets
 * (includes/fn/event_tickets_page.php, widgets_event_tickets.php): the
 * guest's name from a product form, a ticket's view (its code drawn again,
 * no QR for a void ticket or a code that does not match), the cards, the
 * account rows with their signed links, and the wiring of tickets.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_event_tickets.php');

function event_tickets_page_test_lacks($needle, $haystack, $label = '')
{
	pg_assert_false(strpos((string) $haystack, (string) $needle) !== false, $label);
}

function event_tickets_page_test_key()
{
	return str_repeat('ab', 32);
}

// A ticket row as pg_event_tickets_page_rows() reads it, its hash drawn
// under the test key.
function event_tickets_page_test_row($overrides = array())
{
	$row = $overrides + array(
		'id'                => 9,
		'order_item_id'     => 501,
		'unit'              => 2,
		'product_id'        => 77,
		'calendar_event_id' => 12,
		'recurrence_number' => 0,
		'code_salt'         => str_repeat('c', 32),
		'state'             => 'valid',
		'used_at'           => 0,
		'product_title'     => 'Concert ticket',
	);

	if (!isset($row['code_hash'])) {
		$row['code_hash'] = pg_event_ticket_code_hash(pg_event_ticket_code($row['order_item_id'], $row['unit'], $row['code_salt'], event_tickets_page_test_key()));
	}

	return $row;
}

function event_tickets_page_test_context($overrides = array())
{
	return $overrides + array(
		'event'   => array('name' => 'Jazz night', 'when' => 'Friday, 4 December, 2026 20:00 - 23:00', 'place' => 'Main hall', 'ics_url' => '/tickets.php?o=1&t=x&ics=12-0'),
		'guest'   => '',
		'buyer'   => 'Alex Morgan',
		'number'  => 2,
		'count'   => 4,
		'used_on' => '',
	);
}

function test_event_tickets_page_guest_name_from_the_product_form()
{
	pg_assert_same('Deniz Kaya', pg_event_ticket_guest_name(array(
		array('name' => 'email', 'data' => 'deniz@example.com', 'contact_field' => 'email_address'),
		array('name' => 'first', 'data' => 'Deniz', 'contact_field' => 'first_name'),
		array('name' => 'last', 'data' => 'Kaya', 'contact_field' => 'last_name'),
	)), 'the first and last name fields mapped to the contact');

	pg_assert_same('Sam Carter', pg_event_ticket_guest_name(array(
		array('name' => 'meal', 'data' => 'Vegan', 'contact_field' => ''),
		array('name' => 'guest_name', 'data' => ' Sam Carter ', 'contact_field' => ''),
	)), 'a field whose variable name holds a name');

	pg_assert_same('Ayşe Yılmaz', pg_event_ticket_guest_name(array(
		array('name' => 'ad_soyad', 'data' => 'Ayşe Yılmaz', 'contact_field' => ''),
	)), 'a Turkish name field');

	pg_assert_same('', pg_event_ticket_guest_name(array(
		array('name' => 'username_hint', 'data' => 'x', 'contact_field' => ''),
		array('name' => 'meal', 'data' => 'Vegan', 'contact_field' => ''),
	)), 'no name asked');
}

/** A unit's answers by variable name, mapped to no contact field: the panel offers that on site forms only. */
function _event_tickets_page_answers(array $answers)
{
	$rows = array();

	foreach ($answers as $name => $data) {
		$rows[] = array('name' => $name, 'data' => $data, 'contact_field' => '');
	}

	return $rows;
}

function test_event_tickets_page_guest_name_from_two_name_fields()
{
	foreach (array(
		array('first_name' => 'Anna', 'last_name' => 'Müller'),
		array('last_name' => 'Müller', 'first_name' => 'Anna'),
		array('First Name' => 'Anna', 'Last Name' => 'Müller'),
		array('attendee-firstname' => 'Anna', 'attendee-surname' => 'Müller'),
		array('vorname' => 'Anna', 'nachname' => 'Müller'),
		array('nom' => 'Müller', 'prénom' => 'Anna'),
		array('Adı' => 'Anna', 'Soyadı' => 'Müller'),
		array('nombre' => 'Anna', 'apellidos' => 'Müller'),
		array('ad' => 'Anna', 'soyad' => 'Müller'),
	) as $answers) {
		pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers($answers)), implode(', ', array_keys($answers)));
	}

	pg_assert_same('Anna', pg_event_ticket_guest_name(_event_tickets_page_answers(array('first_name' => 'Anna', 'last_name' => ''))), 'one of the two answered');
	pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers(array('name_surname' => 'Anna Müller'))), 'both in one field');
	pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers(array('nombre_y_apellidos' => 'Anna Müller'))), 'both in one field, Spanish');
}

function test_event_tickets_page_guest_name_is_no_firm_and_no_other_answer()
{
	pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers(array(
		'company_name' => 'Ice Ltd', 'attendee_email' => 'anna@example.com', 'guest_diet' => 'Vegan', 'attendee_name' => 'Anna Müller',
	))), 'the firm, the address and the diet asked before the name');
	pg_assert_same('', pg_event_ticket_guest_name(_event_tickets_page_answers(array('company_name' => 'Ice Ltd', 'emergency_contact_name' => 'Tom'))), 'only names that are not the guest\'s');
	pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers(array('attendee' => 'Anna Müller'))), 'the field is the guest');
	pg_assert_same('Anna Müller', pg_event_ticket_guest_name(_event_tickets_page_answers(array('guest_1' => 'Anna Müller'))), 'a numbered guest');
}

function test_event_tickets_page_guest_name_of_an_examination_candidate()
{
	foreach (array('candidate', 'Candidate', 'candidate_2', 'examinee', 'pupil', 'learner', 'aday') as $name) {
		pg_assert_same('Işık Öztürk', pg_event_ticket_guest_name(_event_tickets_page_answers(array('school' => 'Ada Koleji', $name => 'Işık Öztürk'))), $name);
	}

	// What the ticket is for and who sent the candidate are not the candidate.
	foreach (array(
		array('okul_adi' => 'Ada Koleji', 'aday_adi' => 'Işık', 'aday_soyadi' => 'Öztürk'),
		array('sinav_adi' => 'B2', 'adi' => 'Işık', 'soyadi' => 'Öztürk'),
		array('şirket_adı' => 'Ada A.Ş.', 'ad_soyad' => 'Işık Öztürk'),
		array('nom_ecole' => 'Lycée', 'prenom' => 'Işık', 'nom' => 'Öztürk'),
		array('nom_école' => 'Lycée', 'prénom' => 'Işık', 'nom' => 'Öztürk'),
		array('exam_name' => 'B2', 'name' => 'Işık Öztürk'),
		array('course_name' => 'B2', 'exam_candidate_name' => 'Işık Öztürk'),
		array('school_name' => 'Ada Koleji', 'school_pupil_name' => 'Işık Öztürk'),
	) as $answers) {
		pg_assert_same('Işık Öztürk', pg_event_ticket_guest_name(_event_tickets_page_answers($answers)), implode(', ', array_keys($answers)));
	}

	pg_assert_same('', pg_event_ticket_guest_name(_event_tickets_page_answers(array('okul_adi' => 'Ada Koleji', 'candidate_no' => '17', 'pupil_age' => '12', 'student' => 'Yes'))), 'no name among the answers');
}

function test_event_tickets_page_guest_name_is_not_the_table_or_the_name_before()
{
	// A dinner's form: who to sit with, and a name the guest no longer has.
	foreach (array('table_name', 'friends_name', 'teacher_name', 'maiden_name', 'maiden_surname', 'former_name', 'birth_name', 'surname_at_birth', 'nom_de_naissance') as $name) {
		pg_assert_same('', pg_event_ticket_name_part($name), $name);
	}

	// What the badge shall say is the guest's name, and so is a partner's.
	foreach (array('badge_name', 'name_on_badge', 'partner_name', 'name_today') as $name) {
		pg_assert_same('whole', pg_event_ticket_name_part($name), $name);
	}

	$field = function ($name, $data) {
		return array('name' => $name, 'data' => $data, 'contact_field' => '');
	};

	pg_assert_same('Emma Hughes', pg_event_ticket_guest_name(array($field('maiden_name', 'Clarke'), $field('name', 'Emma Hughes'))));
	pg_assert_same('Emma Hughes', pg_event_ticket_guest_name(array($field('first_name', 'Emma'), $field('surname_at_birth', 'Clarke'), $field('last_name', 'Hughes'))));
	pg_assert_same('', pg_event_ticket_guest_name(array($field('diet', 'Vegan'), $field('table_name', 'Class of 1998'))));

	// The door still finds a guest by the name of their school days.
	pg_assert_true(preg_match('/' . PG_EVENT_TICKET_GUEST_FIELD_PATTERN . '/', 'maiden_name') === 1);
}

function test_event_tickets_page_when_in_the_site_date_format()
{
	$event = array('all_day' => '0', 'start_date_and_time' => '2026-12-04 20:00:00', 'end_date_and_time' => '2026-12-04 23:00:00',
		'show_start_time' => '1', 'show_end_time' => '1');

	pg_assert_same('4.12.2026 20:00 – 23:00', pg_event_ticket_when($event, 'j.n.Y', 'H:i'), 'one evening');
	pg_assert_same('4.12.2026 20:00', pg_event_ticket_when(array('show_end_time' => '0') + $event, 'j.n.Y', 'H:i'), 'no end time shown');
	pg_assert_same('4.12.2026 20:00 – 5.12.2026 02:00', pg_event_ticket_when(array('end_date_and_time' => '2026-12-05 02:00:00') + $event, 'j.n.Y', 'H:i'), 'past midnight');
	pg_assert_same('4.12.2026 – 6.12.2026', pg_event_ticket_when(array('all_day' => '1', 'end_date_and_time' => '2026-12-06 00:00:00') + $event, 'j.n.Y', 'H:i'), 'all-day days only');
	pg_assert_same('12/4/2026 8:00 PM', pg_event_ticket_when(array('show_end_time' => '0') + $event, 'n/j/Y', 'g:i A'), 'twelve hours');
	pg_assert_same('', pg_event_ticket_when(array('start_date_and_time' => 'nonsense') + $event, 'j.n.Y', 'H:i'), 'no date');
}

function test_event_tickets_page_view_draws_the_code_again()
{
	$key = event_tickets_page_test_key();
	$view = pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context());

	pg_assert_true($view['show_code'], 'a valid ticket shows its code');
	pg_assert_same(pg_event_ticket_code(501, 2, str_repeat('c', 32), $key), $view['code'], 'the code drawn from the row');
	pg_assert_same(1, preg_match('/^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$/', $view['code']), 'three groups of four');
	pg_assert_same('Jazz night', $view['title'], 'the event names the ticket');
	pg_assert_same('Alex Morgan', $view['name'], 'the buyer stands in without a guest');
	pg_assert_same('Deniz Kaya', pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context(array('guest' => 'Deniz Kaya')))['name'], 'the guest first');
	pg_assert_same('Concert ticket', pg_event_ticket_view(event_tickets_page_test_row(array('calendar_event_id' => 0)), $key, event_tickets_page_test_context(array('event' => array())))['title'], 'a product ticket keeps the product');
}

function test_event_tickets_page_no_qr_for_void_or_mismatched()
{
	$key = event_tickets_page_test_key();
	$void = pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'void')), $key, event_tickets_page_test_context());
	pg_assert_false($void['show_code'], 'a void ticket shows no code');
	pg_assert_same('', $void['code'], 'and carries none');
	pg_assert_same('', $void['ics_url'], 'nor a calendar file');

	$other = pg_event_ticket_view(event_tickets_page_test_row(), str_repeat('cd', 32), event_tickets_page_test_context());
	pg_assert_false($other['show_code'], 'a code drawn under another key is not shown');

	$bad = pg_event_ticket_view(event_tickets_page_test_row(array('code_hash' => str_repeat('0', 64))), $key, event_tickets_page_test_context());
	pg_assert_false($bad['show_code'], 'a hash that is not the row\'s');

	pg_assert_same('void', pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'odd')), $key, event_tickets_page_test_context())['state'], 'an unknown state is read as void');

	$used = pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'used', 'used_at' => 1700000000)), $key, event_tickets_page_test_context(array('used_on' => '4/12/2026 20:15')));
	pg_assert_true($used['show_code'], 'a used ticket still shows its code');
	pg_assert_same('4/12/2026 20:15', $used['used_on'], 'and when it was checked in');
}

function test_event_tickets_page_cards()
{
	$key = event_tickets_page_test_key();
	$valid = pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context());
	$html = pg_event_ticket_card_html($valid);

	pg_assert_contains('<svg', $html, 'the QR is inline SVG');
	event_tickets_page_test_lacks('<img', $html, 'never a picture at an address');
	pg_assert_contains(h($valid['code']), $html, 'the code is written out');
	pg_assert_contains('Main hall', $html, 'the place');
	pg_assert_contains('ics=12-0', $html, 'Add to calendar');

	$void = pg_event_ticket_card_html(pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'void')), $key, event_tickets_page_test_context()));
	event_tickets_page_test_lacks('<svg', $void, 'a void ticket draws no QR');
	pg_assert_contains('pg-ticket-void', $void, 'and is marked');

	$escaped = pg_event_ticket_card_html(pg_event_ticket_view(event_tickets_page_test_row(), $key,
		event_tickets_page_test_context(array('guest' => '<b>x</b>', 'event' => array('name' => '"><script>', 'when' => '', 'place' => '', 'ics_url' => '')))));
	event_tickets_page_test_lacks('<script>', $escaped, 'the event name is escaped');
	event_tickets_page_test_lacks('<b>x</b>', $escaped, 'the guest name is escaped');

	$page = pg_event_tickets_page_html(array('order_number' => '12340'), array($valid, $valid));
	pg_assert_contains('window.print()', $page, 'Print');
	pg_assert_same(2, substr_count($page, '<article'), 'a card per ticket');
}

function test_event_tickets_page_event_is_over_a_day_after_its_end()
{
	$event = array('all_day' => '0', 'start_date_and_time' => '2026-12-04 20:00:00', 'end_date_and_time' => '2026-12-04 23:00:00');

	pg_assert_false(pg_event_ticket_event_over($event, strtotime('2026-12-04 22:00:00')), 'while it runs');
	pg_assert_false(pg_event_ticket_event_over($event, strtotime('2026-12-05 22:59:59')), 'a day is left for one that runs late or shows no end');
	pg_assert_true(pg_event_ticket_event_over($event, strtotime('2026-12-05 23:00:00')), 'a day later');
	pg_assert_false(pg_event_ticket_event_over(array('all_day' => '1', 'end_date_and_time' => '2026-12-04 00:00:00') + $event, strtotime('2026-12-04 23:59:59')), 'an all-day event lasts its last day');
	pg_assert_false(pg_event_ticket_event_over(array(), strtotime('2026-12-05 23:00:00')), 'no date, no claim');
	pg_assert_true(pg_event_ticket_event_over(array('end_date_and_time' => '') + $event, strtotime('2026-12-06 00:00:00')), 'the start stands in for a missing end');
}

function test_event_tickets_page_past_event_promises_no_entrance()
{
	$key = event_tickets_page_test_key();
	$event = event_tickets_page_test_context()['event'] + array('over' => true);
	$past = pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context(array('event' => $event)));
	$card = pg_event_ticket_card_html($past);

	pg_assert_contains(h(lang('Event is over')), $card, 'says so');
	event_tickets_page_test_lacks('pg-tone-teal', $card, 'not as a valid ticket');
	event_tickets_page_test_lacks('ics=12-0', $card, 'no Add to calendar');
	pg_assert_contains('<svg', $card, 'the ticket itself is still shown');

	$entrance = h(lang('Show the QR code of each ticket at the entrance. Keep this link to yourself: whoever holds it can open your tickets.'));
	event_tickets_page_test_lacks($entrance, pg_event_tickets_page_html(array('order_number' => '1'), array($past)), 'no entrance to show it at');

	$next = pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context());
	pg_assert_contains($entrance, pg_event_tickets_page_html(array('order_number' => '1'), array($past, $next)), 'another event is still to come');

	$used = pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'used', 'used_at' => 1700000000)), $key, event_tickets_page_test_context(array('event' => $event)));
	pg_assert_contains(h(lang('Used')), pg_event_ticket_card_html($used), 'a used ticket stays used');
}

function test_event_tickets_page_account_rows_carry_signed_links()
{
	$key = event_tickets_page_test_key();
	$view = pg_event_tickets_account_view(array(
		array('id' => 41, 'order_number' => '12340', 'order_date' => 1763460000, 'tickets' => 4, 'valid' => 4, 'titles' => 'Jazz night'),
		array('id' => 38, 'order_number' => '12288', 'order_date' => 1759400000, 'tickets' => 2, 'valid' => 0, 'titles' => 'Autumn concert'),
	), $key, '/tickets.php', 'j/n/Y');

	pg_assert_same(2, count($view), 'one row per order');
	pg_assert_same('/tickets.php?o=41&t=' . pg_event_tickets_link_token(41, $key), $view[0]['url'], 'the signed link');
	pg_assert_true(pg_event_tickets_link_token_valid(41, substr($view[0]['url'], strpos($view[0]['url'], '&t=') + 3), $key), 'its token opens the page');
	pg_assert_same('success', $view[0]['tone'], 'valid tickets');
	pg_assert_same('secondary', $view[1]['tone'], 'none valid');
	pg_assert_same(array(), pg_event_tickets_account_view(array(array('id' => 41, 'order_number' => '1', 'order_date' => 0, 'tickets' => 1, 'valid' => 1, 'titles' => '')), '', '/tickets.php', 'j/n/Y'), 'no link without the key');

	$html = pg_event_tickets_account_html($view);
	pg_assert_contains(h($view[0]['url']), $html, 'the section links each order');
	pg_assert_same('', pg_event_tickets_account_html(array()), 'no section without tickets');

	$rows = pg_sw_list_account_ticket_rows(7, $view);
	pg_assert_same(array(7), array_keys($rows['account.tickets']), 'filed under the account');
	pg_assert_same($view[1]['url'], $rows['account.tickets'][7][1]['__tickets_url'], 'the row carries the link');
}

function test_event_tickets_page_wiring()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/tickets.php');
	pg_assert_contains('pg_event_tickets_page_find(', $page, 'the link is checked');
	pg_assert_contains("Referrer-Policy: no-referrer", $page, 'the signed address is not passed on');
	pg_assert_contains('no-store', $page, 'nor kept by a cache');
	pg_assert_contains('noindex', $page, 'nor indexed');

	$find = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
	pg_assert_true(strpos($find, 'pg_event_tickets_link_token_valid(') < strpos($find, 'FROM orders'), 'the token is checked before the order is read');

	$extras = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	pg_assert_contains("\$out['flags']['has_tickets']", $extras, 'my account sets the flag');
	pg_assert_contains("\$out['sections']['tickets']", $extras, 'and the section');

	$lists = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_sources.php');
	pg_assert_contains("'account.tickets' => array(", $lists, 'the list is registered');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("'account.tickets': {", $js, 'the designer knows the list');
	pg_assert_contains("function _sdAccountTicketsHtml(", $js, 'and draws the section\'s twin');
	pg_assert_contains("['has_tickets',", $js, 'and the flag');
}

// An order of one ticket said "1 tickets" under its heading.
function test_event_tickets_page_one_ticket_is_singular()
{
	$view = pg_event_ticket_view(event_tickets_page_test_row(), event_tickets_page_test_key(), event_tickets_page_test_context(array('number' => 1, 'count' => 1)));
	$html = pg_event_tickets_page_html(array('order_number' => '1042'), array($view));

	pg_assert_contains('1 ticket<', $html, 'one ticket');
	event_tickets_page_test_lacks('1 tickets', $html, 'never "1 tickets"');
	pg_assert_contains('2 tickets<', pg_event_tickets_page_html(array('order_number' => '1042'), array($view, $view)), 'two tickets');
}

// A ticket a refunded return voided said "its order was cancelled" while
// the order stood: only a cancelled order's ticket says so.
function test_event_tickets_page_names_the_child_and_not_the_parent_who_filled_the_form_in()
{
	foreach (array(
		array('parent_name' => 'Mary Jones', 'child_name' => 'Tom Jones'),
		array('Name of the mother' => 'Mary Jones', 'doctor_name' => 'Dr Ellis', 'child_name' => 'Tom Jones'),
		array('guardian_first_name' => 'Mary', 'guardian_last_name' => 'Jones', 'first_name' => 'Tom', 'last_name' => 'Jones'),
		array('veli_ad_soyad' => 'Mary Jones', 'ad_soyad' => 'Tom Jones'),
		array('child_name' => 'Tom Jones', 'parent_first_name' => 'Mary', 'parent_last_name' => 'Jones'),
		array('contact_name' => 'Mary Jones', 'name' => 'Tom Jones'),
	) as $answers) {
		pg_assert_same('Tom Jones', pg_event_ticket_guest_name(_event_tickets_page_answers($answers)), implode(', ', array_keys($answers)));
	}

	// Two brothers in two groups, one parent: their tickets differ.
	$rows = array();

	foreach (array(1 => 'Tom Jones', 2 => 'Sam Jones') as $item_id => $child) {
		foreach (array('parent_name' => 'Mary Jones', 'child_name' => $child) as $name => $data) {
			$rows[] = array('order_item_id' => $item_id, 'quantity_number' => 1, 'name' => $name, 'data' => $data, 'contact_field' => null);
		}
	}

	pg_assert_same(array(1 => array(1 => 'Tom Jones'), 2 => array(1 => 'Sam Jones')), pg_event_tickets_guest_names_from_rows($rows));

	// The only name the form asked for still says more than the buyer's.
	pg_assert_same('Mary Jones', pg_event_ticket_guest_name(_event_tickets_page_answers(array('parent_name' => 'Mary Jones', 'diet' => 'None'))));
}

function test_event_tickets_page_reads_from_the_order_all_it_writes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
	$views = substr($source, strpos($source, 'function pg_event_tickets_page_views('));

	pg_assert_same(1, preg_match('/"SELECT ([a-z_, ]+)\s+FROM orders/', $source, $select), 'the order\'s own read');
	$columns = explode(', ', trim($select[1]));

	// The buyer's name is written in the order of their country.
	preg_match_all('/\$order\[\'([a-z_]+)\'\]/', $views, $read);
	pg_assert_true(in_array('billing_country', $read[1], true));

	foreach (array_unique($read[1]) as $column) {
		pg_assert_true(in_array($column, $columns, true), $column);
	}
}

function test_event_tickets_page_void_says_why()
{
	$key = event_tickets_page_test_key();
	$row = event_tickets_page_test_row(array('state' => 'void'));

	$returned = pg_event_ticket_card_html(pg_event_ticket_view($row, $key, event_tickets_page_test_context(array('order_cancelled' => false))));
	pg_assert_contains('it was returned', $returned, 'a returned ticket');
	event_tickets_page_test_lacks('its order was cancelled', $returned, 'is not called cancelled');

	$cancelled = pg_event_ticket_card_html(pg_event_ticket_view($row, $key, event_tickets_page_test_context(array('order_cancelled' => true))));
	pg_assert_contains('its order was cancelled', $cancelled, 'a cancelled order\'s ticket');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
	pg_assert_contains("'order_cancelled' => ((string) (\$order['status'] ?? '') === 'cancelled')", $source, 'the page hands in the order\'s status');
}

// The ticket of a deleted event, or of a date taken off the calendar, said
// "Valid", offered the date to the calendar and asked for its QR code at an
// entrance nobody stands at.
function test_event_tickets_page_date_off_the_calendar_is_not_valid()
{
	$key = event_tickets_page_test_key();
	$gone = pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context(array('gone' => true)));
	$card = pg_event_ticket_card_html($gone);

	pg_assert_contains(h(lang('Not on the calendar')), $card, 'the pill says so');
	pg_assert_contains(h(lang('This event date is no longer on the calendar. Please contact us about your ticket.')), $card, 'and what to do');
	event_tickets_page_test_lacks('pg-tone-teal', $card, 'not as a valid ticket');
	event_tickets_page_test_lacks('ics=12-0', $card, 'no Add to calendar');
	pg_assert_contains('Main hall', $card, 'which date it was stays readable');

	$entrance = h(lang('Show the QR code of each ticket at the entrance. Keep this link to yourself: whoever holds it can open your tickets.'));
	event_tickets_page_test_lacks($entrance, pg_event_tickets_page_html(array('order_number' => '1'), array($gone)), 'no entrance to show it at');

	$event = event_tickets_page_test_context()['event'] + array('over' => true);
	$past = pg_event_ticket_card_html(pg_event_ticket_view(event_tickets_page_test_row(), $key, event_tickets_page_test_context(array('gone' => true, 'event' => $event))));
	pg_assert_contains(h(lang('Event is over')), $past, 'a date that has passed is over');

	$used = pg_event_ticket_card_html(pg_event_ticket_view(event_tickets_page_test_row(array('state' => 'used', 'used_at' => 1700000000)), $key, event_tickets_page_test_context(array('gone' => true))));
	pg_assert_contains(h(lang('Used')), $used, 'a used ticket stays used');
	event_tickets_page_test_lacks('ics=12-0', $used, 'but its date is not offered to the calendar');

	$product = pg_event_ticket_view(event_tickets_page_test_row(array('calendar_event_id' => 0)), $key, event_tickets_page_test_context(array('event' => array())));
	pg_assert_contains(h(lang('Valid')), pg_event_ticket_card_html($product), 'a ticket product has no date to lose');
}

function test_event_tickets_page_asks_whether_the_date_is_gone()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

	pg_assert_contains("'gone'    => \$gone[\$pair] ?? false", $source, 'the page asks for each date');
	pg_assert_contains('pg_calendar_event_date_gone_now((int) $match[1], (int) $match[2])', $source, 'and gives no calendar file for it');
}

// The place "Studio <2" stood as "Studio" on the ticket and at the door,
// while the event's page and its calendar file wrote it whole.
function test_event_tickets_page_place_keeps_a_less_than_sign()
{
	eval('namespace pg_event_tickets_place;
		function get_calendar_event($id, $number) { return array("id" => $id, "name" => "Wreath <3 & tea", "location" => $GLOBALS["event_tickets_place"]); }
		function db_item($query) { return array("show_start_time" => 1, "show_end_time" => 1); }
		function pg_event_ticket_when($event, $date, $time) { return ""; }
		function pg_event_ticket_event_over($event, $now) { return false; }
		function pg_sw_default_date_format($type) { return "Y"; }
		' . pg_test_function_source('pg_event_tickets_page_event'));

	foreach (array('Studio <2' => 'Studio <2', '<b>Hall</b> A &amp; B' => 'Hall A & B', 'Studio <script>x' => 'Studio x') as $stored => $shown) {
		$GLOBALS['event_tickets_place'] = $stored;
		$event = \pg_event_tickets_place\pg_event_tickets_page_event(1, 0);
		pg_assert_same($shown, $event['place'], $stored);
		pg_assert_same('Wreath <3 & tea', $event['name']);
	}

	unset($GLOBALS['event_tickets_place']);

	foreach (array('event_check_in.php', 'event_check_in_list.php') as $file) {
		event_tickets_page_test_lacks("strip_tags((string) \$date['location']", $source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
		event_tickets_page_test_lacks("strip_tags((string) \$event['location']", $source, $file);
	}
}
