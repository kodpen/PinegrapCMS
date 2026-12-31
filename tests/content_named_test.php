<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one rule of which records a person is told by name
 * (pg_content_named(), includes/dashboard/v2/cards/moves.php) and its two
 * callers, the dashboard's Content moves card and the Content tab of
 * Visitors: who is told what, lists that stay full, and reads that do not
 * grow with the rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

// The run's answer; null where the run is not possible.
function content_named_test_run($shop = '')
{
	static $answers = array();

	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	if (!isset($answers[$shop])) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/content_named_run.php') . ' ' . $shop . ' 2>&1', $lines);
		$answers[$shop] = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answers[$shop]), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
	}

	return is_array($answers[$shop]) ? $answers[$shop] : null;
}

function test_content_named_keep_leaves_out_what_is_not_named()
{
	$page = array('page_id' => 5, 'item_type' => '', 'item_id' => 0);
	$group = array('page_id' => 5, 'item_type' => 'product_group', 'item_id' => 3);
	$record = array('page_id' => 5, 'item_type' => 'form', 'item_id' => 3);
	$product = array('page_id' => 5, 'item_type' => 'product', 'item_id' => 3);
	$rows = array($record, $page, $product, $group);

	pg_assert_same(array($page), pg_content_named_keep($rows, array('form' => array(), 'product' => array(), 'product_group' => array())), 'a page is no record');
	pg_assert_same(array($record, $page), pg_content_named_keep($rows, array('form' => array(3 => array()), 'product' => array(4 => array()), 'product_group' => array(4 => array()))), 'by its kind and id');
	pg_assert_same(array($page, $group), pg_content_named_keep($rows, array('product_group' => array(3 => array()))), 'a group as the others');
	pg_assert_same(array($page), pg_content_named_keep($rows, array()), 'nothing named');
}

function test_content_named_who_is_told_what()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('form' => array(1, 11, 21), 'product' => array(1, 2), 'product_group' => array(2, 6)), $run['staff']['named'], 'complete articles, never another form\'s record');
	pg_assert_same(array('form' => array(1, 11), 'product' => array(1), 'product_group' => array(2)), $run['folder_1']['named'], 'their folder; a product on sale');
	pg_assert_same(array('form' => array(1, 21), 'product' => array(1), 'product_group' => array(2)), $run['folder_2']['named'], 'their folder and what a record page shows');
	pg_assert_same(array('form' => array(1), 'product' => array(1), 'product_group' => array(2)), $run['nothing']['named'], 'what a record page shows');
	pg_assert_same(array(1, 2), $run['shop']['named']['product'], 'any product for who manages the shop');
}

// A product group is judged by the same function wherever it is named: one in
// the recycle bin or no longer there is told to nobody, one off sale only to
// who manages the shop.
function test_content_named_a_group_is_judged_in_every_place()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	foreach (array('folder_1' => array(2), 'nothing' => array(2), 'shop' => array(2, 6)) as $person => $groups) {
		foreach (array('rule', 'lists', 'record', 'layer') as $place) {
			pg_assert_same($groups, $run[$person]['told'][$place][0], $person . ': ' . $place);
			pg_assert_same(1, count($run[$person]['told'][$place][1]), $person . ': ' . $place . ' asks once');
		}
	}

	pg_assert_same(array('product:1', 'product_group:2'), $run['nothing']['told']['content'][0]);
}

// Who is told every group is asked for as before: the same query, and no
// query where a list is not judged for them.
function test_content_named_groups_ask_the_same_for_others()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	$staff = $run['staff']['told'];

	foreach (array('rule', 'record', 'layer') as $place) {
		pg_assert_same(array(array(2, 6), array('SELECT id FROM product_groups WHERE id IN (2,4,5,6) AND product_groups.id <> 4')), $staff[$place], $place);
	}

	pg_assert_same(array(array(2, 4, 5, 6), array()), $staff['lists'], 'their lists stay as they came');
	pg_assert_same(array(array('product:1', 'product:2', 'product_group:2', 'product_group:6'), array('SELECT id FROM product_groups WHERE id IN (2,4,5,6) AND product_groups.id <> 4')), $staff['content']);
}

function test_content_named_no_group_without_the_shop()
{
	if (($run = content_named_test_run('off')) === null) {
		return;
	}

	foreach (array('staff', 'nothing', 'shop') as $person) {
		foreach (array('rule', 'record', 'layer', 'content') as $place) {
			pg_assert_same(array(array(), array()), $run[$person][$place], $person . ': ' . $place);
		}
	}

	pg_assert_same(array(), $run['shop']['lists'][0], 'not in a list either');
}

// The records under a page in Clicks: forty groups off sale are viewed more.
function test_content_named_clicks_are_judged_before_the_cut()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array(array('product_group.2'), 'Other products: {var:1}'), $run['clicks']['nothing'], 'the one they are told');
	pg_assert_same(5, count($run['clicks']['shop'][0]));
	pg_assert_same(array(array('product_group.201', 'product_group.202', 'product_group.203', 'product_group.204', 'product_group.205'), 'Other products: {var:1}'), $run['clicks']['staff'], 'the most viewed for others');
}

