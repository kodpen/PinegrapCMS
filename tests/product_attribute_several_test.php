<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mark "A product can have several of these" on a product
 * attribute (includes/fn/product_attribute_several.php): what a site without
 * the column answers, which selectors and variant checks leave a marked
 * attribute out, why the mark is refused, and that every way an attribute
 * becomes one of a product group's asks for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_attributes.php');

// Runs $work while the attributes $ids are marked: attribute 9, "Fits", is
// what a gasket fits; 1 is Color and 2 Size.
function product_attribute_several_test_marked($ids, $work)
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

function test_product_attribute_several_site_without_the_column()
{
	$state = &pg_product_attribute_settings_state();
	$state = null;

	pg_assert_false(pg_product_attribute_several_ready(), 'no database, no column');
	pg_assert_same(array(), pg_product_attribute_several_ids(), 'no attribute is marked');
	pg_assert_same(array(), pg_product_attribute_several_ids(true), 'nor when asked again');
	pg_assert_same('', pg_product_attribute_several_sql('attribute_id'), 'the queries stay as they were');
	pg_assert_same(array(9 => 1, 1 => 2), pg_product_attribute_without_several(array(9 => 1, 1 => 2)), 'nothing is left out');
	pg_assert_same('', pg_product_attribute_several_axis_refusal(array(9, 1)), 'a group takes any attribute');
	pg_assert_same('', pg_product_attribute_several_save(9, false), 'no mark to take off, nothing written');
	pg_assert_true(pg_product_attribute_several_save(9, true) !== '', 'a mark cannot be given, and it is said');
	pg_assert_same('', pg_product_attribute_form_several(new liveform('product_attribute_several_test'), false), 'the form draws no switch');

	$shown = api_product_attribute_present(array('id' => 9, 'name' => 'Fits', 'label' => '', 'last_modified_username' => '', 'created_timestamp' => 0, 'last_modified_timestamp' => 0), array());
	pg_assert_same(false, $shown['several'], 'the API answers without the column');
}

function test_product_attribute_several_leaves_the_selectors()
{
	product_attribute_several_test_marked(array(9), function () {
		pg_assert_same(' AND x.attribute_id NOT IN (9)', pg_product_attribute_several_sql('x.attribute_id'));
		pg_assert_same(array(1 => 10), pg_product_attribute_without_several(array(1 => 10, 9 => array(91, 92, 93))));

		// A page drawn before the mark still posts the attribute.
		pg_assert_same(array(1 => array(10)), pg_catalog_designed_options(array('attribute_1' => '10', 'attribute_9' => '91', 'attribute_9_2' => '92')));
	});

	pg_assert_same(array(1 => array(10), 9 => array(91)), pg_catalog_designed_options(array('attribute_1' => '10', 'attribute_9' => '91')), 'unmarked, it is a choice as before');
}

function test_product_attribute_several_tells_no_variant_apart()
{
	$shape = array('attributes' => array(1), 'members' => array(201 => array(1 => 10, 9 => 91), 202 => array(1 => 11)));

	product_attribute_several_test_marked(array(9), function () use ($shape) {
		pg_assert_same(array('clash' => 201), pg_variant_set_member_check(900, array(1 => 10, 9 => 92), $shape), 'Red that fits another machine is Red twice');
		pg_assert_same(array(), pg_variant_set_member_check(900, array(1 => 12, 9 => 91), $shape), 'its own colour, the same machine');
		pg_assert_same(array('missing' => 1), pg_variant_set_member_check(900, array(9 => 91), $shape), 'only what it fits is no choice');

		$whole = array('attributes' => array(), 'members' => $shape['members']);
		pg_assert_same(array('clash' => 201), pg_variant_set_member_check(900, array(1 => 10, 9 => 92), $whole), 'a set naming no attributes');
		pg_assert_same(array(), pg_variant_set_member_check(900, array(9 => 91), array('attributes' => array(9), 'members' => array(201 => array(9 => 92)))), 'a set of nothing but qualities varies on nothing');

		pg_assert_same(array(202), array_column(pg_variant_set_switch_problems(array(1), array(201 => array(1 => 10, 9 => 91), 202 => array(1 => 10, 9 => 92))), 'product_id'), 'a group made a set');
		pg_assert_same(array(), pg_variant_set_sets_to_hold(array(7), array(7), array(1 => 10, 9 => 91), array(1 => 10, 9 => 92)), 'another machine is no changed choice');
		pg_assert_true(pg_duplicate_products_leaves_set(array(9 => 91), array(), array()), 'a copy with qualities alone leaves the set');
	});

	pg_assert_same(array(), pg_variant_set_member_check(900, array(1 => 10, 9 => 92), array('attributes' => array(), 'members' => $shape['members'])), 'unmarked, it tells them apart as before');
	pg_assert_same(array(7), pg_variant_set_sets_to_hold(array(7), array(7), array(1 => 10, 9 => 91), array(1 => 10, 9 => 92)), 'and a change of it is held');
}

