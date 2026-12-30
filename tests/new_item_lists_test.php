<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the shop's lists do with a new product or variant set
 * (includes/fn/new_item_lists.php): which lists count, the two sentences and
 * where they stand.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_item_lists.php');

function new_item_lists_test_run()
{
	static $answer = null;

	if ($answer === null) {
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/new_item_lists_run.php') . ' 2>&1');
		$answer = json_decode($out, true);
		pg_assert_true(is_array($answer), $out);
	}

	return $answer;
}

function new_item_lists_test_list($values)
{
	return $values + array('page_id' => 1, 'page' => 'shop', 'group' => 10, 'groups' => false, 'max' => 1, 'field' => 'sort_order', 'dir' => 'ASC', 'then' => false);
}

function test_new_variant_set_no_list_shows_is_told()
{
	$run = new_item_lists_test_run();
	$text = 'No list of the site shows this variant set: the list of its product group shows products only ("merch"). That is changed in the design of the page, in the list\'s setting "Group navigation".';

	pg_assert_same($text, $run['set_none']);
	pg_assert_same($text, $run['set_made'], 'the same of a set that is there');
	pg_assert_same($text, $run['card_set'], 'and on the card');
	pg_assert_contains('("band")', $run['set_nested'], 'a list inside another component is a list of its page');
	pg_assert_same('', $run['set_made_off'], 'nothing while the set is off sale');
	pg_assert_same('', $run['card_set_off']);
	pg_assert_same('', $run['product_group'], 'nothing of a group that is no set');
}

function test_new_variant_set_some_list_shows_is_not_told()
{
	$run = new_item_lists_test_run();

	pg_assert_same('', $run['set_drill'], 'the shop page leads to its category, whatever the home page shows');
	pg_assert_same('', $run['set_classic'], 'a classic catalog page draws the groups');
	pg_assert_same('', $run['set_drafted'], 'a list on a drafted page is no list of the site');
	pg_assert_same('', $run['set_no_list'], 'no list draws the parent group: another matter');
	pg_assert_same('', $run['set_no_group']);

	// A list of the whole shop shows the variants one by one.
	pg_assert_same(array(), pg_new_item_set_unlisted_on(array(new_item_lists_test_list(array()), new_item_lists_test_list(array('group' => 0))), array(10, 1)));

	// A list of the parent group that draws its variant sets and no other
	// group; the same list of the group above does not lead to the set.
	$sets = pg_new_item_list_row(array('page_id' => 3, 'page_name' => 'x'), array('product_group_id' => 10, 'group_navigation' => 'variant_sets'));
	pg_assert_false($sets['groups']);
	pg_assert_same(array(), pg_new_item_set_unlisted_on(array(new_item_lists_test_list(array()), $sets), array(10, 1)));
	pg_assert_same(array('shop'), array_values(pg_new_item_set_unlisted_on(array(new_item_lists_test_list(array()), array('group' => 1) + $sets), array(10, 1))));
}

function test_new_product_that_takes_the_place_in_a_list_of_one_is_told()
{
	$run = new_item_lists_test_run();
	$text = 'A list of one product shows the new product in place of "Monthly" ("subscribe", "membership"): a new product stands first in its group. The order is changed on the screen of the product group "G20".';

	pg_assert_same($text, $run['product'], 'the first on sale, each page once');
	pg_assert_same('', $run['product_off']);
	pg_assert_same('', $run['product_many'], 'a longer list shows both');
	pg_assert_same('', $run['product_draft']);
	pg_assert_contains('in place of "P-4" ("week")', $run['product_placed'], 'one product by the placement\'s own setting; the code of a product without a name');
	pg_assert_same('A list of one product shows the new product in place of "Big box" ("offer", "offer-up"): a new product stands first in its group. The order is changed on the screen of the product group "G90".', $run['product_no_dir'], 'a list without a direction, nobody numbered the group: said once for both lists');
	pg_assert_same('', $run['product_top'], 'the product of the highest number keeps its place');
	pg_assert_contains('in place of "New plan"', $run['card_product'], 'the card, before the product is there');
	pg_assert_contains('in place of "New plan"', $run['card_products'], 'and the card of several');
	pg_assert_true(strpos($run['card_update'], 'in place of') === false, 'a product that is there keeps its place');
}

