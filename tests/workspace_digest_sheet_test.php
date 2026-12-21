<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the daily digest's sheet (includes/workspace/digest_sheet.php)
 * that need no database: the rows built from fixtures, the figures' 30%
 * rule, the brief's reads called, the sheet as text, a quiet day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

function test_workspace_digest_sheet_age_and_working_days()
{
	$now = mktime(10, 0, 0, 12, 21, 2026); // a Monday

	pg_assert_same('under an hour', ws_digest_sheet_age($now - 600, $now), 'minutes');
	pg_assert_same('1 hour', ws_digest_sheet_age($now - 3600, $now), 'one hour');
	pg_assert_same('30 hours', ws_digest_sheet_age($now - 108000, $now), 'under two days in hours');
	pg_assert_same('3 days', ws_digest_sheet_age($now - 3 * 86400, $now), 'days');

	pg_assert_same(0, ws_digest_sheet_working_days(mktime(9, 0, 0, 12, 18, 2026), $now), 'Friday to Monday: the weekend is no working day');
	pg_assert_same(1, ws_digest_sheet_working_days(mktime(9, 0, 0, 12, 17, 2026), $now), 'Thursday to Monday: Friday');
	pg_assert_same(3, ws_digest_sheet_working_days(mktime(9, 0, 0, 12, 15, 2026), $now), 'Tuesday to Monday: three');
	pg_assert_same(0, ws_digest_sheet_working_days($now - 60, $now), 'today');
}

function test_workspace_digest_sheet_mail_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = ws_digest_sheet_mail_rows(array(
		array('name' => 'Support', 'channel_id' => 7, 'count' => 3, 'oldest' => $now - 2 * 86400),
		array('name' => 'Sales', 'channel_id' => 8, 'count' => 0, 'oldest' => 0),
	), $now);

	pg_assert_same(1, count($rows), 'a mailbox with nothing waiting has no row');
	pg_assert_same('waiting', $rows[0]['kind'], 'mail waits');
	pg_assert_same('Mailbox "Support": 3 conversations open with no answer for over a day; the oldest has waited 2 days.', $rows[0]['facts'], 'by mailbox: the count and the oldest one\'s age');
	pg_assert_same('<#channel:7>', $rows[0]['tag'], 'the mailbox\'s channel');
	pg_assert_false(strpos(json_encode($rows), '@') !== false, 'no address');
}

function test_workspace_digest_sheet_order_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$orders = array();

	for ($i = 1; $i <= 7; $i++) {
		$orders[] = array('id' => 100 + $i, 'since' => $now - (10 - $i) * 86400);
	}

	$rows = ws_digest_sheet_order_rows('shipping', $orders, $now);

	pg_assert_same(6, count($rows), 'the oldest five, then how many more');
	pg_assert_same('<#order:101>', $rows[0]['tag'], 'the oldest first');
	pg_assert_same('Paid and not shipped for over two working days: waiting 9 days.', $rows[0]['facts'], 'how long it waits');
	pg_assert_same('Paid and not shipped for over two working days: 2 more orders besides these.', $rows[5]['facts'], 'the rest counted');
	pg_assert_same('', $rows[5]['tag'], 'the count has no tag');
	pg_assert_same(array(), ws_digest_sheet_order_rows('refund', array(), $now), 'nothing waits: no row');
	pg_assert_contains('A refund asked for and not answered', ws_digest_sheet_order_rows('refund', array(array('id' => 5, 'since' => $now - 7200)), $now)[0]['facts'], 'a refund');
	pg_assert_contains('A payment waited for over a day', ws_digest_sheet_order_rows('payment', array(array('id' => 6, 'since' => $now - 90000)), $now)[0]['facts'], 'a payment');
}

function test_workspace_digest_sheet_waiting_and_flow_rows()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$rows = ws_digest_sheet_waiting_rows(
		array(array('title' => 'Spring prices', 'message_id' => 40, 'created_at' => $now - 3 * 86400)),
		array(array('message_id' => 41, 'created_at' => $now - 5 * 3600), array('message_id' => 42, 'created_at' => $now - 8 * 3600)),
		$now
	);

	pg_assert_same(3, count($rows), 'an approval and two questions');
	pg_assert_same('An approval asked for ("Spring prices") waits for an answer: 3 days.', $rows[0]['facts'], 'the approval with its age');
	pg_assert_same('<#message:42>', $rows[1]['tag'], 'the questions, the oldest first');
	pg_assert_same('approvals', $rows[2]['topic'], 'the topic');

	$flows = ws_digest_sheet_flow_rows(array(
		array('id' => 3, 'name' => 'Welcome', 'runs' => 2, 'box' => 'Send e-mail'),
		array('id' => 4, 'name' => 'Quiet', 'runs' => 0, 'box' => ''),
	));

	pg_assert_same(1, count($flows), 'a flow with no failed run has no row');
	pg_assert_same('broke', $flows[0]['kind'], 'a failed flow broke');
	pg_assert_same('Flow "Welcome" (id 3): 2 runs failed since yesterday, last at its box "Send e-mail".', $flows[0]['facts'], 'the flow, the box, the runs');
}

