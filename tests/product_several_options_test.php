<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the options a product has of a marked attribute ("A product can
 * have several of these", includes/fn/product_several_options.php): what a
 * save of the product screen leaves, the ticks it draws, the line the product
 * page and the product lists print. Attribute 1 is Color, a plain one;
 * attribute 9, "Fits", is marked, and its options 91, 92 and 93 are the
 * machines a gasket fits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_several_form.php');

function product_several_options_test_marked($ids, $work)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array_fill_keys($ids, pg_product_attribute_settings_of(array('several' => 1)));

	try {
		return $work();
	} finally {
		$state = $before;
	}
}

// "1:10 9:91" as the pairs a product holds.
function product_several_options_test_pairs($text)
{
	$pairs = array();

	foreach (($text === '') ? array() : explode(' ', $text) as $pair) {
		list($attribute_id, $option_id) = explode(':', $pair);
		$pairs[] = array('attribute_id' => (int) $attribute_id, 'option_id' => (int) $option_id);
	}

	return $pairs;
}

function product_several_options_test_text($pairs)
{
	return implode(' ', array_map(function ($pair) {
		return $pair['attribute_id'] . ':' . $pair['option_id'];
	}, $pairs));
}

// What a save leaves: $stored now, the plain choice posted (null: none was
// posted), the ticks, the attributes drawn as ticks, the options the screen
// opened with.
function product_several_options_test_after($stored, $plain, $picked, $shown, $were, $marked = array(9))
{
	$after = pg_product_options_after(product_several_options_test_pairs($stored),
		($plain === null) ? null : product_several_options_test_pairs($plain), $picked, $shown, $were, $marked);

	return product_several_options_test_text($after['pairs']) . ($after['cut'] ? ' cut ' . implode(',', $after['cut']) : '');
}

