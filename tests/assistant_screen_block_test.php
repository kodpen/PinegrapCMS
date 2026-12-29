<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of the screen a line of a talk was
 * asked on (includes/workspace/assistant_talk_screen.php): the `screen`
 * block for a record, a list with its filters, a Studio page and a closed
 * about line; the figures of one page (GET /reports/pages with page_id, the
 * page report of read_report), refused for an asker without the visitor
 * report's right; and the link button that opens them.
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function assistant_screen_block_test_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

// A record screen: its name, the record's tag, kind and label.
function test_assistant_screen_block_record()
{
	$text = ws_talk_screen_text(array('screen' => 'Order', 'kind' => 'order', 'id' => 1042, 'kind_name' => 'Order', 'label' => '1042'));

	pg_assert_same("Screen: Order\nRecord: <#order:1042> (Order) \"1042\"", $text);

	// A record the asker may no longer open: its kind alone is told.
	pg_assert_same('Screen: Order', ws_talk_screen_text(array('screen' => 'Order', 'kind' => '', 'id' => 0, 'kind_name' => '', 'label' => '')));
	pg_assert_same('', ws_talk_screen_text(null), 'no place, no block');
	pg_assert_same('', ws_talk_screen_text(array('screen' => '')));
}

// A list: what it shows and the filters its line carried after the words.
function test_assistant_screen_block_list()
{
	pg_assert_same('order records', ws_talk_screen_reads('order'));
	pg_assert_same('the visitors report', ws_talk_screen_reads('report:visitors'));
	pg_assert_same('', ws_talk_screen_reads(''));

	$dot = " \u{00B7} ";
	$body = 'Which of these are late? (Orders' . $dot . 'Status: Unpaid' . $dot . 'Period: This month)';

	pg_assert_same('Status: Unpaid' . $dot . 'Period: This month', ws_talk_screen_filters($body));
	pg_assert_same('', ws_talk_screen_filters('Which are late? (Orders)'), 'a line without a filter');
	pg_assert_same('', ws_talk_screen_filters('Call Ayşe (she knows)'), 'the person\'s own brackets');
	pg_assert_same('', ws_talk_screen_filters('Look (a' . $dot . 'b)'), 'parts that are no "Label: Value"');
	pg_assert_same('', ws_talk_screen_filters('(Orders' . $dot . 'Status: Unpaid) and more'), 'only at the end of the words');

	$text = ws_talk_screen_text(array('screen' => 'Orders', 'reads' => 'order records', 'filters' => 'Status: Unpaid'));

	pg_assert_same("Screen: Orders\nShows: order records\nFilters: Status: Unpaid", $text);
}

// The about line closed: the tag names the screen only, and so does the block.
function test_assistant_screen_block_about_closed()
{
	$viewer = array('id' => 1, 'member' => true, 'rights' => array());
	$facts = ws_talk_screen_facts($viewer, 'panel:view_orders.php', 'Which are late?');

	pg_assert_true(is_array($facts), 'the screen is told');
	pg_assert_same('', $facts['kind'], 'no record');
	pg_assert_same('', $facts['filters'], 'no filters without the line');
	pg_assert_same('order records', $facts['reads']);
	pg_assert_same(0, strpos(ws_talk_screen_text($facts), 'Screen: '));

	pg_assert_same("Screen: Workspace", ws_talk_screen_text(ws_talk_screen_facts($viewer, 'workspace', 'Hi')));
	pg_assert_same("Screen: Dashboard", ws_talk_screen_text(ws_talk_screen_facts($viewer, 'dashboard', 'Hi')));
	pg_assert_same(null, ws_talk_screen_facts($viewer, 'panel <script>', 'Hi'), 'a tag that is none');
	pg_assert_same(null, ws_talk_screen_facts($viewer, '', 'Hi'));
}

