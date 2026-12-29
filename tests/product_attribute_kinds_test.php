<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product attribute's kind, use and meaning
 * (includes/fn/product_attribute_kinds.php): what the fields of one request
 * come to, what is refused, how an option's label is read as a number, which
 * columns an option's writer sets, and what every reader does with the three
 * uses side by side. Attribute 1 is Color, a shopper's choice; 9 "Fits" a
 * quality a product can have several of; 8 "Made of" a quality it has one of;
 * 7 "Light" a way to look at the product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_several_form.php');
require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_attributes.php');

function product_attribute_kinds_test_roles($work)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array(
		1 => pg_product_attribute_settings_of(array('kind' => 'color')),
		7 => pg_product_attribute_settings_of(array('role' => 'view')),
		8 => pg_product_attribute_settings_of(array('role' => 'quality')),
		9 => pg_product_attribute_settings_of(array('role' => 'quality', 'several' => '1')),
	);

	try {
		return $work();
	} finally {
		$state = $before;
	}
}

function product_attribute_kinds_test_after($stored, $sent)
{
	$made = pg_product_attribute_settings_after(pg_product_attribute_settings_of($stored), $sent);

	return ($made['problem'] !== null) ? 'refused: ' . $made['problem']['field'] : $made['after']['role'] . ($made['after']['several'] ? ' several' : '');
}

function test_product_attribute_kinds_stored_row_reads()
{
	$plain = array('kind' => 'text', 'role' => 'choice', 'meaning' => '', 'unit' => '', 'view_list' => 'switch', 'view_product' => true, 'several' => false);

	pg_assert_same($plain, pg_product_attribute_settings_of(array()), 'a site without the columns');
	pg_assert_same(array('role' => 'quality', 'several' => true) + $plain, array('role' => 'quality', 'several' => true) + pg_product_attribute_settings_of(array('several' => '1')));
	pg_assert_same('quality', pg_product_attribute_settings_of(array('several' => '1'))['role'], 'the mark alone, before the upgrade');
	pg_assert_same('quality', pg_product_attribute_settings_of(array('several' => '1', 'role' => 'choice'))['role'], 'the mark, between the columns and the data step');
	pg_assert_same($plain, pg_product_attribute_settings_of(array('kind' => 'hologram', 'role' => 'x', 'meaning' => 'x', 'view_list' => 'x', 'view_product' => '1')), 'a value nobody knows is the plain one');
	pg_assert_same(false, pg_product_attribute_settings_of(array('role' => 'view', 'several' => '1'))['several'], 'the mark belongs to a quality');
}

function test_product_attribute_kinds_mark_alone_reads_as_before()
{
	pg_assert_same('quality several', product_attribute_kinds_test_after(array(), array('several' => true)), 'true on a choice makes it a quality');
	pg_assert_same('choice', product_attribute_kinds_test_after(array(), array('several' => false)));
	pg_assert_same('choice', product_attribute_kinds_test_after(array('role' => 'quality', 'several' => 1), array('several' => false)), 'taken off, it is a choice again');
	pg_assert_same('quality', product_attribute_kinds_test_after(array('role' => 'quality'), array('several' => false)), 'a quality of one option stays what it is');
	pg_assert_same('quality several', product_attribute_kinds_test_after(array('role' => 'quality'), array('several' => true)));
	pg_assert_same('view', product_attribute_kinds_test_after(array('role' => 'view'), array('several' => false)));
	pg_assert_same('refused: several', product_attribute_kinds_test_after(array('role' => 'view'), array('several' => true)), 'a view is no quality');
}

