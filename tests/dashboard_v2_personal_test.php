<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's personal cards (includes/dashboard/v2/
 * personal.php and cards/goals.php, pins.php, notes.php, perf.php): what a
 * card may store and how a goal turns into progress.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');

function test_dashboard_v2_goals_clean()
{
	$metrics = array('visits', 'forms');
	$goals = pg_dashboard_v2_goals_clean(array(
		array('name' => "  October\tvisits ", 'metric' => 'visits', 'target' => 1500, 'span' => 'month'),
		array('name' => 'Forms', 'metric' => 'forms', 'target' => '20', 'span' => 'week'),
		array('name' => 'Orders', 'metric' => 'orders', 'target' => 5, 'span' => 'week'),
		array('name' => '', 'metric' => 'visits', 'target' => 5),
		array('name' => 'Zero', 'metric' => 'visits', 'target' => 0),
		array('name' => 'Half', 'metric' => 'visits', 'target' => 2.5),
		array('name' => 'Odd span', 'metric' => 'visits', 'target' => 3, 'span' => 'fortnight'),
		array('name' => 'Yearly', 'metric' => 'forms', 'target' => 3, 'span' => 'year'),
	), $metrics);

	pg_assert_same(4, count($goals), 'the bad ones dropped');
	pg_assert_same(array('name' => 'October visits', 'metric' => 'visits', 'target' => 1500, 'span' => 'month'), $goals[0]);
	pg_assert_same(20, $goals[1]['target'], 'a target typed as text');
	pg_assert_same('week', $goals[1]['span']);
	pg_assert_same('Odd span', $goals[2]['name'], 'a metric the person may not count is dropped');
	pg_assert_same('month', $goals[2]['span'], 'an unknown span is a month');
	pg_assert_same('year', $goals[3]['span']);
	pg_assert_same(array(), pg_dashboard_v2_goals_clean('x', $metrics));

	$many = array();
	foreach (array('day', 'week', 'month', 'quarter', 'year') as $span) {
		$many[] = array('name' => 'Goal ' . $span, 'metric' => 'visits', 'target' => 1, 'span' => $span);
	}
	for ($i = 1; $i <= 10; $i++) {
		$many[] = array('name' => 'More ' . $i, 'metric' => 'forms', 'target' => $i);
	}
	$kept = pg_dashboard_v2_goals_clean($many, $metrics);
	pg_assert_same(12, count($kept), 'at most twelve');
	pg_assert_same(array('day', 'week', 'month', 'quarter', 'year'), array_column(array_slice($kept, 0, 5), 'span'), 'every span kept');
	pg_assert_same('More 7', $kept[11]['name'], 'the order sent is kept');
	pg_assert_same(60, mb_strlen(pg_dashboard_v2_goals_clean(array(array('name' => str_repeat('ğ', 90), 'metric' => 'forms', 'target' => 1)), $metrics)[0]['name']));
}

// "Only for": kept as a whole id on a metric that narrows, left out on
// one that does not, and a goal whose record is not known dropped.
function test_dashboard_v2_goals_clean_only()
{
	$metrics = array('forms', 'orders', 'visits', 'members');
	$asked = array();
	$known = function ($kind, $id) use (&$asked) {
		$asked[] = $kind . ':' . $id;
		return $id !== 404;
	};
	$goals = pg_dashboard_v2_goals_clean(array(
		array('name' => 'Contact form', 'metric' => 'forms', 'target' => 10, 'only' => '7'),
		array('name' => 'Shoes', 'metric' => 'orders', 'target' => 5, 'only' => 3),
		array('name' => 'Home', 'metric' => 'visits', 'target' => 500, 'only' => 404),
		array('name' => 'Members', 'metric' => 'members', 'target' => 5, 'only' => 9),
		array('name' => 'Odd', 'metric' => 'forms', 'target' => 5, 'only' => '1; DROP'),
		array('name' => 'Minus', 'metric' => 'forms', 'target' => 5, 'only' => -2),
	), $metrics, $known);

	pg_assert_same(array('Contact form', 'Shoes', 'Members', 'Odd', 'Minus'), array_column($goals, 'name'), 'an unknown record drops its goal');
	pg_assert_same(7, $goals[0]['only'], 'an id typed as text');
	pg_assert_same(3, $goals[1]['only']);
	pg_assert_same(false, isset($goals[2]['only']), 'a metric that does not narrow keeps no record');
	pg_assert_same(false, isset($goals[3]['only']), 'not a whole id');
	pg_assert_same(false, isset($goals[4]['only']));
	pg_assert_same(array('form:7', 'product_group:3', 'page:404'), $asked, 'each record asked by its kind');

	$read = pg_dashboard_v2_goals_clean(array(array('name' => 'Home', 'metric' => 'visits', 'target' => 1, 'only' => 404)), $metrics);
	pg_assert_same(404, $read[0]['only'], 'read without a check, a stored record stays');
}

