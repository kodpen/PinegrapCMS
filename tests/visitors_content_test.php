<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Content tab of Visitors (includes/visitors/content.php): the
 * rollup window, the reader's choices and their addresses, the kinds, the
 * order, the trend line, the landing pages with the home page folded, the
 * escaping of the cards and the table, and the names the reads give their
 * results.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');

function test_visitors_content_window_cuts_the_last_hour()
{
	$from = strtotime('2026-11-03 00:00:00');

	pg_assert_same(
		array('first' => '2026-11-03', 'last' => '2026-11-03', 'last_hour' => 14),
		pg_visitors_content_window($from, strtotime('2026-11-03 14:20:00')),
		'a day that ends now ends in the current hour'
	);
	pg_assert_same(
		array('first' => '2026-10-28', 'last' => '2026-11-03', 'last_hour' => 23),
		pg_visitors_content_window(strtotime('2026-10-28 00:00:00'), strtotime('2026-11-04 00:00:00')),
		'whole days end at hour 23'
	);
	pg_assert_same(
		array('first' => '2026-11-03', 'last' => '2026-11-03', 'last_hour' => 0),
		pg_visitors_content_window($from, $from),
		'an empty window keeps its first day'
	);
}

// The parts of pg_visitor_period() the tab's addresses and words read.
function visitors_content_test_period()
{
	return pg_visitor_period(array('p' => '30d'), strtotime('2026-12-20 10:00:00'));
}

function visitors_content_test_row(array $row)
{
	return $row + array('item_type' => 'form', 'item_id' => 1, 'page_id' => 3, 'page_name' => '', 'now' => 10, 'before' => 5, 'label' => 'x', 'url' => '', 'address' => '', 'group' => '');
}

function test_visitors_content_choice_takes_only_what_the_site_has()
{
	$kinds = array('article', 'page', 'landing');
	$first = array('kind' => 'article', 'collection' => 0, 'search' => '', 'sort' => 'views', 'up' => false, 'page' => 1);

	pg_assert_same($first, pg_visitors_content_choice(array(), $kinds, array(5)), 'nothing asked');
	pg_assert_same($first, pg_visitors_content_choice(array('content_kind' => 'product', 'content_collection' => '6', 'content_sort' => 'name', 'content_page' => '-2', 'content_search' => array('x')), $kinds, array(5)), 'what the site does not have is not chosen');
	pg_assert_same(array('kind' => 'article', 'collection' => 5, 'search' => 'lamp', 'sort' => 'change', 'up' => true, 'page' => 3),
		pg_visitors_content_choice(array('content_kind' => 'article', 'content_collection' => '5', 'content_sort' => 'change_up', 'content_page' => '3', 'content_search' => ' lamp '), $kinds, array(5)));
	pg_assert_same(0, pg_visitors_content_choice(array('content_kind' => 'page', 'content_collection' => '5'), $kinds, array(5))['collection'], 'a page has none');
	pg_assert_same(5, pg_visitors_content_choice(array('content_kind' => 'product', 'content_collection' => '5'), array('page', 'product'), array(5))['collection'], 'a product\'s is its group');
	pg_assert_same(100, mb_strlen(pg_visitors_content_choice(array('content_search' => str_repeat('ğ', 300)), $kinds, array())['search'], 'UTF-8'));
}

function test_visitors_content_url_says_the_choice_again()
{
	$period = visitors_content_test_period();
	$choice = array('kind' => 'article', 'collection' => 5, 'search' => 'a b&c', 'sort' => 'change', 'up' => true, 'page' => 3);
	$read = function ($url) use ($choice) {
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return array($query['tab'], pg_visitors_content_choice($query, array('page', 'article'), array(5)));
	};

	pg_assert_same(array('content', $choice), $read(pg_visitors_content_url($period, $choice, array('page' => 3))));
	pg_assert_same(array('content', array_merge($choice, array('page' => 1))), $read(pg_visitors_content_url($period, $choice)), 'another choice starts at the first page');
	pg_assert_same('#content_records', substr(pg_visitors_content_url($period, $choice), -16), 'back at the table');
	pg_assert_true(strpos(pg_visitors_content_url($period, $choice, array('export' => true)), 'content_export=1') !== false);
	pg_assert_true(strpos(pg_visitors_content_url($period, $choice, array('export' => true)), '#') === false);
	pg_assert_true(strpos(pg_visitors_content_url($period, $choice, array('kind' => 'page')), 'content_collection') === false, 'the collection stays with the articles');
}