function test_product_attribute_kinds_use_and_mark_together()
{
	pg_assert_same('quality several', product_attribute_kinds_test_after(array(), array('role' => 'quality', 'several' => true)));
	pg_assert_same('quality', product_attribute_kinds_test_after(array('role' => 'quality', 'several' => 1), array('role' => 'quality', 'several' => false)), 'the use sent too: one option from now on');
	pg_assert_same('quality several', product_attribute_kinds_test_after(array('role' => 'quality', 'several' => 1), array('role' => 'quality')), 'the use as it is leaves the mark');
	pg_assert_same('quality', product_attribute_kinds_test_after(array(), array('role' => 'quality')));
	pg_assert_same('choice', product_attribute_kinds_test_after(array('role' => 'quality', 'several' => 1), array('role' => 'choice')), 'the mark goes with the quality');
	pg_assert_same('view', product_attribute_kinds_test_after(array('role' => 'quality', 'several' => 1), array('role' => 'view')));

	foreach (array('choice', 'view') as $role) {
		pg_assert_same('refused: several', product_attribute_kinds_test_after(array(), array('role' => $role, 'several' => true)), $role . ' and the mark contradict each other');
	}

	foreach (array('kind' => 'hologram', 'role' => 'x', 'meaning' => 'x', 'view_list' => 'x', 'unit' => str_repeat('m', 17)) as $field => $value) {
		pg_assert_same('refused: ' . $field, product_attribute_kinds_test_after(array(), array($field => $value)), $field);
	}

	$after = pg_product_attribute_settings_after(pg_product_attribute_settings_of(array()), array('kind' => 'number', 'unit' => ' cm ', 'meaning' => 'size', 'view_list' => 'hover', 'view_product' => false))['after'];
	pg_assert_same(array('kind' => 'number', 'role' => 'choice', 'meaning' => 'size', 'unit' => 'cm', 'view_list' => 'hover', 'view_product' => false, 'several' => false), $after);
	pg_assert_same($after, pg_product_attribute_settings_after($after, $after)['after'], 'what was read can be sent back');
}

// A view changes the picture and nothing else: its options are words or
// buttons, whichever of the two fields asks for another kind.
function test_product_attribute_kinds_a_view_is_text_or_buttons()
{
	pg_assert_same(array('text', 'button'), pg_product_attribute_role_kinds('view'));

	foreach (array('choice', 'quality') as $role) {
		pg_assert_same(pg_product_attribute_kinds(), pg_product_attribute_role_kinds($role), $role);
	}

	foreach (pg_product_attribute_kinds() as $kind) {
		$fits = in_array($kind, array('text', 'button'), true);
		pg_assert_same($fits ? 'view' : 'refused: kind', product_attribute_kinds_test_after(array(), array('role' => 'view', 'kind' => $kind)), $kind . ' in one request');
		pg_assert_same($fits ? 'view' : 'refused: kind', product_attribute_kinds_test_after(array('role' => 'view'), array('kind' => $kind)), $kind . ' for a view');
		pg_assert_same($fits ? 'view' : 'refused: role', product_attribute_kinds_test_after(array('kind' => $kind), array('role' => 'view')), $kind . ' made a view');
	}

	pg_assert_same('choice', product_attribute_kinds_test_after(array('role' => 'view'), array('role' => 'choice', 'kind' => 'color')), 'no view any more');
	pg_assert_same('view', product_attribute_kinds_test_after(array('role' => 'view', 'kind' => 'color'), array('meaning' => 'color')), 'a stored one stops no other change');
}

// "Gaskets" is told apart by attribute 9, "Caps" by its color.
function product_attribute_kinds_test_read($pictures = 0, $twice = array())
{
	return function ($sql) use ($pictures, $twice) {
		if (strpos($sql, 'image_name') !== false) {
			return array(array('products' => (string) $pictures));
		}

		if (strpos($sql, 'HAVING') !== false) {
			return array_map(function ($name) {
				return array('id' => '1', 'name' => $name);
			}, $twice);
		}

		if (strpos($sql, 'SELECT DISTINCT') !== false) {
			return array(array('id' => '5', 'name' => 'Caps'), array('id' => '6', 'name' => 'Gaskets'));
		}

		return array(
			array('product_group' => '5', 'product_id' => '51', 'attribute_id' => '1', 'option_id' => '10'),
			array('product_group' => '5', 'product_id' => '51', 'attribute_id' => '9', 'option_id' => '91'),
			array('product_group' => '5', 'product_id' => '52', 'attribute_id' => '1', 'option_id' => '11'),
			array('product_group' => '6', 'product_id' => '61', 'attribute_id' => '9', 'option_id' => '91'),
			array('product_group' => '6', 'product_id' => '62', 'attribute_id' => null, 'option_id' => null),
		);
	};
}

