<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The period a "Goal reached" bell line names (pg_notification_goal_period(),
 * includes/notifications.php): "This year" while the goal's own span runs,
 * the span's name ("2026") once it has ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

function test_goal_bell_period_on_both_sides_of_each_span_end()
{
	// span, reached at, the span's last second, words while it runs, name after
	$cases = array(
		array('day', '2026-12-21 15:00:00', '2026-12-21 23:59:59', 'Today', date(pg_date_pattern('plain', null, false), mktime(0, 0, 0, 12, 21, 2026))),
		array('week', '2026-12-31 15:00:00', '2027-01-03 23:59:59', 'This week', date(pg_date_pattern('plain', null, false), mktime(0, 0, 0, 12, 28, 2026))),
		array('month', '2026-12-31 15:00:00', '2026-12-31 23:59:59', 'This month', 'Dec 2026'),
		array('quarter', '2026-12-31 15:00:00', '2026-12-31 23:59:59', 'This quarter', 'Q4 2026'),
		array('year', '2026-12-31 15:00:00', '2026-12-31 23:59:59', 'This year', '2026'),
	);

	foreach ($cases as $case) {
		list($span, $reached, $last, $running, $name) = $case;
		$reached = strtotime($reached);
		$last = strtotime($last);

		pg_assert_same($running, pg_notification_goal_period($span, $reached, $reached), $span . ': the moment it is reached');
		pg_assert_same($running, pg_notification_goal_period($span, $reached, $last), $span . ': its last second');
		pg_assert_same($name, pg_notification_goal_period($span, $reached, $last + 1), $span . ': the next one\'s first second');
		pg_assert_same($name, pg_notification_goal_period($span, $reached, strtotime('+2 years', $last)), $span . ': long after');
	}

	// The same month, quarter and day of another year is another span.
	pg_assert_same('Dec 2026', pg_notification_goal_period('month', strtotime('2026-12-10'), strtotime('2027-12-10')));
	pg_assert_same('Q4 2026', pg_notification_goal_period('quarter', strtotime('2026-12-10'), strtotime('2027-12-10')));
}

function test_goal_bell_period_without_a_span_or_a_time()
{
	$now = strtotime('2027-01-02 10:00:00');

	pg_assert_same('', pg_notification_goal_period('', $now, $now), 'no span');
	pg_assert_same('', pg_notification_goal_period('decade', 1, $now), 'an unknown span');
	pg_assert_same('This year', pg_notification_goal_period('year', 0, $now), 'a row without its time');
}

// The bell, the push banner and the API all draw the line here.
function test_goal_bell_line_names_its_own_period()
{
	$row = array('action' => 'goal_reached', 'title' => 'Sales', 'order_total' => '120', 'product_id' => '100', 'form_id' => 'year');

	pg_assert_same('120 of 100 · This year', pg_test_in_one(PG_TEST_ONE_DAY, function () use ($row) {
		return pg_notification_display(array('timestamp' => (string) time()) + $row)['brief'];
	}));

	$row['timestamp'] = (string) mktime(12, 0, 0, 12, 31, 2020);
	pg_assert_same('120 of 100 · 2020', pg_notification_display($row)['brief']);

	$row['form_id'] = '';
	pg_assert_same('120 of 100', pg_notification_display($row)['brief']);
}
