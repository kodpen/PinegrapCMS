<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the firewall log's events list (includes/fn/waf_log_list.php):
 * the filters, their bound condition, the sort with its tie level, the
 * search box's condition and an event's row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/waf.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_log_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $waf_log_list_test_name => $waf_log_list_test_value) {
	if (!defined($waf_log_list_test_name)) {
		define($waf_log_list_test_name, $waf_log_list_test_value);
	}
}

// A value that is not one of the choices, or not one value, counts as not given.
function test_waf_log_list_filters()
{
	pg_assert_same(array('range' => '7', 'category' => '', 'search' => ''), pg_waf_log_list_filters(array()), 'the default period');
	pg_assert_same(array('range' => '30', 'category' => 'sqli', 'search' => '1.2.3.4'), pg_waf_log_list_filters(array('range' => '30', 'category' => 'sqli', 'search' => ' 1.2.3.4 ')));
	pg_assert_same(array('range' => '1', 'category' => '', 'search' => ''), pg_waf_log_list_filters(array('range' => 1, 'category' => 'nope', 'search' => array('x'))), 'a number from JSON, an unknown category, an array');
	pg_assert_same(array('range' => '7', 'category' => '', 'search' => ''), pg_waf_log_list_filters(array('range' => array('30'))), 'an array period');
	pg_assert_same(200, strlen(pg_waf_log_list_filters(array('search' => str_repeat('a', 300)))['search']), 'the search is cut to 200 characters');
}

// The search is cut on a character, never inside one, and a byte that is no
// UTF-8 character is replaced: such a search printed an empty field, broke the
// list's JSON parameters and was dropped from the condition, which then
// listed every event of the period.
function test_waf_log_list_filters_keep_utf8()
{
	$search = pg_waf_log_list_filters(array('search' => 'a' . str_repeat('ş', 250)))['search'];

	pg_assert_true(mb_check_encoding($search, 'UTF-8'), 'a cut search stays UTF-8');
	pg_assert_same(200, mb_strlen($search, 'UTF-8'), '200 characters, not bytes');
	pg_assert_same('a' . str_repeat('ş', 199), $search);

	$search = pg_waf_log_list_filters(array('search' => "ab\xff\xc5"))['search'];
	pg_assert_true(mb_check_encoding($search, 'UTF-8'), 'a broken byte is replaced');
	pg_assert_same(0, strpos($search, 'ab'), 'the valid text stays');

	$condition = pg_waf_log_list_condition(pg_waf_log_list_filters(array('search' => str_repeat('ş', 150))), 1000000);
	pg_assert_contains('LIKE ?', $condition['sql'], 'a long search still filters the events');
	pg_assert_true(h(pg_waf_log_list_filters(array('search' => "x\xff"))['search']) !== '', 'the field shows the search');
}

// The screen's own address with the filters that differ from the defaults, so
// a Release, Allow or Clear post lands back on the view it was sent from.
// Every category the firewall writes can be chosen: the ActivityPub inbox's
// refusals (includes/fn/activitypub_inbox.php) and the database outage line
// (includes/db_guard.php) were listed only under All categories.
function test_waf_log_list_categories_cover_written()
{
	$categories = pg_waf_log_list_categories();

	foreach (array('sqli', 'xss', 'lfi', 'rce', 'protocol', 'bot', 'tool', 'rate', 'login', 'iplist', 'country', 'ban', 'activitypub', 'system') as $category) {
		pg_assert_true(isset($categories[$category]), 'the category ' . $category . ' can be chosen');
		pg_assert_same($category, pg_waf_log_list_filters(array('category' => $category))['category']);
	}
}