function test_product_attribute_kinds_use_is_refused_on_what_tells_a_set_apart()
{
	$refusal = function ($before, $after, $read) {
		return pg_product_attribute_change_refusal(9, pg_product_attribute_settings_of($before), pg_product_attribute_settings_of($after), $read);
	};

	foreach (array('quality', 'view') as $role) {
		$text = $refusal(array(), array('role' => $role), product_attribute_kinds_test_read());
		pg_assert_contains('Gaskets.', $text, $role);
		pg_assert_false(strpos($text, 'Caps'), 'a set told apart by its color is not in the way');
	}

	$none = function () {
		return array();
	};
	pg_assert_same('', $refusal(array(), array('role' => 'view'), $none), 'in no variant set');
	pg_assert_same('', $refusal(array('role' => 'quality'), array('role' => 'view'), product_attribute_kinds_test_read()), 'it was no choice already');
}

function test_product_attribute_kinds_view_with_pictures_is_not_taken_away()
{
	$refusal = function ($before, $after, $read) {
		return pg_product_attribute_change_refusal(7, pg_product_attribute_settings_of($before), pg_product_attribute_settings_of($after), $read);
	};

	foreach (array('choice', 'quality') as $role) {
		pg_assert_contains('12', $refusal(array('role' => 'view'), array('role' => $role), product_attribute_kinds_test_read(12)), 'the sentence names how many');
		pg_assert_same('', $refusal(array('role' => 'view'), array('role' => $role), product_attribute_kinds_test_read(0)));
	}

	pg_assert_same('', $refusal(array('role' => 'view'), array('role' => 'view', 'kind' => 'button'), product_attribute_kinds_test_read(12)), 'the use stays');
}

function test_product_attribute_kinds_two_options_of_what_takes_one()
{
	$refusal = function ($before, $after) {
		return pg_product_attribute_change_refusal(9, pg_product_attribute_settings_of($before), pg_product_attribute_settings_of($after), product_attribute_kinds_test_read(0, array('Lamp')));
	};
	$several = array('role' => 'quality', 'several' => 1);

	pg_assert_contains('Lamp.', $refusal($several, array()), 'a quality of several made a choice');
	pg_assert_contains('Lamp.', $refusal($several, array('role' => 'quality')), 'or a quality of one');
	pg_assert_contains('Lamp.', $refusal(array('role' => 'view'), array('role' => 'quality')), 'a view holds an option for each picture');
	pg_assert_same('', $refusal($several, array('role' => 'view')), 'a view holds them too');
	pg_assert_same('', $refusal(array('role' => 'view'), $several));
}

function test_product_attribute_kinds_label_as_a_number()
{
	$read = function ($label, $comma) {
		$number = pg_product_attribute_label_number($label, $comma);

		return ($number['ways'] !== null) ? implode(' or ', $number['ways']) : $number['number'];
	};

	foreach (array(true, false) as $comma) {
		pg_assert_same('1.5', $read('1,5', $comma));
		pg_assert_same('1.5', $read(' 1.50 ', $comma));
		pg_assert_same('38', $read('38', $comma));
		pg_assert_same('0', $read('0', $comma));
		pg_assert_same('-5', $read('-5', $comma));
		pg_assert_same('1234.5', $read('1.234,5', $comma));
		pg_assert_same('1234.5', $read('1,234.5', $comma));
		pg_assert_same('38.5', $read('٣٨٫٥', $comma), 'Arabic digits');

		foreach (array('Red', '', '5 kg', '1/2', '1-2', '10%', '123456789012', '0.00001') as $label) {
			pg_assert_same(null, $read($label, $comma), $label);
		}
	}

	pg_assert_same('1.5', $read('1,500', true), 'where a comma is the decimal mark');
	pg_assert_same('1500', $read('1,500', false), 'where it groups thousands');
	pg_assert_same('1.5', $read('1.500', false));
	pg_assert_same('1500 or 1.5', $read('1.500', true), 'two readings: nothing is guessed');
}

