<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact form shared by the create and the edit screens
 * (includes/forms/contact_form.php): the column values a posted contact is
 * saved with, the commission rate the affiliate card shows, the contact
 * group switches, and that both screens use the shared form and the token.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

function test_contact_form_posted()
{
	pg_assert_same('Ayşe', pg_contact_form_posted(array('first_name' => 'Ayşe'), 'first_name'), 'posted text');
	pg_assert_same('1', pg_contact_form_posted(array('opt_in' => 1), 'opt_in'), 'number as text');
	pg_assert_same('', pg_contact_form_posted(array(), 'first_name'), 'missing field');
	pg_assert_same('', pg_contact_form_posted(array('first_name' => array('x')), 'first_name'), 'array field');
}

function test_contact_form_affiliate_code_is_trimmed()
{
	$lookups = array();
	$taken = function ($code, $contact_id) use (&$lookups) {
		$lookups[] = array($code, $contact_id);
		return false;
	};
	$generate = function () {
		return 'GEN123';
	};

	pg_assert_same('abc', pg_contact_form_affiliate_code(array('affiliate_code' => ' abc '), 5, $taken, $generate), 'the saved code is trimmed');
	pg_assert_same(array(array('abc', 5)), $lookups, 'the duplicate lookup runs on the trimmed code');

	$lookups = array();
	pg_assert_same('', pg_contact_form_affiliate_code(array('affiliate_code' => '   '), 5, $taken, $generate), 'a code of only spaces is blank');
	pg_assert_same('GEN123', pg_contact_form_affiliate_code(array('affiliate_code' => '   ', 'affiliate_approved' => '1'), 5, $taken, $generate), 'approved with only spaces gets a generated code');
	pg_assert_same(array(), $lookups, 'no duplicate lookup for a blank code');
}

function test_contact_form_columns()
{
	$post = array(
		'first_name' => 'Ayşe',
		'last_name' => "O'Neil",
		'email_address' => 'ayse@example.com',
		'opt_in' => '1',
		'expiration_date' => '2027-3-9',
		'tax_number' => ' 1234567890 ',
		'tax_office' => ' Kadıköy ',
		'file_id' => '42',
		'image_url' => '',
		'submit_save' => 'Save',
		'parasut_contact_id' => '7',
	);

	$columns = pg_contact_form_columns($post, 5);

	pg_assert_same('Ayşe', $columns['first_name'], 'first name');
	pg_assert_same("O'Neil", $columns['last_name'], 'raw value, bound later');
	pg_assert_same('', $columns['salutation'], 'unposted text column');
	pg_assert_same('1', $columns['opt_in'], 'opt-in');
	pg_assert_same('2027-03-09', $columns['expiration_date'], 'ISO date padded');
	pg_assert_same('1234567890', $columns['tax_number'], 'tax number trimmed');
	pg_assert_same('Kadıköy', $columns['tax_office'], 'tax office trimmed');
	pg_assert_same('42', $columns['file_id'], 'picked file');
	pg_assert_same('', $columns['image'], 'no image URL');
	pg_assert_same('5', $columns['user'], 'saving user');
	pg_assert_false(isset($columns['submit_save']), 'buttons are no column');
	pg_assert_false(isset($columns['parasut_contact_id']), 'Parasut id is the edit screen\'s own');
	pg_assert_false(isset($columns['affiliate_code']), 'affiliate columns apart');

	foreach ($columns as $name => $value) {
		pg_assert_true(is_string($value), $name . ' is bound as a string');
	}

	pg_assert_same(count(pg_contact_form_text_columns()) + 7, count($columns), 'text columns and the seven others');
	pg_assert_false(in_array('opt_in', pg_contact_form_text_columns(), true), 'opt-in is a number column');

	$empty = pg_contact_form_columns(array(), 1);
	pg_assert_same('0000-00-00', $empty['expiration_date'], 'no expiration date is a lifetime membership');
	pg_assert_same('2027-12-31', pg_contact_form_columns(array('expiration_date' => '31.12.2027'), 1)['expiration_date'], 'a dotted date');

	// The number columns get a number: '' reached them only with warning
	// 1366, as the 0 the columns stored anyway.
	pg_assert_same('0', $empty['file_id'], 'no file');
	pg_assert_same('0', $empty['opt_in'], 'unticked opt-in');
	pg_assert_same('0', pg_contact_form_columns(array('file_id' => array('42'), 'opt_in' => array('1')), 1)['file_id'], 'a file id posted as a list');
}

