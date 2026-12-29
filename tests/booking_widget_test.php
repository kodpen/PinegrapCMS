<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the booking widget's pure helpers (includes/fn/widgets_booking.php):
 * the staff of a service, the days of a month with a free time, the times of
 * a day over several staff members ("anyone" picks the freest), and the busy
 * ranges of Workspace calendar events.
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

function booking_widget_test_at($local)
{
	$moment = new DateTime($local, new DateTimeZone('Europe/Istanbul'));

	return $moment->getTimestamp();
}

function booking_widget_test_staff($id, $days = array(1, 2, 3, 4, 5))
{
	$hours = array();

	foreach ($days as $day) {
		$hours[(string) $day] = array(array('09:00', '12:00'));
	}

	return array('id' => $id, 'user_id' => 100 + $id, 'name' => 'Staff ' . $id, 'service_ids' => '[1,2]', 'enabled' => 1, 'hours' => $hours, 'exceptions' => array());
}

function test_booking_widget_service_ids()
{
	pg_assert_same(array(1, 2), pg_booking_service_ids('[1,"2",2,0,-3,"x"]'));
	pg_assert_same(array(), pg_booking_service_ids('not json'));
	pg_assert_same(array(4), pg_booking_service_ids(array(4)));
}

function test_booking_widget_staff_for()
{
	$staff = array(
		array('id' => 1, 'service_ids' => '[1]', 'enabled' => 1),
		array('id' => 2, 'service_ids' => '[2]', 'enabled' => 1),
		array('id' => 3, 'service_ids' => '[1,2]', 'enabled' => 0),
		array('id' => 4, 'service_ids' => '[2,1]', 'enabled' => 1),
	);

	$ids = array();
	foreach (pg_booking_staff_for($staff, 1) as $row) {
		$ids[] = $row['id'];
	}

	pg_assert_same(array(1, 4), $ids, 'a switched-off staff member is left out');

	$map = pg_booking_widget_staff_map(array(array('id' => 2)), array(array('id' => 2, 'name' => 'Ayşe', 'service_ids' => '[2]', 'enabled' => 1)));
	pg_assert_same(array('2' => array(array('id' => 2, 'name' => 'Ayşe'))), $map);
}

function test_booking_widget_month()
{
	pg_assert_true(pg_booking_month_valid('2026-11'));
	pg_assert_false(pg_booking_month_valid('2026-13'));
	pg_assert_false(pg_booking_month_valid('2026-1'));
	pg_assert_false(pg_booking_month_valid(array('2026-11')));
	pg_assert_same(28, count(pg_booking_month_dates('2026-02')));
	pg_assert_same('2026-02-28', pg_booking_month_dates('2026-02')[27]);
	pg_assert_same(array(), pg_booking_month_dates('x'));
}

function test_booking_widget_month_days()
{
	$service = array('length_minutes' => 60, 'buffer_before' => 0, 'buffer_after' => 0);
	$policy = array('zone' => 'Europe/Istanbul', 'lead_minutes' => 60, 'horizon_days' => 10);
	$now = booking_widget_test_at('2026-11-03 10:30');

	// Monday to Friday, 09:00-12:00; at 10:30 with an hour's lead the
	// earliest start is 11:30, so today has nothing left.
	$days = pg_booking_month_days($service, array(booking_widget_test_staff(1)), '2026-11', array(), $now, $policy);

	pg_assert_same('2026-11-04', $days[0], 'today has no time left after the lead time');
	pg_assert_false(in_array('2026-11-07', $days, true), 'no hours on Saturday');
	pg_assert_same('2026-11-13', end($days), 'the horizon ends the month early');

	// A day fully busy for the only staff member is not offered.
	$busy = array(1 => array(array(booking_widget_test_at('2026-11-04 09:00'), booking_widget_test_at('2026-11-04 12:00'))));
	$days = pg_booking_month_days($service, array(booking_widget_test_staff(1)), '2026-11', $busy, $now, $policy);
	pg_assert_same('2026-11-05', $days[0]);

	// Another staff member free that day brings it back.
	$days = pg_booking_month_days($service, array(booking_widget_test_staff(1), booking_widget_test_staff(2)), '2026-11', $busy, $now, $policy);
	pg_assert_same('2026-11-04', $days[0]);

	pg_assert_same(array(), pg_booking_month_days($service, array(booking_widget_test_staff(1)), '2026-10', array(), $now, $policy), 'a past month');
}

