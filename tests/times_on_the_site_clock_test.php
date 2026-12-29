<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a time of day a person reads follows the site's Time Format:
 * the same calls on a 12-hour English site and a 24-hour Turkish one, whose
 * texts stay as they were; the values an API answer and a time field keep;
 * the browser's twin (window.PGWsDates.clock()); and a guard that fails on a
 * new fixed time pattern. The Node part is skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What each place writes on a site of this language, date order and clock.
function times_on_the_site_clock_texts($language, $date_format, $time_format)
{
	return pg_test_php_run('
define("PG_TEST_RUNNER", true);
define("SOFTWARE_LANGUAGE", ' . var_export($language, true) . ');
define("DATE_FORMAT", ' . var_export($date_format, true) . ');
define("TIME_FORMAT", ' . var_export($time_format, true) . ');
foreach (array("URL_SCHEME" => "https://", "HOSTNAME_SETTING" => "site.test", "PATH" => "/", "SOFTWARE_DIRECTORY" => "pinegrap", "OUTPUT_PATH" => "/") as $name => $value) {
	define($name, $value);
}
define("OUTPUT_SOFTWARE_DIRECTORY", "pinegrap");
define("PG_API_PANEL", true);
date_default_timezone_set("Europe/Istanbul");
require $pg_dir . "/functions.php";
class db { public static $con = null; }
require $pg_dir . "/includes/workspace/bootstrap.php";
require_once $pg_dir . "/includes/workspace/calendar.php";
require_once $pg_dir . "/includes/fn/volunteer_board.php";
require_once $pg_dir . "/includes/fn/messages_calendar.php";
foreach (array("a11y", "widgets_accessibility", "general_settings_fold", "commerce_settings_fold", "accounting_settings_fold") as $file) {
	require_once $pg_dir . "/includes/fn/" . $file . ".php";
}
function api_time($unix) { return ((int) $unix > 0) ? gmdate("Y-m-d\TH:i:s\Z", (int) $unix) : null; }
foreach (array("assistant_talk_side", "api_threads", "personal_plan_mail", "person_card") as $file) {
	require_once $pg_dir . "/includes/workspace/" . $file . ".php";
}
$at = strtotime("2026-12-24 16:05:00");
$shift = array("start" => "2026-12-24 16:05:00", "end" => "2026-12-24 18:00:00", "place" => "Hall");
$invitation = array("summary" => "Visit", "start" => $at, "end" => $at + 6900, "all_day" => false);
echo json_encode(array(
	"shift"      => pg_volunteer_shift_clock($shift),
	"status"     => pg_person_status_until_words($at, $at - 3600, "Europe/Istanbul"),
	"status_end" => pg_person_status_until_words(strtotime("2026-12-25 00:00:00"), $at, "Europe/Istanbul"),
	"send"       => (int) (strpos(pg_messages_calendar_chip_html(array("kind" => "campaign", "at" => $at, "title" => "News", "url" => "x"), true), ">" . pg_form_output_time("16:05") . "<") !== false),
	"notices"    => pg_accounting_fold_notices(3, "daily", 9, null)["line"],
	"measured"   => pg_a11y_measured_note(pg_a11y_measured_source($at)),
	"request"    => ws_agent_request_label("queued", "@pia", "", $at, $at - 60)["label"],
	"passed"     => ws_assist_passed_text("Pia", "Ada", $at),
	"talk"       => ws_talk_side_time($at, $at + 60),
	"question"   => ws_agent_question_away_time($at, $at - 3600, "Europe/Istanbul"),
	"invitation" => ws_mail_invitation_when($invitation, "2026"),
	"change"     => ws_change_show("task", "due_time", "16:05"),
	"event"      => pg_sw_event_date_samples(),
	"order"      => array_map(function ($choice) use ($pg_dir, $at) {
		// The order view widget\'s own lines: its format, chosen or the site\'s.
		$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . "/includes/fn/widgets.php"));
		$from = strpos($source, "    \$date_format     = (\$date_format_choice");
		$to = strpos($source, "\n", strpos($source, "    \$datetime_format = ", $from));
		$date_format_choice = $choice;
		eval(substr($source, $from, $to - $from));
		return date($datetime_format, $at) . "|" . date($time_format, $at);
	}, array("d.m.Y", "Y-m-d", "")),
	// Values: an API answer, a sort key, a note version read back.
	"card"       => ws_person_card_clock("Europe/Istanbul", "Europe/Istanbul", $at)["time"],
	"until"      => ws_calendar_until(array("starts_at" => $at, "ends_at" => $at + 600, "all_day" => 0), $at + 90000),
	"version"    => ws_api_note_version_time(date("d.m.Y " . pg_time_format_code(), $at)) == api_time($at),
), JSON_UNESCAPED_UNICODE);');
}