function test_content_named_the_card_and_the_section_agree()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	foreach (array('folder_1', 'folder_2', 'nothing', 'shop') as $person) {
		pg_assert_same(array($run[$person]['named']['form'], $run[$person]['named']['product']), $run[$person]['card'], 'the card: ' . $person);
	}

	pg_assert_same(array('form:1', 'form:11'), $run['folder_1']['shown'], 'the thirty before them take no place');
	pg_assert_same(array('form:1'), $run['nothing']['lists']['article']);
	pg_assert_same(32, count($run['folder_2']['lists']['article']), 'their folder and what a record page shows');
	pg_assert_same(array('product:1', 'product_group:2'), $run['nothing']['lists']['product'], 'a group stands among the products, judged as one');
	pg_assert_same(array('product:1', 'product:2', 'product_group:2', 'product_group:6'), $run['shop']['lists']['product']);
	pg_assert_same(array('page:50'), $run['nothing']['lists']['page'], 'another form\'s record is told to nobody of them');
	pg_assert_same(array('form:2', 'form:31', 'page:50'), $run['staff']['lists']['page'], 'others see all but a record no longer there');
	pg_assert_same(33, count($run['staff']['lists']['article']), 'and every article');
	pg_assert_same($run['nothing']['lists']['article'], $run['nothing']['shown'], 'the table opens on the articles');
	pg_assert_same(array(array('10' => 'Blog'), array('10' => 'Blog', '20' => 'News')), array($run['folder_1']['names'], $run['staff']['names']), 'a collection none of whose records is told has no name in the menu');

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');
	preg_match('/^function pg_content_moves\(.*?^}/ms', $card, $match);
	pg_assert_contains('pg_content_named($user', $match[0]);
}

function test_content_named_cards_of_the_tab()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('rising' => array(101, 1), 'falling' => array(11)), $run['staff']['moves']['article'], 'an unfinished record is on no card');
	pg_assert_same(array('rising' => array(1), 'falling' => array(11)), $run['folder_1']['moves']['article']);
	pg_assert_same(array('rising' => array(1), 'falling' => array()), $run['nothing']['moves']['article'], 'only what they are told');
	pg_assert_same(array('rising' => array(), 'falling' => array(1)), $run['nothing']['moves']['product']);
}

function test_content_named_groups_of_the_products()
{
	if (!($run = content_named_test_run())) {
		return;
	}

	$group = array('product:1', 'product:2', 'product_group:2');
	$all = array_merge($group, array('product_group:6'));

	pg_assert_same(array(array('3' => 'Chairs', '2' => 'Lamps'), array('0' => $all, '2' => $group, '3' => array('product:2'), '4' => $all)), $run['shop']['groups'], 'a group shows its products and itself; one off sale is no choice');
	pg_assert_same(array(array('2' => 'Lamps'), array('0' => array('product:1', 'product_group:2'), '2' => array('product:1', 'product_group:2'), '3' => array('product:1', 'product_group:2'), '4' => array('product:1', 'product_group:2'))), $run['nothing']['groups'], 'a group none of whose products is told is no choice');
}

function test_content_named_landing_pages()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('about', 'a/r-1', 'a/r-11', 'news/today'), $run['folder_1']['landing'], 'a page named with a slash stays, an address without a record goes');
	pg_assert_same(array('Record 1', 'Record 11'), $run['folder_1']['titles']);
	pg_assert_same(array('about', 'a/r-1', 'news/today'), $run['nothing']['landing']);
	pg_assert_same(array('about', 'a/r-1'), $run['nothing']['cut'], 'judged before the cut');
	pg_assert_same(7, count($run['staff']['landing']), 'others see all');
}

// The alerts of the Overview name a landing page as the Content tab does.
function test_content_named_landing_alerts()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('news/today', 'a/r-1', 'about'), $run['nothing']['alerts'], 'only what they are told, and the three are full');
	pg_assert_same(array('news/today', 'gone/post', 'b/r-101'), $run['staff']['alerts'], 'others are told all');
}

// A product is written by its name, by its code when it has none; a group by
// its own name. The API's label keeps the code.
function test_content_named_a_product_is_written_by_its_name()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('Desk Lamp', 'CHAIR-02', 'Stool'), $run['written']['cards'], 'the moves cards');
	pg_assert_same(array('Desk Lamp', 'CHAIR-02', 'Stool', 'Lamps'), $run['written']['lists'], 'the lists of Visitors');
	pg_assert_same(array('LAMP-01', 'CHAIR-02', 'Stool', 'Lamps'), $run['written']['api'], 'the API');
	pg_assert_same(array(array(1), array(1)), array_map(function ($rows) { return array_column($rows, 'item_id'); }, $run['written']['found']), 'the search finds it by both');
}

function test_content_named_reads_do_not_grow()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(1, $run['nothing']['reads'][1], 'the rights once for the lists');
	pg_assert_same(1, $run['nothing']['reads'][3], 'and once for the landing pages');
	pg_assert_same(array(0, 0), array($run['staff']['reads'][1], $run['staff']['reads'][3]), 'none for others');
	pg_assert_same(array($run['nothing']['reads'][0], 1), $run['twice'], 'twice the records');
}