function test_booking_widget_day_times_freest()
{
	$service = array('length_minutes' => 60, 'buffer_before' => 0, 'buffer_after' => 0);
	$policy = array('zone' => 'Europe/Istanbul');
	$now = booking_widget_test_at('2026-11-01 08:00');

	// Staff 1 has 10:00 taken; staff 2 is free all morning.
	$busy = array(1 => array(array(booking_widget_test_at('2026-11-04 10:00'), booking_widget_test_at('2026-11-04 11:00'))));
	$times = pg_booking_day_times($service, array(booking_widget_test_staff(1), booking_widget_test_staff(2)), '2026-11-04', $busy, $now, $policy);

	pg_assert_same(3, count($times), 'each start once');
	pg_assert_same(booking_widget_test_at('2026-11-04 09:00'), $times[0]['start']);
	pg_assert_same(2, $times[0]['staff_id'], 'the freer staff member takes a shared start');
	pg_assert_same(2, $times[1]['staff_id'], 'only staff 2 is free at 10:00');

	// Equal load: the lowest id.
	$times = pg_booking_day_times($service, array(booking_widget_test_staff(3), booking_widget_test_staff(2)), '2026-11-04', array(), $now, $policy);
	pg_assert_same(2, $times[0]['staff_id']);

	pg_assert_same(array(), pg_booking_day_times($service, array(booking_widget_test_staff(1)), '2026-11-07', array(), $now, $policy), 'a day off');
}

function test_booking_widget_ws_busy()
{
	$staff = array(array('id' => 1, 'user_id' => 10), array('id' => 2, 'user_id' => 20));
	$events = array(
		array('scope' => 'people', 'department_id' => 0, 'people' => array(10), 'starts_at' => 100, 'ends_at' => 200, 'all_day' => 0),
		array('scope' => 'department', 'department_id' => 7, 'people' => array(), 'starts_at' => 300, 'ends_at' => 399, 'all_day' => 1),
		array('scope' => 'company', 'department_id' => 0, 'people' => array(), 'starts_at' => 500, 'ends_at' => 600, 'all_day' => 0),
	);

	pg_assert_same(
		array(1 => array(array(100, 200), array(500, 600)), 2 => array(array(300, 400), array(500, 600))),
		pg_booking_ws_busy($events, $staff, array(20 => array(7))),
		'named people, the department and the company; an all-day event ends a second later');
}