function test_times_on_the_site_clock_twelve_hours_in_english()
{
	$texts = times_on_the_site_clock_texts('en', 'month_day', 'twelve_hours');

	if ($texts === null) {
		return;
	}

	pg_assert_same(array(
		'shift'      => '4:05 PM–6:00 PM',
		'status'     => 'until 4:05 PM today',
		'status_end' => 'until the end of today',
		'send'       => 1,
		'notices'    => 'Overdue after 3 days, daily at 9:00 AM',
		'measured'   => 'Measured in the editor, 2026-12-24 4:05 PM',
		'request'    => 'Waiting: @pia could not be reached. Next try: 4:05 PM.',
		'passed'     => 'The job passed from Pia to Ada at 4:05 PM.',
		'talk'       => '4:05 PM',
		'question'   => '4:05 PM',
		'invitation' => 'Thu 12/24 · 4:05 PM–6:00 PM',
		'change'     => '4:05 PM',
		'event'      => array(
			'__event_date'       => 'September 23, 2026',
			'__event_time'       => '10:00 AM',
			'__event_start_time' => '10:00 AM',
			'__event_end_time'   => '12:00 PM',
			'__event_time_range' => '10:00 AM – 12:00 PM',
			'__event_date_range' => 'Wednesday, September 23, 2026, 10:00 AM – 12:00 PM',
			'__event_start_date' => 'Wednesday, September 23, 2026',
			'__event_end_date'   => 'Wednesday, September 23, 2026',
		),
		'order'      => array('24.12.2026 4:05 PM| 4:05 PM', '2026-12-24 4:05 PM| 4:05 PM', '12/24/2026 4:05 PM| 4:05 PM'),
		'card'       => '16:05',
		'until'      => '16:15',
		'version'    => true,
	), $texts);
}

// To the character what a Turkish site read before.
function test_times_on_the_site_clock_twenty_four_hours_in_turkish()
{
	$texts = times_on_the_site_clock_texts('tr', 'day_month', 'twenty_four_hours');

	if ($texts === null) {
		return;
	}

	pg_assert_same(array(
		'shift'      => '16:05–18:00',
		'status'     => 'bugün 16:05 saatine kadar',
		'status_end' => 'bugünün sonuna kadar',
		'send'       => 1,
		'notices'    => '3 gün gecikince, her gün 09:00',
		'measured'   => 'Düzenleyicide ölçüldü, 2026-12-24 16:05',
		'request'    => 'Bekliyor: @pia ulaşılamadı. Sonraki deneme: 16:05.',
		'passed'     => 'İş saat 16:05 itibarıyla Pia asistanından Ada asistanına geçti.',
		'talk'       => '16:05',
		'question'   => '16:05',
		'invitation' => 'Per 24.12 · 16:05–18:00',
		'change'     => '16:05',
		'event'      => array(
			'__event_date'       => '23 Eylül 2026',
			'__event_time'       => '10:00',
			'__event_start_time' => '10:00',
			'__event_end_time'   => '12:00',
			'__event_time_range' => '10:00 – 12:00',
			'__event_date_range' => '23 Eylül 2026 Çarşamba, 10:00 – 12:00',
			'__event_start_date' => '23 Eylül 2026 Çarşamba',
			'__event_end_date'   => '23 Eylül 2026 Çarşamba',
		),
		'order'      => array('24.12.2026 16:05| 16:05', '2026-12-24 16:05| 16:05', '24.12.2026 16:05| 16:05'),
		'card'       => '16:05',
		'until'      => '16:15',
		'version'    => true,
	), $texts);
}

// window.PGWsDates.clock(): the server's "HH:MM" as the site writes it.
function test_times_on_the_site_clock_in_the_browser()
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgclock');
	file_put_contents($file, 'var window = { pgSiteDates: {} };' . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_dates.js') . '
console.log(JSON.stringify(["HH:mm", "h:mm TT"].map(function (format) {
	window.pgSiteDates.timeFormat = format;
	return ["16:05", "00:00", "12:30", "24:00", "", null, undefined].map(window.PGWsDates.clock)
		.concat(window.PGWsDates.text(Date.UTC(2026, 11, 24, 0, 5) / 1000, "time", "UTC"));
})));');
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	pg_assert_same(array(
		array('16:05', '00:00', '12:30', '24:00', '', '', '', '00:05'),
		array('4:05 PM', '12:00 AM', '12:30 PM', '12:00 AM', '', '', '', '12:05 AM'),
	), json_decode(implode("\n", $lines), true), implode("\n", $lines));
}

