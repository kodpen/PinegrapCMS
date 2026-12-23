<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a variant set member's options held against its set
 * (includes/fn/variant_set_members.php): a clash with another member, an
 * attribute left out, a member that fits, several products added at once,
 * members compared on the set's attributes only, a set's attributes changed
 * on Edit Product Group (adding an axis to a live set end to end), and every
 * way into a group holding the set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_members.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

// A T-shirt set varying on colour (1) and size (2): members 201 Red-S,
// 202 Red-M and 203 Blue-S.
function variant_set_members_test_shape()
{
	return array(
		'attributes' => array(1, 2),
		'members'    => array(
			201 => array(1 => 10, 2 => 20),
			202 => array(1 => 10, 2 => 21),
			203 => array(2 => 20, 1 => 11)
		)
	);
}

function test_variant_set_members_clash_with_another_member_is_refused()
{
	$shape = variant_set_members_test_shape();

	pg_assert_same(array('clash' => 201), pg_variant_set_member_check(202, array(1 => 10, 2 => 20), $shape), 'a member given Red-S that 201 holds');
	pg_assert_same(array('clash' => 203), pg_variant_set_member_check(900, array(2 => 20, 1 => 11), $shape), 'a newcomer with Blue-S, pairs in another order');
}

function test_variant_set_members_missing_attribute_is_refused()
{
	$shape = variant_set_members_test_shape();

	pg_assert_same(array('missing' => 2), pg_variant_set_member_check(202, array(1 => 12), $shape), 'size left out');
	pg_assert_same(array('missing' => 1), pg_variant_set_member_check(900, array(), $shape), 'a product with no options at all');
	pg_assert_same(array(), pg_variant_set_member_check(202, array(1 => 10, 2 => 22, 7 => 70), $shape), 'an option of an attribute outside the set is no error by itself');
	pg_assert_same(array('missing' => 1), pg_variant_set_member_check(202, array(7 => 70), $shape), 'only an attribute outside the set');
}

function test_variant_set_members_valid_member_passes()
{
	$shape = variant_set_members_test_shape();

	pg_assert_same(array(), pg_variant_set_member_check(202, array(1 => 10, 2 => 21), $shape), 'its own combination again');
	pg_assert_same(array(), pg_variant_set_member_check(202, array(1 => 11, 2 => 21), $shape), 'a combination nobody holds');
	pg_assert_same(array(), pg_variant_set_member_check(900, array(5 => 50), array('attributes' => array(), 'members' => array())), 'an empty set naming no attributes');
	pg_assert_same(array(), pg_variant_set_member_check(900, array(), array('attributes' => array(), 'members' => array())), 'no options into a set with nothing to vary on');
}

function test_variant_set_members_several_added_at_once()
{
	$shape = variant_set_members_test_shape();

	pg_assert_same(array(), pg_variant_set_new_members_problem($shape, array(
		301 => array(1 => 11, 2 => 21),
		302 => array(1 => 12, 2 => 20)
	)), 'two new combinations');

	pg_assert_same(array('product_id' => 302, 'fit' => array('clash' => 301)), pg_variant_set_new_members_problem($shape, array(
		301 => array(1 => 11, 2 => 21),
		302 => array(2 => 21, 1 => 11)
	)), 'two newcomers of one combination');

	pg_assert_same(array('product_id' => 301, 'fit' => array('clash' => 202)), pg_variant_set_new_members_problem($shape, array(
		301 => array(1 => 10, 2 => 21)
	)), 'a newcomer with a member\'s combination');

	pg_assert_same(array('product_id' => 302, 'fit' => array('missing' => 2)), pg_variant_set_new_members_problem($shape, array(
		301 => array(1 => 11, 2 => 21),
		302 => array(1 => 12)
	)), 'the second newcomer short of size');

	pg_assert_same(array(), pg_variant_set_new_members_problem($shape, array(
		202 => array(1 => 10, 2 => 21)
	)), 'a product already in the set is not held against itself');
}

