<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Rows to show" of a my account page's subscriptions list opened into
 * elements: it counts the cancelled and ended ones alone, one that can still
 * charge the customer is always drawn, and the sentence over the list counts
 * what is drawn. The canvas does the same with its sample rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_newest.php');

// The ids a page draws of the published rows, with these settings of its list.
function my_account_subscriptions_limit_test_drawn($statuses, $props)
{
	static $sid = 9100;

	$rows = array();

	foreach ($statuses as $id => $status) {
		$rows[] = array('__subscription_id' => (string) $id, '__subscription_status' => $status);
	}

	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array('source' => 'account.subscriptions') + $props,
		'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => '', '_bindings' => array('text' => '__subscription_id')), 'children' => array())))));
	$scope = pg_sw_finish_open(array('sid' => ++$sid, 'kind' => 'my_account', 'email' => false));

	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('account', array('account.subscriptions' => array(7 => $rows)));
		$html = _pg_member_apply_tokens($html, array('account_id' => '7'));
	} finally {
		pg_sw_finish_close();
	}

	preg_match_all('/<p[^>]*>\s*(\d+)\s*<\/p>/', pg_sw_finish_widget_html($html, $scope), $found);

	return array_map('intval', $found[1]);
}

// As the page publishes them: those that can still charge first, then the
// others, each part newest first.
function my_account_subscriptions_limit_test_rows()
{
	return array(16 => 'active', 15 => 'past_due', 14 => 'paused', 13 => 'active', 12 => 'active', 11 => 'active',
		26 => 'cancelled', 25 => 'ended', 24 => 'ended', 23 => 'cancelled', 22 => 'ended', 21 => 'ended');
}

function test_my_account_subscriptions_limit_keeps_every_charging_one()
{
	$rows = my_account_subscriptions_limit_test_rows();

	pg_assert_same(array(16, 15, 14, 13, 12, 11, 26, 25, 24, 23, 22), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 5)));
	pg_assert_same(array(16, 15, 14, 13, 12, 11, 26), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 1)));
	pg_assert_same(array_keys($rows), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 6)));
	pg_assert_same(array_keys($rows), my_account_subscriptions_limit_test_drawn($rows, array()), 'no limit');
}

// Whatever the order, the ones left out are the oldest that are over.
function test_my_account_subscriptions_limit_in_every_order()
{
	$rows = my_account_subscriptions_limit_test_rows();

	pg_assert_same(array(25, 26, 11, 12, 13, 14, 15, 16), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 2, 'order' => 'reverse')));
	pg_assert_same(array(11, 12, 13, 14, 15, 16, 25, 26), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 2, 'order' => 'az')));
	pg_assert_same(array(26, 25, 16, 15, 14, 13, 12, 11), my_account_subscriptions_limit_test_drawn($rows, array('limit' => 2, 'order' => 'za')));
}

function my_account_subscriptions_limit_test_tree($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'props' => array(), 'children' => $children)));
}

// How many of the listed ones the page draws: the widest of its lists.
function test_my_account_subscriptions_limit_counted_for_the_sentence()
{
	$list = function ($limit, $source = 'account.subscriptions') {
		return array('type' => 'loop_area', 'props' => array('source' => $source, 'limit' => $limit), 'children' => array());
	};
	$section = array('type' => 'semantic', 'props' => array('_bindings' => array('section' => 'subscriptions')), 'children' => array());
	$drawn = function ($children, $listed = 50) {
		return pg_acct_newest_drawn(my_account_subscriptions_limit_test_tree($children), 'subscriptions', $listed);
	};

	pg_assert_same(5, $drawn(array($list(5))));
	pg_assert_same(5, $drawn(array($list('5'))), 'a limit saved as text');
	pg_assert_same(3, $drawn(array($list(5)), 3), 'fewer than the limit');
	pg_assert_same(8, $drawn(array($list(5), $list(8))), 'the widest');
	pg_assert_same(50, $drawn(array($list(5), $list(0))), 'one without a limit');
	pg_assert_same(50, $drawn(array($list(5), $section)), 'the closed section has no limit');
	pg_assert_same(50, $drawn(array($list(5, 'account.orders'))), 'another list');
	pg_assert_same(5, $drawn(array($list(5), $list(500))), 'a list that draws nothing');
	pg_assert_same(50, $drawn(array()));
}

// The renderer hands its tree to the count.
function test_my_account_subscriptions_limit_reaches_the_sentence()
{
	pg_assert_contains('_pg_my_account_extras($logged_in, $cfg, $tree_decoded)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'));
	pg_assert_contains("pg_subscription_customer_over_count(\$viewer['id'], \$out['subscriptions'], \$tree)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php'));
}

// The canvas: its sample subscriptions all can still charge, so no limit
// takes one away; another list is cut as before. The help line of the
// setting says the rule.
function test_my_account_subscriptions_limit_on_the_canvas()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, "\n    function _sdListSampleRows(");
	$source = substr($js, $start, strpos($js, "\n    }\n", $start) + 7 - $start);

	pg_assert_same(1, substr_count($js, "_sdT('Counts the cancelled and ended subscriptions alone, as every one that can still charge is always shown; 0 shows them all, at most 100.')"));

	$node = array();
	$code = 1;
	@exec('node --version 2>&1', $node, $code);

	if ($code !== 0) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsublimit');
	file_put_contents($file, "var _sdGhostsOn = true, _sdListSample = null, _sdCommentSample = null, _sysWidgetRenderCfg = {};\n"
		. "var SW_LIST_SOURCES = { 'account.subscriptions': {}, 'account.orders': {} }, _SD_ORDER_LINE_LISTS = {}, _SD_ONE_ROW_LISTS = {};\n"
		. "var SD_LIST_SAMPLE_ROWS = { 'account.subscriptions': [{ __subscription_status: 'paused' }], 'account.orders': [{}] };\n"
		. "function _sdListIsSourced() { return true; } function _sdListBand() { return {}; }\n" . $source
		. "var n = function (source, limit) { return _sdListSampleRows({ type: 'loop_area', props: { source: source, limit: limit } }).length; };\n"
		. "console.log(JSON.stringify([n('account.subscriptions', 1), n('account.subscriptions', 0), n('account.orders', 1), n('account.orders', 2)]));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same('[1,1,0,1]', implode("\n", $out));
}