// The new metrics and what narrows to which record.
function test_dashboard_v2_goal_metrics_and_narrowing()
{
	$metrics = pg_dashboard_v2_goal_metrics();
	foreach (array('customers' => 'shop_summary', 'aov' => 'shop_summary', 'returns' => 'shop', 'members' => 'staff') as $key => $gate) {
		pg_assert_same($gate, $metrics[$key]['gate'] ?? null, $key . ' behind its gate');
	}
	foreach (pg_dashboard_v2_goal_narrowing() as $metric => $kind) {
		pg_assert_true(isset($metrics[$metric]), $metric . ' is a metric');
		pg_assert_true(in_array($kind, array('form', 'product_group', 'page'), true), $kind . ' is a search type');
	}
}

// The queries behind the new and narrowed metrics.
function test_dashboard_v2_goal_sql()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

	$base = function ($expr) {
		return 'BASE(' . $expr . ')';
	};
	$since = mktime(14, 30, 0, 10, 15, 2026);

	$customers = pg_dashboard_v2_goal_sql('customers', $since, 0, $base);
	pg_assert_true(strpos($customers, 'GROUP BY customer HAVING first >= ' . $since) !== false, 'a customer counts at their first order');
	pg_assert_true(strpos($customers, "LOWER(TRIM(orders.billing_email_address))") !== false, 'keyed by the folded e-mail');

	pg_assert_same('SELECT COUNT(*) FROM order_returns WHERE requested_at >= ' . $since, pg_dashboard_v2_goal_sql('returns', $since, 0, $base));
	pg_assert_same('SELECT COUNT(*) FROM user WHERE user_role = 3 AND user_created >= ' . $since, pg_dashboard_v2_goal_sql('members', $since, 0, $base));

	$aov = pg_dashboard_v2_goal_sql('aov', $since, 0, $base);
	pg_assert_true(strpos($aov, 'SUM(BASE(orders.total))') !== false, 'totals in base');
	pg_assert_true(strpos($aov, "status IN ('complete', 'exported')") !== false);
	$aov_group = pg_dashboard_v2_goal_sql('aov', $since, 5, $base);
	pg_assert_true(strpos($aov_group, 'SUM(BASE(' . pg_order_line_charged_sql('order_items.price * order_items.quantity', $since) . '))') !== false, 'the group\'s lines');
	pg_assert_true(strpos($aov_group, 'COUNT(DISTINCT orders.id)') !== false, 'over the orders holding one');
	pg_assert_true(strpos($aov_group, 'product_group = 5') !== false);

	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('revenue', $since, 0, $base), 'SUM(BASE(orders.total))') !== false);
	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('revenue', $since, 5, $base), 'SUM(BASE(' . pg_order_line_charged_sql('order_items.price * order_items.quantity', $since) . '))') !== false);
	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('orders', $since, 5, $base), "status != 'incomplete'") !== false, 'orders count as the chip counts them');
	pg_assert_same(null, pg_dashboard_v2_goal_sql('orders', $since, 0, $base), 'the chip counts the rest');
	pg_assert_same("SELECT COUNT(*) FROM orders WHERE orders.status != 'incomplete' AND orders.order_date >= " . $since . ' AND own', pg_dashboard_v2_goal_sql('orders', $since, 0, $base, array(), ' AND own'), 'own sales alone are counted here');
	pg_assert_same(null, pg_dashboard_v2_goal_sql('subscribers', $since, 9, $base), 'a metric that does not narrow');
	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('forms', $since, 7, $base), 'page_id = 7') !== false);

	$views = pg_dashboard_v2_goal_sql('visits', $since, 12, $base);
	pg_assert_true(strpos($views, "page_id = 12 AND (stat_date > '2026-10-15' OR (stat_date = '2026-10-15' AND stat_hour >= 14))") !== false, 'from the span\'s first hour');

	pg_assert_same(125, pg_dashboard_v2_goal_average(37500, 3), 'whole units');
	pg_assert_same(0, pg_dashboard_v2_goal_average(500, 0), 'no orders');
}

