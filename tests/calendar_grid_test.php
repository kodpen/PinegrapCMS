<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the server-drawn calendar grid (includes/fn/calendar_grid.php)
 * and for the two screens that draw it, Communication's Sends calendar and a
 * Data table's calendar: their HTML is the one each screen's own grid gave
 * before, letter by letter. Those two grids are kept here to compare with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_calendar.php');

/**
 * The weekdays' short names, 1 Monday to 7 Sunday.
 */
function calendar_grid_test_weekdays()
{
	return array(1 => lang('Mon'), 2 => lang('Tue'), 3 => lang('Wed'), 4 => lang('Thu'), 5 => lang('Fri'), 6 => lang('Sat'), 7 => lang('Sun'));
}

/**
 * The Sends calendar's grid as that screen drew it by itself.
 */
function calendar_grid_test_old_sends($view, $days, $buckets, $today, $weekdays, $self)
{
	$head = '';

	foreach (array_slice($days, 0, 7) as $day) {
		$head .= '<div' . ($day['weekend'] ? ' class="ws-cal-weekend"' : '') . '>' . h($weekdays[(int) date('N', strtotime($day['date'] . ' 12:00:00'))]) . '</div>';
	}

	$cells = '';
	$week_url = function ($date) use ($self) {
		return $self . ((strpos($self, '?') === false) ? '?' : '&') . 'date=' . $date;
	};

	foreach ($days as $day) {
		$hours = $buckets[$day['date']] ?? array();
		$label = ($weekdays[(int) date('N', (int) strtotime($day['date'] . ' 12:00:00'))] ?? '') . ' ' . prepare_form_data_for_output($day['date'], 'date');
		$body = '';

		if ($view === 'week') {
			foreach ($hours as $hour => $entries) {
				$chips = '';

				foreach ($entries as $entry) {
					$chips .= pg_messages_calendar_chip_html($entry, true);
				}

				$body .= '<div class="pg-sendcal-hour"><div class="pg-sendcal-hour-label pg-text-meta">' . h($hour . ':00') . '</div>' . $chips . '</div>';
			}
		} else {
			$all = $hours ? array_merge(...array_values($hours)) : array();

			foreach (array_slice($all, 0, PG_MESSAGES_CALENDAR_MONTH_SHOWN) as $entry) {
				$body .= pg_messages_calendar_chip_html($entry, true);
			}

			if (count($all) > PG_MESSAGES_CALENDAR_MONTH_SHOWN) {
				$more = count($all) - PG_MESSAGES_CALENDAR_MONTH_SHOWN;
				$body .= '<a class="ws-cal-more" href="' . h(str_replace('cal=month', 'cal=week', $week_url($day['date']))) . '">'
					. h(lang(array('string' => '{var:1} more', 'vars' => array(pg_format_number($more, 0))))) . '</a>';
			}
		}

		$classes = 'ws-cal-day pg-sendcal-day' . ($day['in_range'] ? '' : ' ws-cal-out') . (($day['date'] === $today) ? ' ws-cal-today' : '')
			. ($day['weekend'] ? ' ws-cal-weekend' : '') . (($hours || ($day['date'] === $today)) ? '' : ' is-empty');

		$cells .= '<div class="' . $classes . '" role="listitem" aria-label="' . h($label) . '">'
			. '<div class="ws-cal-day-top"><a class="ws-cal-num" href="' . h(str_replace('cal=month', 'cal=week', $week_url($day['date']))) . '" title="' . h($label) . '">' . (int) $day['day'] . '</a>'
			. '<span class="pg-sendcal-day-name pg-text-meta">' . h($label) . '</span></div>'
			. $body . '</div>';
	}

	return '<div id="ws-sendcal" class="ws-cal pg-sendcal pg-sendcal-' . h($view) . '">'
		. '<div class="ws-cal-head" aria-hidden="true">' . $head . '</div>'
		. '<div class="ws-cal-grid" role="list">' . $cells . '</div></div>';
}

/**
 * A Data table's grid as that screen drew it by itself.
 */