// POST /products: a product not yet written, filed into the sets among its
// group_ids, is held against each of them.
function test_variant_set_members_new_product_into_sets()
{
	$shapes = array(
		7 => variant_set_members_test_shape(),
		9 => array('attributes' => array(1), 'members' => array(401 => array(1 => 12)))
	);

	pg_assert_same(array('group_id' => 7, 'fit' => array('clash' => 202)), pg_variant_set_new_product_problem(array(2 => 21, 1 => 10), $shapes), 'Red-M that 202 holds');
	pg_assert_same(array('group_id' => 7, 'fit' => array('missing' => 2)), pg_variant_set_new_product_problem(array(1 => 11), $shapes), 'size left out');
	pg_assert_same(array('group_id' => 7, 'fit' => array('missing' => 1)), pg_variant_set_new_product_problem(array(), $shapes), 'no options at all');
	pg_assert_same(array(), pg_variant_set_new_product_problem(array(1 => 13, 2 => 21), $shapes), 'fits the first set, size is outside the second');
	pg_assert_same(array('group_id' => 9, 'fit' => array('clash' => 401)), pg_variant_set_new_product_problem(array(1 => 12, 2 => 22), array(9 => $shapes[9])), 'the colour 401 holds, another size outside the set');
	pg_assert_same(array(), pg_variant_set_new_product_problem(array(1 => 11, 2 => 21), array(7 => $shapes[7])), 'Blue-M fits');
	pg_assert_same(array(), pg_variant_set_new_product_problem(array(1 => 10), array()), 'no set among the groups');
}

// The product screen's name for the check answers as the module does.
function test_variant_set_members_same_answer_as_the_product_screen()
{
	$set = array(1, 2);

	$siblings = array(
		201 => array(1 => 10, 2 => 20),
		202 => array(1 => 10, 2 => 21),
		203 => array(2 => 20, 1 => 11)
	);

	$pairs = function ($map) {
		$out = array();

		foreach ($map as $attribute_id => $option_id) {
			$out[] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);
		}

		return $out;
	};

	$cases = array(
		array(1 => 10, 2 => 20),
		array(2 => 21, 1 => 10),
		array(1 => 11, 2 => 21),
		array(1 => 12),
		array(2 => 20),
		array(1 => 10, 2 => 20, 7 => 70),
		array(7 => 70),
		array()
	);

	foreach (array($set, array()) as $set_attributes) {
		foreach (array($siblings, array()) as $others) {
			foreach ($cases as $index => $map) {
				pg_assert_same(
					pg_pb_variant_set_clash($pairs($map), $set_attributes, $others),
					pg_variant_set_member_fit($pairs($map), $set_attributes, $others),
					'case ' . $index . ' with ' . count($set_attributes) . ' set attributes and ' . count($others) . ' siblings'
				);
			}
		}
	}
}

// A group switched to a variant set (#15184): its members held against each
// other and the set's attributes once the save is written.

function test_variant_set_switch_two_clashing_members_are_named()
{
	$members = array(
		203 => array(1 => 10, 2 => 20),
		201 => array(1 => 10, 2 => 20),
		202 => array(1 => 10, 2 => 21)
	);

	pg_assert_same(array(array('product_id' => 203, 'fit' => array('clash' => 201))), pg_variant_set_switch_problems(array(1, 2), $members), 'the later of two Red-S members, pointing at the earlier');
}

function test_variant_set_switch_member_missing_an_attribute_is_named()
{
	$members = array(
		201 => array(1 => 10, 2 => 20),
		202 => array(1 => 11),
		204 => array()
	);

	pg_assert_same(array(
		array('product_id' => 202, 'fit' => array('missing' => 2)),
		array('product_id' => 204, 'fit' => array('missing' => 1))
	), pg_variant_set_switch_problems(array(1, 2), $members), 'size left out, and no options at all');

	pg_assert_same(array(array('product_id' => 100, 'fit' => array('missing' => 0))), pg_variant_set_switch_problems(array(), array(100 => array(), 101 => array(1 => 10))), 'no options beside a member that has some, a new group with no set attributes');
}

