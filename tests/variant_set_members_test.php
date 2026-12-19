<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a variant set member's options held against its set
 * (includes/fn/variant_set_members.php): a clash with another member, an
 * attribute left out, a member that fits, several products added at once,
 * and the same answers as the product screen's own check
 * (pg_pb_variant_set_clash()) on one sample table.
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
	pg_assert_same(array('outside' => 7), pg_variant_set_member_check(202, array(1 => 10, 2 => 22, 7 => 70), $shape), 'an attribute the set does not vary on');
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
	pg_assert_same(array('group_id' => 9, 'fit' => array('outside' => 2)), pg_variant_set_new_product_problem(array(1 => 13, 2 => 21), $shapes), 'fits the first set, size is outside the second');
	pg_assert_same(array(), pg_variant_set_new_product_problem(array(1 => 11, 2 => 21), array(7 => $shapes[7])), 'Blue-M fits');
	pg_assert_same(array(), pg_variant_set_new_product_problem(array(1 => 10), array()), 'no set among the groups');
}

// The screen keeps its own copy until its next PR moves it to the module:
// both have to answer the same.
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