function test_product_attribute_kinds_options_a_kind_cannot_have()
{
	$refusal = function ($kind, $labels, $all = true) {
		return pg_product_attribute_options_refusal($kind, array_map(function ($label) {
			return is_array($label) ? $label : array('label' => $label, 'touched' => true);
		}, $labels), $all, true);
	};

	pg_assert_same('', $refusal('number', array('38', '38,5')));
	pg_assert_contains('Red', $refusal('number', array('38', 'Red')));
	pg_assert_contains('1500', $refusal('number', array('1.500')), 'both ways to write it are named');
	pg_assert_same('', $refusal('number', array(array('label' => '1.500', 'touched' => true, 'amount' => '1500'))), 'the amount says which');
	pg_assert_same('', $refusal('number', array(array('label' => '1.500', 'touched' => true, 'amount' => 1.5))));
	pg_assert_contains('38', $refusal('number', array(array('label' => '38', 'touched' => true, 'amount' => '39'))), 'an amount the label does not say');
	pg_assert_same('', $refusal('number', array('39', array('label' => 'Red', 'touched' => false)), false), 'an old label does not stop another change');
	pg_assert_contains('Red', $refusal('number', array(array('label' => 'Red', 'touched' => false)), true), 'but stops the change of the kind');

	pg_assert_same('', $refusal('yesno', array('Yes')));
	pg_assert_true($refusal('yesno', array('Yes', 'No')) !== '');
	pg_assert_same('', $refusal('yesno', array(array('label' => 'Yes', 'touched' => false), array('label' => 'Hayır', 'touched' => false)), false), 'a change of something else');

	// Where a product has none of it, the shopper picks 'No Thanks'.
	$none = array('label' => 'No Thanks', 'no_value' => '1', 'touched' => true);
	pg_assert_same('', $refusal('yesno', array('Yes', $none)), 'a yes and the one that says none');
	pg_assert_true($refusal('yesno', array('Yes', array('no_value' => '') + $none)) !== '');
	pg_assert_same('', $refusal('number', array('38', $none)), 'it is held to be no number');

	foreach (array('text', 'color', 'swatch', 'button') as $kind) {
		pg_assert_same('', $refusal($kind, array('Red', '1.500')), $kind);
	}
}

function test_product_attribute_kinds_option_touched()
{
	$stored = array('id' => '4', 'label' => 'No', 'no_value' => '1');

	pg_assert_true(pg_product_attribute_option_touched(null, array('label' => 'No')), 'a new one');
	pg_assert_false(pg_product_attribute_option_touched($stored, array('label' => 'No', 'no_value' => '1')));
	pg_assert_true(pg_product_attribute_option_touched($stored, array('label' => 'None', 'no_value' => '1')));
	pg_assert_true(pg_product_attribute_option_touched($stored, array('label' => 'No', 'no_value' => '')), 'an answer now');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');
	$current = array(array('id' => '3', 'label' => 'Yes', 'no_value' => '0'), $stored);
	$plan = array('update' => array(array('id' => 3, 'label' => 'With', 'no_value' => false)), 'insert' => array(), 'remove' => array());
	$options = pg_product_attribute_plan_options($current, $plan);

	pg_assert_same(array(true, false), array_column($options, 'touched'));
	pg_assert_same('', pg_product_attribute_options_refusal('yesno', $options, false), 'the yes of an imported pair is renamed');
}