function test_contact_form_number_posted()
{
	pg_assert_same('42', pg_contact_form_number_posted(array('file_id' => '42'), 'file_id'), 'posted number');
	pg_assert_same('1', pg_contact_form_number_posted(array('opt_in' => 1), 'opt_in'), 'number kept');
	pg_assert_same('0', pg_contact_form_number_posted(array('file_id' => ''), 'file_id'), 'empty box');
	pg_assert_same('0', pg_contact_form_number_posted(array(), 'file_id'), 'missing field');
	pg_assert_same('0', pg_contact_form_number_posted(array('file_id' => array('42')), 'file_id'), 'array field');
	pg_assert_same('0', pg_contact_form_number_posted(array('opt_in' => 'on'), 'opt_in'), 'text the column also stored as 0');
}

function test_contact_form_affiliate_columns()
{
	pg_assert_same(
		array('affiliate_approved' => '1', 'affiliate_name' => 'Shop', 'affiliate_code' => 'ABC123', 'affiliate_commission_rate' => '10.00'),
		pg_contact_form_affiliate_columns(array('affiliate_approved' => '1', 'affiliate_name' => 'Shop', 'affiliate_code' => 'typed', 'affiliate_commission_rate' => '10'), 'ABC123'),
		'the settled code wins over the posted one');

	pg_assert_same('8.25', pg_contact_form_affiliate_columns(array('affiliate_commission_rate' => '8,25'), '')['affiliate_commission_rate'], 'decimal comma read as the decimal point');
	pg_assert_same('8.25', pg_contact_form_affiliate_columns(array('affiliate_commission_rate' => ' 8.25 '), '')['affiliate_commission_rate'], 'decimal point kept');
	pg_assert_same('999.99', pg_contact_form_affiliate_columns(array('affiliate_commission_rate' => '1000'), '')['affiliate_commission_rate'], 'held to the column');
	pg_assert_same('0', pg_contact_form_affiliate_columns(array('affiliate_commission_rate' => '  '), '')['affiliate_commission_rate'], 'blank is 0, the default rate');

	pg_assert_same(
		array('affiliate_approved' => '0', 'affiliate_name' => '', 'affiliate_code' => '', 'affiliate_commission_rate' => '0'),
		pg_contact_form_affiliate_columns(array(), null),
		'unticked box and no code');
}

function test_contact_form_commission_rate_value()
{
	pg_assert_same('', pg_contact_form_commission_rate_value(0), 'zero shown blank');
	pg_assert_same('', pg_contact_form_commission_rate_value('0'), 'stored zero shown blank');
	pg_assert_same('', pg_contact_form_commission_rate_value('0.00'), 'decimal zero shown blank');
	pg_assert_same('', pg_contact_form_commission_rate_value(''), 'blank');
	pg_assert_same('', pg_contact_form_commission_rate_value(null), 'none');
	pg_assert_same('15', pg_contact_form_commission_rate_value('15'), 'rate kept');
}

function test_contact_form_group_cells()
{
	$groups = array(
		array('id' => '3', 'name' => 'News <letter>', 'email_subscription' => '1'),
		array('id' => '8', 'name' => 'VIP', 'email_subscription' => '0'),
	);

	// A new contact: no group ticked, opted in to every subscription.
	$html = pg_contact_form_group_cells($groups, array());
	pg_assert_contains('<input type="checkbox" class="pg-switch" name="contact_group_3" id="contact_group_3" value="1" />', $html, 'subscription group unticked');
	pg_assert_contains('<input type="checkbox" class="pg-switch" name="contact_group_opt_in_3" id="contact_group_opt_in_3" value="1" checked="checked" />', $html, 'opted in');
	pg_assert_contains('data-pg-contact-group-opt-in hidden>', $html, 'the opt-in row waits for its group');
	pg_assert_false(strpos($html, 'popover') !== false, 'the opt-in is a row of the form, not a popover');
	pg_assert_contains('<input type="checkbox" class="pg-switch" name="contact_group_8" id="contact_group_8" value="1" />', $html, 'plain group unticked');
	pg_assert_false(strpos($html, 'contact_group_opt_in_8') !== false, 'no opt-in without subscription');
	pg_assert_contains('News &lt;letter&gt;', $html, 'name escaped');

	// A stored contact: in group 3 and opted out of it, in group 8.
	$html = pg_contact_form_group_cells($groups, array('3' => array('in' => true, 'opt_in' => false), '8' => array('in' => true, 'opt_in' => true)));
	pg_assert_contains('name="contact_group_3" id="contact_group_3" value="1" checked="checked" />', $html, 'member ticked');
	pg_assert_contains('data-pg-contact-group-opt-in>', $html, 'the opt-in row shows under a chosen group');
	pg_assert_contains('name="contact_group_opt_in_3" id="contact_group_opt_in_3" value="1" />', $html, 'opted out');
	pg_assert_contains('name="contact_group_8" id="contact_group_8" value="1" checked="checked" />', $html, 'plain group ticked');
}