// A holiday read from a calendar and left out under Workspace settings
// ("Do not count", ws_events.skipped) is a working day: it takes no time,
// as the Workspace calendar itself no longer shows it as a day off.
function test_booking_widget_ws_busy_leaves_out_skipped_days()
{
	$staff = array(array('id' => 1, 'user_id' => 10));
	$events = array(
		array('scope' => 'company', 'department_id' => 0, 'people' => array(), 'starts_at' => 100, 'ends_at' => 199, 'all_day' => 1, 'skipped' => 1),
		array('scope' => 'company', 'department_id' => 0, 'people' => array(), 'starts_at' => 500, 'ends_at' => 600, 'all_day' => 0, 'skipped' => '0'),
	);

	pg_assert_same(array(1 => array(array(500, 600))), pg_booking_ws_busy($events, $staff, array()), 'a day left out takes no time');

	// The reader asks for the flag, so the pure part sees it.
	$reflection = new ReflectionFunction('pg_booking_busy_between');
	$source = implode('', array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains("pg_schema_has('ws_events', 'skipped')", $source, 'the widget reads ws_events.skipped where it exists');
}

// A Workspace holiday marked "Every year" (ws_events.yearly) is a day off in
// every later year too, as the Workspace calendar shows it: its copies fall
// on the same day and time of the asked years; 29 February on the 28th.
function test_booking_widget_ws_yearly_events()
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$at = function ($local) use ($zone) {
		return (new DateTime($local, $zone))->getTimestamp();
	};
	$new_year = array('id' => 4, 'scope' => 'company', 'yearly' => 1, 'all_day' => 1,
		'starts_at' => $at('2024-01-01 00:00:00'), 'ends_at' => $at('2024-01-01 23:59:59'));
	$leap = array('id' => 5, 'scope' => 'company', 'yearly' => '1', 'all_day' => 1,
		'starts_at' => $at('2024-02-29 00:00:00'), 'ends_at' => $at('2024-02-29 23:59:59'));
	$once = array('id' => 6, 'scope' => 'company', 'yearly' => 0, 'all_day' => 1,
		'starts_at' => $at('2024-01-01 00:00:00'), 'ends_at' => $at('2024-01-01 23:59:59'));

	$copies = pg_booking_ws_yearly(array($new_year, $leap, $once), $at('2025-12-31 00:00:00'), $at('2026-01-03 00:00:00'), $zone);
	pg_assert_same(1, count($copies), 'one copy: the yearly day inside the range');
	pg_assert_same(array(4, $at('2026-01-01 00:00:00'), $at('2026-01-01 23:59:59')),
		array($copies[0]['id'], $copies[0]['starts_at'], $copies[0]['ends_at']), 'New Year in 2026');

	$copies = pg_booking_ws_yearly(array($leap), $at('2026-02-27 00:00:00'), $at('2026-03-02 00:00:00'), $zone);
	pg_assert_same(array($at('2026-02-28 00:00:00'), $at('2026-02-28 23:59:59')),
		array($copies[0]['starts_at'], $copies[0]['ends_at']), '29 February on the 28th');

	pg_assert_same(array(), pg_booking_ws_yearly(array($new_year), $at('2024-01-01 00:00:00'), $at('2024-01-02 00:00:00'), $zone), 'its own year is the row itself');

	// The reader asks for the yearly rows, so the busy times hold them.
	$reflection = new ReflectionFunction('pg_booking_busy_between');
	$source = implode('', array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	pg_assert_contains('pg_booking_ws_yearly(', $source, 'the busy times hold the yearly days');
}

// One function of pg_booking.js by its name, up to its closing brace at the
// IIFE's indent; '' when it is not there.
function booking_widget_test_js_fn($js, $name)
{
	$start = strpos($js, '    function ' . $name . '(');
	$end = ($start === false) ? false : strpos($js, "\n    }\n", $start);

	return (($start === false) || ($end === false)) ? '' : substr($js, $start, $end - $start + 6);
}

// The calendar opens on the site's today, not the visitor's: the free days
// are the site's, so a visitor east of it near midnight saw the next month
// with the site's today barred, and one west of it the month before.
function test_booking_widget_calendar_today_is_the_sites()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');
	$fn = booking_widget_test_js_fn($js, 'zoneToday');

	if (!pg_assert_true($fn !== '', 'pg_booking.js has zoneToday()')) {
		return;
	}

	pg_assert_contains('today = zoneToday(this.s.zone, new Date())', $js, 'the calendar asks for the site\'s today');
	pg_assert_contains('dateMin: today,', $js, 'the first pickable day is the site\'s today');

	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	// 2026-11-30 22:30 UTC: 1 December in Istanbul, 30 November in New York.
	$file = tempnam(sys_get_temp_dir(), 'pgbooktoday');
	file_put_contents($file, booking_widget_test_js_fn($js, 'pad') . "\n" . $fn . "\n"
		. 'var at = new Date(Date.UTC(2026, 10, 30, 22, 30));' . "\n"
		. 'console.log(JSON.stringify([zoneToday("Europe/Istanbul", at), zoneToday("America/New_York", at), zoneToday("No/Such_Zone", at)]));' . "\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	pg_assert_same('2026-12-01', $res[0] ?? null, 'east of UTC: already the next day');
	pg_assert_same('2026-11-30', $res[1] ?? null, 'west of UTC: still the day before');
	pg_assert_same(1, preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($res[2] ?? '')), 'an unknown zone falls back to the visitor\'s date');
}