function calendar_grid_test_old_table($days, $placed, $open, $add)
{
	$names = calendar_grid_test_weekdays();
	$head = '';

	foreach (array_slice($days, 0, 7) as $day) {
		$head .= '<div' . ($day['weekend'] ? ' class="ws-cal-weekend"' : '') . '>' . h($names[(int) date('N', strtotime($day['date'] . ' 12:00:00'))]) . '</div>';
	}

	$cells = '';
	$drawn = false; // a day a phone draws: of the month, with a row or today
	$date_format = defined('DATE_FORMAT') ? (string) DATE_FORMAT : '';
	$time_format = defined('TIME_FORMAT') ? (string) TIME_FORMAT : '';

	foreach ($days as $day) {
		$chips = (array) ($placed['days'][$day['date']] ?? array());
		$drawn = $drawn || ($day['in_range'] && ($day['today'] || !empty($chips)));
		$label = ($names[(int) date('N', strtotime($day['date'] . ' 12:00:00'))] ?? '') . ' ' . ws_wtable_screen_date_text($day['date'], $date_format, $time_format);
		$body = '';

		foreach ($chips as $place => $chip) {
			$extra = ($place >= WS_WTABLE_CALENDAR_CHIPS);
			// The clock as the site writes it: the date's ten letters and a space dropped.
			$time = ($chip['time'] !== '') ? substr(ws_wtable_screen_date_text($day['date'] . ' ' . $chip['time'], $date_format, $time_format), 11) : '';
			$text = (($time !== '') ? $time . ' ' : '') . $chip['title'];
			$inner = '<span class="ws-cal-task-title">' . (($time !== '') ? '<span class="ws-wt-cal-time">' . h($time) . '</span> ' : '') . h($chip['title']) . '</span>';
			$class = 'ws-cal-task ws-wt-cal-chip' . ($extra ? ' ws-wt-cal-extra' : '');

			$body .= ($open !== '')
				? '<a class="' . $class . '" href="' . h($open . (int) $chip['id'] . '#ws-wt-row-form') . '" title="' . h($text) . '"' . ($extra ? ' hidden' : '') . '>' . $inner . '</a>'
				: '<span class="' . $class . '" title="' . h($text) . '"' . ($extra ? ' hidden' : '') . '>' . $inner . '</span>';
		}

		if (count($chips) > WS_WTABLE_CALENDAR_CHIPS) {
			$body .= '<button type="button" class="ws-cal-more" data-ws-wt-cal-more>'
				. h(lang(array('string' => '{var:1} more', 'vars' => count($chips) - WS_WTABLE_CALENDAR_CHIPS))) . '</button>';
		}

		$new = ($add !== '')
			? '<a class="pg-icon-button pg-icon-button-sm ws-wt-cal-add" href="' . h($add . $day['date'] . '#ws-wt-row-form') . '" data-ws-wt-date="' . h($day['date']) . '"'
				. ' title="' . h(lang('New row') . ' · ' . $label) . '" aria-label="' . h(lang('New row') . ' · ' . $label) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i></a>'
			: '';
		$classes = 'ws-cal-day' . ($day['in_range'] ? '' : ' ws-cal-out') . ($day['today'] ? ' ws-cal-today' : '') . ($day['weekend'] ? ' ws-cal-weekend' : '')
			. ((empty($chips) && !$day['today']) ? ' is-empty' : '');

		$cells .= '<div class="' . $classes . '" role="listitem" aria-label="' . h($label) . '">'
			. '<div class="ws-cal-day-top"><span class="ws-cal-num">' . (int) $day['day'] . '</span>'
			. '<span class="ws-wt-cal-day-name pg-text-meta">' . h($label) . '</span>' . $new . '</div>'
			. $body . '</div>';
	}

	return '<div class="ws-cal ws-wt-cal">'
		. '<div class="ws-cal-head" aria-hidden="true">' . $head . '</div>'
		. '<div class="ws-cal-grid" role="list">' . $cells . '</div>'
		. ($drawn ? '' : '<p class="ws-wt-cal-none pg-text-meta">' . h(lang('No row in this month.')) . '</p>') . '</div>';
}

