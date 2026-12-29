<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the length of an address's texts (includes/fn/address_lengths.php):
 * the widths match the columns, a designed form's boxes get them, and a
 * longer text posted all the same comes back as an error with the text kept.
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
require_once(__DIR__ . '/helpers/wide_address_lines.php');

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

function _address_lengths_test_input($name, $attrs = array())
{
	$list = array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name));

	foreach ($attrs as $key => $value) {
		$list[] = array('name' => $key, 'value' => $value);
	}

	return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => $list), 'children' => array());
}

function _address_lengths_test_max($node)
{
	$found = array();

	foreach ($node['props']['_attrs'] as $attr) {
		if (strtolower($attr['name']) === 'maxlength') {
			$found[] = (string) $attr['value'];
		}
	}

	return implode(',', $found);
}

function test_address_lengths_are_the_columns_widths()
{
	$dump = (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql');
	$read = 0;

	foreach (array('orders' => 'billing_', 'ship_tos' => '', 'address_book' => '', 'contacts' => 'business_') as $table => $prefix) {
		pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \((.*?)\n\)/s', $dump, $match), $table);

		foreach (array_keys(pg_address_text_fields()) as $bare) {
			foreach (array_unique(array($bare, $prefix . $bare)) as $name) {
				if (!preg_match('/`' . $name . '` varchar\((\d+)\)/', $match[1], $column)) {
					continue;
				}

				$field = pg_address_text_field($name);
				pg_assert_true($field[0] <= (int) $column[1], $table . '.' . $name . ' holds ' . $column[1]);
				$read++;
			}
		}
	}

	pg_assert_true($read > 40, 'the columns were read');
}

function test_address_lengths_find_a_control_by_its_posted_name()
{
	foreach (array('address_1', 'billing_address_1', 'shipping_address_1', 'shipping_12_address_1', 'business_address_1') as $name) {
		$field = pg_address_text_field($name);
		pg_assert_same(50, $field[0], $name);
	}

	$field = pg_address_text_field('business_zip_code');
	pg_assert_same(10, $field[0], 'a contact holds a short zip code');

	foreach (array('card_number', 'shipping_12_method', 'billing_country', 'special_offer_code', 'notes') as $name) {
		pg_assert_same(null, pg_address_text_field($name), $name . ' is no text of an address');
	}
}

function test_address_lengths_are_given_to_a_designed_form()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array(
		_address_lengths_test_input('shipping_12_address_1'),
		_address_lengths_test_input('billing_email_address', array('maxlength' => '255')),
		_address_lengths_test_input('billing_city', array('maxlength' => '20')),
		_address_lengths_test_input('card_number'),
	));

	pg_address_lengths_tree_stamp($tree);

	pg_assert_same('50', _address_lengths_test_max($tree['children'][0]), 'a box without a length gets its column\'s');
	pg_assert_same('100', _address_lengths_test_max($tree['children'][1]), 'a longer one is brought down');
	pg_assert_same('20', _address_lengths_test_max($tree['children'][2]), 'a shorter one of the design is kept');
	pg_assert_same('', _address_lengths_test_max($tree['children'][3]), 'other boxes are left alone');
}

function test_address_lengths_refuse_a_longer_text_and_keep_it()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$form = new liveform('address_lengths_test');
	$street = str_repeat('Çiğdem Sokağı ', 5);

	$form->assign_field_value('billing_address_1', $street);
	$form->assign_field_value('billing_city', str_repeat('Ş', 50));
	pg_address_liveform_lengths($form, 'billing_');

	pg_assert_true($form->check_field_error('billing_address_1'), 'the long street is refused');
	pg_assert_same($street, $form->get_field_value('billing_address_1'), 'and stays as it was typed');
	pg_assert_false($form->check_field_error('billing_city'), '50 Turkish letters fit');

	$form->remove_form();
	$_SESSION = $session;
}

