<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the phone number a person types (includes/fn/address_lengths.php):
 * which text is one that can exist, the field marked with the text kept, and
 * the box a phone shows its number keys for.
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

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

function test_phone_number_can_exist_takes_what_people_write()
{
	foreach (array('+90 532 123 45 67', '(212) 555-0199', '030 123456-78', '+1 415 555 2671 x12', '1234',
		'0532.123.45.67', '030/12345678', '+49 (0)171 1234567', '(+90) 532 123 45 67', '00905321234567',
		'5550199 ext. 4', '5550199 EXT 4', '5550199#4', '5550199x4', '123456789012345',
		"\u{202A}+90 532 123 45 67\u{202C}", "0532\u{00A0}123\u{2011}45\u{2011}67", '٠٥٣٢١٢٣٤٥٦٧', '０９０１２３４５６７８') as $number) {
		pg_assert_true(pg_phone_number_can_exist($number), $number);
	}
}

function test_phone_number_can_exist_refuses_what_nobody_can_call()
{
	foreach (array('', '   ', '123', '12345678901234567', '1234567890123456', '++90 532 123 45 67', '+90 +532 123 45 67',
		'0532 123 45 67+', 'yok', '0532 abc 45 67', '0532 123 45 67 / 0533 123 45 67', 'x12345', '#1234', '123 x4567',
		'5550199 x', '5550199 x1 x2', '----', 'a@example.com', '0532*123', "\xff\xfe1234567") as $number) {
		pg_assert_false(pg_phone_number_can_exist($number), $number);
	}
}

function test_phone_number_field_is_found_by_its_posted_name()
{
	foreach (array('phone_number', 'billing_phone_number', 'shipping_phone_number', 'shipping_12_phone_number', 'business_phone', 'home_phone', 'mobile_phone') as $name) {
		pg_assert_true(pg_address_phone_field($name), $name);
	}

	foreach (array('billing_fax_number', 'business_fax', 'billing_city', 'card_number', 'phone_order', 'tax_number') as $name) {
		pg_assert_false(pg_address_phone_field($name), $name);
	}
}

// The sentence names a box as the forms label it, so a buyer whose number was
// filled in from an earlier order finds the one that is meant.
function test_phone_number_is_named_by_the_label_of_its_box()
{
	foreach (array('billing_phone_number' => 'Phone', 'shipping_7_phone_number' => 'Phone', 'business_phone' => 'Main Phone', 'mobile_phone' => 'Mobile Phone', 'home_phone' => 'Home Phone') as $name => $label) {
		pg_assert_same(lang($label), pg_address_text_field($name)[1], $name);
	}
}

function test_phone_number_is_marked_and_kept_on_the_form()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$form = new liveform('phone_number_test');

	$form->assign_field_value('shipping_7_phone_number', '12345678901234567');
	$form->assign_field_value('shipping_7_fax_number', 'none');
	pg_address_liveform_lengths($form, 'shipping_7_');
	pg_assert_true($form->check_field_error('shipping_7_phone_number'), '17 digits are refused');
	pg_assert_same('12345678901234567', $form->get_field_value('shipping_7_phone_number'), 'and stay as they were typed');
	pg_assert_false($form->check_field_error('shipping_7_fax_number'), 'a fax is not asked');

	$texts = $form->field_error_texts();
	pg_assert_contains('4', $texts['shipping_7_phone_number']);
	pg_assert_contains('15', $texts['shipping_7_phone_number']);

	$form->assign_field_value('billing_phone_number', '');
	pg_address_liveform_lengths($form, 'billing_');
	pg_assert_false($form->check_field_error('billing_phone_number'), 'an empty box is no fault of this check');

	$form->mark_error('home_phone', 'Told already.');
	$form->assign_field_value('home_phone', 'abc');
	$form->assign_field_value('mobile_phone', 'abc');
	$form->assign_field_value('business_phone', 'abc');
	pg_address_liveform_lengths($form);
	pg_address_liveform_lengths($form, 'business_');
	$texts = $form->field_error_texts();
	pg_assert_same('Told already.', $texts['home_phone'], 'a field keeps the error it has');
	pg_assert_true($form->check_field_error('mobile_phone'), 'mobile');
	pg_assert_true($form->check_field_error('business_phone'), 'business');

	$form->remove_form();
	$_SESSION = $session;
}