function test_new_product_comes_first_only_by_being_new()
{
	$count = function ($values) {
		return count(pg_new_item_lists_of_one(array(new_item_lists_test_list($values)), array(10)));
	};

	pg_assert_same(1, $count(array()));
	pg_assert_same(1, $count(array('field' => 'created_at', 'dir' => 'DESC')));
	pg_assert_same(0, $count(array('field' => 'created_at')));
	pg_assert_same(1, $count(array('dir' => 'DESC')), 'from the highest number down: the numbers decide');
	pg_assert_same(0, $count(array('dir' => 'DESC', 'then' => true)));
	pg_assert_same(0, $count(array('then' => true)), 'a second order may put another first');
	pg_assert_same(0, $count(array('field' => 'price')), 'a list of the lowest price');
	pg_assert_same(0, $count(array('max' => 2)));
	pg_assert_same(0, $count(array('group' => 11)));

	$row = pg_new_item_list_row(array('page_id' => 3, 'page_name' => 'x'), array('max_results' => 1, 'offset' => 1));
	pg_assert_same(0, $row['max'], 'a list that starts further down');
	pg_assert_true($row['groups'], 'a list draws groups unless it is told not to');
	pg_assert_same('"a", "b", "c" +2', pg_new_item_page_names(array('a', 'b', 'c', 'd', 'e')));
}

// The drawer opens the product it made and draws that product's own lines;
// what the shop's lists do with a new one is known to the create alone, which
// hands it on as an edit hands on its warnings.
function test_new_product_made_in_the_workspace_drawer_is_told()
{
	$source = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	};
	$save = pg_test_function_source('ws_quick_create_save');

	pg_assert_contains("pg_new_item_text(\$id)", $save, 'the create asks the lists once the product is there');
	pg_assert_contains("'warnings' => (\$taken !== '') ? array(\$taken) : array()", $save, 'and answers the sentence');
	pg_assert_contains("'warnings'    => \$created['warnings'],", $source('/includes/workspace/actions.php'), 'the drawer is sent it');

	$js = $source('/assets/js/workspace.js');
	$functions = '';

	foreach (array('openRecordNew', 'quickEditSaid') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', $js, $found), $name . ' is in the script');
		$functions .= $found[0];
	}

	$file = tempnam(sys_get_temp_dir(), 'pgnewitem');
	file_put_contents($file, 'var opened = [], finish = null;'
		. 'var node = function () { return { classList: { add: function () {} }, appendChild: function () {}, querySelector: node }; };'
		. 'var offcanvas = node, clear = node, skeleton = node, el = node, showOffcanvas = node, t = String;'
		. 'var api = function () { return { then: function (then) { then({}); return { catch: function () {} }; } }; };'
		. 'var quickCreateSection = function (type, data, options, done) { finish = done; };'
		. 'var openRecord = function (type, id, label, options) { opened.push([type, id, label, options.said]); };'
		. $functions
		. 'openRecordNew("product", {}); finish({ id: 7, name: "PLAN", warnings: ["Shown in place of X."] });'
		. 'openRecordNew("contact", {}); finish({ id: 8, name: "Ada", warnings: [] });'
		. 'console.log(JSON.stringify(opened));');
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	if ($code === 127) {
		return;
	}

	pg_assert_same(array(
		array('product', 7, 'PLAN', array(array('text' => 'Shown in place of X.'))),
		array('contact', 8, 'Ada', array()),
	), json_decode(implode("\n", $out), true), 'the drawer of the new record opens with it: ' . implode("\n", $out));
}