function test_address_lengths_are_checked_where_the_checkout_saves()
{
	foreach (array('express_order.php', 'billing_information.php', 'shipping_address_and_arrival.php') as $file) {
		pg_assert_contains('pg_address_liveform_lengths($liveform', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');
	pg_assert_same(preg_match_all('/pg_address_liveform_lengths\(/', $source),
		preg_match_all('/if \(!\$is_gateway_return\) \{\s*pg_address_liveform_lengths\(/', $source),
		'a payment that came back from its gateway is never refused for a length');

	pg_assert_contains('pg_address_lengths_tree_stamp($tree);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php'));
	pg_assert_contains('pg_address_lengths_tree_stamp($tree, $widths);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_shipping_address.php'));
}

function test_address_lengths_are_checked_where_a_member_saves()
{
	$book = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_book.php');
	pg_assert_contains('pg_address_liveform_lengths($liveform);', $book);

	$profile = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/member_profile.php');
	pg_assert_contains("pg_address_liveform_lengths(\$liveform, '', array(), pg_profile_text_fields());", $profile, 'the name, the title, the phones');
	pg_assert_contains("pg_address_liveform_lengths(\$liveform, 'business_');", $profile, 'the address');

	foreach (array($book, $profile) as $source) {
		pg_assert_true(strpos($source, 'pg_address_liveform_lengths(') < strpos($source, 'check_form_errors()'), 'before the save is decided');
	}
}

// Two lines for a service that takes less than the columns hold: nothing is
// lost, or there is no answer.
function test_address_lines_fit_a_services_limits()
{
	pg_assert_same(array('Moda Cad. 12', 'Daire 4'), pg_address_lines_fit('Moda Cad. 12', 'Daire 4', 35, 35), 'lines that fit stay as they are');
	pg_assert_same(array('Moda Cad.', 'No 12 Daire 4'), pg_address_lines_fit('Moda Cad. No 12', 'Daire 4', 11, 20), 'the end of the first goes before the second');
	pg_assert_same(array('Daire 4', 'Moda Cad.'), pg_address_lines_fit('Daire', '4 Moda Cad.', 8, 9), 'a long second line starts in the first');
	pg_assert_same(array('şşşş', 'ş'), pg_address_lines_fit('şşşşş', '', 4, 4), 'a word longer than the line');
	pg_assert_same(array('aa bbbb', 'bb cc'), pg_address_lines_fit('aa bbbbbb', 'cc', 7, 5), 'inside a word when that is the only way both hold it');
	pg_assert_same(null, pg_address_lines_fit('aaaaa', 'bbbb', 5, 3), 'more than both lines hold');
}

// Every box of an address line asks the one function: 50 written in a screen
// would stop a customer at the old width.
function test_address_line_boxes_take_the_columns_width()
{
	foreach (array(50, 255) as $width) {
		pg_assert_same($width, pg_test_with_address_lines($width, 'pg_address_line_length'));
	}

	$boxes = array(
		'get_billing_information.php'                     => 4,
		'get_update_address_book.php'                     => 4,
		'get_my_account_profile.php'                      => 4,
		'get_affiliate_sign_up_form_screen_content.php'   => 2,
		'includes/forms/contact_form.php'                 => 2,
		'get_express_order.php'                           => 4,
		'get_shipping_address_and_arrival.php'            => 4,
	);

	foreach ($boxes as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all('/address_[12]\'.*pg_address_line_length\(\)/', $source), $file);
		pg_assert_same(0, preg_match('/address_[12]\'.*(?:maxlength\W+|, )50\b/', $source), $file . ' writes no width of its own');
	}
}

// The ready-made cards wrote maxlength 50 into every design saved so far:
// those boxes get the column's width too, a length the design chose stays.
function test_address_line_stamp_lifts_the_width_the_cards_wrote()
{
	$stamped = function ($name, $length) {
		$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array(_address_lengths_test_input($name, array('maxlength' => $length))));
		pg_address_lengths_tree_stamp($tree);

		return _address_lengths_test_max($tree['children'][0]);
	};

	pg_test_with_address_lines(255, function () use ($stamped) {
		pg_assert_same('255', $stamped('billing_address_1', '50'));
		pg_assert_same('255', $stamped('address_2', '50'));
		pg_assert_same('35', $stamped('address_1', '35'), 'a length of the design');
		pg_assert_same('50', $stamped('billing_email_address', '50'), 'another field');
	});

	pg_assert_same('50', $stamped('billing_address_1', '50'), 'before the upgrade');
}