function test_variant_set_switch_clean_set_passes()
{
	pg_assert_same(array(), pg_variant_set_switch_problems(array(1, 2), variant_set_members_test_shape()['members']), 'Red-S, Red-M and Blue-S');
	pg_assert_same(array(), pg_variant_set_switch_problems(array(), array(201 => array(), 202 => array())), 'members with nothing to vary on');
	pg_assert_same(array(), pg_variant_set_switch_problems(array(1), array()), 'no members');
}

function test_variant_set_switch_unchanged_select_group_is_not_checked()
{
	pg_assert_same(false, pg_variant_set_switch_checked('select', 'select', array(201, 202), array(202, 201)), 'a set saved with the same members');
	pg_assert_same(true, pg_variant_set_switch_checked('select', 'select', array(201, 202), array(201, 202, 203)), 'a set given another member');
	pg_assert_same(true, pg_variant_set_switch_checked('select', 'select', array(201, 202), array(201)), 'a set losing a member');
	pg_assert_same(true, pg_variant_set_switch_checked('browse', 'select', array(201, 202), array(201, 202)), 'switched to select');
	pg_assert_same(true, pg_variant_set_switch_checked('', 'select', array(), array(201)), 'a new set');
	pg_assert_same(false, pg_variant_set_switch_checked('select', 'browse', array(201), array(202)), 'switched back to browse');
}

// The sets a product save holds the product against: each set it is in after
// the save, except one it was already in with an unchanged choice. Edit and
// Create Product file a product into a set through their group box too.
function test_variant_set_sets_to_hold_on_joining_and_on_a_changed_choice()
{
	$red_s = array(1 => 10, 2 => 20);

	pg_assert_same(array(7), pg_variant_set_sets_to_hold(array(7), array(3), $red_s, $red_s), 'joins set 7 through the group box, choice unchanged');
	pg_assert_same(array(), pg_variant_set_sets_to_hold(array(7), array(3, 7), $red_s, array(2 => 20, 1 => 10)), 'already in set 7, same choice in another order');
	pg_assert_same(array(7, 9), pg_variant_set_sets_to_hold(array(7, 9), array(7, 9), $red_s, array(1 => 11, 2 => 20)), 'a changed choice is held against every set, not the first');
	pg_assert_same(array(9), pg_variant_set_sets_to_hold(array(7, 9), array(7), $red_s, $red_s), 'kept set 7, joined set 9');
	pg_assert_same(array(7), pg_variant_set_sets_to_hold(array(7), array(), array(), array()), 'a new product filed into set 7 with no options');
	pg_assert_same(array(), pg_variant_set_sets_to_hold(array(), array(7), $red_s, array()), 'in no set after the save');
}

// The options a product screen save leaves on the product, as
// pg_pb_update_product() writes them.
function test_variant_set_product_screen_options_after_the_save()
{
	$stored = array(1 => 10, 2 => 20);
	$posted = array(array('attributes' => array(array('attribute_id' => 2, 'option_id' => 21), array('attribute_id' => 1, 'option_id' => 10))));

	pg_assert_same(array(2 => 21, 1 => 10), pg_pb_variant_set_options_after($stored, $posted, false), 'the posted choice');
	pg_assert_same(array(), pg_pb_variant_set_options_after($stored, array(), true), 'every option unticked');
	pg_assert_same($stored, pg_pb_variant_set_options_after($stored, array(), false), 'no choice posted keeps the stored one');
	pg_assert_same(array(), pg_pb_variant_set_options_after($stored, array(array('attributes' => array())), false), 'a posted row with no options clears them');
}

// POST /product-groups/{id}/products refuses a list of products: the answer
// names the product of the list that does not fit, as the group screens do.
function test_variant_set_member_sentence_names_the_product()
{
	$names = function ($sql) {
		return (strpos($sql, "'202'") !== false) ? 'Tee Red-M' : 'Tee Red-S';
	};

	$sentence = pg_variant_set_member_sentence(202, array('clash' => 201), $names);

	pg_assert_same(0, strpos($sentence, 'Tee Red-M: '), 'starts with the product added');
	pg_assert_true(strpos($sentence, 'Tee Red-S') !== false, 'names the member holding the combination');
}