// The Studio: the page's address and language; its name only where the
// request's own line does not name it; the element's label in the brief.
function test_assistant_screen_block_studio_page()
{
	$text = ws_talk_screen_text(array('screen' => 'Studio', 'page' => '"about-us" (page 12)', 'address' => 'https://example.com/about-us', 'language' => 'tr'));

	pg_assert_same("Screen: Studio\nPage: \"about-us\" (page 12)\nAddress: https://example.com/about-us\nLanguage: tr", $text);

	$facts = assistant_screen_block_test_source('includes/workspace/assistant_talk_screen.php', 'ws_talk_screen_facts');

	pg_assert_contains("\$facts['page'] = \$named ? '' :", $facts, 'the page named once');
	pg_assert_contains('ws_talk_place_record($viewer, \'page\', (int) $id) === null', assistant_screen_block_test_source('includes/workspace/assistant_talk_screen.php', 'ws_talk_screen_page'), 'read with the asker\'s rights');

	$outline = array(array('id' => 'a1', 'name' => 'Hero', 'tag' => 'section', 'parent' => ''), array('id' => 'b2', 'name' => '', 'tag' => 'div', 'parent' => 'a1'));

	pg_assert_same('Hero', pg_design_ai_node_label($outline, 'a1'));
	pg_assert_same('', pg_design_ai_node_label($outline, 'b2'));
	pg_assert_same('', pg_design_ai_node_label($outline, 'zz'));
	pg_assert_contains("pg_design_ai_node_label(\$view['outline'], \$node)", assistant_screen_block_test_source('includes/designer_ai.php', 'pg_design_ai_brief'));
}

// The block is told in every talk's brief, in place of the old place line;
// its figure is the Context's "This screen".
function test_assistant_screen_block_told()
{
	$told = assistant_screen_block_test_source('includes/workspace/assistant_talk_told.php', 'ws_talk_told_parts');

	pg_assert_contains('ws_talk_screen_parts($asker, $message, $row, $claude)', $told);
	pg_assert_false(strpos($told, "pg_ai_data_block('asked on'") !== false, 'not said twice');
	pg_assert_contains("pg_ai_data_block('screen', \$text)", assistant_screen_block_test_source('includes/workspace/assistant_talk_screen.php', 'ws_talk_screen_parts'), 'a data block');
	pg_assert_contains('ws_talk_screen_text($facts)', assistant_screen_block_test_source('includes/fn/assistant_panel_context.php', 'pg_assistant_panel_screen_tokens'));

	pg_assert_contains('read_report with report page and page_id 12', ws_talk_screen_page_line(array(), 12, false));
	pg_assert_contains('GET /reports/pages?page_id=12', ws_talk_screen_page_line(array(), 12, true));
	pg_assert_same('', ws_talk_screen_page_line(array(), 0, true), 'no page, no line');
}

// One page's figures: the route's filter, its busiest day, its rows.
function test_assistant_screen_block_page_report()
{
	$route = null;

	foreach (api_schema() as $item) {
		if ($item['id'] === 'reports.pages') {
			$route = $item;
		}
	}

	pg_assert_true(is_array($route), 'the route');
	pg_assert_true(in_array('page_id', array_column($route['params'], 'name'), true), 'with page_id');
	pg_assert_same('reports.pages', ws_report_ai_catalogue()['page']['route'], 'read_report reads the same route');
	pg_assert_same('visitors:read', ws_report_ai_catalogue()['page']['scope']);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');

	$days = array(array('date' => '2026-12-01', 'page_views' => 4), array('date' => '2026-12-02', 'page_views' => 9), array('date' => '2026-12-03', 'page_views' => 9));

	pg_assert_same(array('date' => '2026-12-02', 'page_views' => 9), pg_visitor_page_busiest($days), 'the earliest of equal days');
	pg_assert_same(null, pg_visitor_page_busiest(array()));

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/visitors.php');

	$rows = array(
		'about-us'         => array('page_id' => 12, 'record_id' => null),
		'blog?r=abc'       => array('page_id' => 12, 'record_id' => 5),
		'contact'          => array('page_id' => 13, 'record_id' => null),
	);

	pg_assert_same(array('about-us'), array_keys(api_reports_pages_of($rows, 12)), 'the page\'s own address');
}