function _phone_number_test_attrs($name, $attrs)
{
	$list = array(array('name' => 'name', 'value' => $name));

	foreach ($attrs as $key => $value) {
		$list[] = array('name' => $key, 'value' => $value);
	}

	$tree = array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => $list), 'children' => array());
	pg_address_lengths_tree_stamp($tree);
	$found = array();

	foreach ($tree['props']['_attrs'] as $attr) {
		pg_assert_false(isset($found[$attr['name']]), $attr['name'] . ' once');
		$found[$attr['name']] = $attr['value'];
	}

	return $found;
}

function test_phone_number_box_of_a_design_shows_the_number_keys()
{
	foreach (array(array('type' => 'text'), array(), array('type' => 'tel')) as $attrs) {
		$found = _phone_number_test_attrs('billing_phone_number', $attrs);
		pg_assert_same('tel', $found['type']);
		pg_assert_same('tel', $found['autocomplete']);
		pg_assert_same('50', $found['maxlength']);
	}

	$found = _phone_number_test_attrs('shipping_12_phone_number', array('type' => 'tel', 'autocomplete' => 'shipping tel'));
	pg_assert_same('shipping tel', $found['autocomplete'], 'the design\'s own');

	$found = _phone_number_test_attrs('billing_phone_number', array('type' => 'hidden'));
	pg_assert_same('hidden', $found['type'], 'a hidden control stays hidden');

	$found = _phone_number_test_attrs('billing_city', array('type' => 'text'));
	pg_assert_same('text', $found['type']);
	pg_assert_false(isset($found['autocomplete']), 'another box');
}

function test_phone_number_box_of_the_classic_screens_shows_the_number_keys()
{
	foreach (array(
		'get_billing_information.php'          => 1,
		'get_shipping_address_and_arrival.php' => 1,
		'get_update_address_book.php'          => 1,
		'get_my_account_profile.php'           => 3,
	) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all("/'type'=>'tel', 'name'=>'[a-z_]*phone[a-z_]*', 'autocomplete'=>'tel'/", $source), $file);
		pg_assert_same($count, preg_match_all("/set\\('[a-z_]*phone[a-z_]*', 'autocomplete', 'tel'\\)/", $source), $file . ', custom layout');
	}
}

// The parts of the express order the server draws itself (the billing section
// and a recipient's own form) are no design tree and take their marks here.
function test_phone_number_box_drawn_as_markup_carries_its_marks()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$form = new liveform('phone_number_test');
	pg_assert_same(array('', ' autocomplete="tel"', ''), pg_address_phone_box_marks('billing_phone_number', $form));
	pg_assert_same(array('', ' autocomplete="tel"', ''), pg_address_phone_box_marks('billing_phone_number', null));

	$form->assign_field_value('billing_phone_number', 'yok');
	pg_address_liveform_lengths($form, 'billing_');
	$marks = pg_address_phone_box_marks('billing_phone_number', $form);
	pg_assert_same(' is-invalid', $marks[0]);
	pg_assert_contains('aria-describedby="billing_phone_number-feedback"', $marks[1]);
	pg_assert_contains('id="billing_phone_number-feedback"', $marks[2]);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(2, substr_count($source, "(\$type === 'tel') ? pg_address_phone_box_marks(\$name, \$lf)"));

	$form->remove_form();
	$_SESSION = $session;
}