function test_product_attribute_kinds_colour()
{
	pg_assert_same('D32F2F', pg_product_attribute_color('#d32f2f'));
	pg_assert_same('D32F2F', pg_product_attribute_color(' D32F2F '));
	pg_assert_same('', pg_product_attribute_color(''), 'takes it off');
	pg_assert_same('', pg_product_attribute_color(null));

	foreach (array('red', '#fff', '##d32f2f', 'd32f2g', "d32f2f\n#", array('d32f2f'), '#d32f2f80') as $value) {
		pg_assert_same(null, pg_product_attribute_color($value));
	}
}

function test_product_attribute_kinds_option_writer_sets_what_was_given()
{
	pg_assert_same(array(), pg_product_attribute_option_fields(array('id' => 5, 'label' => 'Red', 'no_value' => ''), 'color'), 'a form that knows no colour empties none');
	pg_assert_same(array('color' => 'D32F2F', 'image_name' => ''), pg_product_attribute_option_fields(array('label' => 'Red', 'color' => 'D32F2F', 'image_name' => ''), 'color'));
	pg_assert_same(array('amount' => '38.5'), pg_product_attribute_option_fields(array('label' => '38.5'), 'number'), 'the amount follows the label');
	pg_assert_same(array(), pg_product_attribute_option_fields(array('label' => 'Red'), 'number'), 'an imported label that is no number');
	pg_assert_same(array(), pg_product_attribute_option_fields(array('label' => '38', 'amount' => '38'), 'text'), 'no amount where the kind is no number');
	pg_assert_same(array('amount' => '1500'), pg_product_attribute_option_fields(array('label' => '1.500', 'amount' => '1500'), 'number', true));
}

function test_product_attribute_kinds_option_without_its_thing_is_a_button()
{
	pg_assert_same('color', pg_product_attribute_option_drawn('color', array('color' => 'D32F2F')));
	pg_assert_same('button', pg_product_attribute_option_drawn('color', array('color' => '')));
	pg_assert_same('swatch', pg_product_attribute_option_drawn('swatch', array('image_name' => 'oak.jpg')));
	pg_assert_same('button', pg_product_attribute_option_drawn('swatch', array('image_name' => '', 'color' => 'D32F2F')));
	pg_assert_same('text', pg_product_attribute_option_drawn('text', array('color' => 'D32F2F')));
}

// Which question each reader asks: "is this no shopper's choice" (first) or
// "may a product hold several of its options" (second).
function test_product_attribute_kinds_the_two_questions()
{
	product_attribute_kinds_test_roles(function () {
		pg_assert_same(array(7, 8, 9), pg_product_attribute_several_ids(), 'no shopper\'s choice');
		pg_assert_same(array(9), pg_product_attribute_marked_ids(), 'the mark');
		pg_assert_same(array(7, 9), pg_product_attribute_hold_ids(), 'a product may hold several of its options');
		pg_assert_same(array(7), pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW));
		pg_assert_same(array(8, 9), pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_QUALITY));

		// First question: selectors, axes, a set's members.
		pg_assert_same(' AND x.id NOT IN (7,8,9)', pg_product_attribute_several_sql('x.id'));
		pg_assert_same(array(1 => 10), pg_product_attribute_without_several(array(1 => 10, 7 => 71, 8 => 81, 9 => 91)));
		pg_assert_same(array(1 => array(10)), pg_catalog_designed_options(array('attribute_1' => '10', 'attribute_7' => '71', 'attribute_8' => '81', 'attribute_9' => '91')), 'an add to cart form');
		$shape = array('attributes' => array(1), 'members' => array(201 => array(1 => 10, 7 => 71, 8 => 81, 9 => 91)));
		pg_assert_same(array('clash' => 201), pg_variant_set_member_check(900, array(1 => 10, 7 => 72, 8 => 82, 9 => 92), $shape), 'a variant set');
		pg_assert_true(pg_duplicate_products_leaves_set(array(7 => 71, 8 => 81, 9 => 91), array(), array()), 'a copy without a choice leaves the set');

		foreach (array(7, 8, 9) as $id) {
			pg_assert_true(pg_product_attribute_several_axis_refusal(array(1, $id), function () {
				return array(array('name' => 'Light', 'label' => ''));
			}) !== '', $id . ' is no axis');
		}

		// Second question: a list of options sent for one product.
		$pairs = array();
		foreach (array(array(1, 10), array(1, 11), array(7, 71), array(7, 72), array(8, 81), array(8, 82), array(9, 91), array(9, 92)) as $pair) {
			$pairs[] = array('attribute_id' => $pair[0], 'option_id' => $pair[1]);
		}
		pg_assert_same(array(1, 8), pg_product_options_held($pairs)['twice'], 'one option of a choice and of a quality without the mark');
	});
}

