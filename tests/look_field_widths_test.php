<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the field widths of the add and edit screens in look A:
 * the card's field grid has 16 px gaps, and each field spans as many of its
 * 12 columns as its content asks (a price, a rate or a count 3, a code 4, a
 * select 6, a name or a text the whole row), from md up; a narrow field alone
 * in its row keeps the row and spans its control only.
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

function look_field_widths_test_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

/** The class list of the column holding the field with this id. */
function look_field_widths_test_column($source, $id)
{
	$at = strpos($source, 'id="' . $id . '"');

	// A picker field takes its posted name as the text box's id.
	if (($at === false) && preg_match("/pg_picker_field\('[a-z_]+', '" . preg_quote($id, '/') . "'/", $source, $picker, PREG_OFFSET_CAPTURE)) {
		$at = $picker[0][1];
	}

	if ($at === false) {
		$at = strpos($source, "'" . $id . "'");
	}

	if ($at === false) {
		return null;
	}

	$before = substr($source, 0, $at);

	if (!preg_match_all('/class="(col-12(?: [\w:-]+)*)/', $before, $matches)) {
		return null;
	}

	return end($matches[1]);
}

function test_field_grid_has_sixteen_pixel_gaps()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/body\.pg-measure-edit \.order-1 \.card-body \.row \{\s*--bs-gutter-x: 16px;/', $css), 'the field grid of an edit screen card has 16 px gaps');

	foreach (array(3, 4, 6) as $span) {
		pg_assert_true(strpos($css, '.pg-field-span-' . $span . ' > :not(.form-label, .form-text, .invalid-feedback, legend) {' . "\n" . '    max-width: calc((100% + var(--bs-gutter-x)) * ' . $span . ' / 12 - var(--bs-gutter-x));') !== false, 'a field alone in its row spans ' . $span . ' columns with its control only');
	}
}

function test_fields_span_their_content()
{
	$cases = array(
		array('product_builder.php', 'inventory_quantity', 'col-12 pg-field-span-3'),
		array('product_builder.php', 'compare_at_price', 'col-12 pg-field-span-3'),
		array('product_builder.php', 'commission_rate_limit', 'col-12 pg-field-span-3'),
		array('product_builder.php', 'preorder_date', 'col-12 pg-field-span-3'),
		array('product_builder.php', 'payment_period', 'col-12 md:col-6 my-1'),
		array('product_builder.php', 'address_name', 'col-12 my-3'),
		array('product_builder.php', 'required_product', 'col-12 pg-field-span-6 my-3'),
	);

	foreach ($cases as $case) {
		list($file, $id, $expected) = $case;
		$column = look_field_widths_test_column(look_field_widths_test_source($file), $id);
		pg_assert_same($expected, $column, $file . ' ' . $id . ' spans its content');
	}
}

// A span asks the window (md:col-3), while the form is the left of two columns
// and the open Assistant column takes its share of the same window.
function test_field_spans_ask_their_row()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	$last = 0;

	// The width of the row under which a field of the span takes all of it.
	foreach (array(6 => 26, 4 => 24, 3 => 19.5) as $span => $whole) {
		pg_assert_same(1, preg_match('/body\.pg-measure-edit \.order-1 \.card-body \.row > \[class\*=":col-' . $span . '"\]:not\(dt, dd, \[class\*="offset-"\]\) \{\s*min-width: [^;]*min\(100%, \(([\d.]+)rem - 100%\) \* 999\)/', $css, $match, PREG_OFFSET_CAPTURE), 'a column of span ' . $span . ' asks its row');
		pg_assert_same((float) $whole, (float) ($match[1][0] ?? 0), 'the row a field of span ' . $span . ' fills');
		pg_assert_true(($match[0][1] ?? 0) > $last, 'the narrower span stands later: it wins on a column with two (md:col-6 xl:col-4)');
		$last = $match[0][1] ?? 0;
		pg_assert_same(1, preg_match('/\.pg-field-span-' . $span . ' > :not\([^{}]*\{\s*max-width: [^;]+;\s*min-width: min\(\d+rem, 100%\);/', $css), 'a field alone in its row, span ' . $span . ', has a floor');
	}
}

// The words in the box took all of it at 1280 px: the amount had no room.
function test_words_in_an_amount_box_leave_the_amount_its_room()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_same(1, preg_match('/\.form-adorn > \.form-adorn-text\.text-truncate \{\s*max-width: 50%;/', $css), 'words beside a number take half of the box at most');

	foreach (array('add_erp_transfer.php' => 2, 'includes/erp/till_form.php' => 1, 'includes/erp/account_form.php' => 1) as $file => $count) {
		$source = look_field_widths_test_source($file);

		pg_assert_same($count, preg_match_all('/<span class="form-adorn-text text-truncate"[^>]*>[^<]*lang\(\'in the (?:till|account) currency\'\)/', $source), $file . ' marks its words');
		pg_assert_same(0, preg_match('/<span class="form-adorn-text"[^>]*>[^<]*lang\(\'in the /', $source), $file . ' leaves none unmarked');
	}

	pg_assert_same('col-12 md:col-4 my-3', look_field_widths_test_column(look_field_widths_test_source('includes/erp/account_form.php'), 'opening_amount'), 'an amount with words beside it takes the next span');
}

// A sixth of a narrow row is less than a button's words: they ran over the
// field before it.
function test_expense_step_buttons_are_as_wide_as_their_words()
{
	$source = look_field_widths_test_source('edit_erp_expense.php');

	pg_assert_same(2, preg_match_all('/<div class="col-12 md:col-auto">\s*<button type="submit"/', $source), 'the buttons that pay and repeat an expense');
}

// Each of two groups side by side holds a row of its own: they stand one
// under the other before their fields get too narrow, and the gap between
// them comes from the row, which has it stacked at any window width.
function test_groups_side_by_side_stack_in_a_narrow_row()
{
	$css = look_field_widths_test_source('assets/css/backend.src.css');
	$group = strpos($css, 'body.pg-measure-edit .order-1 .card-body .row > section[class*=":col-6"]:not([class*="offset-"]) {');

	pg_assert_true($group !== false, 'the rule of the groups');
	pg_assert_contains('min-width: min(100%, (40rem - 100%) * 999);', substr($css, (int) $group, 160));
	pg_assert_contains('<div class="row g-7">
                                        <section class="col-12 xl:col-6" aria-labelledby="contact_home_label">', look_field_widths_test_source('includes/forms/contact_form.php'));
}