function test_booking_widget_render()
{
	$node = function ($tag, $props, $children = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
	};
	$tree = json_encode(array('type' => 'root', 'props' => array(), 'children' => array(
		$node('div', array('_bindings' => array('section' => 'booking_step_service')), array(
			array('type' => 'loop_area', 'props' => array(), 'children' => array(
				$node('button', array('text' => 'x', '_bindings' => array('action' => 'booking_service', 'text' => '__service_name'),
					'_attrs' => array(array('name' => 'type', 'value' => 'submit')))),
			)),
		)),
		$node('div', array('_bindings' => array('section' => 'booking_times'))),
		$node('div', array('_bindings' => array('section' => 'not_ours'))),
		$node('p', array('text' => 'none', '_bindings' => array('eo_visible_if' => 'no_services'))),
	)));
	$services = array(array('id' => 3, 'name' => '<b>Cut</b>', 'description' => '', 'length_minutes' => 45, 'price' => 0));
	$staff = array(array('id' => 9, 'user_id' => 1, 'name' => 'Ayşe', 'service_ids' => '[3]', 'enabled' => 1));

	$html = _render_system_widget_booking($tree, 41, array(), 'preview', array($services, $staff));

	pg_assert_contains('data-pg-booking-part="step_service"', $html);
	pg_assert_contains('data-pg-booking-part="times"', $html);
	pg_assert_false(strpos($html, 'not_ours') !== false, 'only the widget\'s own parts are marked');
	pg_assert_contains('data-pg-booking-action="service"', $html);
	pg_assert_contains('data-pg-booking-service="3"', $html, 'the row\'s service id');
	pg_assert_contains('type="button"', $html, 'a service button never submits');
	pg_assert_false(strpos($html, 'type="submit"') !== false, 'the stored type is replaced');
	pg_assert_contains('&lt;b&gt;Cut&lt;/b&gt;', $html, 'the name is escaped');
	pg_assert_false(strpos($html, '>none<') !== false, 'the empty note is gone with services');
	pg_assert_true(preg_match('/^<div data-pg-booking="([^"]+)">/', $html, $m) === 1, 'the settings wrap the widget');
	$settings = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
	pg_assert_same(array('3' => array(array('id' => 9, 'name' => 'Ayşe'))), $settings['staff']);
	pg_assert_contains('/booking_slots.php', $settings['url']);

	$empty = _render_system_widget_booking($tree, 42, array(), 'preview', array(array(), array()));
	pg_assert_contains('>none<', $empty, 'no service: the note');
	pg_assert_false(strpos($empty, 'data-pg-booking=') !== false, 'no settings, so no script');
}

function test_booking_widget_inject()
{
	$page = '<html><body><div data-pg-booking="{}"></div></body></html>';
	$out = pg_booking_widget_inject($page, '/s/pg_booking.js');
	pg_assert_contains('<script src="/s/pg_booking.js" defer></script>' . "\n" . '</body>', $out);
	pg_assert_same($out, pg_booking_widget_inject($out, '/s/pg_booking.js'), 'once');
	pg_assert_same('<p>x</p>', pg_booking_widget_inject('<p>x</p>', '/s/pg_booking.js'), 'no widget, nothing');
	pg_assert_same(1, preg_match(pg_site_datetime_pattern(), $page), 'the widget brings the date control');
	pg_assert_same(0, preg_match(pg_site_datetime_pattern(), '<div data-pg-booking-part="x">'), 'a part does not');
}

function test_booking_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['booking']), 'panel label');
	pg_assert_contains('_render_system_widget_booking(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php'));
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'booking',", $js, 'in SW_TYPES');
	pg_assert_contains("case 'booking': {", $js, 'has a starter tree');
	pg_assert_contains('booking:           SW_BOOKING_TOKEN_GROUPS', $js, 'has a token palette');

	foreach (pg_booking_widget_parts() as $part) {
		pg_assert_contains("'" . $part . "'", $js, 'the editor offers part ' . $part);
	}
}