function test_phone_number_box_of_a_design_carries_its_marks()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$form = new liveform('phone_number_test');
	$form->assign_field_value('mobile_phone', 'yok');
	$form->mark_error('first_name', 'First Name is required.');
	pg_address_liveform_lengths($form);

	$input = function ($name) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-control', 'id' => 'x_' . $name,
			'_attrs' => array(array('name' => 'type', 'value' => 'tel'), array('name' => 'name', 'value' => $name))), 'children' => array());
	};
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array($input('mobile_phone'), $input('home_phone')));
	$plain = $tree;

	pg_address_phone_errors_tree_mark($plain, null);
	pg_assert_same('form-control', $plain['children'][0]['props']['cssClass'], 'no form, no mark');

	pg_address_phone_errors_tree_mark($tree, $form);
	pg_assert_same('form-control is-invalid', $tree['children'][0]['props']['cssClass']);
	pg_assert_same(3, count($tree['children']), 'one text beside the refused box');
	pg_assert_same('form-control', $tree['children'][2]['props']['cssClass'], 'the other box is left alone');

	foreach (array('widgets_account.php' => 2, 'widgets_billing_information.php' => 1, 'widgets_shipping_address.php' => 1, 'widgets_express_order.php' => 1) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_same($count, substr_count($source, 'pg_address_phone_errors_tree_mark($tree, $lf);'), $file);
	}

	$form->remove_form();
	$_SESSION = $session;
}

// The express order draws its recipients from a copy of the form.
function test_phone_number_box_takes_its_marks_from_the_copy_of_the_form()
{
	$copy = new pg_liveform_snapshot(array(
		'shipping_7_phone_number' => array('value' => 'yok', 'error' => true, 'error_message' => 'Not a number.'),
		'shipping_8_phone_number' => array('value' => 'yok', 'error' => true),
		'shipping_9_phone_number' => array('value' => '1234'),
	));

	pg_assert_same(array('shipping_7_phone_number' => 'Not a number.', 'shipping_8_phone_number' => ''), $copy->field_error_texts());
	$marks = pg_address_phone_box_marks('shipping_7_phone_number', $copy);
	pg_assert_contains('Not a number.', $marks[2]);
	pg_assert_same(' is-invalid', pg_address_phone_box_marks('shipping_8_phone_number', $copy)[0]);
	pg_assert_same('', pg_address_phone_box_marks('shipping_9_phone_number', $copy)[0]);
}

function test_phone_number_is_described_in_the_storefront_api()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/storefront.php');
	pg_assert_same(5, preg_match_all("/'name' => '(?:home_|mobile_|business_)?phone',.*'description' => '4 to 15 digits/", $source));
}

// validate_required_field() takes back the error of a field that holds a
// value: the check stands behind the required fields, or a refused number (and
// a text longer than its column) is lost and the order goes through.
function test_phone_number_refusal_outlives_the_required_check()
{
	$after = function ($file, $required, $check) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strrpos($source, $check);
		pg_assert_true($at !== false, $file . ' asks the check');
		pg_assert_true((int) strrpos($source, $required) < (int) $at, $file . ': the check comes after the required fields');
	};

	$after('submit_order.php', "validate_required_field('billing_phone_number'", "pg_address_liveform_lengths(\$liveform, 'billing_'");
	$after('billing_information.php', "validate_required_field('billing_phone_number'", "pg_address_liveform_lengths(\$liveform, 'billing_'");
	$after('express_order.php', "\$prefix . 'zip_code',\n                    lang('Zip/Postal Code is required.')", 'pg_address_liveform_lengths($liveform, $prefix)');
	$after('includes/fn/address_book.php', "validate_required_field('zip_code'", 'pg_address_liveform_lengths($liveform)');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$return = strpos($source, "if (!pg_payment_is_return_mode(\$_GET['mode'] ?? '')) {");
	pg_assert_true(($return !== false) && ($return < strpos($source, 'pg_address_liveform_lengths(')), 'not on the way back from a gateway');
}