function test_product_attribute_several_when_an_attribute_tells_members_apart()
{
	$apart = function ($members) {
		return pg_product_attribute_several_tells_apart(9, $members);
	};

	pg_assert_true($apart(array(1 => array(9 => array(91)), 2 => array(9 => array(92)))), 'two options');
	pg_assert_true($apart(array(1 => array(1 => array(10), 9 => array(91)), 2 => array(1 => array(10)))), 'one has none: the No Thanks choice picks it');
	pg_assert_false($apart(array(1 => array(1 => array(10), 9 => array(91)), 2 => array(1 => array(11), 9 => array(92)))), 'the colour tells them apart');
	pg_assert_false($apart(array(1 => array(1 => array(10), 9 => array(91)), 2 => array(1 => array(11), 9 => array(91)))), 'one option for all');
	pg_assert_false($apart(array(1 => array(9 => array(91, 92, 93)))), 'one product alone');
	pg_assert_false($apart(array(1 => array(9 => array(92, 91)), 2 => array(9 => array('91', 92)))), 'the same options in another order');
}

// The reader answers the two queries of pg_product_attribute_several_sets():
// "Gaskets" is told apart by what it fits, "Caps" by its color.
function test_product_attribute_several_mark_refusal_names_the_sets()
{
	$read = function ($sql) {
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

	pg_assert_same(array('Gaskets'), pg_product_attribute_several_sets(9, $read));
	pg_assert_same(array('Caps'), pg_product_attribute_several_sets(9, $read, false), 'the set that only loses a selector');

	$refusal = pg_product_attribute_several_refusal(9, true, $read);
	pg_assert_contains('Gaskets.', $refusal);
	pg_assert_false(strpos($refusal, 'Caps'), 'a set told apart by its color is not in the way');
	pg_assert_same('', pg_product_attribute_several_refusal(9, true, function () {
		return array();
	}), 'in no variant set');
}

function test_product_attribute_several_taking_off_names_the_products()
{
	$seven = function () {
		return array_map(function ($n) {
			return array('id' => $n, 'name' => 'GASKET-' . $n);
		}, range(1, 7));
	};

	$refusal = pg_product_attribute_several_refusal(9, false, $seven);
	pg_assert_contains('GASKET-1, GASKET-2, GASKET-3, GASKET-4, GASKET-5 ', $refusal);
	pg_assert_contains('2', substr($refusal, strpos($refusal, 'GASKET-5') + 8), 'and how many more');
	pg_assert_false(strpos($refusal, 'GASKET-6'));
	pg_assert_same('', pg_product_attribute_several_refusal(9, false, function () {
		return array();
	}), 'no product has two');
}

function test_product_attribute_several_group_refuses_a_marked_attribute()
{
	$read = function ($sql) {
		pg_assert_contains('IN (9)', $sql, 'only the marked one is named');

		return array(array('name' => 'fits', 'label' => 'Fits:'));
	};

	product_attribute_several_test_marked(array(9), function () use ($read) {
		pg_assert_contains('Fits.', pg_product_attribute_several_axis_refusal(array(1, '9'), $read));
		pg_assert_same('', pg_product_attribute_several_axis_refusal(array(1, 2), $read));
	});

	pg_assert_same(array(1, 9), pg_catalog_variant_set_attribute_ids(array(
		'attribute_meta' => array(array('id' => '1', 'default_option_id' => 0), 'junk'),
		'variants' => array(array('attributes' => array(array('attribute_id' => 1, 'option_id' => 10), array('attribute_id' => 9, 'option_id' => 91))), 'junk'),
	)), 'what a set lists and what its rows name');
}

function test_product_attribute_several_form_changes_the_mark_only_when_switched()
{
	$form = new liveform('product_attribute_several_test');
	$posted = function ($fields) use ($form) {
		$form->remove_form();

		foreach ($fields as $name => $value) {
			$form->assign_field_value($name, $value);
		}

		return pg_product_attribute_form_several_posted($form);
	};

	pg_assert_same(null, $posted(array()), 'no switch drawn');
	pg_assert_same(null, $posted(array('several_shown' => '0')), 'left off');
	pg_assert_same(null, $posted(array('several_shown' => '1', 'several' => '1')), 'left on');
	pg_assert_same(true, $posted(array('several_shown' => '0', 'several' => '1')), 'switched on');
	pg_assert_same(false, $posted(array('several_shown' => '1')), 'switched off');
	pg_assert_same(false, pg_product_attribute_form_several_on($form, true), 'drawn again as posted, not as stored');

	$form->remove_form();
	pg_assert_same(true, pg_product_attribute_form_several_on($form, true), 'first drawn as stored');
}

function test_product_attribute_several_form_names_the_sets_that_lose_a_selector()
{
	pg_assert_same('', pg_product_attribute_form_several_losing(array()));
	pg_assert_contains('Caps &amp; Hats, Mugs.', pg_product_attribute_form_several_losing(array('Caps & Hats', 'Mugs')));
	pg_assert_contains('pg_product_attribute_form_several_losing($losing)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php'), 'drawn under the switch');
}

