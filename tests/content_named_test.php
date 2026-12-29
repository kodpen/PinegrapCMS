<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one rule of which records a person is told by name
 * (pg_content_named(), includes/dashboard/v2/cards/moves.php) and its two
 * callers, the dashboard's Content moves card and the Content section of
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
function content_named_test_run()
{
	static $answer = null;

	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($answer === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/content_named_run.php') . ' 2>&1', $lines);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
	}

	return is_array($answer) ? $answer : null;
}

function test_content_named_keep_leaves_out_what_is_not_named()
{
	$page = array('page_id' => 5, 'item_type' => '', 'item_id' => 0);
	$group = array('page_id' => 5, 'item_type' => 'product_group', 'item_id' => 3);
	$record = array('page_id' => 5, 'item_type' => 'form', 'item_id' => 3);
	$product = array('page_id' => 5, 'item_type' => 'product', 'item_id' => 3);
	$rows = array($record, $page, $product, $group);

	pg_assert_same(array($page, $group), pg_content_named_keep($rows, array('form' => array(), 'product' => array())), 'a page and a group are no record');
	pg_assert_same(array($record, $page, $group), pg_content_named_keep($rows, array('form' => array(3 => array()), 'product' => array(4 => array()))), 'by its kind and id');
	pg_assert_same(array($page, $group), pg_content_named_keep($rows, array()), 'nothing named');
}

function test_content_named_who_is_told_what()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	pg_assert_same(array('form' => array(1, 11, 21), 'product' => array(1, 2)), $run['staff']['named'], 'complete articles, never another form\'s record');
	pg_assert_same(array('form' => array(1, 11), 'product' => array(1)), $run['folder_1']['named'], 'their folder; a product on sale');
	pg_assert_same(array('form' => array(1, 21), 'product' => array(1)), $run['folder_2']['named'], 'their folder and what a record page shows');
	pg_assert_same(array('form' => array(1), 'product' => array(1)), $run['nothing']['named'], 'what a record page shows');
	pg_assert_same(array(1, 2), $run['shop']['named']['product'], 'any product for who manages the shop');
}

function test_content_named_the_card_and_the_section_agree()
{
	if (($run = content_named_test_run()) === null) {
		return;
	}

	foreach (array('folder_1', 'folder_2', 'nothing', 'shop') as $person) {
		pg_assert_same(array_values($run[$person]['named']), $run[$person]['card'], 'the card: ' . $person);
	}

	pg_assert_same(array('form:1', 'form:11', 'page:50'), $run['folder_1']['lists']['page'], 'the thirty before them take no place');
	pg_assert_same(array('form:1', 'page:50'), $run['nothing']['lists']['page']);
	pg_assert_same(5, count($run['folder_2']['lists']['page']), 'full');
	pg_assert_same(array('product:1'), $run['nothing']['lists']['product']);
	pg_assert_same(array('product:1', 'product:2'), $run['shop']['lists']['product']);
	pg_assert_same(array('product_group:2'), $run['nothing']['lists']['product_group'], 'groups are not the rule\'s');
	pg_assert_same(array('form:101', 'form:102', 'form:103', 'form:104', 'form:105'), $run['staff']['lists']['page'], 'others see all');

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');
	preg_match('/^function pg_content_moves\(.*?^}/ms', $card, $match);
	pg_assert_contains('pg_content_named($user', $match[0]);
	$section = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');
	pg_assert_contains('$window, true, $user)', $section, 'the lists are asked for the person');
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