// A pattern that fixes the clock ('H:i', 'g:i A') is a value or is told to a
// program; each file that holds one is named with the most it may hold. A
// time a person reads is pg_short_time_text($at, 'time'), of a stored clock
// pg_form_output_time().
function test_times_on_the_site_clock_no_new_fixed_pattern()
{
	$known = array(
		// The site's clock itself, or a pattern chosen by it.
		'generate_layout_content.php' => 1,
		'get_form_item_view.php' => 1,
		'get_form_list_view.php' => 1,
		'includes/fn/calendar.php' => 4,
		'includes/fn/calendar_event_notice.php' => 2,
		'includes/fn/content.php' => 1,
		'includes/fn/core.php' => 9,
		'includes/fn/event_tickets_page.php' => 4,
		'includes/fn/legal_documents.php' => 2,
		'includes/fn/returns.php' => 2,
		'includes/fn/signature.php' => 1,
		'includes/fn/widgets_booking.php' => 1,
		'includes/forms/email_campaign_profile_form.php' => 1,
		'includes/templates/product_form.php' => 1,
		'includes/workspace/assist_record.php' => 1,
		'includes/workspace/mail_remind.php' => 2,
		'includes/workspace/steps.php' => 2,
		'includes/workspace/wtable_screen.php' => 4,
		'includes/workspace/commands.php' => 4,
		'includes/fn/widgets.php' => 2,
		'includes/fn/widget_helpers.php' => 1,
		'includes/fn/maintenance_mode.php' => 2,
		// A default no caller leaves: the callers hand the site's clock over.
		'includes/fn/booking_messages.php' => 1,
		'includes/fn/commerce_settings_fold.php' => 1,
		'includes/fn/maintenance_settings_fold.php' => 4,
		// A value: a time field, a comparison, a key, a sort order.
		'add_comment.php' => 1,
		'includes/forms/comment_form.php' => 1,
		'includes/fn/booking_agenda.php' => 3,
		'includes/fn/mail.php' => 1,
		'includes/fn/person_status.php' => 1,
		'includes/fn/user_hand_over.php' => 2,
		'includes/fn/visitor_partitions.php' => 2,
		'includes/fn/widgets_catalog.php' => 1,
		'shipping.php' => 1,
		'includes/fn/data_site.php' => 1,
		'includes/workspace/actions.php' => 2,
		'includes/workspace/answer_fields.php' => 2,
		'includes/workspace/calendar.php' => 3,
		'includes/workspace/calendar_feed.php' => 2,
		'includes/workspace/calendar_sync.php' => 2,
		'includes/workspace/change_booking_move.php' => 1,
		'includes/workspace/flow_no_order.php' => 1,
		'includes/workspace/flow_records.php' => 1,
		'includes/workspace/flow_record_get.php' => 1,
		'includes/workspace/flow_values.php' => 5,
		'includes/workspace/home.php' => 1,
		'includes/workspace/interact.php' => 1,
		'includes/workspace/mail_later.php' => 2,
		'includes/workspace/my_calendar.php' => 1,
		'includes/workspace/personal_ical.php' => 1,
		'includes/workspace/personal_plans.php' => 3,
		'includes/workspace/personal_plan_mail.php' => 2,
		'includes/workspace/person_card.php' => 1,
		'includes/workspace/schedule.php' => 4,
		'includes/workspace/scheduled_messages.php' => 1,
		'includes/workspace/timeline.php' => 1,
		// An API answer.
		'includes/workspace/api_day.php' => 4,
		'includes/workspace/api_personal_plans.php' => 2,
		'includes/workspace/api_threads.php' => 2,
		// A file that is read or written.
		'edit_orders.php' => 2,
		'excel_reader2.php' => 3,
		'includes/fn/feedback_report.php' => 1,
		'includes/erp/accountant.php' => 1,
		'includes/erp/bank_import.php' => 1,
		'includes/fn/office.php' => 1,
		'includes/fn/privacy_export.php' => 1,
		'includes/import/write_record.php' => 3,
		'includes/workspace/board_import_trello.php' => 2,
		'includes/workspace/channel_export.php' => 3,
		'includes/workspace/personal_plan_contact.php' => 1,
		// Told to a model.
		'includes/workspace/agent_wait.php' => 1,
		'includes/workspace/forward_told.php' => 1,
		'includes/workspace/ai.php' => 4,
		'includes/workspace/ai_agenda_kinds.php' => 2,
		'includes/workspace/ai_design_kinds.php' => 1,
		'includes/workspace/ai_plan_kinds.php' => 3,
		'includes/workspace/ai_post_dates.php' => 1,
		'includes/workspace/approval_agents.php' => 1,
		'includes/workspace/assistant_talk_added.php' => 1,
		'includes/workspace/assistant_talk_told.php' => 4,
		'includes/workspace/briefing.php' => 1,
		'includes/workspace/canvas_ai.php' => 1,
		'includes/workspace/digest_sheet_ahead.php' => 1,
		'includes/workspace/mail_ai.php' => 1,
		'includes/workspace/mcp_ask.php' => 1,
		'includes/workspace/page_ai.php' => 1,
		'includes/workspace/person_status_brief.php' => 2,
		'includes/workspace/runs_ai.php' => 5,
		'includes/workspace/scheduled_draft.php' => 1,
		'includes/workspace/search_ai.php' => 1,
		'includes/workspace/site_keeper_carry_on.php' => 2,
		'includes/workspace/site_keeper_news_read.php' => 1,
		'includes/workspace/site_keeper_context.php' => 2,
		'includes/workspace/site_keeper_single_wakes.php' => 3,
		// Written before the settings are read, or without the function beside it.
		'includes/db_guard.php' => 1,
		'waf.php' => 1,
		'includes/fn/problem_report_send.php' => 1,
		'includes/fn/vendor_feedback.php' => 1,
		// The note of an invoice, kept with the document.
		'includes/fn/vat_checkout.php' => 1,
	);
	$skip = '~(^|/)(vendor|lib|data|local|migrations|design_templates|phpmailer|dompdf|iyzipay-php)/~';
	$found = array();
	$seen = 0;

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($name, -4) !== '.php') || preg_match($skip, $name)) {
			continue;
		}

		$seen++;
		$source = (string) file_get_contents($file->getPathname());

		if (!preg_match('/[HGgh]:i/', $source)) {
			continue;
		}

		$count = 0;

		foreach (token_get_all($source) as $token) {
			// Seconds ('H:i:s') and an ISO moment ('Y-m-d\TH:i') are a
			// stored or a machine's time.
			if (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING) && (strlen($token[1]) < 40)
				&& preg_match('/(?<![A-Za-z])[HGgh]:i(?!:s|[a-z])/', str_replace('\\', '', $token[1]))) {
				$count++;
			}
		}

		if ($count > ($known[$name] ?? 0)) {
			$found[] = $name . ': ' . $count;
		}
	}

	pg_assert_true($seen > 500, 'the files are found');
	pg_assert_same(array(), $found, 'a time a person reads follows the site\'s Time Format: pg_short_time_text() or pg_form_output_time()');
}