function test_product_several_options_open_and_save_changes_nothing()
{
	pg_assert_same('1:10 9:91 9:92 9:93', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:10', array(9 => array(91, 92, 93)), array(9), array(10, 91, 92, 93)));
	pg_assert_same('1:10 9:91 9:92 9:93', product_several_options_test_after('1:10 9:91 9:92 9:93', null, array(), array(), array()), 'a post that carried no attribute at all');
	pg_assert_same('1:10 2:20', product_several_options_test_after('1:10 2:20', '1:10 2:20', array(), array(), array(10, 20), array()), 'plain attributes alone');
}

function test_product_several_options_ticks_and_unticks()
{
	pg_assert_same('1:11 9:91 9:93 9:94', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:11', array(9 => array(91, 93, 94)), array(9), array(10, 91, 92, 93)));
	pg_assert_same('1:10', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:10', array(), array(9), array(10, 91, 92, 93)), 'every tick taken off');
	pg_assert_same('9:91 9:92', product_several_options_test_after('1:10 9:91 9:92', array() ? null : '', array(9 => array(91, 92)), array(9), array(10, 91, 92)), 'the plain choice unticked');
	pg_assert_same('1:10 9:91 9:92', product_several_options_test_after('1:10', null, array(9 => array(91, 92)), array(9), array()), 'a product just created');
}

function test_product_several_options_mark_given_meanwhile_loses_no_option()
{
	pg_assert_same('1:10 9:91 9:92 9:93', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:10 9:91', array(), array(), array(10, 91)), 'the screen knew one option');
	pg_assert_same('1:10 9:92 9:93 9:94', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:10 9:94', array(), array(), array(10, 91)), 'and changed it');
	pg_assert_same('1:10 9:92 9:93', product_several_options_test_after('1:10 9:91 9:92 9:93', '1:10', array(), array(), array(10, 91)), 'and unticked it');
	pg_assert_same('1:10 9:91 9:92 9:95', product_several_options_test_after('1:10 9:91 9:92 9:95', '1:10', array(9 => array(91, 92)), array(9), array(10, 91, 92)), 'a tick of another person stays');
}

function test_product_several_options_mark_taken_off_meanwhile_leaves_one()
{
	pg_assert_same('1:10 9:92 cut 9', product_several_options_test_after('1:10 9:92', '1:10', array(9 => array(91, 92, 93)), array(9), array(10, 92), array()), 'the one it had');
	pg_assert_same('1:10 9:91 cut 9', product_several_options_test_after('1:10', '1:10', array(9 => array(91, 92)), array(9), array(10), array()), 'else the first');
	pg_assert_same('1:10 9:91', product_several_options_test_after('1:10', '1:10', array(9 => array(91)), array(9), array(10), array()), 'one tick is one option');
	pg_assert_same('1:10', product_several_options_test_after('1:10 9:91', '1:10', array(), array(9), array(10, 91), array()), 'none is none');
}

function test_product_several_options_posted()
{
	pg_assert_same(array('picked' => array(91, 92), 'shown' => array(9), 'were' => array(10, 91)),
		pg_product_several_posted(array('several_options' => array('91', '92', '91', 'x', array('3')), 'several_shown' => '9', 'several_were' => '10,91,')));
	pg_assert_same(array('picked' => array(), 'shown' => array(), 'were' => array()), pg_product_several_posted(array('several_options' => '91', 'several_shown' => array('9'))), 'values of another shape');
}

function test_product_several_options_the_ticks_on_the_screen()
{
	$options = array();

	foreach (range(91, 290) as $id) {
		$options[] = array('id' => (string) $id, 'label' => ($id === 91) ? 'Bosch "A" <1>' : 'Machine ' . $id);
	}

	$attributes = array(
		1 => array('id' => '1', 'name' => 'Color', 'label' => '', 'options' => array(array('id' => '10', 'label' => 'Red'))),
		9 => array('id' => '9', 'name' => 'Fits', 'label' => '', 'options' => $options),
		8 => array('id' => '8', 'name' => 'Made of', 'label' => '', 'options' => array(array('id' => '81', 'label' => 'Rubber'))),
	);

	product_several_options_test_marked(array(8, 9), function () use ($attributes) {
		$html = pg_product_several_fields_html($attributes, array(10, 91, 92, 93));

		pg_assert_same(3, substr_count($html, ' checked'));
		pg_assert_same(201, substr_count($html, 'name="several_options[]"'), 'every option of the marked attributes, none of Color');
		pg_assert_contains('name="several_were" value="10,91,92,93"', $html);
		pg_assert_contains('name="several_shown" value="9,8"', $html);
		pg_assert_contains('Bosch &quot;A&quot; &lt;1&gt;', $html);
		pg_assert_same(1, substr_count($html, 'type="search"'), 'a search over the long list alone');
		pg_assert_same(array(1), array_keys(pg_product_attribute_without_several($attributes)), 'the cards keep the rest');
	});

	product_several_options_test_marked(array(), function () use ($attributes) {
		$html = pg_product_several_fields_html($attributes, array(10));
		pg_assert_false(strpos($html, 'checkbox'), 'nothing marked, nothing drawn');
		pg_assert_contains('name="several_were" value="10"', $html, 'but what the product had is told');
	});
}

function test_product_several_options_join_follows_the_language()
{
	pg_assert_same('A, B, C', pg_product_several_join(array('A', 'B', 'C'), 'en'));
	pg_assert_same('A, B', pg_product_several_join(array('A', 'B'), 'tr'));
	pg_assert_same('A، B', pg_product_several_join(array('A', 'B'), 'ar'));
	pg_assert_same('A、B', pg_product_several_join(array('A', 'B'), 'ja'));
	pg_assert_same('A、B', pg_product_several_join(array('A', 'B'), 'zh-TW'));
	pg_assert_same('A', pg_product_several_join(array('A'), 'ja'));
}

function product_several_options_test_rows()
{
	$row = function ($attribute, $name, $option, $label, $sort, $no_value = '0') {
		return array('product_id' => '7', 'attribute_id' => $attribute, 'name' => $name, 'label' => '', 'option_id' => $option,
			'option_label' => $label, 'no_value' => $no_value, 'sort_order' => $sort, 'option_sort' => (string) ($option - 90));
	};

	// Written by another hand: not in the attribute's own order, and before the color.
	return array($row('9', 'Fits', '93', 'C', '0'), $row('9', 'Fits', '91', 'A', '1'), $row('9', 'Fits', '94', 'None', '2', '1'),
		$row('1', 'Color', '10', 'Red', '3'), $row('9', 'Fits', '92', 'B', '4'));
}

function test_product_several_options_one_row_in_the_product_lists()
{
	product_several_options_test_marked(array(9), function () {
		pg_assert_same(array(
			array('__attr_name' => 'Color', '__attr_value' => 'Red'),
			array('__attr_name' => 'Fits', '__attr_value' => 'A, B, C'),
		), pg_sw_list_product_attr_rows(pg_product_several_fold_rows(product_several_options_test_rows())));
	});

	$rows = product_several_options_test_rows();
	pg_assert_same($rows, pg_product_several_fold_rows($rows), 'nothing marked, the rows as they are');
}

function test_product_several_options_lines_of_the_classic_page()
{
	product_several_options_test_marked(array(9), function () {
		pg_assert_same(array('Fits: A, B, C'), pg_product_several_lines_of(product_several_options_test_rows()));
	});

	$one = pg_product_several_lines_html(array(7 => array('Fits: A & B')), array(7 => 'Gasket'), false);
	pg_assert_contains('<div class="product_quality">Fits: A &amp; B</div>', $one);
	pg_assert_same('', pg_product_several_lines_html(array(7 => array()), array(7 => 'Gasket'), true));

	$lines = array(7 => array('Fits: A', 'Made of: Rubber'), 8 => array('Fits: B', 'Made of: Rubber'));
	$names = array(7 => 'Small', 8 => 'Large');

	$chosen = pg_product_several_lines_html($lines, $names, true);
	pg_assert_contains('<div class="product_quality" data-pg-quality-of="7" hidden>Fits: A</div>', $chosen, 'shown once that product is chosen');
	pg_assert_same(1, substr_count($chosen, 'Rubber'), 'what all share is printed once');
	pg_assert_contains('<div class="product_quality">Made of: Rubber</div>', $chosen);

	$listed = pg_product_several_lines_html($lines, $names, false);
	pg_assert_contains('Large – Fits: B', $listed, 'products picked from one list are named');
	pg_assert_false(strpos($listed, 'hidden'));
}

// An attribute's label may close with a colon of its own.
function test_product_several_options_filter_chip_has_one_colon()
{
	$rows = pg_sw_list_active_filter_rows(array(9 => 91), array(9 => array('attr_label' => 'Fits:', 'options' => array(array('option_id' => 91, 'option_label' => 'A')))), function () {
		return '?';
	});

	pg_assert_same('Fits: A', $rows[0]['__filter_chip_label']);
}

// A classic page made a designed one: the line is reported where a shop has
// something to lose by it.
function test_product_several_options_layout_conversion_tells_the_line()
{
	$layout = '<div><?=h($short_description)?></div><?=$qualities ?>';

	pg_assert_same(array(), product_several_options_test_marked(array(), function () use ($layout) {
		return pg_layout_convert('catalog detail', $layout, array())['dropped'];
	}));
	pg_assert_same(array('$qualities'), product_several_options_test_marked(array(9), function () use ($layout) {
		return array_column(pg_layout_convert('catalog detail', $layout, array())['dropped'], 'piece');
	}));
}

// The writers and readers of a product's options ask this module.
function test_product_several_options_every_door()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$read = function ($file) {
		return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);
	};

	$builder = $read('product_builder.php');
	pg_assert_same(3, substr_count($builder, 'pg_product_options_screen_write('), 'Edit Product, a new product and each of a new set');
	pg_assert_contains('pg_product_attribute_without_several(pg_pb_attributes_drawn())', $builder);
	pg_assert_contains('pg_product_several_fields_html(', $builder);
	pg_assert_contains('pg_product_several_fold_rows(', $read('includes/fn/widgets_lists_product.php'));
	pg_assert_same(2, substr_count($read('get_catalog_detail.php'), 'pg_product_several_page_html('), 'both branches of the classic page');
	pg_assert_contains('<?=$qualities', $read('includes/templates/catalog_detail.php'));

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		pg_assert_contains('data-pg-quality-of', $read($script), $script);
	}

	$module = $read('includes/fn/product_several_options.php');
	$writer = substr($module, strpos($module, 'function pg_product_options_screen_write('));
	$lock = strpos($writer, 'pg_product_attribute_several_lock()');
	$again = strpos($writer, 'pg_product_attribute_hold_ids(true)');
	$delete = strpos($writer, 'pg_product_options_statements(');
	pg_assert_true(($lock !== false) && ($lock < $again) && ($again < $delete), 'the marks are read again under the lock, before the write');
	pg_assert_true(strrpos($writer, 'pg_product_attribute_several_unlock()') > $delete, 'and let go after it');

	pg_assert_contains('$option_written', $read('duplicate_products.php'), 'an option chosen for the copies is written once');
}