// A category made a variant set: its products are held against each other
// without the marked attribute.
function test_product_attribute_several_category_turned_into_a_set()
{
	$switch = function ($rows, $type_before) {
		$read = function ($sql) use ($rows) {
			if (strpos($sql, 'FROM product_attributes') !== false) {
				return array(array('name' => 'Fits', 'label' => ''));
			}

			$marked = (strpos($sql, 'NOT IN (9)') === false);

			return array_values(array_filter($rows, function ($row) use ($marked) {
				return ($row['attribute_id'] === 9) === $marked;
			}));
		};

		return pg_product_group_form_variant_set_refusal($type_before, 'select', array(201), array(201, 202), array(), null, $read, function () {
			return 'CAP-1';
		});
	};
	$row = function ($product_id, $attribute_id, $option_id) {
		return array('product_id' => $product_id, 'attribute_id' => $attribute_id, 'option_id' => $option_id);
	};

	product_attribute_several_test_marked(array(9), function () use ($switch, $row) {
		$red = array($row(201, 1, 10), $row(202, 1, 10));
		$lead = lang('This product group cannot be a variant set while its products do not fit together.');

		pg_assert_contains($lead, $switch(array_merge($red, array($row(201, 9, 91), $row(202, 9, 92))), 'browse'), 'two reds that fit different machines');
		pg_assert_contains('Fits.', $switch(array($row(201, 9, 91), $row(202, 9, 92)), 'browse'), 'told apart by nothing but what they fit');
		pg_assert_contains($lead, $switch(array($row(201, 9, 91)), ''), 'a new set, one product with a quality and one without');
		pg_assert_same('', $switch(array($row(201, 9, 91), $row(202, 9, 91)), 'browse'), 'alike in it: products without options, as before');
		pg_assert_same('', $switch(array(), 'browse'), 'no options at all, as before');
		pg_assert_same('', $switch(array($row(201, 1, 10), $row(202, 1, 11), $row(201, 9, 91)), 'browse'), 'the color tells them apart');
	});
}

// A set written whole (the API, a Workspace card) is one transaction: the
// lock is held from before it to after its end.
function test_product_attribute_several_lock_outlasts_the_transaction()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');
	$write = substr($source, strpos($source, 'function pg_variant_whole_write('));

	pg_assert_true(strpos($write, 'pg_product_attribute_several_lock()') < strpos($write, '"START TRANSACTION"'), 'taken before it');
	pg_assert_true(strpos($write, 'pg_product_attribute_several_unlock()') > strpos($write, '"COMMIT"'), 'let go after it');
}

// A category's product page is only reached by an address typed by hand. It
// draws the plain list of products once no attribute is left to choose by.
function test_product_attribute_several_category_page_lists_the_products()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	pg_assert_contains("if (\$output_product_attribute_table == '') {", $source, 'without selectors the product list is drawn');
	pg_assert_contains("(product_groups.display_type = 'select')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php'), 'only a variant set refuses the mark');
}

// The queries themselves need a database; that each asks the one function is
// read from the source.
function test_product_attribute_several_every_reader_asks_the_one_function()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_same(2, substr_count($source('get_catalog_detail.php'), 'pg_product_attribute_several_sql('), 'both product pages of the classic catalog');

	foreach (array('includes/fn/widgets_catalog.php', 'includes/fn/classic_catalog.php', 'includes/fn/variant_set_members.php', 'edit_product_group.php',
		'duplicate_product_group.php', 'includes/explorer/catalog_pages.php') as $file) {
		pg_assert_contains('pg_product_attribute_several_sql(', $source($file), $file);
	}

	foreach (array('edit_product_group.php', 'includes/fn/ecommerce.php', 'includes/fn/variant_set_whole.php') as $file) {
		pg_assert_contains('pg_product_attribute_several_axis_refusal(', $source($file), $file);
	}

	// Every writer of the mark goes through the one that checks it again under the lock.
	foreach (array('add_product_attribute.php' => 'pg_product_attribute_settings_save(', 'edit_product_attribute.php' => 'pg_product_attribute_settings_write(',
		'includes/fn/product_attribute_several.php' => 'pg_product_attribute_settings_save(', 'includes/fn/product_attribute_write.php' => 'pg_product_attribute_settings_save(',
		'includes/api/resources/product_attributes.php' => 'pg_product_attribute_update(', 'includes/workspace/ai_store_kinds.php' => 'pg_product_attribute_update(') as $file => $call) {
		pg_assert_contains($call, $source($file), $file);
	}

	$edit = $source('edit_product_attribute.php');
	$lock = strpos($edit, 'pg_product_attribute_several_lock()');
	$write = strpos($edit, 'pg_product_attribute_settings_write(');
	pg_assert_true(($lock !== false) && ($lock < $write) && ($write < strpos($edit, 'UPDATE product_attributes'))
		&& (strrpos($edit, 'pg_product_attribute_several_unlock()') > strpos($edit, 'DELETE FROM product_attribute_options WHERE (id IN')), 'the screen holds it until its options are written');
}
