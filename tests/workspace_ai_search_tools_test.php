<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's searches across the workspace
 * (includes/workspace/search_ai.php): search_messages is named, offered and
 * handled; its channel gate (the asker reads it, Pinegrap AI and the
 * answering model assistant may be asked there, not a box's own room); the
 * line cut at 300 characters with its channel and date; search_records'
 * filters for tasks (assignee, status, due range) and for calendar events
 * and plan items (a date range); nothing written.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function workspace_ai_search_tools_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

// search_messages is Pinegrap AI's, offered by ws_ai_tools() behind its gate
// and handled by ws_ai_tool_run(); the filters go to search_records.
function test_workspace_ai_search_tools_named_offered_handled()
{
	$tools = workspace_ai_search_tools_source('includes/workspace/ai.php', 'ws_ai_tools');
	$run = workspace_ai_search_tools_source('includes/workspace/ai.php', 'ws_ai_tool_run');

	pg_assert_true(in_array('search_messages', ws_ai_tool_names(), true), 'search_messages is named');
	pg_assert_same(array('search_messages'), ws_search_ai_tool_names());
	pg_assert_contains('ws_search_ai_offered($row, $asker)', $tools, 'offered behind its gate');
	pg_assert_contains('ws_search_ai_record_properties($types)', $tools, 'search_records takes the filters');
	pg_assert_contains("case 'search_messages':", $run, 'handled');
	pg_assert_contains('ws_search_ai_offered($row, $asker) ? ws_search_ai_messages(', $run, 'the gate is asked again at the call');
	pg_assert_contains('ws_search_ai_filters_given((array) $args)', $run, 'a filtered search goes to the module');

	$made = ws_search_ai_tools(function ($name, $description, $properties, $required) {
		return array('name' => $name, 'properties' => array_keys($properties), 'required' => $required);
	});

	pg_assert_same('search_messages', $made[0]['name']);
	pg_assert_same(array('words', 'channel', 'from', 'to', 'limit'), $made[0]['properties']);
	pg_assert_same(array(), $made[0]['required']);
}

// Never in a flow's assistant job or to an MCP server's alias; only with
// workspace:read, the scope of workspace.search.
function test_workspace_ai_search_tools_gate()
{
	pg_assert_false(ws_search_ai_offered(array('assist_job_id' => 4), array('id' => 1)), 'not in a job');
	pg_assert_false(ws_search_ai_offered(array('mcp_server_id' => 2), array('id' => 1)), 'not to an alias');
	pg_assert_false(ws_search_ai_offered(array(), null), 'not without a person');
	pg_assert_true(ws_search_ai_scope_held(array('tasks:read', 'workspace:read')));
	pg_assert_false(ws_search_ai_scope_held(array('tasks:read')));

	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same('workspace:read', $routes['workspace.search']['scope'] ?? '', 'the route searches under workspace:read');
}

// A hit is given only from a channel the asker reads, open to Pinegrap AI
// and to the answering model assistant, never a box's own room.
function test_workspace_ai_search_tools_channel_gate()
{
	$reached = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_channel_reached');

	foreach (array('ws_channel_is_mailbox($channel)', 'ws_ai_loop_channel_told($channel, $asker)', 'ws_can_read_channel($asker, $channel)') as $check) {
		pg_assert_contains($check, $reached, $check);
	}

	$messages = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_messages');

	pg_assert_contains('ws_palette_message_rows($asker,', $messages, 'the workspace search\'s rows: readable channels, hidden messages left out');
	pg_assert_contains("ws_search_ai_channel_reached(\$asker, \$row['_channel'] ?? null)", $messages, 'each hit filtered');
	pg_assert_contains('ws_search_ai_channel($asker, $asked)', $messages, 'an asked channel passes the same gate');
	pg_assert_contains('ws_search_ai_channel_reached($asker, $channel)', workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_channel'));

	pg_assert_same(12, ws_search_ai_channel_id_of('<#channel:12>'));
	pg_assert_same(12, ws_search_ai_channel_id_of('12'));
	pg_assert_same(12, ws_search_ai_channel_id_of('#12'));
	pg_assert_same(0, ws_search_ai_channel_id_of('sales'));
	pg_assert_same(0, ws_search_ai_channel_id_of('<#task:12>'));
}

// A line is cut at 300 characters and comes with its channel and date.
function test_workspace_ai_search_tools_line()
{
	pg_assert_same(300, WS_SEARCH_AI_LINE);

	$long = ws_search_ai_cut(str_repeat('ğ', 400));

	pg_assert_same(300, mb_strlen($long));
	pg_assert_same('…', mb_substr($long, -1));
	pg_assert_same('a b', ws_search_ai_cut("a \n  b"));
	pg_assert_same(str_repeat('x', 300), ws_search_ai_cut(str_repeat('x', 300)));

	$messages = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_messages');

	foreach (array("'channel' =>", "'date'    =>", "'from'    =>", "'text'    =>", 'ws_ai_author($row, $mail)', 'ws_ai_heard_text($asker, $row, WS_SEARCH_AI_LINE)') as $part) {
		pg_assert_contains($part, $messages, $part);
	}
}

// Days, ranges and the moments they cover.
function test_workspace_ai_search_tools_days()
{
	pg_assert_same('2026-12-01', ws_search_ai_day('2026-12-1'));
	pg_assert_same('', ws_search_ai_day(''));
	pg_assert_same('', ws_search_ai_day(null));
	pg_assert_false(ws_search_ai_day('2026-02-30'));
	pg_assert_false(ws_search_ai_day('yesterday'));

	pg_assert_same(array('from' => '2026-12-01', 'to' => '2026-12-31', 'error' => ''), ws_search_ai_range(array('from' => '2026-12-01', 'to' => '2026-12-31')));
	pg_assert_same('from is after to.', ws_search_ai_range(array('from' => '2026-12-31', 'to' => '2026-12-01'))['error']);
	pg_assert_same('Write a date as YYYY-MM-DD.', ws_search_ai_range(array('from' => '1.12.2026'))['error']);

	$times = ws_search_ai_range_times('2026-12-01', '2026-12-01');

	pg_assert_same(86400, $times['end'] - $times['start'], 'one whole day, the end exclusive');
	pg_assert_same(array('start' => 0, 'end' => 0), ws_search_ai_range_times('', ''));

	$where = ws_search_ai_message_where($times);

	pg_assert_contains("kind <> 'system'", $where);
	pg_assert_contains("created_at >= '" . $times['start'] . "'", $where);
	pg_assert_contains("created_at < '" . $times['end'] . "'", $where);

	pg_assert_same("kind <> 'system'", ws_search_ai_message_where(array('start' => 0, 'end' => 0)));

	// The words are found as the search box finds them.
	$messages = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_messages');

	pg_assert_contains('ws_search_phrase_first($words, ws_search_message_fields(), ', $messages);
	pg_assert_contains("\$where . ' AND ' . \$found, \$channel_id, \$limit)", $messages, 'within the days and the channel asked for');
}

// search_records takes the filters of the kinds offered, and only then.
function test_workspace_ai_search_tools_record_properties()
{
	pg_assert_same(array('assignee', 'status', 'from', 'to'), array_keys(ws_search_ai_record_properties(array('task'))));
	pg_assert_same(array('from', 'to'), array_keys(ws_search_ai_record_properties(array('calendar_event'))));
	pg_assert_same(array('from', 'to'), array_keys(ws_search_ai_record_properties(array('plan'))));
	pg_assert_same(array(), ws_search_ai_record_properties(array('invoice', 'page')));
	pg_assert_same(array('status', 'from', 'to', 'min_total', 'max_total', 'sort'), array_keys(ws_search_ai_record_properties(array('order'))));
	pg_assert_same(array('stock_below', 'enabled', 'sort'), array_keys(ws_search_ai_record_properties(array('product'))));
	pg_assert_same(array('from', 'to', 'sort'), array_keys(ws_search_ai_record_properties(array('contact'))));

	pg_assert_same(array('open', 'todo', 'doing', 'waiting', 'done', 'cancelled'), ws_search_ai_record_properties(array('task'))['status']['enum']);
	pg_assert_same(array_keys(ws_task_statuses()), array_keys(ws_search_ai_task_statuses()), 'the stored statuses');

	pg_assert_true(ws_search_ai_filters_given(array('assignee' => 'me')));
	pg_assert_true(ws_search_ai_filters_given(array('to' => '2026-12-31')));
	pg_assert_false(ws_search_ai_filters_given(array('query' => 'x', 'status' => ' ')));
	pg_assert_true(ws_search_ai_filters_given(array('sort' => 'total_desc')));
	pg_assert_true(ws_search_ai_filters_given(array('enabled' => false)), 'enabled false is a filter');
	pg_assert_true(ws_search_ai_filters_given(array('stock_below' => 5)));
	pg_assert_same(array('task', 'calendar_event', 'plan', 'order', 'product', 'contact'), ws_search_ai_filtered_kinds());
}

// Orders, products and customers: their own statuses and sorts, merged
// with a task's where both kinds are offered.
function test_workspace_ai_search_tools_shop_properties()
{
	$both = ws_search_ai_record_properties(array('task', 'order'));

	pg_assert_same(array('open', 'todo', 'doing', 'waiting', 'done', 'cancelled', 'complete', 'exported'), $both['status']['enum'], 'statuses of both kinds, once each');
	pg_assert_same(array('complete', 'exported', 'cancelled'), ws_search_ai_record_properties(array('order'))['status']['enum']);

	$all = ws_search_ai_record_properties(array('order', 'product', 'contact'));

	pg_assert_same(array_merge(ws_search_ai_sorts()['order'], ws_search_ai_sorts()['product'], ws_search_ai_sorts()['contact']), $all['sort']['enum']);
	pg_assert_same('number', $all['min_total']['type']);
	pg_assert_same('boolean', $all['enabled']['type']);
	pg_assert_contains('orders placed in the range', $all['from']['description']);

	foreach (ws_search_ai_sorts() as $sorts) {
		foreach ($sorts as $sort) {
			pg_assert_true(ws_search_ai_sort_words($sort) !== '', $sort . ' is named in words');
		}
	}

	pg_assert_contains('total_desc', ws_search_ai_filters_words(array('order')));
	pg_assert_contains('stock_below', ws_search_ai_filters_words(array('product')));
	pg_assert_same('', ws_search_ai_filters_words(array('invoice')));
}

// Amounts, whole numbers and yes or no as a model writes them.
function test_workspace_ai_search_tools_shop_values()
{
	pg_assert_same(15050, ws_search_ai_money('150.50'));
	pg_assert_same(15050, ws_search_ai_money('150,50'), 'a decimal comma');
	pg_assert_same(125000, ws_search_ai_money('1,250.00'), 'a thousands comma');
	pg_assert_same(1000, ws_search_ai_money(10));
	pg_assert_same(1, ws_search_ai_money(0.005), 'rounded, not cut');
	pg_assert_same('', ws_search_ai_money(''));
	pg_assert_same('', ws_search_ai_money(null));
	pg_assert_false(ws_search_ai_money('-5'));
	pg_assert_false(ws_search_ai_money('a lot'));
	pg_assert_false(ws_search_ai_money(true));

	pg_assert_same(5, ws_search_ai_whole('5'));
	pg_assert_same(0, ws_search_ai_whole(0));
	pg_assert_same('', ws_search_ai_whole(''));
	pg_assert_false(ws_search_ai_whole('2.5'));
	pg_assert_false(ws_search_ai_whole('-1'));

	pg_assert_same(1, ws_search_ai_flag(true));
	pg_assert_same(0, ws_search_ai_flag(false));
	pg_assert_same(0, ws_search_ai_flag('false'));
	pg_assert_same(1, ws_search_ai_flag('yes'));
	pg_assert_same('', ws_search_ai_flag(''));
	pg_assert_false(ws_search_ai_flag('maybe'));
}

// The shop filters: checked as the task filters are, each kind its own
// arguments, the default sort.
function test_workspace_ai_search_tools_shop_filter()
{
	$made = ws_search_ai_shop_filter('order', array('status' => 'complete', 'from' => '2026-12-01', 'to' => '2026-12-31', 'min_total' => '100', 'sort' => 'total_desc'));

	pg_assert_same('', $made['error']);
	pg_assert_same('complete', $made['filter']['status']);
	pg_assert_same(10000, $made['filter']['min']);
	pg_assert_same('', $made['filter']['max']);
	pg_assert_same('total_desc', $made['filter']['sort']);

	pg_assert_same('newest', ws_search_ai_shop_filter('order', array())['filter']['sort'], 'newest when left out');
	pg_assert_same('name', ws_search_ai_shop_filter('product', array('enabled' => true))['filter']['sort']);
	pg_assert_same('stock_asc', ws_search_ai_shop_filter('product', array('stock_below' => 5))['filter']['sort'], 'low stock read lowest first');
	pg_assert_same('price_desc', ws_search_ai_shop_filter('product', array('stock_below' => 5, 'sort' => 'price_desc'))['filter']['sort']);
	pg_assert_same('spent_desc', ws_search_ai_shop_filter('contact', array())['filter']['sort']);

	pg_assert_contains('status', ws_search_ai_shop_filter('order', array('status' => 'open'))['error']);
	pg_assert_same('min_total is above max_total.', ws_search_ai_shop_filter('order', array('min_total' => 500, 'max_total' => 100))['error']);
	pg_assert_same('from is after to.', ws_search_ai_shop_filter('contact', array('from' => '2026-12-31', 'to' => '2026-12-01'))['error']);
	pg_assert_contains('stock_below is not a filter of an order', ws_search_ai_shop_filter('order', array('stock_below' => 3))['error']);
	pg_assert_contains('from is not a filter of a product', ws_search_ai_shop_filter('product', array('from' => '2026-12-01'))['error']);
	pg_assert_contains('assignee is not a filter of a customer', ws_search_ai_shop_filter('contact', array('assignee' => 'me'))['error']);
	pg_assert_contains('Sort an order by', ws_search_ai_shop_filter('order', array('sort' => 'stock_asc'))['error']);
	pg_assert_same('stock_below is a whole number.', ws_search_ai_shop_filter('product', array('stock_below' => 'few'))['error']);
	pg_assert_same('', ws_search_ai_shop_filter('product', array('enabled' => false))['error']);
	pg_assert_same(0, ws_search_ai_shop_filter('product', array('enabled' => false))['filter']['enabled']);
}

// The orders' query: no cart, status, the days placed, the total in the
// shop's currency, the sort.
function test_workspace_ai_search_tools_order_sql()
{
	$times = ws_search_ai_range_times('2026-12-01', '2026-12-31');
	$filter = ws_search_ai_shop_filter('order', array('status' => 'complete', 'from' => '2026-12-01', 'to' => '2026-12-31', 'min_total' => 100, 'max_total' => 900, 'sort' => 'total_desc'))['filter'];
	$sql = ws_search_ai_order_sql('', $filter, 60, 0, 'BASE(o.total)');

	pg_assert_contains("o.status <> 'incomplete'", $sql);
	pg_assert_contains("o.status = 'complete'", $sql);
	pg_assert_contains("o.order_date >= '" . $times['start'] . "'", $sql);
	pg_assert_contains("o.order_date < '" . $times['end'] . "'", $sql);
	pg_assert_contains("BASE(o.total) >= '10000'", $sql, 'compared in minor units of the shop\'s currency');
	pg_assert_contains("BASE(o.total) <= '90000'", $sql);
	pg_assert_contains('BASE(o.total) AS base_total', $sql);
	pg_assert_contains('ORDER BY base_total DESC, o.id DESC', $sql);
	pg_assert_contains('LIMIT 60', $sql);

	pg_assert_contains('ORDER BY o.order_date DESC, o.id DESC', ws_search_ai_order_sql('', array('sort' => 'newest'), 10));
	pg_assert_contains('ORDER BY o.order_date, o.id', ws_search_ai_order_sql('', array('sort' => 'oldest'), 10));
	pg_assert_contains("o.order_number LIKE '1042%' OR o.id = '1042'", ws_search_ai_order_sql('#1042', array(), 10));
	pg_assert_contains(pg_name_search_sql('o.billing_last_name', 'Kaya'), ws_search_ai_order_sql('Kaya', array(), 10));
	pg_assert_contains('LIMIT 120, 60', ws_search_ai_order_sql('', array(), 60, 120));
}

// The products' query: stock counted and below, on sale, the sort; never
// the Recycle Bin.
function test_workspace_ai_search_tools_product_sql()
{
	$filter = ws_search_ai_shop_filter('product', array('stock_below' => 5, 'enabled' => true))['filter'];
	$sql = ws_search_ai_product_sql('', $filter, 60, 0, " AND products.recycled = '0'");

	pg_assert_contains("products.inventory = '1' AND products.inventory_quantity < '5'", $sql);
	pg_assert_contains("products.enabled = '1'", $sql);
	pg_assert_contains("products.recycled = '0'", $sql);
	pg_assert_contains("ORDER BY (products.inventory = '1') DESC, products.inventory_quantity, products.id", $sql);

	pg_assert_contains("products.enabled = '0'", ws_search_ai_product_sql('', array('enabled' => 0), 10));
	pg_assert_contains('ORDER BY products.price DESC', ws_search_ai_product_sql('', array('sort' => 'price_desc'), 10));
	pg_assert_contains('ORDER BY products.price, products.id', ws_search_ai_product_sql('', array('sort' => 'price_asc'), 10));
	pg_assert_contains("ORDER BY COALESCE(NULLIF(products.short_description, ''), products.name)", ws_search_ai_product_sql('', array('sort' => 'name'), 10));
	pg_assert_contains("products.short_description LIKE '%mug%'", ws_search_ai_product_sql('mug', array(), 10));
	pg_assert_false(strpos(ws_search_ai_product_sql('', array('enabled' => ''), 10), 'products.enabled =') !== false, 'no filter when left out');
}

// The customers' query: orders sold (never a cart or a cancelled order),
// counted and summed in the shop's currency per contact.
function test_workspace_ai_search_tools_customer_sql()
{
	$times = ws_search_ai_range_times('2026-01-01', '2026-12-31');
	$sql = ws_search_ai_customer_sql('', array('from' => '2026-01-01', 'to' => '2026-12-31', 'sort' => 'spent_desc'), 60, 0, 'BASE(o.total)');

	pg_assert_contains("o.status IN ('complete', 'exported')", $sql);
	pg_assert_contains('o.contact_id > 0', $sql);
	pg_assert_contains('COUNT(*) AS orders, SUM(BASE(o.total)) AS spent', $sql);
	pg_assert_contains('GROUP BY o.contact_id', $sql);
	pg_assert_contains('ORDER BY spent DESC, orders DESC', $sql);
	pg_assert_contains("o.order_date >= '" . $times['start'] . "'", $sql);
	pg_assert_false(strpos($sql, 'JOIN contacts') !== false, 'no word, no join');

	$sql = ws_search_ai_customer_sql('acme', array('sort' => 'orders_desc'), 10);

	pg_assert_contains('JOIN contacts c ON c.id = o.contact_id', $sql);
	pg_assert_contains(pg_name_search_sql('c.company', 'acme'), $sql);
	pg_assert_contains('ORDER BY orders DESC, spent DESC', $sql);
}

// The shop's records: the filtered path, resolved for the asker as the
// plain search does, the total in the shop's currency, the order named.
function test_workspace_ai_search_tools_shop_records_reach()
{
	$records = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records');
	$shop = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_shop_records');

	pg_assert_contains('ws_search_ai_shop_records($asker, $state, $type, $query, $args)', $records);
	pg_assert_contains('ws_refs_resolve($asker, $tokens)', $shop);
	pg_assert_contains("empty(\$ref['known'])", $shop, 'a record the asker may not see is left out');
	pg_assert_contains("pg_order_base_sql('o.total', 'o')", $shop, 'totals in the shop\'s currency');
	pg_assert_contains('WS_SEARCH_AI_RECORDS_SCAN', $shop);
	pg_assert_contains("'sorted' => ws_search_ai_sort_words(", $shop);

	$figures = ws_search_ai_shop_figures('product', array('inventory' => 0, 'inventory_quantity' => 7, 'price' => 1000));

	pg_assert_same('not counted', $figures['stock']);
	pg_assert_same(7, ws_search_ai_shop_figures('product', array('inventory' => 1, 'inventory_quantity' => 7, 'price' => 1000))['stock']);
	pg_assert_same(3, ws_search_ai_shop_figures('contact', array('orders' => '3', 'spent' => '45000'))['orders']);
	pg_assert_same(date('Y-m-d', 1765000000), ws_search_ai_shop_figures('order', array('order_date' => 1765000000, 'base_total' => 100))['placed']);
}

// "me", a tag, an id of the team or one person's name.
function test_workspace_ai_search_tools_assignee()
{
	$people = array(
		array('id' => 3, 'name' => 'Ayşe Yılmaz', 'username' => 'ayse'),
		array('id' => 5, 'name' => 'Ali Demir', 'username' => 'ali'),
		array('id' => 8, 'name' => 'Ali Kaya', 'username' => 'akaya'),
	);

	pg_assert_same(7, ws_search_ai_assignee_id('me', 7, $people));
	pg_assert_same(7, ws_search_ai_assignee_id('Ben', 7, $people));
	pg_assert_same(5, ws_search_ai_assignee_id('<@user:5>', 7, $people));
	pg_assert_same(3, ws_search_ai_assignee_id('3', 7, $people));
	pg_assert_same(0, ws_search_ai_assignee_id('<@user:99>', 7, $people), 'not of the team');
	pg_assert_same(3, ws_search_ai_assignee_id('ayşe', 7, $people));
	pg_assert_same(5, ws_search_ai_assignee_id('@ali', 7, $people), 'a user name exactly');
	pg_assert_same(8, ws_search_ai_assignee_id('Kaya', 7, $people));
	pg_assert_same(0, ws_search_ai_assignee_id('Al', 7, $people), 'several match');
	pg_assert_same(0, ws_search_ai_assignee_id('', 7, $people));
}

// A name in Turkish capitals is found however the model writes its case:
// mb_strtolower() alone turns İ into i and a combining dot, and I into i.
function test_workspace_ai_search_tools_assignee_turkish_capitals()
{
	$people = array(
		array('id' => 4, 'name' => 'İlker Şahin', 'username' => 'ilker'),
		array('id' => 6, 'name' => 'IŞIL Aydın', 'username' => 'isil'),
	);

	pg_assert_same(4, ws_search_ai_assignee_id('ilker şahin', 7, $people), 'İ written small');
	pg_assert_same(4, ws_search_ai_assignee_id('Şahin', 7, $people));
	pg_assert_same(4, ws_search_ai_assignee_id('İLKER', 7, $people), 'İ written in capitals');
	pg_assert_same(6, ws_search_ai_assignee_id('Işıl', 7, $people), 'I written small as ı');
	pg_assert_same(6, ws_search_ai_assignee_id('ışıl aydın', 7, $people));
}

// The tasks' query: status, due range and assignee.
function test_workspace_ai_search_tools_task_sql()
{
	$sql = ws_search_ai_task_sql('', array('status' => 'open', 'from' => '2026-12-01', 'to' => '2026-12-07', 'assignee' => 5), 60);

	pg_assert_contains("t.status NOT IN ('done', 'cancelled')", $sql);
	pg_assert_contains("t.due_date >= '2026-12-01'", $sql);
	pg_assert_contains("t.due_date <= '2026-12-07'", $sql);
	pg_assert_contains("SELECT a.task_id FROM ws_task_assignees a WHERE a.user_id = '5'", $sql);
	pg_assert_contains('LIMIT 60', $sql);
	pg_assert_false(strpos($sql, 'title LIKE') !== false, 'no word, every title');

	$sql = ws_search_ai_task_sql('#41', array('status' => 'waiting'), 10);

	pg_assert_contains('t.id IN (41)', $sql);
	pg_assert_contains("t.status = 'waiting'", $sql);

	$where = explode('ORDER BY', ws_search_ai_task_sql('x', array('status' => "x' OR 1"), 10))[0];

	pg_assert_false(strpos($where, 't.status') !== false, 'an unknown status is no filter');
}

// Calendar events and plan items on the range's days.
function test_workspace_ai_search_tools_dated_sql()
{
	$times = ws_search_ai_range_times('2026-12-01', '2026-12-31');
	$events = ws_search_ai_dated_sql('calendar_event', '', array('from' => '2026-12-01', 'to' => '2026-12-31'), 30);

	pg_assert_contains('FROM calendar_events', $events);
	pg_assert_contains("GREATEST(start_time, end_time) >= '" . date('Y-m-d H:i:s', $times['start']) . "'", $events);
	pg_assert_contains("start_time < '" . date('Y-m-d H:i:s', $times['end']) . "'", $events);

	$plan = ws_search_ai_dated_sql('plan', 'izin', array('from' => '2026-12-01', 'to' => ''), 30);

	pg_assert_contains('FROM ws_events', $plan);
	pg_assert_contains("title LIKE '%izin%'", $plan);
	pg_assert_contains("GREATEST(starts_at + 1, ends_at) > '" . $times['start'] . "'", $plan);
	pg_assert_false(strpos($plan, 'starts_at <') !== false, 'open at the end');
}

// A repeating calendar event is read apart: those that can reach the range,
// however long ago they began.
function test_workspace_ai_search_tools_repeating_events()
{
	$filter = array('from' => '2027-01-04', 'to' => '2027-01-10');
	$repeating = "(recurrence = 1 AND recurrence_number > 0 AND recurrence_type <> '')";
	$sql = ws_search_ai_repeating_sql('yoga', $filter, 1000);

	pg_assert_contains('AND ' . $repeating, $sql);
	pg_assert_contains("start_time < '2027-01-11 00:00:00'", $sql, 'begun before the range ends');
	pg_assert_contains(">= '2027-01-04 00:00:00'", $sql, 'its latest possible end');
	pg_assert_contains("name LIKE '%yoga%'", $sql);
	pg_assert_contains('LIMIT 1000', $sql);
	pg_assert_contains('NOT ' . $repeating, ws_search_ai_dated_sql('calendar_event', '', $filter, 30), 'not read twice');
	pg_assert_false(strpos(ws_search_ai_repeating_sql('', array('from' => '', 'to' => '2027-01-10'), 1000), 'DATE_ADD') !== false, 'open at the start');
}

// They stand together by their date on the range, each once.
function test_workspace_ai_search_tools_events_placed()
{
	$event = function ($id, $start, $with = array()) {
		$row = $with + array('id' => $id, 'start_time' => $start, 'end_time' => substr($start, 0, 10) . ' 23:00:00', 'all_day' => 0,
			'recurrence' => 1, 'recurrence_number' => 60, 'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month');

		foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
			$row += array('recurrence_day_' . $day => 1);
		}

		return $row;
	};
	$single = array(array('id' => 3, 'start_time' => '2027-01-05 09:00:00'), array('id' => 8, 'start_time' => '2027-01-09 09:00:00'));
	$weekly = $event(5, '2026-11-02 14:00:00');
	$daily = $event(7, '2027-01-01 08:00:00', array('recurrence_type' => 'day', 'recurrence_number' => 30));
	$removed = $event(9, '2026-11-03 10:00:00');
	$placed = ws_search_ai_events_placed($single, array($weekly, $daily, $removed), array(9 => array(9)), ws_search_ai_range_times('2027-01-04', '2027-01-10'));

	pg_assert_same(array(7, 5, 3, 8), $placed['ids'], 'by the day and the hour on the range');
	pg_assert_same(array(5, 7), array_keys($placed['on_range']), 'an event of one date says nothing more');
	pg_assert_contains('on 2027-01-04 (Monday).', $placed['on_range'][5]);
	pg_assert_contains("\$item['on_range']", workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records_seen'));
}

// The records found are resolved for the asker; a task in a channel only
// where whoever answers may be asked.
function test_workspace_ai_search_tools_records_reach()
{
	$records = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records');
	$reached = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_task_reached');

	$seen = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records_seen');

	pg_assert_contains('ws_search_ai_records_seen($asker, $type, $ids, ', $records);
	pg_assert_contains('ws_refs_resolve($asker, $tokens)', $seen);
	pg_assert_contains('ws_search_ai_task_reached($asker, $task)', $seen);
	pg_assert_contains('WS_SEARCH_AI_RECORDS_MAX', $records);

	foreach (array('ws_can_see_task($asker, $task)', 'ws_ai_loop_channel_told(ws_channel((int) $task[\'channel_id\']), $asker)') as $check) {
		pg_assert_contains($check, $reached, $check);
	}
}

// Reading only.
function test_workspace_ai_search_tools_read_only()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');

	foreach (array('INSERT ', 'UPDATE ', 'DELETE ', 'REPLACE INTO', 'ws_message_mark_read', 'ws_inbox_delete') as $write) {
		pg_assert_false(strpos($source, $write) !== false, $write);
	}

	foreach (ws_channel_tools() as $key => $tool) {
		pg_assert_false(in_array('search_messages', $tool['assistant_tools'], true), $key . ' does not name search_messages');
	}
}

// A channel named in search_messages is found by its name, with or without
// its #: the reference search labels a channel "#name".
function test_workspace_ai_search_tools_channel_by_name()
{
	pg_assert_true(ws_search_ai_channel_name_matches('#sales', 'sales'), 'the name alone');
	pg_assert_true(ws_search_ai_channel_name_matches('#Satış', '#satış'), 'with its # and another case');
	pg_assert_false(ws_search_ai_channel_name_matches('#sales-eu', 'sales'), 'only the whole name');
	pg_assert_false(ws_search_ai_channel_name_matches('#sales', ''), 'no name');

	$channel = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_channel');

	pg_assert_contains('ws_search_ai_channel_name_matches($item[\'label\'], $value)', $channel, 'the found label is compared by the helper');
}

// The workspace search's rows are read wide before the hits in channels
// closed to whoever answers are dropped: the asker's private channels,
// closed to Pinegrap AI by default, must not fill the page and leave the
// open channels' hits out.
function test_workspace_ai_search_tools_messages_read_wide()
{
	pg_assert_true(defined('WS_SEARCH_AI_MESSAGES_READ') && (WS_SEARCH_AI_MESSAGES_READ >= 100), 'read wide');

	$messages = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_messages');

	pg_assert_contains('$channel_id, WS_SEARCH_AI_MESSAGES_READ)', $messages, 'the rows read before the AI gate');
	pg_assert_false(strpos($messages, '$limit * 2)') !== false, 'not twice the page');
}

// A holiday read from a calendar and left out (skipped: a day the company
// works on) is no plan item, as the board leaves it out.
function test_workspace_ai_search_tools_plan_skipped_left_out()
{
	$plan = ws_search_ai_dated_sql('plan', '', array('from' => '2026-12-01', 'to' => '2026-12-31', 'counted' => true), 30);

	pg_assert_contains('skipped = 0', $plan, 'a skipped day is left out');
	pg_assert_false(strpos(ws_search_ai_dated_sql('plan', '', array('from' => '2026-12-01', 'counted' => false), 30), 'skipped') !== false, 'not before the column is there');
	pg_assert_false(strpos(ws_search_ai_dated_sql('calendar_event', '', array('from' => '2026-12-01', 'counted' => true), 30), 'skipped') !== false, 'a calendar event has none');
	pg_assert_contains('ws_holiday_skip_ready()', workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records'), 'asked once the column is there');
}

// A plan item marked yearly (a birthday, a holiday on the same day every
// year) is on its day in every later year, as the board brings it in
// (ws_events_between()), and is ordered by that day.
function test_workspace_ai_search_tools_plan_yearly()
{
	$times = ws_search_ai_range_times('2026-12-01', '2026-12-31');
	$sql = ws_search_ai_dated_sql('plan', '', array('from' => '2026-12-01', 'to' => '2026-12-31', 'yearly' => true), 30);

	pg_assert_contains("yearly = 1 AND starts_at < '" . $times['end'] . "'", $sql, 'a yearly item of an earlier year is read');
	pg_assert_contains('yearly = 0 AND', $sql, 'the others by the range');
	pg_assert_contains('SELECT id, starts_at, ends_at, yearly FROM ws_events', $sql);
	pg_assert_contains('0 AS yearly', ws_search_ai_dated_sql('plan', '', array('from' => '2026-12-01'), 30), 'none before the column is there');

	$birthday = array('id' => 4, 'starts_at' => strtotime('2019-12-20 00:00:00'), 'ends_at' => strtotime('2019-12-21 00:00:00'), 'yearly' => 1);
	$spring = array('id' => 5, 'starts_at' => strtotime('2020-04-23 00:00:00'), 'ends_at' => strtotime('2020-04-24 00:00:00'), 'yearly' => 1);
	$meeting = array('id' => 9, 'starts_at' => strtotime('2026-12-03 10:00:00'), 'ends_at' => strtotime('2026-12-03 11:00:00'), 'yearly' => 0);

	pg_assert_same(array(9, 4), ws_search_ai_plan_ids(array($birthday, $spring, $meeting), $times), 'the yearly one on its day this year, after the meeting');
	pg_assert_same(array(4), ws_search_ai_plan_ids(array($birthday), ws_search_ai_range_times('2026-12-15', '')), 'an open end');
	pg_assert_same(array(4), ws_search_ai_plan_ids(array($birthday), ws_search_ai_range_times('', '2019-12-31')), 'an open start: its first year');
	pg_assert_same(array(), ws_search_ai_plan_ids(array($birthday), ws_search_ai_range_times('2018-12-01', '2018-12-31')), 'not before its first year');
}

// A filtered search reads on, a page at a time, past the records the asker
// may not see: the first page of the whole site's tasks or events may hold
// none of theirs.
function test_workspace_ai_search_tools_records_read_on()
{
	pg_assert_true(defined('WS_SEARCH_AI_RECORDS_SCAN') && (WS_SEARCH_AI_RECORDS_SCAN >= 300), 'read on');
	pg_assert_contains('LIMIT 120, 60', ws_search_ai_task_sql('', array('status' => 'open'), 60, 120));
	pg_assert_contains('LIMIT 120, 60', ws_search_ai_dated_sql('plan', '', array('from' => '2026-12-01'), 60, 120));
	pg_assert_contains('LIMIT 60, 60', ws_search_ai_dated_sql('calendar_event', '', array('from' => '2026-12-01'), 60, 60));

	$records = workspace_ai_search_tools_source('includes/workspace/search_ai.php', 'ws_search_ai_records');

	pg_assert_contains('WS_SEARCH_AI_RECORDS_SCAN', $records, 'pages read up to the bound');
	pg_assert_contains('$offset', $records, 'page by page');
}