function test_product_attribute_kinds_edit_product_draws_and_prints_the_uses()
{
	$attributes = array();
	foreach (array(1 => 'Color', 7 => 'Light', 8 => 'Made of', 9 => 'Fits') as $id => $name) {
		$attributes[$id] = array('id' => (string) $id, 'name' => $name, 'label' => '', 'options' => array(array('id' => (string) ($id . '1'), 'label' => $name . ' one')));
	}
	$row = function ($attribute, $name) {
		return array('product_id' => '5', 'attribute_id' => (string) $attribute, 'name' => $name, 'label' => '', 'option_id' => $attribute . '1',
			'option_label' => $name . ' one', 'no_value' => '0', 'sort_order' => '1', 'option_sort' => '1');
	};
	$rows = array($row(7, 'Light'), $row(9, 'Fits'), $row(8, 'Made of'), $row(1, 'Color'));

	product_attribute_kinds_test_roles(function () use ($attributes, $rows) {
		pg_assert_contains('name="several_shown" value="9"', pg_product_several_fields_html($attributes, array()), 'ticks for the mark alone');
		pg_assert_same(array('Color', 'Fits', 'Made of'), array_column(pg_product_several_fold_rows($rows), 'name'), 'a view is no property to print');
		pg_assert_same(array('Fits: Fits one', 'Made of: Made of one'), pg_product_several_lines_of($rows), 'both qualities under the choices');
	});

	$builder = (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	pg_assert_contains('$single_choice ? array_diff_key(pg_pb_attributes_drawn(), array_flip(pg_product_attribute_hold_ids())) : pg_product_attribute_without_several(pg_pb_attributes_drawn())', $builder,
		'Edit Product keeps the card of a quality of one option, Create makes no variant of it');
}

// The catalogue's filter shows a quality on purpose and never a view, also
// where an old address still asks for one.
function test_product_attribute_kinds_view_stands_in_no_filter()
{
	product_attribute_kinds_test_roles(function () {
		pg_assert_same(array(1 => 10, 8 => 81, 9 => 91), pg_product_attribute_without_views(array(1 => 10, 7 => 71, 8 => 81, 9 => 91)));
	});

	$source = pg_test_function_source('_render_system_widget_catalog_listing');
	pg_assert_contains('$active_attr_filters = pg_product_attribute_without_views($active_attr_filters);', $source);
	pg_assert_contains('$available_attrs = pg_product_attribute_without_views($available_attrs);', $source);
}

// Every writer of an option goes through the one function.
function test_product_attribute_kinds_one_writer_of_an_options_fields()
{
	foreach (array('add_product_attribute.php' => 1, 'edit_product_attribute.php' => 1, 'product_attribute_action.php' => 1, 'includes/fn/product_attribute_write.php' => 2, 'includes/import/write_product.php' => 1) as $file => $times) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($source, 'pg_product_attribute_option_fields_write('), $file);
		pg_assert_false((bool) preg_match('/\b(color2|amount|meaning_value)\s*=\s*[\'?]/', $source), $file . ' names no column of its own');
	}
}