// Members are compared on the set's attributes only: two members of one
// colour in a colour set are one choice for the picker, whatever size each
// carries beside it.
function test_variant_set_members_compared_on_the_set_attributes_only()
{
	$shape = array('attributes' => array(1), 'members' => array(201 => array(1 => 10, 2 => 20)));

	pg_assert_same(array('clash' => 201), pg_variant_set_member_check(202, array(1 => 10, 2 => 21), $shape), 'Red-M beside Red-S in a colour set');
	pg_assert_same(array('clash' => 201), pg_variant_set_member_check(202, array(1 => 10), $shape), 'Red beside Red-S in a colour set');
	pg_assert_same(array(), pg_variant_set_member_check(202, array(1 => 11, 2 => 20), $shape), 'Blue-S beside Red-S');
	pg_assert_same(array(array('product_id' => 202, 'fit' => array('clash' => 201))), pg_variant_set_switch_problems(array(1), array(201 => array(1 => 10, 2 => 20), 202 => array(1 => 10, 2 => 21))), 'the group screens see the same clash');
	pg_assert_same(array(), pg_variant_set_member_check(202, array(1 => 10, 2 => 21), array('attributes' => array(), 'members' => $shape['members'])), 'a set naming no attributes compares the whole choice');
}

// Several products put into a set at once (the catalog explorer's bulk add):
// every one that does not fit is named, each held against the members and
// the products before it that fit.
function test_variant_set_members_every_newcomer_that_does_not_fit()
{
	$shape = variant_set_members_test_shape();

	pg_assert_same(array(
		array('product_id' => 301, 'fit' => array('clash' => 201)),
		array('product_id' => 303, 'fit' => array('clash' => 302)),
		array('product_id' => 304, 'fit' => array('missing' => 1))
	), pg_variant_set_new_members_problems($shape, array(
		301 => array(1 => 10, 2 => 20),
		302 => array(1 => 11, 2 => 21),
		303 => array(1 => 11, 2 => 21),
		304 => array()
	)), 'a member\'s combination, a newcomer\'s, and no options');

	pg_assert_same(array(), pg_variant_set_new_members_problems($shape, array(301 => array(1 => 12, 2 => 20))), 'a combination of its own');
}

// Whether a group save holds the members: a set's attributes changed count
// as a switch; the same attributes in another order do not.
function test_variant_set_switch_checked_on_changed_attributes()
{
	pg_assert_same(true, pg_variant_set_switch_checked('select', 'select', array(201), array(201), array(1), array(1, 2)), 'an attribute added');
	pg_assert_same(true, pg_variant_set_switch_checked('select', 'select', array(201), array(201), array(1, 2), array(1)), 'an attribute taken away');
	pg_assert_same(false, pg_variant_set_switch_checked('select', 'select', array(201), array(201), array(1, 2), array(2, 1)), 'the same attributes in another order');
	pg_assert_same(false, pg_variant_set_switch_checked('select', 'browse', array(201), array(201), array(1), array(1, 2)), 'no longer a set');
	pg_assert_same(true, pg_variant_set_attributes_changed(array(1), array()), 'every attribute taken away');
	pg_assert_same(false, pg_variant_set_attributes_changed(array('2', 1, 1), array(1, 2)), 'ids as text and repeated');
}

// Edit Product Group, its refusal read through a reader of the test's own
// table: $db holds the stored options and the product names.
function variant_set_members_test_group_refusal($db, $type_before, $ids, $attributes_before, $attributes_after)
{
	$read = function ($sql) use ($db) {
		$rows = array();

		foreach ($db as $product_id => $options) {
			if (strpos($sql, "'" . $product_id . "'") === false && strpos($sql, (string) $product_id) === false) {
				continue;
			}

			foreach ($options as $attribute_id => $option_id) {
				$rows[] = array('product_id' => $product_id, 'attribute_id' => $attribute_id, 'option_id' => $option_id);
			}
		}

		return $rows;
	};

	$value = function ($sql) {
		return preg_match("/id = '(\d+)'/", $sql, $match) ? 'Tee ' . $match[1] : '';
	};

	return pg_product_group_form_variant_set_refusal($type_before, 'select', $ids, $ids, $attributes_after, $attributes_before, $read, $value);
}