function test_contact_form_screens_use_the_shared_form()
{
	foreach (array('add_contact.php', 'edit_contact.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');", $source, $file . ': loads the form');
		pg_assert_contains('get_token_field()', $source, $file . ': prints the token');
		pg_assert_contains('validate_token_field();', $source, $file . ': checks the token');
		pg_assert_contains('validate_contacts_access($user);', $source, $file . ': contacts gate');
		pg_assert_contains('pg_contact_form_detail_cards(', $source, $file . ': shared cards');
		pg_assert_contains('pg_contact_form_save_groups(', $source, $file . ': shared group save');
	}

	// The activity log names the contact from the checked values: a name
	// posted as a list logged "Array to string conversion", a missing one
	// "Undefined array key".
	foreach (array('add_contact.php', 'edit_contact.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_false(strpos($source, "\$_POST['first_name']") !== false, $file . ': no raw first name');
		pg_assert_false(strpos($source, "\$_POST['last_name']") !== false, $file . ': no raw last name');
	}

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');
	pg_assert_contains('validate_contact_access($user, $id)', $edit, 'edit: contact access check');
	pg_assert_contains("pg_audit_record('update', 'contacts'", $edit, 'edit: update audit line');
	pg_assert_contains("pg_audit_record('delete', 'contacts'", $edit, 'edit: delete audit line');

	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_contact.php');
	pg_assert_contains("pg_audit_record('create', 'contacts', \$contact_id);", $add, 'add: create audit line');
	pg_assert_contains('pg_announce_contact_created($contact_id);', $add, 'add: create event');
}

// A date that is no date and a negative commission rate are refused, not
// saved as a lifetime membership, the year 0027 or a positive rate.
function test_contact_form_refusal()
{
	$named = array('first_name' => 'Ayşe');

	pg_assert_same('', pg_contact_form_refusal($named + array('expiration_date' => '31.12.2027', 'affiliate_commission_rate' => '7,5')), 'a dotted date and a rate');

	foreach (array('32/13/2027', '31/12/27', 'abc') as $bad) {
		pg_assert_same(lang('The membership expiration date is not valid.'), pg_contact_form_refusal($named + array('expiration_date' => $bad)), $bad);
	}

	pg_assert_same(lang('The commission rate cannot be negative.'), pg_contact_form_refusal($named + array('affiliate_commission_rate' => ' -7,5')), 'a negative rate');

	// A rate above 100 would credit the affiliate more than the order.
	foreach (array('100', '100,00', '100.00', '99,99', '') as $good) {
		pg_assert_same('', pg_contact_form_refusal($named + array('affiliate_commission_rate' => $good)), 'rate ' . $good);
	}

	foreach (array('150', '100,01', '100.5', '999.99') as $bad) {
		pg_assert_same(lang('The commission rate cannot be more than 100.'), pg_contact_form_refusal($named + array('affiliate_commission_rate' => $bad)), 'rate ' . $bad);
	}
}

// A contact with no name, company, e-mail address or phone is refused, on
// the first name box; any one of them alone is enough.
function test_contact_form_refuses_an_empty_contact()
{
	$text = lang('Enter a name, a company, an e-mail address or a phone number.');

	pg_assert_same($text, pg_contact_form_refusal(array()), 'nothing posted');
	pg_assert_same(array('field' => 'first_name', 'message' => $text), pg_contact_form_refusal_at(array()), 'marked on the first name');

	$blank = array(
		'salutation' => 'Mr', 'suffix' => 'Jr', 'title' => 'Manager', 'website' => 'example.com',
		'business_city' => 'Ankara', 'description' => 'Met at the fair', 'opt_in' => '1',
	);
	pg_assert_same($text, pg_contact_form_refusal($blank), 'other boxes do not make a contact');

	foreach (array('first_name', 'last_name', 'nickname', 'company', 'email_address', 'business_phone', 'home_phone', 'mobile_phone') as $field) {
		pg_assert_same('', pg_contact_form_refusal(array($field => 'x')), $field . ' alone');
		pg_assert_same($text, pg_contact_form_refusal(array($field => "  \t ")), $field . ' with spaces only');
		pg_assert_same($text, pg_contact_form_refusal(array($field => array('x'))), $field . ' posted as a list');
	}

	// The empty contact is told first, before a bad date.
	pg_assert_same($text, pg_contact_form_refusal(array('expiration_date' => 'abc')), 'empty before the date');
	pg_assert_same('expiration_date', pg_contact_form_refusal_at(array('company' => 'Kodpen', 'expiration_date' => 'abc'))['field'], 'the date box is marked');
	pg_assert_same('affiliate_commission_rate', pg_contact_form_refusal_at(array('company' => 'Kodpen', 'affiliate_commission_rate' => '150'))['field'], 'the rate box is marked');
	pg_assert_same(array(), pg_contact_form_refusal_at(array('company' => 'Kodpen')), 'nothing to refuse');
}

// Create Contact asks for one of three; what was not answered is no refusal,
// and a refused save comes back with the choice that was posted.
function test_contact_form_new_opt_in()
{
	pg_assert_same('', pg_contact_form_new_opt_in(array()), 'first visit: not asked yet');
	pg_assert_same('', pg_contact_form_new_opt_in(array('first_name' => '', 'opt_in' => '')), 'not asked yet');
	pg_assert_same('1', pg_contact_form_new_opt_in(array('first_name' => '', 'opt_in' => '1')), 'agreed, also from the page with the switch');
	pg_assert_same('0', pg_contact_form_new_opt_in(array('first_name' => '', 'opt_in' => '0')), 'refused');
	pg_assert_same('', pg_contact_form_new_opt_in(array('first_name' => '')), 'the switch of an old page left off');
	pg_assert_same('', pg_contact_form_new_opt_in(array('opt_in' => array('1'))), 'posted as a list');
	pg_assert_same('', pg_contact_form_new_opt_in(array('opt_in' => 'no')), 'none of the three');

	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_contact.php');
	pg_assert_contains('pg_contact_form_new_opt_in($sent)', $add, 'the screen asks the function');
	pg_assert_false(strpos($add, 'name="opt_in" value="1" checked="checked"') !== false, 'no fixed checked switch');
	pg_assert_contains("lang('Turn on only for a person who agreed to receive commercial messages.')", $add, 'the line under the switch');
}

// A refused save draws the form with what was posted over the stored
// contact: text as typed, an unticked box off, the picture as posted.
function test_contact_form_redraw_values()
{
	$stored = array('first_name' => 'Ali', 'company' => 'Old', 'opt_in' => '1', 'affiliate_approved' => '1', 'file_id' => '7', 'image' => '', 'user_id' => '3');

	pg_assert_same($stored, pg_contact_form_redraw_values($stored, array()), 'nothing sent: the stored contact');

	$values = pg_contact_form_redraw_values($stored, array('first_name' => 'Veli', 'company' => '', 'expiration_date' => 'abc', 'image_url' => 'https://example.com/a.jpg'));
	pg_assert_same('Veli', $values['first_name'], 'typed name');
	pg_assert_same('', $values['company'], 'emptied company');
	pg_assert_same('abc', $values['expiration_date'], 'the refused date as typed');
	pg_assert_same('0', $values['opt_in'], 'unticked opt-in');
	pg_assert_same('0', $values['affiliate_approved'], 'unticked approval');
	pg_assert_same('0', $values['file_id'], 'picture removed');
	pg_assert_same('https://example.com/a.jpg', $values['image'], 'picked image address');
	pg_assert_same('3', $values['user_id'], 'what the form does not post stays');

	$values = pg_contact_form_redraw_values(array(), array('opt_in' => '1', 'file_id' => '12', 'first_name' => array('x')));
	pg_assert_same('1', $values['opt_in'], 'ticked opt-in');
	pg_assert_same('12', $values['file_id'], 'picked file');
	pg_assert_same('', $values['first_name'], 'a list is no text');
}

// The group switches after a refused save: the static groups as posted,
// a group filled by rules as stored.
function test_contact_form_sent_group_states()
{
	$groups = array(
		array('id' => '4', 'kind' => 'static'),
		array('id' => '5'),
		array('id' => '6', 'kind' => 'dynamic'),
	);
	$stored = array('4' => array('in' => true, 'opt_in' => true), '6' => array('in' => true, 'opt_in' => true));

	pg_assert_same($stored, pg_contact_form_sent_group_states($groups, $stored, array()), 'nothing sent');

	$states = pg_contact_form_sent_group_states($groups, $stored, array('contact_group_5' => '1', 'contact_group_opt_in_5' => '1', 'first_name' => ''));
	pg_assert_same(array('in' => false, 'opt_in' => false), $states['4'], 'unticked group');
	pg_assert_same(array('in' => true, 'opt_in' => true), $states['5'], 'ticked group, opted in');
	pg_assert_same(array('in' => true, 'opt_in' => true), $states['6'], 'a rule group as stored');
}

// The edit screen's title has no hanging colon for a contact with no name.
function test_contact_form_edit_title()
{
	pg_assert_same(lang('Edit Contact'), pg_contact_form_edit_title(array('first_name' => ' ', 'company' => '')), 'no name');
	pg_assert_same(lang('Edit Contact') . ' : Ayşe Kaya', pg_contact_form_edit_title(array('first_name' => 'Ayşe', 'last_name' => 'Kaya')), 'a name');
	pg_assert_same(lang('Edit Contact') . ' : a&amp;b', pg_contact_form_edit_title(array('company' => 'a&b')), 'escaped');
}

// A role 3 user keeps the contact in a group they may edit, on create and
// on edit alike.
function test_contact_form_keeps_a_group()
{
	$groups = array(array('id' => 4), array('id' => 9));
	$may_edit = function ($id) { return $id == 9; };

	pg_assert_true(pg_contact_form_keeps_a_group(array('role' => 2), $groups, array(), $may_edit), 'a manager may leave no group');
	pg_assert_false(pg_contact_form_keeps_a_group(array('role' => 3), $groups, array(), $may_edit), 'no group checked');
	pg_assert_false(pg_contact_form_keeps_a_group(array('role' => 3), $groups, array('contact_group_4' => '1'), $may_edit), 'only a group they may not edit');
	pg_assert_true(pg_contact_form_keeps_a_group(array('role' => 3), $groups, array('contact_group_9' => '1'), $may_edit), 'a group they may edit');

	$root = dirname(__DIR__) . '/pinegrap/';
	pg_assert_contains('pg_contact_form_problem($user, $contact_groups, $_POST, 0)', file_get_contents($root . 'add_contact.php'), 'create checks');
	pg_assert_contains('pg_contact_form_problem($user, pg_contact_form_all_groups(), $_POST, $id)', file_get_contents($root . 'edit_contact.php'), 'edit checks');
}

function test_contact_form_markup_fixes()
{
	$form = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/forms/contact_form.php');

	pg_assert_contains("file_input_name: 'file_id',", (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/pg_contact_photo.js'), 'both screens post the picked picture as file_id');
	pg_assert_contains('<textarea name="description" id="description" class="pg-input" rows="6">', $form, 'a six-line notes box without type');
	pg_assert_contains('data-inputmask-allowminus="false"', $form, 'the rate box takes no minus');
	pg_assert_contains('pg_format_number(AFFILIATE_DEFAULT_COMMISSION_RATE, 2)', $form, 'the default rate in the panel\'s number format');
	pg_assert_contains("lang('Job Title')", $form, 'the work title is a job title');
	pg_assert_contains("lang('Membership Expiration Date')", $form);

	$js = file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/backend.src.js');
	pg_assert_contains('name="image_url"', $js, 'an Unsplash pick goes along as image_url');
}

// The refused box is marked is-invalid; a name that is no box changes nothing.
function test_contact_form_mark_invalid()
{
	$html = '<input value="" type="text" name="first_name" id="first_name" class="form-control" /><input type="text" name="last_name" id="last_name" class="form-control" />';

	pg_assert_same($html, pg_contact_form_mark_invalid($html, ''), 'nothing refused');
	pg_assert_same($html, pg_contact_form_mark_invalid($html, 'contact_groups'), 'no such box');
	pg_assert_same(str_replace('id="first_name" class="form-control"', 'id="first_name" class="form-control is-invalid"', $html), pg_contact_form_mark_invalid($html, 'first_name'), 'only the first name');
	pg_assert_contains('id="email_address" class="form-control is-invalid"', pg_contact_form_mark_invalid('<input type="text" name="email_address" id="email_address" class="form-control" />', 'email_address'), 'the address box');
}

// An affiliate code another contact uses is refused on the form, so the
// screen comes back with what was typed instead of an error page.
function test_contact_form_affiliate_code_taken_is_a_refusal()
{
	$seen = array();
	$taken = function ($code, $contact_id) use (&$seen) {
		$seen[] = array($code, $contact_id);
		return $code === 'TAKEN';
	};

	pg_assert_same(array(), pg_contact_form_affiliate_code_refusal(array('affiliate_code' => 'FREE'), 5, true, $taken), 'a free code');
	pg_assert_same(array(), pg_contact_form_affiliate_code_refusal(array('affiliate_code' => '   '), 5, true, $taken), 'a blank code is generated later');
	pg_assert_same(array(), pg_contact_form_affiliate_code_refusal(array('affiliate_code' => 'TAKEN'), 5, false, $taken), 'not read while the program is off');

	$refusal = pg_contact_form_affiliate_code_refusal(array('affiliate_code' => ' TAKEN '), 5, true, $taken);
	pg_assert_same('affiliate_code', $refusal['field'] ?? '', 'marked on the code box');
	pg_assert_same(lang('That affiliate code is already in use. Please use a different code') . '.', $refusal['message'] ?? '', 'the message');
	pg_assert_same(array('TAKEN', 5), end($seen), 'the trimmed code, the contact itself left out');

	$form = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/forms/contact_form.php');
	pg_assert_contains('pg_contact_form_affiliate_code_refusal($post, $contact_id, AFFILIATE_PROGRAM == true)', $form, 'the save check asks it');
}

// A User (role 3) who reaches a contact only through a group filled by
// rules can still save it: the rules keep the contact in that group, and
// the form has no switch for it to tick.
function test_contact_form_rule_group_keeps_the_contact()
{
	$groups = array(array('id' => 4), array('id' => 9));
	$may_edit = function ($id) { return $id == 9; };

	pg_assert_true(pg_contact_form_keeps_a_group(array('role' => 3), $groups, array(), $may_edit, true), 'kept by a rule group they may edit');
	pg_assert_false(pg_contact_form_keeps_a_group(array('role' => 3), $groups, array(), $may_edit, false), 'no rule group: still refused');

	pg_assert_true(pg_contact_form_rule_group_kept(array('role' => 3), array(7, 12), function ($id) { return $id == 12; }), 'a rule group of theirs');
	pg_assert_false(pg_contact_form_rule_group_kept(array('role' => 3), array(7), function ($id) { return $id == 12; }), 'a rule group of another user');
	pg_assert_false(pg_contact_form_rule_group_kept(array('role' => 3), array(), function ($id) { return true; }), 'in no rule group');

	$form = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/forms/contact_form.php');
	pg_assert_contains('pg_contact_form_keeps_a_group($user, $contact_groups, $post, $may_edit, pg_contact_form_rule_group_kept($user, pg_contact_form_rule_group_ids($contact_id), $may_edit))', $form, 'the save asks the stored rule groups');
	$quick = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/contact_list_edit.php');
	pg_assert_contains('pg_contact_form_keeps_a_group($user, $groups, $post, $may_edit, pg_contact_form_rule_group_kept($user, pg_contact_form_rule_group_ids($contact_id), $may_edit))', $quick, 'the list\'s groups cell too');
}

function test_contact_form_membership_state_shows_an_ended_membership()
{
	// The Membership Access row said only the member id, so an ended
	// membership read the same as a running one until the row was opened.
	$none = pg_contact_form_membership_state(array('member_id' => '', 'expiration_date' => '2026-01-01'), '2026-12-12');
	pg_assert_same(lang('No membership'), $none['line'], 'no member id');
	pg_assert_same(null, $none['pill'], 'no pill without a membership');

	$running = pg_contact_form_membership_state(array('member_id' => 'M100', 'expiration_date' => '2026-12-12'), '2026-12-12');
	pg_assert_same('M100', $running['line'], 'the last day still runs');
	pg_assert_same(null, $running['pill'], 'no pill while it runs');

	$lifetime = pg_contact_form_membership_state(array('member_id' => 'M100', 'expiration_date' => ''), '2026-12-12');
	pg_assert_same('M100', $lifetime['line'], 'a lifetime membership');

	$ended = pg_contact_form_membership_state(array('member_id' => ' M100 ', 'expiration_date' => '2026-12-11'), '2026-12-12');
	pg_assert_same(lang(array('string' => '{var:1}, ended on {var:2}', 'vars' => array('M100', '2026-12-11'))), $ended['line'], 'the date it ended, as the form shows it');
	pg_assert_same(array(lang('Ended'), 'pg-tone-amber'), $ended['pill'], 'an Ended pill');

	$typo = pg_contact_form_membership_state(array('member_id' => 'M100', 'expiration_date' => 'soon'), '2026-12-12');
	pg_assert_same('M100', $typo['line'], 'a date that is not one reads as no date');
}

// A commission names its affiliate by the code alone: another code, or a
// blank box (a new code was generated for an approved contact), left every
// earlier commission without a person and the affiliate without their money.
function test_contact_form_affiliate_code_with_commissions_stays()
{
	$seen = array();
	$loses = function ($code, $contact_id) use (&$seen) {
		$seen[] = array($code, $contact_id);
		return $code !== 'AYSE10';
	};

	pg_assert_same(array(), pg_contact_form_affiliate_code_change_refusal(array('affiliate_code' => ' AYSE10 '), 5, true, $loses), 'the code it has');
	pg_assert_same(array('AYSE10', 5), end($seen), 'trimmed, as it is saved');
	pg_assert_same('affiliate_code', pg_contact_form_affiliate_code_change_refusal(array('affiliate_code' => 'NEW27'), 5, true, $loses)['field'] ?? '', 'another code');
	pg_assert_same('affiliate_code', pg_contact_form_affiliate_code_change_refusal(array('affiliate_code' => '', 'affiliate_approved' => '1'), 5, true, $loses)['field'] ?? '', 'a blank box');

	$asked = count($seen);
	pg_assert_same(array(), pg_contact_form_affiliate_code_change_refusal(array('affiliate_code' => 'NEW27'), 0, true, $loses), 'a new contact');
	pg_assert_same(array(), pg_contact_form_affiliate_code_change_refusal(array('affiliate_code' => 'NEW27'), 5, false, $loses), 'the box is not saved while the program is off');
	pg_assert_same($asked, count($seen), 'neither asks');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
	$problem = substr($source, (int) strpos($source, 'function pg_contact_form_problem('), 2500);
	pg_assert_contains('pg_contact_form_affiliate_code_change_refusal($post, $contact_id, AFFILIATE_PROGRAM == true)', $problem, 'the save asks it');
}

// The code of an approved affiliate changed on Edit Contact got no key code:
// the link with the new code gave its visitors no group offer.
function test_contact_form_affiliate_key_code_follows_a_changed_code()
{
	$on = array('affiliate_approved' => '1');
	$was = array('affiliate_approved' => '1', 'affiliate_code' => 'AYSE10');

	pg_assert_true(pg_contact_form_affiliate_key_code_due($on, $was, 'AYSE27'), 'another code');
	pg_assert_false(pg_contact_form_affiliate_key_code_due($on, $was, 'ayse10'), 'the same code: one the staff deleted does not come back');
	pg_assert_true(pg_contact_form_affiliate_key_code_due($on, array('affiliate_approved' => '0', 'affiliate_code' => 'AYSE10'), 'AYSE10'), 'approved now');
	pg_assert_false(pg_contact_form_affiliate_key_code_due(array(), $was, 'AYSE27'), 'not approved');

	pg_assert_contains('pg_contact_form_affiliate_key_code_due($_POST, $original_affiliate, $affiliate_code)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php'), 'the save asks it');
}