function test_dashboard_v2_pins_clean()
{
	$pins = pg_dashboard_v2_pins_clean(array(
		array('t' => 'page', 'id' => 12, 'l' => 'Home'),
		array('t' => 'page', 'id' => '12', 'l' => 'Home again'),
		array('t' => 'screen', 'u' => 'view_orders.php?filter=open', 'l' => 'Open orders', 'i' => 'bi-receipt'),
		array('t' => 'screen', 'u' => 'https://evil.example/x.php', 'l' => 'Away'),
		array('t' => 'screen', 'u' => '//evil.example/x.php', 'l' => 'Away'),
		array('t' => 'screen', 'u' => '../config.php', 'l' => 'Up'),
		array('t' => 'screen', 'u' => 'view_pages.php"onclick=x', 'l' => 'Quote'),
		array('t' => 'screen', 'u' => 'view_pages.php', 'l' => 'Pages', 'i' => 'bi-x" onmouseover="y'),
		array('t' => 'file', 'id' => 3, 'l' => 'Unknown type'),
		array('t' => 'product', 'id' => -1, 'l' => 'Bad id'),
		array('t' => 'product', 'id' => 4, 'l' => ''),
	));

	pg_assert_same(3, count($pins), 'repeats, foreign addresses and unknown types dropped');
	pg_assert_same(array('t' => 'page', 'id' => 12, 'l' => 'Home'), $pins[0]);
	pg_assert_same('view_orders.php?filter=open', $pins[1]['u']);
	pg_assert_same('bi-window', $pins[2]['i'], 'a bad icon takes the default');

	pg_assert_same(array('url' => 'edit_page.php?id=12', 'icon' => 'bi-file-earmark-text'), pg_dashboard_v2_pin_target($pins[0]));
	pg_assert_same(array('url' => 'view_orders.php?filter=open', 'icon' => 'bi-receipt'), pg_dashboard_v2_pin_target($pins[1]));

	$many = array();
	for ($i = 1; $i <= 12; $i++) {
		$many[] = array('t' => 'product', 'id' => $i, 'l' => 'P' . $i);
	}
	pg_assert_same(PG_DASHBOARD_V2_MAX_PINS, count(pg_dashboard_v2_pins_clean($many)));
}

function test_dashboard_v2_notes_clean()
{
	pg_assert_same("one\ntwo\n\tthree", pg_dashboard_v2_notes_clean("one\r\ntwo\r\tthree\x07"));
	pg_assert_same('', pg_dashboard_v2_notes_clean(array('x')));
	pg_assert_same(2000, mb_strlen(pg_dashboard_v2_notes_clean(str_repeat('ş', 2500))));
}