function test_visitors_content_split_by_kind()
{
	$row = function ($type, $id, $page) {
		return array('item_type' => $type, 'item_id' => $id, 'page_id' => $page, 'page_name' => '', 'now' => 5, 'before' => 0);
	};
	$rows = array($row('form', 1, 50), $row('', 0, 50), $row('', 0, 7), $row('form', 2, 51), $row('form', 3, 52), $row('product', 4, 60), $row('product', 5, 60), $row('product_group', 6, 61), $row('product_group', 7, 61));
	$kinds = pg_visitors_content_split($rows, array('form' => array(1 => array('form_page_id' => 9)), 'product' => array(4 => array()), 'product_group' => array(6 => array())), array(2 => true), array());

	pg_assert_same(array(1), array_column($kinds['article'], 'item_id'));
	pg_assert_same(array(9), array_column($kinds['article'], 'collection'), 'an article with its collection');
	pg_assert_same(array(4, 6), array_column($kinds['product'], 'item_id'), 'a product or a group the reader is not told has no row, the groups stand among the products');
	pg_assert_same(array(':7', 'form:51'), array_map(function ($row) { return $row['item_type'] . ':' . $row['page_id']; }, $kinds['page']), 'the page that draws a record leaves, a record nobody finds too');
}

function test_visitors_content_sort_puts_no_change_last()
{
	$rows = array(
		visitors_content_test_row(array('item_id' => 1, 'now' => 10, 'before' => 20)),
		visitors_content_test_row(array('item_id' => 2, 'now' => 90, 'before' => 0)),
		visitors_content_test_row(array('item_id' => 3, 'now' => 40, 'before' => 20)),
		visitors_content_test_row(array('item_id' => 4, 'now' => 40, 'before' => 40)),
	);
	$ids = function ($sort, $up) use ($rows) { return array_column(pg_visitors_content_sort($rows, $sort, $up), 'item_id'); };

	pg_assert_same(array(2, 3, 4, 1), $ids('views', false));
	pg_assert_same(array(1, 3, 4, 2), $ids('views', true));
	pg_assert_same(array(3, 4, 1, 2), $ids('change', false));
	pg_assert_same(array(1, 4, 3, 2), $ids('change', true), 'nothing to compare with is last either way');
}

function test_visitors_content_points_add_days_together()
{
	pg_assert_same(array(1, 0, 4), pg_visitors_content_points(array('2026-12-01' => 1, '2026-12-03' => 4, '2026-12-09' => 8), '2026-12-01', '2026-12-03'), 'a day a point');

	$views = array();

	for ($day = 0; $day < 90; $day++) {
		$views[date('Y-m-d', strtotime('2026-10-01 +' . $day . ' days'))] = 1;
	}

	pg_assert_same(array_fill(0, 30, 3), pg_visitors_content_points($views, '2026-10-01', '2026-12-29'), 'three days a point');
	pg_assert_same(30, count(pg_visitors_content_points($views, '2026-09-30', '2026-12-29')), 'the day that fills no point is left out');
}

function test_visitors_content_line_stays_in_its_box()
{
	$html = pg_visitors_content_line(array(0, 5, 10));

	pg_assert_contains('points="1 22 48 12 95 2"', $html);
	pg_assert_contains('role="img"', $html);
	pg_assert_contains('points="1 22 95 22"', pg_visitors_content_line(array(0, 0)), 'nothing viewed is flat at the foot');
	pg_assert_false(strpos(pg_visitors_content_line(array(7)), '<svg') !== false, 'one point is no line');
}

function test_visitors_content_pager()
{
	$period = visitors_content_test_period();
	$choice = pg_visitors_content_choice(array('content_page' => '2'), array('page'), array());

	pg_assert_same('', pg_visitors_content_pager($period, $choice, PG_VISITORS_CONTENT_ROWS), 'one page has no pager');

	$html = pg_visitors_content_pager($period, $choice, 51);
	pg_assert_contains('content_page=3', $html);
	pg_assert_same(2, substr_count($html, '<a '), 'both ways');
	pg_assert_same(1, substr_count(pg_visitors_content_pager($period, array('page' => 3) + $choice, 51), '<a '), 'the last page');
}

