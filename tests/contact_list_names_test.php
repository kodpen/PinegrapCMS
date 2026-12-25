<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names and marks of the contacts list (view_contacts.php and
 * includes/fn/contact_list.php): one Website filter, labels that point at
 * their own field, the group counts in the panel's number format, a named
 * row check box, a readable Opt-In mark and silent icon words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $contact_list_names_test_name => $contact_list_names_test_value) {
	if (!defined($contact_list_names_test_name)) {
		define($contact_list_names_test_name, $contact_list_names_test_value);
	}
}

function contact_list_names_test_source()
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');
}

function contact_list_names_test_contact($fields)
{
	return array_merge(array(
		'id' => '15', 'image' => '', 'file_id' => '0', 'first_name' => '', 'last_name' => '', 'company' => '',
		'business_phone' => '', 'home_phone' => '', 'mobile_phone' => '', 'email_address' => '', 'opt_in' => '1',
		'last_modified_username' => '', 'user_id' => null, 'user_username' => null, 'user_role' => null, 'timestamp' => time(),
	), $fields);
}

function test_contact_list_names_one_website_filter()
{
	$source = contact_list_names_test_source();

	pg_assert_same(1, substr_count($source, 'id="website" name="website"'), 'a second box with the same name sends an empty value last and the filter is dropped');
	pg_assert_same(1, substr_count($source, '<label for="website"'));
}

function test_contact_list_names_labels_point_at_their_field()
{
	$source = contact_list_names_test_source();

	pg_assert_contains('<label for="expiration_date" class="pg-field-label">\' . lang(\'Membership Expiration Date\')', $source);
	pg_assert_same(1, substr_count($source, '<label for="member_id"'), 'Member ID has one label');
	pg_assert_true(strpos($source, '$output_opt_status = lang(\'Opt-In\');') === false, 'My Subscribers shows the status in a box the label names');
	pg_assert_contains('id="opt_in_status" name="fake_opt_in_status"', $source);
}

function test_contact_list_names_group_counts_formatted()
{
	$source = contact_list_names_test_source();

	pg_assert_true(strpos($source, '(\' . $number_of_contacts . \')') === false, 'a raw count reads 1234 where the select shows 1.234');
	pg_assert_contains('[\' . lang(\'None\') . \'] (\' . pg_format_number(get_number_of_contacts(', $source);
}

function test_contact_list_names_silent_icon_words()
{
	$source = contact_list_names_test_source();

	foreach (array('filter_list', 'sync', 'healing', 'radio_button_checked', 'radio_button_unchecked', 'delete') as $word) {
		pg_assert_true(preg_match('/<(span|i) class="material-icons[^"]*">' . $word . '</', $source) === 0, $word . ' is read before the label');
	}

	pg_assert_true(strpos($source, 'aria-label="Button Bar"') === false);
	pg_assert_true(strpos($source, 'aria-label="data edit buttons ') === false);
	pg_assert_contains('pg_list_table_html($list_source, $list_page, lang($heading), $output_bulk_buttons)', $source, 'the selected-row buttons sit in the selection bar');
	// pg_screen_toolbar() names the bar with lang('Button Bar').
	pg_assert_contains('pg_screen_toolbar(array(', $source, 'the bar is the shared toolbar, named by it');
}

function test_contact_list_names_row_edit_link()
{
	$label = function ($name) {
		return 'aria-label="' . h(lang(array('string' => 'Edit {var:1}', 'vars' => $name))) . '"';
	};

	$row = pg_contact_list_row(contact_list_names_test_contact(array('first_name' => '<b>Ali</b>', 'last_name' => 'Veli', 'company' => 'Acme', 'email_address' => 'a@x')), array('role' => 0), 'default', '', '');
	pg_assert_contains($label('<b>Ali</b> Veli'), $row['cells']['picture']['html'], 'the name first');

	$row = pg_contact_list_row(contact_list_names_test_contact(array('company' => 'Acme', 'email_address' => 'a@x')), array('role' => 0), 'default', '', '');
	pg_assert_contains($label('Acme'), $row['cells']['picture']['html'], 'then the company');

	$row = pg_contact_list_row(contact_list_names_test_contact(array('email_address' => 'a@x')), array('role' => 0), 'default', '', '');
	pg_assert_contains($label('a@x'), $row['cells']['picture']['html'], 'then the e-mail address');
}