function test_product_attribute_kinds_copies_carry_the_options_picture()
{
	foreach (array('duplicate_products.php', 'includes/fn/ecommerce.php') as $file) {
		pg_assert_contains('pg_product_option_picture_copy(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// A file renamed keeps its swatch and its view, and the file's "Where used"
// names them.
function test_product_attribute_kinds_files_know_the_pictures()
{
	$statements = pg_file_rename_catalog_statements('oak.jpg', 'light-oak.jpg');

	foreach (array('product_attribute_options', 'products_attributes_xref') as $table) {
		pg_assert_same('UPDATE ' . $table . ' SET image_name = ? WHERE image_name = BINARY ?', $statements[$table][0]);
	}

	require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$sources = array_column(pg_explorer_file_usage_gallery_sources(), null, 'xref');
	pg_assert_same(array('image_name', 'product_attribute_id', 'product_attributes', 'edit_product_attribute.php?id='),
		array($sources['product_attribute_options']['column'], $sources['product_attribute_options']['owner_column'], $sources['product_attribute_options']['owner_table'], $sources['product_attribute_options']['url']));
	pg_assert_same(array('image_name', 'product_id', 'products'),
		array($sources['products_attributes_xref']['column'], $sources['products_attributes_xref']['owner_column'], $sources['products_attributes_xref']['owner_table']));
}

function test_product_attribute_kinds_api_answers()
{
	$row = array('id' => 9, 'name' => 'Fits', 'label' => '', 'last_modified_username' => '', 'created_timestamp' => 0, 'last_modified_timestamp' => 0);
	$shown = api_product_attribute_present($row, array());

	pg_assert_same(array_keys(api_product_attribute_schema()), array_keys($shown), 'every field declared, in order');
	pg_assert_same(array('choice', 'text', null, '', 'switch', true, false),
		array($shown['role'], $shown['kind'], $shown['meaning'], $shown['unit'], $shown['view_list'], $shown['view_product'], $shown['several']), 'a site without the columns');

	$option = api_product_attribute_option_present(array('id' => 5, 'label' => '38,5', 'no_value' => 0, 'color' => 'D32F2F', 'color2' => '', 'image_name' => '', 'amount' => '38.5000'), 'number');
	pg_assert_same(array('id' => 5, 'label' => '38,5', 'no_value' => false, 'color' => 'D32F2F', 'color2' => null, 'image' => null, 'amount' => 38.5, 'meaning_value' => null), $option);
	pg_assert_same(null, api_product_attribute_option_present(array('id' => 5, 'label' => 'S', 'no_value' => 0, 'amount' => '0.0000'), 'text')['amount']);
	pg_assert_same(null, pg_product_attribute_options_from(array(array_diff_key($option, array('image' => 1))), true)['problem'], 'an option read can be sent back');
	pg_assert_same('color', pg_product_attribute_options_from(array(array('label' => 'Red', 'color' => 'red')), false)['problem']['kind']);
}

// A site whose files are ahead of its database: nothing changes there, and a
// field it cannot keep is said, not dropped.
function test_product_attribute_kinds_site_before_the_upgrade()
{
	pg_assert_false(pg_product_attribute_kinds_ready(), 'no database, no columns');

	$status = function ($sent, $option = array()) {
		$plan = pg_product_attribute_settings_plan(0, pg_product_attribute_settings_of(array()), $sent, array($option + array('label' => 'Red', 'touched' => true)));

		return ($plan['problem'] === null) ? '' : $plan['problem']['status'];
	};

	pg_assert_same('', $status(array()));
	pg_assert_same('', $status(array('kind' => 'text', 'role' => 'choice', 'several' => false)), 'an answer sent back');
	pg_assert_same('unready', $status(array('kind' => 'color')));
	pg_assert_same('unready', $status(array(), array('color' => 'D32F2F')));
	pg_assert_same('', $status(array(), array('color' => '', 'image_name' => '')));
	pg_assert_same('invalid', $status(array('role' => 'view', 'several' => true)));
}

function test_product_attribute_kinds_option_rows_keep_a_picture()
{
	$light = array('attribute_id' => 7, 'option_id' => 71);
	$red = array('attribute_id' => 1, 'option_id' => 10);

	pg_assert_contains("sort_order, image_name) VALUES ('5', '7', '71', '1', 'lit\\'s.jpg'), ('5', '1', '10', '2', '')", pg_product_options_statements(5, array($light + array('image_name' => "lit's.jpg"), $red), array())[0]);
	pg_assert_false(strpos(implode(pg_product_options_statements(5, array($light, $red), array($red))), 'image_name'), 'a shop without pictures is not asked for one');

	$writer = pg_test_function_source('pg_product_options_screen_write');
	pg_assert_contains('array_merge($pairs, $kept_after)', $writer, 'a save of the product screen writes the views back beside the rest');
}

// "Red: D32F2F / FFFFFF" and "12: Oak: oak.jpg", for an option of the change
// or one the attribute has.
function test_product_attribute_kinds_workspace_lines()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$current = array(array('id' => 11, 'label' => 'Red', 'no_value' => '0'), array('id' => 12, 'label' => 'Oak', 'no_value' => '0'));
	$looks = function ($values, $sent = array()) use ($current) {
		return ws_ai_store_attribute_looks($sent, $current, $values);
	};

	pg_assert_same(array(array('id' => 11, 'label' => 'Red', 'color' => 'D32F2F', 'color2' => 'FFFFFF')), $looks(array('option_colors' => array('RED: #d32f2f / ffffff'))));
	pg_assert_same(array(array('id' => 12, 'label' => 'Oak', 'image_name' => 'oak.jpg')), $looks(array('option_pictures' => array('12: Oak: oak.jpg'))));
	pg_assert_same(array(array('id' => 11, 'label' => 'Red', 'color' => '', 'color2' => '')), $looks(array('option_colors' => array('Red:'))), 'taken off');
	pg_assert_same(array(array('id' => 0, 'label' => 'Navy', 'color' => '001F3F', 'color2' => '')), $looks(array('option_colors' => array('Navy: 001f3f')), array(array('id' => 0, 'label' => 'Navy'))), 'an option added by the same change');

	foreach (array('Blue: 0000FF', 'Red', 'Red: red', '12: Red: D32F2F') as $line) {
		pg_assert_true(is_string($looks(array('option_colors' => array($line)))), $line);
	}

	foreach (array_merge(pg_product_attribute_kinds(), pg_product_attribute_roles(), array_filter(pg_product_attribute_meanings()), pg_product_attribute_view_lists()) as $value) {
		pg_assert_true(isset(pg_product_attribute_words()[$value]), $value . ' has its words');
	}

	$line = product_attribute_kinds_test_roles(function () {
		return ws_ai_store_read_line('product_attribute', array('id' => 1, 'name' => 'Color', 'label' => '', '__options' => array(array('id' => 11, 'label' => 'Red', 'color' => 'D32F2F', 'color2' => 'FFFFFF', 'image_name' => ''))));
	});
	pg_assert_same(array('color', 'choice', false, array('11: Red: D32F2F / FFFFFF'), array()), array($line['kind'], $line['role'], $line['several'], $line['option_colors'], $line['option_pictures']));
}

// The marks become qualities by asking the rows, so the step can run twice;
// a new site has the same columns.
function test_product_attribute_kinds_schema_step()
{
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, substr_count($file, "\tupgrade_2026_11_0_attribute_kinds();"));
	$at = (int) strpos($file, 'function upgrade_2026_11_0_attribute_kinds()');
	$step = substr($file, $at, (int) strpos($file, "\n}\n", $at) - $at);

	pg_assert_contains("SET role = 'quality' WHERE several = 1 AND role = 'choice'", $step);
	preg_match_all("/install_add_column\('(\w+)', '(\w+)'/", $step, $added, PREG_SET_ORDER);
	pg_assert_same(11, count($added));
	pg_assert_same(array('product_attributes', 'view_product'), array(end($added)[1], end($added)[2]), 'the column the readers ask for comes last');

	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach ($added as $column) {
		$table = substr($baseline, (int) strpos($baseline, 'CREATE TABLE `' . $column[1] . '`'));
		pg_assert_contains('`' . $column[2] . '` ', substr($table, 0, (int) strpos($table, ";\n")), $column[1] . '.' . $column[2]);
	}
}