function test_booking_widget_details_clean()
{
	$good = pg_booking_widget_details_clean(array('name' => "  Ada \n Lovelace ", 'email' => ' ada@example.com ', 'phone' => '+90 (532) 111-22-33', 'notes' => "First visit\r\nPlease call", 'consent' => true));
	pg_assert_same(array(), $good['errors'], 'a full form passes');
	pg_assert_same('Ada Lovelace', $good['values']['name'], 'spaces folded');
	pg_assert_same('ada@example.com', $good['values']['email']);
	pg_assert_same('+90 (532) 111-22-33', $good['values']['phone']);
	pg_assert_same("First visit\nPlease call", $good['values']['notes'], 'line ends kept as \n');

	$empty = pg_booking_widget_details_clean(array());
	pg_assert_same(array('name', 'email'), array_keys($empty['errors']), 'name and e-mail are needed; no consent box sent, none asked');

	$bad = pg_booking_widget_details_clean(array('name' => 'A', 'email' => 'not-mail', 'phone' => 'call me', 'consent' => false));
	pg_assert_same(array('email', 'phone', 'consent'), array_keys($bad['errors']), 'bad e-mail, phone with letters, consent box left empty');

	$long = pg_booking_widget_details_clean(array('name' => str_repeat('a', 150), 'email' => 'a@b.co', 'notes' => str_repeat('n', 3000), 'consent' => 'yes'));
	pg_assert_same(100, mb_strlen($long['values']['name']), 'name cut to its column');
	pg_assert_same(1000, mb_strlen($long['values']['notes']), 'notes bounded');
	pg_assert_true(isset($long['errors']['consent']), 'only a true consent counts');

	$less = pg_booking_widget_details_clean(array('name' => 'Bob <3 Li', 'email' => 'a@b.co', 'notes' => "Children <12 come too,\r\n<b>we</b> are 3 <<i>i>people"));
	pg_assert_same('Bob <3 Li', $less['values']['name'], 'a "<" that opens no tag is text');
	pg_assert_same("Children <12 come too,\nwe are 3 people", $less['values']['notes'], 'nothing after it is lost, tags still go');

	$arrays = pg_booking_widget_details_clean(array('name' => array('x'), 'email' => array('a@b.co')));
	pg_assert_same(array('name', 'email'), array_keys($arrays['errors']), 'a list is no value');
}

function test_booking_widget_render_details()
{
	$node = function ($tag, $props, $children = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
	};
	$tree = json_encode(array('type' => 'root', 'props' => array(), 'children' => array(
		$node('form', array('_bindings' => array('section' => 'booking_form')), array(
			$node('span', array('_bindings' => array('eo_visible_if' => 'has_privacy_page')), array(
				$node('a', array('text' => 'Privacy', 'href' => '#', '_bindings' => array('href' => '__privacy_url'))),
			)),
		)),
		$node('div', array('_bindings' => array('section' => 'booking_step_done')), array(
			$node('p', array('_bindings' => array('section' => 'booking_done'))),
		)),
	)));
	$services = array(array('id' => 3, 'name' => 'Cut', 'description' => '', 'length_minutes' => 45, 'price' => 0));
	$staff = array(array('id' => 9, 'user_id' => 1, 'name' => 'Ayşe', 'service_ids' => '[3]', 'enabled' => 1));

	$html = _render_system_widget_booking($tree, 43, array(), 'preview', array($services, $staff, '/privacy-policy'));
	pg_assert_contains('data-pg-booking-part="form"', $html);
	pg_assert_contains('data-pg-booking-part="step_done"', $html);
	pg_assert_contains('data-pg-booking-part="done"', $html);
	pg_assert_contains('href="/privacy-policy"', $html, 'the consent box links the privacy notice');

	$none = _render_system_widget_booking($tree, 44, array(), 'preview', array($services, $staff, ''));
	pg_assert_false(strpos($none, 'Privacy') !== false, 'no privacy page: no dead link');
}

function test_booking_widget_done_text()
{
	pg_assert_same('See you soon.', pg_booking_widget_done_text('confirmed', array('done' => 'See you soon.')), 'the site\'s own words');
	pg_assert_true(pg_booking_widget_done_text('confirmed', array()) !== pg_booking_widget_done_text('requested', array()), 'a request waits, a booking is made');
}