// Refused for an asker without the visitor report's right, and without a page.
function test_assistant_screen_block_page_report_refused()
{
	$scope = ws_report_ai_catalogue()['page']['scope'];

	pg_assert_false(api_has_scope(array('orders:read'), $scope), 'a person who may not open Visitors');
	pg_assert_true(api_has_scope(array('visitors:read'), $scope));
	pg_assert_contains('may not open the page report in the panel', ws_report_ai_refusal(403, null, 'page'));

	$read = assistant_screen_block_test_source('includes/workspace/report_ai.php', 'ws_report_ai_read');

	pg_assert_contains("if ((\$key === 'page') && (\$page_id <= 0)) {", $read, 'a page id is needed');
	pg_assert_true(strpos($read, '$page_id <= 0') < (int) strpos($read, 'ws_ai_asker_owner('), 'before anything is read');

	// The Studio offers the page report alone.
	pg_assert_contains("array_intersect(\$keys, array('page'))", assistant_screen_block_test_source('includes/workspace/report_ai.php', 'ws_report_ai_offered'));
	pg_assert_contains("empty(\$state['report_read'])", assistant_screen_block_test_source('includes/workspace/ai.php', 'ws_ai_finish_answer'), 'a question answered with figures is not sent back');
}

// The link button opens the Visitors overview on that page and those days.
function test_assistant_screen_block_link_button()
{
	$line = ws_talk_work_line('read_report', array('report' => 'page', 'page_id' => 12), array('figures' => array('page_id' => 12, 'from' => '2026-11-17', 'to' => '2026-12-16')), 100);

	pg_assert_same(12, $line['page']);
	pg_assert_same('2026-11-17', $line['from']);

	$screens = ws_talk_report_screens();
	$links = ws_talk_link_buttons(array($line, 'traffic'), array(), array(), $screens, '/pinegrap/');

	pg_assert_same('/pinegrap/visitors.php?p=custom&from=2026-11-17&to=2026-12-16&clicks_page=12#clicks', $links[0]['url']);
	pg_assert_same($screens['page']['text'], $links[0]['text']);
	pg_assert_same('/pinegrap/visitors.php', $links[1]['url'], 'the overview itself for the traffic report');

	// Every other report on the days it was read for, as its screen's address takes them.
	$opens = function ($report, $result) use ($screens) {
		return ws_talk_link_buttons(array(ws_talk_work_line('read_report', array('report' => $report), $result, 100)), array(), array(), $screens, '/')[0]['url'];
	};
	$november = array('period' => '2026-11-01 to 2026-11-30', 'figures' => array());

	pg_assert_same('/visitors.php?p=custom&from=2026-11-01&to=2026-11-30', $opens('traffic', $november));
	pg_assert_same('/erp_vat_report.php?range=dates&from=2026-11-01&to=2026-11-30', $opens('vat', $november));
	pg_assert_same('/erp_profit.php?range=dates&from=2026-11-01&to=2026-11-30', $opens('profit', $november));
	pg_assert_same('/view_order_report.php?start_year=2026&start_month=11&start_day=01&stop_year=2026&stop_month=11&stop_day=30',
		$opens('sales', array('figures' => array('from' => '2026-11-01T00:00:00-06:00', 'to' => '2026-11-30T23:59:59-06:00'))));
	pg_assert_same('/erp_aging.php?direction=purchase&as_of=2026-11-30', $opens('aging', array('period' => 'open on 2026-11-30', 'figures' => array('as_of' => '2026-11-30', 'direction' => 'purchase'))));
	// Read by the screens' own reader of the address.
	if (!defined('PG_ERP_ENTRY')) {
		define('PG_ERP_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
	parse_str((string) parse_url($opens('vat', $november), PHP_URL_QUERY), $sent);
	$read = erp_profit_period($sent, '2026-12-28', 101);
	pg_assert_same(array('2026-11-01', '2026-11-30', ''), array($read['from'], $read['to'], $read['error']));
	pg_assert_same('/view_not_found_log.php', $opens('not_found', array('period' => 'as it is now', 'figures' => array())));
	pg_assert_same('/erp_vat_report.php', $opens('vat', array('period' => 'x to y')), 'what is no day opens the screen alone');

	$failed = ws_talk_work_line('read_report', array('report' => 'page', 'page_id' => 12), array('error' => 'no'), 100);

	pg_assert_same('', $failed['report'], 'a refused read gives no button');
}