// The scripts draw the "HH:MM" of a plan, an event and a decision through
// the same clock; a value drawn as it came shows 24 hours everywhere.
function test_times_on_the_site_clock_scripts_draw_through_it()
{
	$places = array(
		'workspace.js' => array('item.day_label + \' \' + window.PGWsDates.clock(item.time)', 'window.PGWsDates.clock(item.time, item.time_zone) + \'–\' + window.PGWsDates.clock(item.until, item.until_zone)',
			'window.PGWsDates.clock(card.clock.time)', 'window.PGWsDates.clock(event.time, event.time_zone) + \' \'', 'return event.continues ? \'\' : window.PGWsDates.clock(event.time, event.time_zone);',
			'\'ws-tl-time\', window.PGWsDates.clock(item.time)'),
		'workspace_my_calendar.js' => array('window.PGWsDates.clock(task.time) + \' \'', 'window.PGWsDates.clock(event.time, event.time_zone) + \' \'', 'window.PGWsDates.clock(task.time), function'),
		'workspace_my_calendar_week.js' => array('window.PGWsDates.clock(clock(hour * 60))', 'window.PGWsDates.clock(event.until || clock(place.end), event.until_zone)'),
		'workspace_flow.js' => array('window.PGWsDates.clock(config.time)'),
	);

	foreach ($places as $file => $lines) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

		foreach ($lines as $line) {
			pg_assert_contains($line, $source, $file);
		}
	}
}