// The closing words speak of an e-mail only when one was made: by the
// booking's own campaign, or, without its id, by a profile that would make it.
function test_booking_widget_done_text_tells_of_a_made_mail_only()
{
	$code = '<?php define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function lang($text) { return $text; }'
		. 'function pg_schema_has($table) { return true; }'
		. 'function db_value($sql) { $GLOBALS["sql"][] = $sql; return $GLOBALS["found"]; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/widgets_booking.php";'
		. '$out = array();'
		. 'foreach (array(false, "7") as $found) {'
		. '  foreach (array(0, 5) as $id) { $out[] = pg_booking_widget_done_text("confirmed", array(), $id); }'
		. '}'
		. '$out[] = pg_booking_widget_done_text("confirmed", array("done" => "See you soon."), 5);'
		. 'echo json_encode(array($out, $sql));';
	$file = tempnam(sys_get_temp_dir(), 'pgbk');
	file_put_contents($file, $code);
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	$plain = 'Your appointment is booked.';
	$mailed = 'Your appointment is booked. We have sent the details to your e-mail address.';

	pg_assert_same(array($plain, $plain, $mailed, $mailed, 'See you soon.'), $answer[0] ?? null);
	pg_assert_contains('email_campaign_profiles', $answer[1][0] ?? '');
	pg_assert_contains("enabled = '1'", $answer[1][0] ?? '', 'a switched-off profile makes no mail');
	pg_assert_contains("action_item_id = '5'", $answer[1][1] ?? '', 'the mail of this booking');
	pg_assert_contains("schedule_length = '0' AND schedule_time = '00:00:00' AND purpose = 'transactional'", $answer[1][0] ?? '', 'one that waits or leaves customers out promises nothing');
	pg_assert_contains('start_time <= ', $answer[1][1] ?? '', 'a mail that goes out later was not sent');
	pg_assert_same(4, count($answer[1] ?? array()), 'the site\'s own words ask nothing');
}

// Opening the page draws the first step without taking the focus: the
// heading took it on load, so the page scrolled down to the widget and a
// keyboard user skipped the header. A step reached by a press still gets
// the focus on its heading.
function test_booking_widget_start_keeps_focus()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');
	$start = strpos($js, 'Widget.prototype.start = function');
	$body = ($start === false) ? '' : substr($js, $start, strpos($js, "\n    };\n", $start) - $start);

	pg_assert_contains("this.show('step_service', false);", $body, 'start() draws the first step without focus');
	pg_assert_contains('Widget.prototype.show = function (step, focus, still)', $js, 'show() takes the focus flag');
	pg_assert_contains('if (heading && focus !== false)', $js, 'the heading is focused unless told not to');
}

// The time kept, the time booked and the time being paid for name the site's
// zone: the visitor may read them in another one.
function test_booking_widget_kept_and_booked_time_name_the_zone()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');

	pg_assert_contains('when: self.whenText(day, answer.hold.label)', $js, 'the time kept');
	pg_assert_same(2, substr_count($js, 'self.whenText(answer.when.day, answer.when.label)'), 'over an open payment and after it');
	pg_assert_same(0, substr_count($js, 'self.dayLabel(day) + '), 'no line joins a day and a time by itself');

	$start = strpos($js, 'Widget.prototype.whenText = ');
	$end = ($start === false) ? false : strpos($js, "\n    };\n", $start);

	if (!pg_assert_true($end !== false, 'pg_booking.js has whenText()') || !function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbookwhen');
	file_put_contents($file, "function Widget() {}\n" . substr($js, $start, $end - $start + 7)
		. 'Widget.prototype.dayLabel = function (day) { return "<" + day + ">"; };' . "\n"
		. 'var w = new Widget(); w.s = { zone: "Europe/Istanbul" }; var a = w.whenText("2027-03-14", "09:00");' . "\n"
		. 'w.s = {}; console.log(JSON.stringify([a, w.whenText("2027-03-14", "09:00")]));' . "\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(array('<2027-03-14> 09:00 (Europe/Istanbul)', '<2027-03-14> 09:00'), json_decode(implode("\n", $out), true));
}

// A question's own mark ends it: "How long? 4 days", not "How long?: 4 days".
function test_booking_widget_answer_lines_after_a_question_mark()
{
	$lines = pg_booking_widget_answer_lines(array(
		array('label' => 'How many days?', 'value' => '4'),
		array('label' => 'Allergies', 'value' => 'none'),
		array('label' => 'Medicines:', 'value' => 'none'),
		array('label' => '', 'value' => 'yes'),
	));

	pg_assert_same(array('How many days? 4', 'Allergies: none', 'Medicines: none', 'yes'), $lines);
}