// Adding an axis to a live set: each member is first given an option of the
// new attribute (outside the set, so its save is not refused), then the
// attribute is added to the set. Added first, the members lack it and the
// group save is refused; taken away again, two members of one colour clash
// until one leaves the group.
function test_variant_set_adding_an_axis_to_a_live_set()
{
	$db = array(201 => array(1 => 10), 202 => array(1 => 11));
	$ids = array(201, 202);

	$early = variant_set_members_test_group_refusal($db, 'select', $ids, array(1), array(1, 2));
	pg_assert_contains(lang('The attributes of this variant set cannot change while its products do not fit them.'), $early, 'size added before the members have one');
	pg_assert_contains('Tee 201: ', $early, 'names the first member');
	pg_assert_contains('Tee 202: ', $early, 'names the second member');
	pg_assert_same(false, strpos($early, lang('This product group cannot be a variant set while its products do not fit together.')), 'only the lead sentence differs from a switch');

	// Step 1: Edit Product gives each member a size; the set still varies on
	// colour only.
	$shape = array('attributes' => array(1), 'members' => $db);

	foreach (array(201 => array(1 => 10, 2 => 20), 202 => array(1 => 11, 2 => 20)) as $product_id => $options) {
		pg_assert_same(array(1), pg_variant_set_sets_to_hold(array(1), array(1), $db[$product_id], $options), 'the member save holds the set');
		pg_assert_same(array(), pg_variant_set_member_check($product_id, $options, $shape), 'a size outside the set is accepted on ' . $product_id);
		$shape['members'][$product_id] = $options;
		$db[$product_id] = $options;
	}

	// Step 2: the set is given size.
	pg_assert_same('', variant_set_members_test_group_refusal($db, 'select', $ids, array(1), array(1, 2)), 'size added once every member has one');

	// A new member of the grown set, Red-M, fits; taking size away again
	// leaves Red-S and Red-M on one colour.
	$db[203] = array(1 => 10, 2 => 21);
	$ids[] = 203;
	pg_assert_same(array(), pg_variant_set_member_check(203, $db[203], array('attributes' => array(1, 2), 'members' => array(201 => $db[201], 202 => $db[202]))), 'Red-M joins the grown set');

	$late = variant_set_members_test_group_refusal($db, 'select', $ids, array(1, 2), array(1));
	pg_assert_contains('Tee 203: ', $late, 'size taken away: Red-M clashes with Red-S');
	pg_assert_contains('Tee 201', $late, 'pointing at Red-S');

	unset($db[203]);
	pg_assert_same('', variant_set_members_test_group_refusal($db, 'select', array(201, 202), array(1, 2), array(1)), 'size taken away once Red-M left the group');

	// An old clash does not stop a save that changes neither the attributes
	// nor the members.
	pg_assert_same('', variant_set_members_test_group_refusal(array(201 => array(1 => 10), 202 => array(1 => 10)), 'select', array(201, 202), array(1), array(1)), 'unchanged set with an old clash');
}

// The products put into a group, read through a reader of the test's own
// tables: group 7 is a colour set holding 201 Red; 9 is a browsing group.
function variant_set_members_test_add_reader()
{
	return function ($sql) {
		if (strpos($sql, 'FROM product_groups WHERE') !== false) {
			return (strpos($sql, 'IN (7)') !== false) ? array(array('id' => 7)) : array();
		}

		if (strpos($sql, 'SELECT product FROM products_groups_xref') !== false) {
			return array(array('product' => 201));
		}

		if (strpos($sql, 'FROM product_groups_attributes_xref') !== false) {
			return array(array('attribute_id' => 1));
		}

		if (strpos($sql, 'INNER JOIN products_attributes_xref') !== false) {
			return array(array('product_id' => 201, 'attribute_id' => 1, 'option_id' => 10));
		}

		$stored = array(301 => array(1 => 10, 2 => 20), 302 => array(1 => 11), 303 => array(1 => 11, 2 => 21));
		$rows = array();

		foreach ($stored as $product_id => $options) {
			if (preg_match('/\b' . $product_id . '\b/', $sql)) {
				foreach ($options as $attribute_id => $option_id) {
					$rows[] = array('product_id' => $product_id, 'attribute_id' => $attribute_id, 'option_id' => $option_id);
				}
			}
		}

		return $rows;
	};
}

