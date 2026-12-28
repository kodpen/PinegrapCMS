<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the month calendar only some days of which can be picked
 * (month() of assets/js/pg_datetime.js), which the booking widget draws: its
 * arrows lead to the other months, whose free days are read once shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/pg_datetime_theme_test.php');

// The options month() gives the calendar library, null without Node.
function _test_booking_calendar_options()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$harness = pg_datetime_theme_test_harness();
	$harness = substr($harness, 0, (int) strpos($harness, 'var out = {}'));
	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_datetime.js') . ', "utf8");' . "\n"
		. $harness . '
var mount = doc.body.appendChild(new El(doc, "div"));
var shown = win.pgDateTime.month(mount, { month: "2026-12", days: ["2026-12-24", "2026-12-31"], dateMin: "2026-12-24" });
var o = shown.calendar.opts;
var given = [];
shown.calendar.context = { selectedYear: 2026, selectedMonth: 11, selectedDates: ["2026-12-24"] };
shown.calendar.set = function (set) { given.push(set.selectedDates); };
shown.days(["2026-12-24", "2026-12-30"]);
shown.days(["2026-12-30"]);
console.log(JSON.stringify({ kept: given, disabled: o.displayDisabledDates === true, all: o.disableAllDates, days: o.enableDates, min: o.dateMin, max: o.dateMax || "" }));';
	$file = tempnam(sys_get_temp_dir(), 'pgbkmonth');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$json = json_decode(implode("\n", $out), true);

	return is_array($json) ? $json : array('error' => implode("\n", $out));
}

function test_booking_calendar_leaves_the_month_of_its_free_days()
{
	$options = _test_booking_calendar_options();

	if ($options === null) {
		return;
	}

	// A picked day stays picked while it is among the new free days.
	pg_assert_same(array('kept' => array(array('2026-12-24'), array()), 'disabled' => true, 'all' => true, 'days' => array('2026-12-24', '2026-12-31'), 'min' => '2026-12-24', 'max' => ''), $options);
}

// The library's own rule behind the option: without it the first and last
// day that can be picked are the calendar's ends, and the arrows are hidden.
function test_booking_calendar_library_still_bounds_by_the_option()
{
	$library = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/vanilla-calendar-pro/index.js');

	pg_assert_contains('"dateMax",e.displayDisabledDates?', $library);
}