function test_dashboard_v2_goal_span()
{
	// Thursday 2026-10-15 12:00 in the runner's time zone.
	$now = mktime(12, 0, 0, 10, 15, 2026);
	$week = pg_dashboard_v2_goal_span('week', $now);
	pg_assert_same('2026-10-12 00:00', date('Y-m-d H:i', $week['start']), 'Monday');
	pg_assert_same('2026-10-19 00:00', date('Y-m-d H:i', $week['end']));
	$month = pg_dashboard_v2_goal_span('month', $now);
	pg_assert_same('2026-10-01 00:00', date('Y-m-d H:i', $month['start']));
	pg_assert_same('2026-11-01 00:00', date('Y-m-d H:i', $month['end']));
	$day = pg_dashboard_v2_goal_span('day', $now);
	pg_assert_same('2026-10-15 00:00', date('Y-m-d H:i', $day['start']));
	pg_assert_same('2026-10-16 00:00', date('Y-m-d H:i', $day['end']));
	$quarter = pg_dashboard_v2_goal_span('quarter', $now);
	pg_assert_same('2026-10-01 00:00', date('Y-m-d H:i', $quarter['start']));
	pg_assert_same('2027-01-01 00:00', date('Y-m-d H:i', $quarter['end']), 'the last quarter ends with the year');
	$first = pg_dashboard_v2_goal_span('quarter', mktime(12, 0, 0, 3, 31, 2026));
	pg_assert_same('2026-01-01 00:00', date('Y-m-d H:i', $first['start']));
	pg_assert_same('2026-04-01 00:00', date('Y-m-d H:i', $first['end']));
	$year = pg_dashboard_v2_goal_span('year', $now);
	pg_assert_same('2026-01-01 00:00', date('Y-m-d H:i', $year['start']));
	pg_assert_same('2027-01-01 00:00', date('Y-m-d H:i', $year['end']));
	$december = pg_dashboard_v2_goal_span('month', mktime(12, 0, 0, 12, 31, 2026));
	pg_assert_same('2027-01-01 00:00', date('Y-m-d H:i', $december['end']));
	$odd = pg_dashboard_v2_goal_span('fortnight', $now);
	pg_assert_same($month, $odd, 'an unknown span is a month');
}

// Measured against the share of the span gone by.
function test_dashboard_v2_goal_progress()
{
	pg_assert_same(array('pct' => 40, 'ring' => 0.4, 'state' => 'ahead'), pg_dashboard_v2_goal_progress(600, 1500, 0.1));
	pg_assert_same('behind', pg_dashboard_v2_goal_progress(600, 1500, 0.9)['state']);
	$over = pg_dashboard_v2_goal_progress(1800, 1500, 0.5);
	pg_assert_same(120, $over['pct'], 'past the target');
	pg_assert_same(1, (int) $over['ring'], 'the ring stops full');
	pg_assert_same('done', $over['state']);
	pg_assert_same(500, pg_dashboard_v2_goal_progress(5, 0, 0)['pct'], 'a zero target counts as one');
}

// The four cards are built and offered; the subscription card waits for
// the vendor licence.
function test_dashboard_v2_personal_cards_built()
{
	$cards = pg_dashboard_v2_cards();
	foreach (array('goals', 'pins', 'notes', 'perf') as $id) {
		pg_assert_true($cards[$id]['built'], $id . ' built');
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $id . '.php'), $id . ' file');
	}
	pg_assert_true(!$cards['subs']['built'], 'subs not offered yet');
}

// Widget 23 and the Performance card grade alike.
function test_dashboard_v2_perf_grade_and_shape()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_23.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/perf.php');

	pg_assert_same('none', pg_dashboard_perf_grade(9, '/home', 100)['key'], 'too few requests');
	pg_assert_same('none', pg_dashboard_perf_grade(50, '', 100)['key'], 'no page to grade');
	pg_assert_same('very_good', pg_dashboard_perf_grade(50, '/home', 299)['key']);
	pg_assert_same('good', pg_dashboard_perf_grade(50, '/home', 300)['key']);
	pg_assert_same('weak', pg_dashboard_perf_grade(50, '/home', 800)['key']);
	pg_assert_same('poor', pg_dashboard_perf_grade(50, '/home', 2000)['key']);

	pg_assert_same(array('fast' => 0.75, 'tone' => 'good'), pg_dashboard_v2_perf_shape(100, 25, 180));
	pg_assert_same('warn', pg_dashboard_v2_perf_shape(100, 0, 200)['tone']);
	pg_assert_same('bad', pg_dashboard_v2_perf_shape(100, 0, 500)['tone']);
	pg_assert_same(0, pg_dashboard_v2_perf_shape(0, 0, 0)['fast'], 'no requests');
}