function test_contact_list_names_opt_in_mark()
{
	$row = pg_contact_list_row(contact_list_names_test_contact(array('email_address' => 'a@x')), array('role' => 0), 'default', '', '');

	pg_assert_contains('<span class="material-icons" aria-hidden="true">task_alt</span>', $row['cells']['opt_in']['html']);
	pg_assert_contains('<span class="visually-hidden">' . h(lang('Yes')) . '</span>', $row['cells']['opt_in']['html']);

	$row = pg_contact_list_row(contact_list_names_test_contact(array('opt_in' => '0')), array('role' => 0), 'default', '', '');
	pg_assert_same('', $row['cells']['opt_in']['html']);
}

// Below 768 px a card shows the first columns only: a contact with nothing in
// them was a "?" and no word. The heading stands beside the picture there.
function test_contact_list_names_phone_card_heading()
{
	$row = function ($fields, $filter = 'default') {
		return pg_contact_list_row(contact_list_names_test_contact($fields), array('role' => 0), $filter, '', '')['cells'];
	};
	$heading = function ($name) {
		return '<span class="md:d-none">' . h($name) . '</span></a>';
	};

	pg_assert_contains($heading('<b>Ali</b> Veli'), $row(array('first_name' => '<b>Ali</b>', 'last_name' => 'Veli'))['picture']['html'], 'the full name');
	pg_assert_contains($heading('Acme'), $row(array('company' => 'Acme', 'email_address' => 'a@x'))['picture']['html'], 'the company');
	pg_assert_contains($heading('info@example.test'), $row(array('email_address' => 'info@example.test', 'mobile_phone' => '555'))['picture']['html'], 'the e-mail address before a phone number');
	pg_assert_contains($heading('0212 555'), $row(array('business_phone' => '0212 555', 'mobile_phone' => '0532 555'))['picture']['html'], 'the first phone number');
	pg_assert_contains($heading('0532 555'), $row(array('business_phone' => ' ', 'mobile_phone' => '0532 555'))['picture']['html'], 'any phone number');

	$none = $row(array())['picture']['html'];
	pg_assert_contains($heading(lang('No name')), $none, 'never an empty heading');
	pg_assert_contains('aria-label="' . h(lang(array('string' => 'Edit {var:1}', 'vars' => lang('No name')))) . '"', $none, 'the link names what the card says');

	foreach (array('first_name', 'last_name', 'company') as $column) {
		pg_assert_same('', $row(array('email_address' => 'a@x'))[$column]['html'], 'the columns stay as they are');
	}
}

// Hot Contacts prints the name in a column of its own, so its card gets the
// heading only where that column is empty.
function test_contact_list_names_phone_card_heading_hot_contacts()
{
	$row = function ($fields) {
		return pg_contact_list_hot_row(contact_list_names_test_contact($fields), 'hot_contacts', '<span>AV</span>', '', false)['cells'];
	};

	pg_assert_true(strpos($row(array('email_address' => 'a@x'))['picture']['html'], 'md:d-none') === false, 'the name is not said twice');
	pg_assert_contains('>0532 555</span></a>', $row(array('mobile_phone' => '0532 555'))['picture']['html'], 'a phone number alone');
}

function test_contact_list_names_picture_letters()
{
	$picture = function ($fields) {
		return pg_contact_list_row(contact_list_names_test_contact($fields), array('role' => 0), 'default', '', '')['cells']['picture']['html'];
	};

	pg_assert_contains('>IE</', $picture(array('email_address' => 'info@example.test')), 'the letters of the e-mail address');
	pg_assert_contains('>AY</', $picture(array('first_name' => 'Ali', 'last_name' => 'Yurt', 'email_address' => 'info@example.test')), 'the name before it');
	pg_assert_contains('>?</', $picture(array('mobile_phone' => '0532 555')), 'a phone number has no letters');
}