/**
 * Months that start on each weekday, one of four weeks from Sunday (February
 * 2026) and some of six among them, with every first day of a week.
 */
function calendar_grid_test_months($check)
{
	$starts = array();
	$weeks = array();

	foreach (array('2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-08', '2026-09', '2026-12', '2028-02') as $month) {
		$starts[date('N', strtotime($month . '-01 12:00:00'))] = true;

		foreach (array(1, 0, 6) as $first_day) {
			$weeks[count(pg_list_period_whole_weeks($month, $first_day)) / 7] = true;
			$check($month, $first_day);
		}
	}

	pg_assert_same(7, count($starts), 'the months start on every weekday');
	ksort($weeks);
	pg_assert_same(array(4, 5, 6), array_keys($weeks), 'months of four, five and six weeks');
}

/**
 * Sends of a month: one on the 1st, two in one hour that clash, more than a
 * cell lists on the 12th, one on the last day.
 */
function calendar_grid_test_sends($month)
{
	$entries = array(
		array('kind' => 'mail', 'at' => strtotime($month . '-01 00:10:00'), 'title' => 'First & <b>', 'url' => 'messages_mail.php?conversation=1&a=2', 'groups' => array()),
		array('kind' => 'campaign', 'at' => strtotime($month . '-10 09:05:00'), 'title' => 'News', 'url' => 'edit_email_campaign.php?id=1', 'groups' => array(4 => 'Customers')),
		array('kind' => 'sms', 'at' => strtotime($month . '-10 09:50:00'), 'title' => 'Sale', 'url' => 'edit_sms_campaign.php?id=1', 'groups' => array(4 => 'Customers')),
		array('kind' => 'flow', 'at' => strtotime(date('Y-m-t', strtotime($month . '-01 12:00:00')) . ' 23:59:00'), 'title' => 'Last', 'url' => 'workspace_flows.php?flow=1', 'groups' => array()),
	);

	for ($i = 0; $i < PG_MESSAGES_CALENDAR_MONTH_SHOWN + 3; $i++) {
		$entries[] = array('kind' => 'flow', 'at' => strtotime($month . '-12 ' . sprintf('%02d', 8 + $i) . ':15:00'), 'title' => 'Run ' . $i, 'url' => 'workspace_flows.php?flow=2', 'groups' => array());
	}

	// As many as a cell lists: no "more".
	for ($i = 0; $i < PG_MESSAGES_CALENDAR_MONTH_SHOWN; $i++) {
		$entries[] = array('kind' => 'flow', 'at' => strtotime($month . '-13 08:15:00'), 'title' => 'Full ' . $i, 'url' => 'workspace_flows.php?flow=3', 'groups' => array());
	}

	return pg_messages_calendar_clashes($entries);
}

/**
 * Chips of a Data table's month: the same shape as the sends.
 */
function calendar_grid_test_chips($month)
{
	$chip = function ($id, $time) {
		return array('id' => $id, 'title' => 'Row "' . $id . '" <i>', 'time' => $time, 'revision' => 1);
	};
	$days = array($month . '-01' => array($chip(1, '')), $month . '-10' => array($chip(2, '09:30'), $chip(3, '')));

	for ($i = 0; $i < WS_WTABLE_CALENDAR_CHIPS + 3; $i++) {
		$days[$month . '-12'][] = $chip(10 + $i, ($i % 2) ? '14:05' : '');
	}

	for ($i = 0; $i < WS_WTABLE_CALENDAR_CHIPS; $i++) {
		$days[$month . '-13'][] = $chip(30 + $i, '');
	}

	return array('days' => $days, 'undated' => 0);
}

function test_calendar_grid_sends_month_and_week_are_drawn_as_before()
{
	calendar_grid_test_months(function ($month, $first_day) {
		foreach (array('month', 'week') as $view) {
			// Today in the month, outside it, and on a day with sends.
			foreach (array($month . '-20', '2020-01-01', $month . '-12') as $today) {
				$days = pg_messages_calendar_days($view, $month . '-12', $today, $first_day);
				$self = 'messages_sends.php?view=calendar' . (($view === 'month') ? '&cal=month' : '');

				foreach (array('sends' => calendar_grid_test_sends($month), 'none' => array()) as $name => $entries) {
					$buckets = pg_messages_calendar_bucket($entries, $days);

					pg_assert_same(
						calendar_grid_test_old_sends($view, $days, $buckets, $today, calendar_grid_test_weekdays(), $self),
						pg_messages_calendar_grid_html($view, $days, $buckets, $self),
						$name . ' ' . $view . ' ' . $month . ' from ' . $first_day . ', today ' . $today
					);
				}
			}
		}
	});
}