// A personal save starts from the person's own cards, else from the role
// default the page draws (never its goals, pins or notes), else the preset.
function test_dashboard_v2_personal_base()
{
	$preset = array('cards' => array(array('id' => 'visitors')), 'goals' => array(), 'pins' => array(), 'notes' => '');
	$own = json_encode(array('cards' => array(array('id' => 'notes')), 'notes' => 'mine'));
	$default = json_encode(array('cards' => array(array('id' => 'shop')), 'goals' => array(array('name' => 'theirs')), 'pins' => array('x'), 'notes' => 'theirs'));

	pg_assert_same(json_decode($own, true), pg_dashboard_v2_personal_base($own, $default, $preset), 'own cards kept');

	$base = pg_dashboard_v2_personal_base('', $default, $preset);
	pg_assert_same(array(array('id' => 'shop')), $base['cards'], 'the role default is the start');
	pg_assert_same(array(), $base['goals'], 'not the goals of the one who shared it');
	pg_assert_same(array(), $base['pins']);
	pg_assert_same('', $base['notes']);

	pg_assert_same('kept', pg_dashboard_v2_personal_base(json_encode(array('notes' => 'kept')), $default, $preset)['notes'], 'own parts without cards stay');
	pg_assert_same($preset, pg_dashboard_v2_personal_base('', '', $preset), 'no default: the preset');
}

// A goal's last spans, oldest first, each starting where the one before ended.
function test_dashboard_v2_goal_spans_back()
{
	$now = mktime(12, 0, 0, 2, 10, 2026);
	$months = pg_dashboard_v2_goal_spans_back('month', $now, 6);
	pg_assert_same(6, count($months));
	pg_assert_same('2025-09-01', date('Y-m-d', $months[0]['start']), 'five months back');
	pg_assert_same('2026-02-01', date('Y-m-d', $months[5]['start']), 'the running month last');
	for ($i = 1; $i < 6; $i++) {
		pg_assert_same($months[$i - 1]['end'], $months[$i]['start'], 'no gap between spans');
	}
	$quarters = pg_dashboard_v2_goal_spans_back('quarter', $now, 6);
	pg_assert_same('2024-10-01', date('Y-m-d', $quarters[0]['start']), 'across years');
	$weeks = pg_dashboard_v2_goal_spans_back('week', $now, 2);
	pg_assert_same('2026-02-02', date('Y-m-d', $weeks[0]['start']), 'the Monday before');
	pg_assert_same(1, count(pg_dashboard_v2_goal_spans_back('day', $now, 0)), 'at least the running span');
}

// Once a span: a reached goal is told unless this span was told already.
function test_dashboard_v2_goal_told()
{
	$goal = array('name' => 'Visits', 'metric' => 'visits', 'target' => 10, 'span' => 'month');
	pg_assert_true(pg_dashboard_v2_goal_told_due($goal, 'done', 1000));
	pg_assert_false(pg_dashboard_v2_goal_told_due($goal, 'ahead', 1000), 'not reached');
	pg_assert_false(pg_dashboard_v2_goal_told_due($goal + array('told' => 1000), 'done', 1000), 'told in this span');
	pg_assert_true(pg_dashboard_v2_goal_told_due($goal + array('told' => 500), 'done', 1000), 'told in an earlier span');

	$clean = pg_dashboard_v2_goals_clean(array($goal + array('told' => '1000'), $goal + array('told' => 'x')), array('visits'));
	pg_assert_same(1000, $clean[0]['told'], 'the mark is kept');
	pg_assert_false(isset($clean[1]['told']), 'a bad mark is dropped');

	$other = array('name' => 'Forms', 'metric' => 'forms', 'target' => 3, 'span' => 'week');
	$marked = pg_dashboard_v2_goals_told(array($goal, $other), array(0 => array($goal, 2000)));
	pg_assert_same(2000, $marked[0]['told']);
	pg_assert_false(isset($marked[1]['told']));
	pg_assert_same(3000, pg_dashboard_v2_goals_told(array($goal + array('told' => 1000)), array(0 => array($goal + array('told' => 1000), 3000)))[0]['told'], 'an old mark is replaced');
	pg_assert_same(null, pg_dashboard_v2_goals_told(array($other, $goal), array(0 => array($goal, 2000))), 'a goal moved since is not marked');
	pg_assert_same(null, pg_dashboard_v2_goals_told(array($goal), array(4 => array($goal, 2000))), 'a goal removed since');
}