function test_waf_log_list_url()
{
	pg_assert_same('view_waf_log.php', pg_waf_log_list_url(pg_waf_log_list_filters(array())), 'the default view has no query');
	pg_assert_same('view_waf_log.php?range=30', pg_waf_log_list_url(pg_waf_log_list_filters(array('range' => '30'))));
	pg_assert_same('view_waf_log.php?category=sqli', pg_waf_log_list_url(pg_waf_log_list_filters(array('range' => '7', 'category' => 'sqli'))), 'the default period is left out');
	pg_assert_same('view_waf_log.php?range=1&category=ban&search=1.2.3.4', pg_waf_log_list_url(pg_waf_log_list_filters(array('range' => '1', 'category' => 'ban', 'search' => ' 1.2.3.4 '))));
	pg_assert_same('view_waf_log.php?search=a%20b%26c%3Dd', pg_waf_log_list_url(array('search' => 'a b&c=d')), 'the search is encoded, missing keys count as defaults');
}

// The address a Release or Allow form posts: one value, trimmed. One sent as
// an array (release_ip[]=x) raised "Array to string conversion" and the
// screen reported "No automatic ban on Array".
function test_waf_log_posted_address()
{
	pg_assert_same('1.2.3.4', pg_waf_log_posted_address(array('release_ip' => ' 1.2.3.4 '), 'release_ip'));
	pg_assert_same('2001:db8::/64', pg_waf_log_posted_address(array('allow_ip' => '2001:db8::/64'), 'allow_ip'));
	pg_assert_same('', pg_waf_log_posted_address(array(), 'release_ip'), 'not sent');
	pg_assert_same('', pg_waf_log_posted_address(array('release_ip' => array('1.2.3.4')), 'release_ip'), 'an array counts as not given');
	pg_assert_same('', pg_waf_log_posted_address(array('allow_ip' => null), 'allow_ip'), 'null counts as not given');
}

function test_waf_log_list_condition()
{
	pg_assert_same(array('sql' => 'log_timestamp >= ?', 'params' => array(1000000 - 7 * 86400)), pg_waf_log_list_condition(pg_waf_log_list_filters(array()), 1000000));

	$condition = pg_waf_log_list_condition(pg_waf_log_list_filters(array('range' => '1', 'category' => 'bot', 'search' => '50%_?')), 1000000);
	pg_assert_same('log_timestamp >= ? AND category = ? AND (ip_address LIKE ? OR method LIKE ? OR request_url LIKE ? OR user_agent LIKE ? OR rule_id LIKE ? OR reference LIKE ? OR target LIKE ? OR matched LIKE ?)', $condition['sql']);
	pg_assert_same(array_merge(array(1000000 - 86400, 'bot'), array_fill(0, 8, '%50\\%\\_?%')), $condition['params'], 'wildcards are literal, a ? is a value');

	// The toolbar search follows the table box's rule: every word, the same
	// fields, an action by the name it is shown under.
	$filters = pg_waf_log_list_filters(array('search' => 'unknown bot'));
	$condition = pg_waf_log_list_condition($filters, 1000000);
	$search = pg_waf_log_list_search(pg_list_search_terms('unknown bot'));
	pg_assert_same('log_timestamp >= ? AND ' . $search['sql'], $condition['sql']);
	pg_assert_same(array_merge(array(1000000 - 7 * 86400), $search['params']), $condition['params']);

	$condition = pg_waf_log_list_condition(pg_waf_log_list_filters(array('search' => lang('Blocked'))), 1000000);
	pg_assert_contains('action IN (?', $condition['sql'], 'an action by its shown name');
}

// The screen has one search box, the address's. It keeps what the list's own
// box could do beside it: a !word leaves out the events holding it.
function test_waf_log_list_condition_leaves_out_words()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$source = array('search' => pg_waf_log_list_search_spec());

	foreach (array('curl !wp-login', '!"unknown bot"', '!a', '"unknown bot" 203.0.113.') as $typed) {
		$condition = pg_waf_log_list_condition(pg_waf_log_list_filters(array('search' => $typed)), 1000000);
		$search = pg_list_table_search_where($source, pg_list_search_terms($typed));

		pg_assert_same('log_timestamp >= ?' . (($search['sql'] !== '') ? ' AND ' . $search['sql'] : ''), $condition['sql'], $typed);
		pg_assert_same(array_merge(array(1000000 - 7 * 86400), $search['params']), $condition['params'], $typed);
	}

	$condition = pg_waf_log_list_condition(pg_waf_log_list_filters(array('search' => 'curl !wp-login')), 1000000);
	pg_assert_contains('AND NOT COALESCE((ip_address LIKE ?', $condition['sql']);
	pg_assert_true(in_array('%wp-login%', $condition['params'], true), 'the word is looked for without its !');
}