function test_visitors_content_landing_folds_the_home_page()
{
	$home = pg_visitors_content_lower_names(array('/', 'index.php', 'example.com/', 'Ana-Sayfa'));
	$now = array(
		array('value' => '/', 'visits' => 30, 'forms_submitted' => 1, 'orders_completed' => 2),
		array('value' => 'ana-sayfa', 'visits' => 15, 'forms_submitted' => 0, 'orders_completed' => 1),
		array('value' => 'Hakkımızda', 'visits' => 20, 'forms_submitted' => 3, 'orders_completed' => 0),
		array('value' => 'hakkımızda', 'visits' => 5, 'forms_submitted' => 1, 'orders_completed' => 0),
		array('value' => 'blog', 'visits' => 25, 'forms_submitted' => 0, 'orders_completed' => 0),
	);
	$before = array(
		array('value' => '/', 'visits' => 10),
		array('value' => 'index.php', 'visits' => 4),
		array('value' => 'hakkımızda', 'visits' => 8),
		array('value' => 'BLOG', 'visits' => 6),
	);

	$rows = pg_visitors_content_landing_rows($now, $before, $home, 10);

	pg_assert_same(array('', 'Hakkımızda', 'blog'), array_column($rows, 'value'), 'home folded, case-blind, first spelling kept');
	pg_assert_same(array(true, false, false), array_column($rows, 'home'));
	pg_assert_same(array(45, 25, 25), array_column($rows, 'visits'));
	pg_assert_same(array(1, 4, 0), array_column($rows, 'forms'));
	pg_assert_same(array(3, 0, 0), array_column($rows, 'orders'));
	pg_assert_same(array(14, 8, 6), array_column($rows, 'before'));

	pg_assert_same(array('', 'Hakkımızda'), array_column(pg_visitors_content_landing_rows($now, null, $home, 2), 'value'), 'cut to the limit');
	pg_assert_same(array(), pg_visitors_content_landing_rows(array(array('value' => 'x', 'visits' => 0)), null, $home, 10), 'a page without a visit is left out');
}

function test_visitors_content_landing_keeps_visits_without_a_page_out()
{
	// A visit that ended before a page was drawn (a 404, a redirect) is
	// stored with an empty landing name; it is no home page entrance, even
	// when '' is passed among the home names.
	foreach (array(array('/', 'ana-sayfa'), array('', '/', 'ana-sayfa')) as $home) {
		$rows = array(
			array('value' => '', 'visits' => 50, 'forms_submitted' => 0, 'orders_completed' => 0),
			array('value' => ' ', 'visits' => 7),
			array('value' => 'ana-sayfa', 'visits' => 10, 'forms_submitted' => 1, 'orders_completed' => 0),
			array('value' => 'blog', 'visits' => 4),
		);
		$folded = pg_visitors_content_fold_landing($rows, $home);

		pg_assert_same(array('', 'blog'), array_map('strval', array_keys($folded)), 'only the home page and blog');
		pg_assert_same(10, $folded['']['visits'], 'the home row holds only its own visits');
		pg_assert_same(array(10, 4), array_column(pg_visitors_content_landing_rows($rows, $rows, $home, 10), 'before'), 'the earlier period too');
	}
}

function test_visitors_content_cards_say_what_moved()
{
	$period = visitors_content_test_period();
	$row = visitors_content_test_row(array('label' => '<b>x</b>', 'url' => 'https://x/a"b', 'group' => 'Blog & haber', 'now' => 40, 'before' => 20, 'move' => 'rising', 'percent' => 100, 'name' => 'x', 'kind' => 'rising', 'type' => 'form', 'id' => 1, 'is_new' => false));
	$data = array('lists' => array('article' => array($row)));
	$html = pg_visitors_content_cards(array('article' => array('rising' => array($row), 'falling' => array())), $data, $period);

	pg_assert_contains('&lt;b&gt;x&lt;/b&gt;', $html, 'the name escaped');
	pg_assert_contains('href="visitors.php?tab=content&amp;p=30d&amp;record=form.1"', $html, 'the record opens its own view');
	pg_assert_contains('Blog &amp; haber', $html);
	pg_assert_same(2, substr_count($html, '<section'), 'no products cards without a shop');
	pg_assert_contains(h(lang('No article fell enough to be listed.')), $html);
	pg_assert_contains('pg-visitors-rule', $html);

	$data['lists']['article'][0]['before'] = 0;
	pg_assert_contains(h(lang('Too few views in the earlier period to compare with.')), pg_visitors_content_cards(array('article' => array('rising' => array(), 'falling' => array())), $data, $period));
	pg_assert_same('', pg_visitors_content_cards(array(), $data, $period), 'neither articles nor products');
}