// A closed span is the count from its start less the count from the next.
function test_dashboard_v2_goal_less_and_finish()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

	pg_assert_same(7, pg_dashboard_v2_goal_less('visits', 10, 3));
	pg_assert_same(0, pg_dashboard_v2_goal_less('visits', 3, 10), 'never below zero');
	pg_assert_same(array('amount' => 30000.0, 'orders' => 2), pg_dashboard_v2_goal_less('aov', array('amount' => 50000, 'orders' => 5), array('amount' => 20000, 'orders' => 3)));
	pg_assert_same(150, pg_dashboard_v2_goal_finish('aov', array('amount' => 30000.0, 'orders' => 2)), 'average in whole units');
	pg_assert_same(0, pg_dashboard_v2_goal_finish('aov', array('amount' => 0, 'orders' => 0)));
	pg_assert_same(124, pg_dashboard_v2_goal_finish('revenue', 12350.0), 'minor units rounded to whole');
	pg_assert_same(9, pg_dashboard_v2_goal_finish('orders', 9));
}

// The names under a goal's bars.
function test_dashboard_v2_goal_span_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

	$words = array('day' => 'j M', 'months' => array('Oct' => 'Eki', 'Dec' => 'Ara'), 'quarter' => '{var:2} {var:1}. çeyrek');
	$start = mktime(0, 0, 0, 10, 12, 2026);
	pg_assert_same('12 Eki', pg_dashboard_v2_goal_span_name('week', $start, $words));
	pg_assert_same('12 Eki', pg_dashboard_v2_goal_span_name('day', $start, $words));
	pg_assert_same('Eki 2026', pg_dashboard_v2_goal_span_name('month', mktime(0, 0, 0, 10, 1, 2026), $words));
	pg_assert_same('2026 4. çeyrek', pg_dashboard_v2_goal_span_name('quarter', mktime(0, 0, 0, 10, 1, 2026), $words));
	pg_assert_same('2026', pg_dashboard_v2_goal_span_name('year', mktime(0, 0, 0, 1, 1, 2026), $words));
}

// The card's script numbers the goals it draws from 0, so a goal on a metric
// the person can no longer count, left out of the card, shifts every later
// number: the drawer's history finds its goal among the drawn ones.
function test_dashboard_v2_goals_drawn()
{
	$hidden = array('name' => 'Revenue', 'metric' => 'revenue', 'target' => 900, 'span' => 'month');
	$visits = array('name' => 'Visits', 'metric' => 'visits', 'target' => 10, 'span' => 'month');
	$forms = array('name' => 'Forms', 'metric' => 'forms', 'target' => 3, 'span' => 'week');
	$drawn = pg_dashboard_v2_goals_drawn(array($hidden, $visits, $forms), array('visits', 'forms'));
	pg_assert_same(array($visits, $forms), $drawn, 'numbered as the card draws them');
	pg_assert_same(array(), pg_dashboard_v2_goals_drawn(array($hidden), array('visits')));
}