function test_variant_set_group_add_problems()
{
	$read = variant_set_members_test_add_reader();

	pg_assert_same(array(
		array('product_id' => 301, 'fit' => array('clash' => 201)),
		array('product_id' => 303, 'fit' => array('clash' => 302)),
		array('product_id' => 304, 'fit' => array('missing' => 1))
	), pg_variant_set_group_add_problems(7, array(201, 301, 302, 303, 304), $read), 'Red-S beside Red, two Blues, and no options; the member already in is left out');

	pg_assert_same(array(), pg_variant_set_group_add_problems(9, array(301, 304), $read), 'a group that is no set takes anything');
	pg_assert_same(array(), pg_variant_set_group_add_problems(7, array(201), $read), 'only a member already in');
}

// The catalog explorer's paste and the Workspace group add hold a variant
// set before they write the group row.
function test_variant_set_every_way_into_a_group_is_held()
{
	require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	$paste = pg_test_function_source('pg_explorer_handle_catalog_paste');
	pg_assert_contains('foreach (pg_variant_set_group_add_problems($target_id, $pasted_products) as $problem) {', $paste, 'the pasted products held against the target');
	pg_assert_true(strpos($paste, 'if (isset($set_refusals[$item_id])) {') < strpos($paste, 'DELETE FROM products_groups_xref'), 'a refused product is not cut from its group');
	pg_assert_true(strpos($paste, 'if (isset($set_refusals[$item_id])) {') < strpos($paste, 'INSERT INTO products_groups_xref'), 'nor pasted');

	$refusal = pg_test_function_source('ws_change_group_add_refusal');
	pg_assert_contains('pg_variant_set_group_add_problems((int) $group_id, (array) $product_ids)', $refusal, 'the Workspace reads the set');
	pg_assert_contains('pg_variant_set_member_sentence($problems[0][\'product_id\'], $problems[0][\'fit\'])', $refusal, 'and names the product');

	$check = pg_test_function_source('ws_changes_input');
	pg_assert_contains('if (($action === \'add\') && ($problem = ws_change_group_add_refusal($record_id, $to))) {', $check, 'the change is refused in its check');

	$write = pg_test_function_source('ws_change_write_product_group');
	pg_assert_true(strpos($write, 'ws_change_group_add_refusal($id,') < strpos($write, 'INSERT INTO products_groups_xref'), 'and held again before the write');
}

// A product that joins a set takes the set's form in place of the fields an
// earlier set wrote on it and of its own fields of the same names (the ones a
// duplicate of a member brought); a field drawn on it alone stays.
function test_variant_set_form_replaces_the_same_fields()
{
	$template = array(array('id' => 330, 'name' => 'engraving'), array('id' => 331, 'name' => 'Colour'), array('id' => 332, 'name' => ''));
	$fields = array(
		array('id' => 1, 'name' => 'Engraving', 'template_field_id' => 0),
		array('id' => 2, 'name' => 'gift note', 'template_field_id' => '0'),
		array('id' => 3, 'name' => 'old set field', 'template_field_id' => 90),
		array('id' => 4, 'name' => '', 'template_field_id' => 0),
	);

	pg_assert_same(array(1, 3), pg_variant_set_form_replaced($template, $fields));
	pg_assert_same(array(), pg_variant_set_form_replaced($template, array()));
}

// Every way into a set hands the set's form to the product that joined.
function test_variant_set_form_written_on_every_way_in()
{
	foreach (array(
		'add_product.php', 'edit_product.php', 'edit_product_group.php', 'duplicate_products.php',
		'includes/explorer/handle_products_bulk.php', 'includes/explorer/handle_catalog.php', 'includes/workspace/changes.php',
		'includes/api/resources/product_groups.php', 'includes/api/resources/products.php',
	) as $file) {
		pg_assert_contains('pg_variant_set_form_joined', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