// The links of the ban mails and of Active Automatic Bans open the rows of
// their address, range or rule through the address's search.
function test_waf_log_list_links_open_their_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_notice.php');

	foreach (array('203.0.113.7' => '%203.0.113.7%', '203.0.113.0/24' => '%203.0.113.%', '2001:db8:1:2::/64' => '%2001:db8:1:2:%') as $entry => $pattern) {
		parse_str((string) parse_url(pg_waf_ban_log_url($entry), PHP_URL_QUERY), $query);
		$condition = pg_waf_log_list_condition(pg_waf_log_list_filters($query), 1000000);
		pg_assert_contains('ip_address LIKE ?', $condition['sql']);
		pg_assert_same($pattern, $condition['params'][1], $entry);
	}
}

// The summary counts requests; a ban row records a decision about a request
// already counted by the row that refused it.
function test_waf_log_list_request_actions()
{
	pg_assert_same(array('block', 'rate'), pg_waf_log_list_request_actions('blocked'));
	pg_assert_same(array('would-block', 'would-rate'), pg_waf_log_list_request_actions('would_block'));
	pg_assert_same(array('ban', 'would-ban'), pg_waf_log_list_request_actions('bans'));
}

function test_waf_log_list_sort()
{
	$_SESSION['software']['list_state']['view_waf_log'] = array();
	pg_assert_same('last_seen desc, id desc', pg_waf_log_list_sort()['order_by'], 'the last hit first by default');

	$_SESSION['software']['list_state']['view_waf_log'] = array('sort' => 'hits', 'order' => 'asc');
	pg_assert_same('hit_count asc, id asc', pg_waf_log_list_sort()['order_by']);

	$_SESSION['software']['list_state']['view_waf_log'] = array('sort' => 'matched', 'order' => 'asc');
	pg_assert_same('last_seen desc, id desc', pg_waf_log_list_sort()['order_by'], 'a column the list does not sort by falls back to the default');

	unset($_SESSION['software']['list_state']['view_waf_log']);
}

function test_waf_log_list_search()
{
	pg_assert_same(array('sql' => '', 'params' => array()), pg_waf_log_list_search(array()));

	$search = pg_waf_log_list_search(array('wp-login'));
	pg_assert_same('(ip_address LIKE ? OR method LIKE ? OR request_url LIKE ? OR user_agent LIKE ? OR rule_id LIKE ? OR reference LIKE ? OR target LIKE ? OR matched LIKE ?)', $search['sql']);

	$search = pg_waf_log_list_search(array(lang('Would ban')));
	pg_assert_contains('action IN (?)', $search['sql'], 'an action by its shown name');
	pg_assert_same('would-ban', end($search['params']));
}