// A group's id can be a product's: it is on no card and never "New".
function test_visitors_content_groups_are_in_the_table_alone()
{
	$group = visitors_content_test_row(array('item_type' => 'product_group', 'now' => 90, 'before' => 30));
	$data = array('kinds' => array('product' => 'Products'), 'choice' => array('kind' => 'product'), 'lists' => array('product' => array($group)), 'named' => array('product' => array(1 => array())));
	$period = visitors_content_test_period();

	pg_assert_same(array(), pg_visitors_content_new($data, array($group), $period));
	pg_assert_contains(h(lang('Too few views in the earlier period to compare with.')), pg_visitors_content_cards(array('product' => array('rising' => array(), 'falling' => array())), $data, $period), 'its views are not a product\'s');
}

function test_visitors_content_landing_table()
{
	$period = visitors_content_test_period();
	$rows = array(
		pg_visitors_content_landing_row(array('value' => '', 'home' => true, 'visits' => 3, 'forms' => 1, 'orders' => 0, 'before' => 0)),
		pg_visitors_content_landing_row(array('value' => '<i>a</i>', 'home' => false, 'visits' => 2, 'forms' => 0, 'orders' => 0, 'before' => 4)),
	);
	$data = array('kinds' => array('page' => 'Pages', 'landing' => 'Landing pages'), 'counts' => array('page' => 4), 'collections' => array(), 'choice' => pg_visitors_content_choice(array('content_kind' => 'landing'), array('page', 'landing'), array()), 'rows' => $rows);
	$html = pg_visitors_content_records($data, $rows, $period, array());

	pg_assert_contains(h(lang('Homepage')), $html, 'the home page by name');
	pg_assert_contains('&lt;i&gt;a&lt;/i&gt;', $html);
	pg_assert_false(strpos($html, '<i>a</i>') !== false);
	pg_assert_false(strpos($html, '>' . h(lang('Orders')) . '<') !== false, 'no orders column without a shop');
	pg_assert_false(strpos($html, 'pg-visitors-trend') !== false);
	pg_assert_same(1, substr_count($html, 'aria-sort="descending"'), 'the column in order says so');

	$html = pg_visitors_content_records($data, $rows, array('compare' => false) + $period, array());
	pg_assert_false(strpos($html, 'content_sort=change') !== false, 'no change column when not compared');

	$data['choice']['search'] = 'zz';
	$data['rows'] = array();
	pg_assert_contains(h(lang('No record matches.')), pg_visitors_content_records($data, array(), $period, array()));
}

// pg_content_named() loads the module only when a record was viewed; a period
// without one still asks it whether the site has articles.
function test_visitors_content_loads_what_an_empty_period_needs()
{
	$code = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/visitors/content.php');
	$body = substr($code, strpos($code, 'function pg_visitors_content_data('));
	$load = strpos($body, "/includes/fn/form_reply.php'");

	pg_assert_true(($load !== false) && ($load < strpos($body, 'pg_form_content_context()')));
}

// A select list that gave its MAX() results the names of columns the query
// groups by was ambiguous: MariaDB answered every load of the Visitors screen
// with warning 1052.
function test_visitors_content_results_never_take_a_column_name()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');

	preg_match_all('/ AS (\w+)/', implode("\n", preg_grep('/SELECT .* AS /', explode("\n", $source))), $names);

	pg_assert_true(count($names[1]) >= 5, 'the reads are found');
	pg_assert_same(array(), array_values(array_intersect($names[1], array('page_id', 'page_name', 'item_type', 'item_id', 'views', 'stat_date', 'stat_hour'))), 'no result is named as a column');
}