function test_calendar_grid_data_table_is_drawn_as_before()
{
	calendar_grid_test_months(function ($month, $first_day) {
		foreach (array($month . '-20', '2020-01-01', $month . '-12') as $today) {
			$days = ws_wtable_calendar_days($month, $today, $first_day);

			foreach (array('rows' => calendar_grid_test_chips($month), 'none' => array('days' => array(), 'undated' => 0)) as $name => $placed) {
				foreach (array('writer' => array('t.php?id=5&row=', 't.php?id=5&new='), 'reader' => array('', '')) as $who => $urls) {
					pg_assert_same(
						calendar_grid_test_old_table($days, $placed, $urls[0], $urls[1]),
						ws_wtable_calendar_grid_html($days, $placed, $urls[0], $urls[1]),
						$name . ' ' . $who . ' ' . $month . ' from ' . $first_day . ', today ' . $today
					);
				}
			}
		}
	});
}

function test_calendar_grid_days_say_what_a_cell_needs()
{
	$days = pg_calendar_grid_days('2026-02', '2026-02-10', 1);

	pg_assert_same(pg_list_period_whole_weeks('2026-02', 1), array_column($days, 'date'));
	pg_assert_same(array('date' => '2026-01-26', 'day' => 26, 'in_range' => false, 'today' => false, 'weekend' => false), $days[0]);
	pg_assert_same(array('date' => '2026-02-01', 'day' => 1, 'in_range' => true, 'today' => false, 'weekend' => true), $days[6]);
	pg_assert_true($days[15]['today']);

	$week = pg_calendar_grid_days('2026-01-31', '2026-02-10', 1);

	pg_assert_same(array(7, 7), array(count($week), count(array_filter(array_column($week, 'in_range')))), 'a week over two months: every day is in it');
}

function test_calendar_grid_one_item_may_stand_on_several_days()
{
	$event = array('title' => 'Fair');
	$html = pg_calendar_grid_html(pg_calendar_grid_days('2026-02', '2026-02-10', 1), array('2026-02-27' => array($event), '2026-02-28' => array($event), '2026-03-01' => array($event)), array(
		'class'     => 'x-cal',
		'name'      => 'x-name',
		'date_text' => function ($date) {
			return $date;
		},
		'body'      => function ($day, $items) {
			return '[' . $day['date'] . ' ' . implode(',', array_column($items, 'title')) . ']';
		},
	));

	pg_assert_same(3, substr_count($html, ' Fair]'), 'on each of its days');
	pg_assert_same(35, substr_count($html, 'role="listitem"'), 'a cell a day');
	pg_assert_same(35 - 3 - 1, substr_count($html, 'is-empty'), 'neither its days nor today are empty');
	pg_assert_contains('<span class="ws-cal-num">27</span>', $html, 'a plain number when the screen gives none');
}

function test_calendar_grid_chips_past_the_limit()
{
	$draw = function ($count) {
		return pg_calendar_grid_chips_html(($count > 0) ? range(1, $count) : array(), 2, function ($item, $extra) {
			return $extra ? '(' . $item . ')' : (string) $item;
		}, function ($rest) {
			return '+' . $rest;
		});
	};

	pg_assert_same(array('', '12', '12(3)(4)+2'), array($draw(0), $draw(2), $draw(4)));
}

function test_calendar_grid_is_drawn_in_one_place()
{
	foreach (array('includes/fn/messages_calendar.php', 'includes/workspace/wtable_calendar.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_calendar_grid_html(', $source, $file);
		pg_assert_false(strpos($source, 'class="ws-cal-head"'), 'no grid of its own in ' . $file);
	}
}