function test_workspace_digest_sheet_figures()
{
	pg_assert_same(50, ws_digest_sheet_deviation(150, array(100, 100, 100, 100)), 'half again');
	pg_assert_same(-30, ws_digest_sheet_deviation(70, array(100, 90, 110, 100)), 'below');
	pg_assert_same(null, ws_digest_sheet_deviation(70, array(100, 100, 100)), 'fewer than four weeks');
	pg_assert_same(null, ws_digest_sheet_deviation(5, array(0, 0, 0, 0)), 'no usual day');
	pg_assert_same(null, ws_digest_sheet_deviation(50, array(10, 10, 10, 10), 20), 'under the floor');

	pg_assert_same(null, ws_digest_sheet_figure_row('visits', 'yesterday', 129, array(100, 100, 100, 100), 'Sunday'), '29% is a usual day');
	$row = ws_digest_sheet_figure_row('visits', 'yesterday', 130, array(100, 100, 100, 100), 'Sunday');
	pg_assert_same('changed', $row['kind'], '30% changed');
	pg_assert_same('Visits yesterday: 130, 30% above the average of the four Sundays before (100).', $row['facts'], 'what it means against the usual');
	pg_assert_contains('below the average', ws_digest_sheet_figure_row('orders', 'today so far', 2, array(6, 5, 7, 6), 'Monday')['facts'], 'fewer orders');
}

function test_workspace_digest_sheet_brief_reads()
{
	$perf = array('hits_today' => 200, 'hits_before' => 100, 'perf_today' => 900, 'perf_before' => 400);
	$rows = ws_digest_sheet_read_rows($perf, 5, 2);

	pg_assert_same(2, count($rows), 'traffic against orders, and the pages slower');
	pg_assert_same('Traffic is up on yesterday and orders have moved up with it.', $rows[0]['facts'], 'the brief\'s own read');
	pg_assert_contains('900 ms', $rows[1]['facts'], 'the slow pages');
	pg_assert_same(array(), ws_digest_sheet_read_rows(array('hits_today' => 100, 'hits_before' => 100, 'perf_today' => 300, 'perf_before' => 250), 3, 3), 'a usual day: no read');
	pg_assert_same(array(), ws_digest_sheet_read_rows(array('hits_today' => null, 'hits_before' => null, 'perf_today' => null, 'perf_before' => null), null, null), 'nothing read');

	pg_assert_same('up', pg_dashboard_brief_traffic_move(116, 100), 'fifteen percent up');
	pg_assert_same('', pg_dashboard_brief_traffic_move(110, 100), 'a drift');
	pg_assert_same('down', pg_dashboard_brief_traffic_move(80, 100), 'down');
	pg_assert_false(pg_dashboard_brief_pages_slower(450, 300), 'under half a second');
	pg_assert_true(pg_dashboard_brief_pages_slower(600, 300), 'slower and past half a second');
}

function test_workspace_digest_sheet_text_and_order()
{
	$rows = ws_digest_sheet_sorted(array(
		ws_digest_sheet_row('broke', 'flows', 'Flow "A" (id 1): 1 run failed since yesterday.'),
		ws_digest_sheet_row('changed', 'figures', 'Visits yesterday: 10.'),
		ws_digest_sheet_row('waiting', 'orders', 'Waits.', '<#order:9>'),
	));

	pg_assert_same(array('waiting', 'changed', 'broke'), array_column($rows, 'kind'), 'waiting first, broke last');
	pg_assert_same("- [waiting] Waits. <#order:9>\n- [changed] Visits yesterday: 10.\n- [broke] Flow \"A\" (id 1): 1 run failed since yesterday.", ws_digest_sheet_text($rows), 'one row a line');
	pg_assert_same('changed', ws_digest_sheet_row('gossip', 'x', 'y')['kind'], 'an unknown kind');
}

function test_workspace_digest_sheet_quiet_day()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);

	pg_assert_false(ws_digest_sheet_asks(array('mail', 'orders'), array()), 'an empty sheet queues nothing');
	pg_assert_true(ws_digest_sheet_asks(array('mail'), array(ws_digest_sheet_row('waiting', 'mail', 'x'))), 'a row asks');
	pg_assert_true(ws_digest_sheet_asks(array(), array()), 'no topic to read: asked, so its failure says why');

	pg_assert_true(ws_digest_sheet_quiet(array('quiet' => '2026-12-21'), $now), 'today marked');
	pg_assert_false(ws_digest_sheet_quiet(array('quiet' => '2026-12-20'), $now), 'yesterday\'s mark');
	pg_assert_false(ws_digest_sheet_quiet(array('quiet' => ''), $now), 'no mark');

	pg_assert_same('2026-12-21', ws_digest_normalize(array('quiet' => '2026-12-21'))['quiet'], 'the mark is kept in the row');
	pg_assert_same('', ws_digest_normalize(array('quiet' => 'today'))['quiet'], 'only a date');
	pg_assert_false(ws_digest_changed(array('on' => true, 'quiet' => ''), array('on' => true, 'quiet' => '2026-12-21')), 'the mark is no change of the setting');
}