function test_waf_log_list_row()
{
	$now = 2000000;
	$event = array(
		'id' => '4', 'log_timestamp' => (string) ($now - 600), 'last_seen' => (string) ($now - 60), 'hit_count' => '12',
		'action' => 'would-block', 'ip_address' => '203.0.113.7', 'rule_id' => 'sqli-1', 'reference' => 'AB12',
		'score' => '8', 'method' => 'GET', 'request_url' => '/?q=<script>', 'user_agent' => 'curl', 'target' => 'query', 'matched' => "' OR 1=1",
	);

	$row = pg_waf_log_list_row($event, $now);
	$html = pg_list_row_html($row);

	pg_assert_same(8, count($row['cells']), 'one cell per heading');
	pg_assert_contains('bg-warning fg-black', $html);
	pg_assert_contains('&times;12', $html, 'folded hits');
	pg_assert_contains('fg-danger fw-semibold', $html, 'still firing');
	pg_assert_contains('/?q=&lt;script&gt;', $html, 'the request is escaped');
	pg_assert_contains('&#039; OR 1=1', $html, 'the match is escaped');
	pg_assert_contains('AB12', $html, 'the reference');
	pg_assert_same(0, preg_match('/>\\d{4}-\\d{2}-\\d{2} /', $html), 'no fixed Y-m-d date');
	pg_assert_contains(h(get_absolute_time(array('timestamp' => $now - 600, 'format' => 'plain_text'))), $html, 'first hit in the site order');
	pg_assert_contains('&rarr; ' . h(get_absolute_time(array('timestamp' => $now - 60, 'type' => 'time', 'format' => 'plain_text'))), $html, 'last hit as a clock time');

	$event['last_seen'] = $event['log_timestamp'];
	$event['hit_count'] = '1';
	$event['action'] = 'unknown';
	$html = pg_list_row_html(pg_waf_log_list_row($event, $now));
	pg_assert_false(strpos($html, 'fg-danger fw-semibold') !== false, 'stopped ten minutes ago');
	pg_assert_contains('<span class="badge bg-secondary">unknown</span>', $html, 'an action without a badge');
}

// A row stored before credential values were masked shows them masked.
function test_waf_log_list_row_masks_credentials()
{
	$html = pg_list_row_html(pg_waf_log_list_row(array(
		'id' => '5', 'log_timestamp' => '1000', 'last_seen' => '1000', 'hit_count' => '1', 'action' => 'block', 'ip_address' => '203.0.113.7',
		'rule_id' => 'rate-flow-web', 'reference' => '', 'score' => '1', 'method' => 'GET',
		'request_url' => '/pinegrap/flow_start.php?flow=3&key=' . str_repeat('f', 64), 'user_agent' => '', 'target' => '', 'matched' => '',
	), 2000));

	pg_assert_contains('flow_start.php?flow=3&amp;key=*', $html);
	pg_assert_false(strpos($html, str_repeat('f', 64)) !== false, 'the key is not shown');
}

function test_waf_log_list_is_a_driver_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$definition = pg_list_table_definition('view_waf_log');

	pg_assert_same('includes/fn/waf_log_list.php', $definition['file']);
	pg_assert_same('pg_waf_log_list_source', $definition['source']);
	pg_assert_true(function_exists($definition['source']), 'the source function is in its file');
	pg_assert_same(null, pg_waf_log_list_source(array('id' => 9, 'role' => 3), array()), 'a basic user may not open the list');

	unset($_SESSION['software']['list_state']['view_waf_log']);
	$columns = pg_list_table_columns(pg_waf_log_list_columns());
	pg_assert_same(array_keys(pg_waf_log_list_sort()['sort_columns']), array_keys(pg_list_table_sort_columns($columns)), 'the sortable columns are the sort codes');
	pg_assert_same('last_seen', $columns['time']['sort'], 'the time shown first is the last hit');
	pg_assert_same(pg_waf_log_list_search(array('x')), pg_list_search_where(array('x'), pg_waf_log_list_search_spec()['columns'], pg_waf_log_list_search_spec()['labels']), 'the driver searches as the filter does');

	$row = pg_waf_log_list_row(array(
		'id' => '4', 'log_timestamp' => '100', 'last_seen' => '100', 'hit_count' => '1', 'action' => 'block', 'ip_address' => '203.0.113.7',
		'rule_id' => 'r', 'reference' => '', 'score' => '1', 'method' => 'GET', 'request_url' => '/', 'user_agent' => '', 'target' => '', 'matched' => '',
	), 200);
	pg_assert_same('4', $row['id']);
	pg_assert_same(array_keys($columns), array_keys($row['cells']), 'one cell per column');
}