// The goals the card is sent carry the bell's mark written on this read:
// the card saves its list back on a move or a delete, and a list without
// the mark would have the bell tell the same span again.
function test_dashboard_v2_goals_sent()
{
	$goal = array('name' => 'Visits', 'metric' => 'visits', 'target' => 10, 'span' => 'month');
	$other = array('name' => 'Forms', 'metric' => 'forms', 'target' => 3, 'span' => 'week');
	$marks = array(1 => array($goal, 2000));
	$sent = pg_dashboard_v2_goals_sent(array($other, $goal), $marks, true);
	pg_assert_same(2000, $sent[1]['told'], 'the mark written now');
	pg_assert_false(isset($sent[0]['told']));
	pg_assert_same(array($other, $goal), pg_dashboard_v2_goals_sent(array($other, $goal), $marks, false), 'a mark not written is not sent');
	pg_assert_same(array($goal), pg_dashboard_v2_goals_sent(array($goal), array(), true), 'nothing told');
}

// A save keeps the stored mark of an unchanged goal whatever the card sent:
// a dashboard opened before the goal was reached saves its list without the
// mark, and the bell then told the same span again (#17211).
function test_dashboard_v2_goals_keep_told()
{
	$goal = array('name' => 'Visits', 'metric' => 'visits', 'target' => 500, 'span' => 'day');
	$other = array('name' => 'Forms', 'metric' => 'forms', 'target' => 3, 'span' => 'week');
	$stored = array($goal + array('told' => 2000), $other);

	$kept = pg_dashboard_v2_goals_keep_told(array($other, $goal), $stored);
	pg_assert_same(2000, $kept[1]['told'], 'a save from a stale copy keeps the mark');
	pg_assert_false(isset($kept[0]['told']));

	$kept = pg_dashboard_v2_goals_keep_told(array($goal + array('told' => 9999), $other + array('told' => 5)), $stored);
	pg_assert_same(2000, $kept[0]['told'], 'the mark sent is never taken');
	pg_assert_false(isset($kept[1]['told']), 'a mark the server never wrote is dropped');

	$renamed = array('name' => 'Daily visits') + $goal;
	pg_assert_same(2000, pg_dashboard_v2_goals_keep_told(array($renamed), $stored)[0]['told'], 'a rename keeps it');
	pg_assert_false(isset(pg_dashboard_v2_goals_keep_told(array(array('target' => 600) + $goal), $stored)[0]['told']), 'a new target drops it');
	pg_assert_false(isset(pg_dashboard_v2_goals_keep_told(array(array('span' => 'week') + $goal), $stored)[0]['told']), 'a new span drops it');
	pg_assert_false(isset(pg_dashboard_v2_goals_keep_told(array($goal + array('only' => 4)), $stored)[0]['told']), 'a new "Only for" drops it');

	// Two goals alike but for their name keep their own mark, each once.
	$twin = array('name' => 'Twin') + $goal;
	$kept = pg_dashboard_v2_goals_keep_told(array($goal, $twin), array($twin + array('told' => 300), $goal + array('told' => 400)));
	pg_assert_same(400, $kept[0]['told']);
	pg_assert_same(300, $kept[1]['told']);
	$kept = pg_dashboard_v2_goals_keep_told(array($goal, $goal), array($goal + array('told' => 400)));
	pg_assert_same(400, $kept[0]['told']);
	pg_assert_false(isset($kept[1]['told']), 'one stored mark is given once');
}

// The second guard reads the person's own goal_reached lines of this goal
// written since the span's start, so a lost mark never tells a span twice.
function test_dashboard_v2_goal_told_query()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

	$goal = array('name' => 'Visits', 'metric' => 'visits', 'target' => 500, 'span' => 'day');
	list($sql, $params) = pg_dashboard_v2_goal_told_query('7', $goal, 2000, '500');
	pg_assert_contains("action = 'goal_reached'", $sql);
	pg_assert_contains('timestamp >= ?', $sql);
	pg_assert_same(array(7, 'Visits', 'day', '500', 2000), $params);
	pg_assert_same(substr_count($sql, '?'), count($params), 'one value a placeholder');

	// The card asks the guard before it writes a line.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');
	pg_assert_true(strpos($source, "pg_dashboard_v2_goal_told_before(\$user, \$goal, \$span['start'], \$target)\n                || pg_dashboard_v2_goal_bell(") !== false, 'guard before the bell');
}
