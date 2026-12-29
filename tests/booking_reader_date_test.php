<?php
/**
 * Pinegrap - Open-Source CMS & Site Builder
 *
 * A booking's day and the days of the upcoming list stand in the order of the
 * language they are read in: on a month-first site a German customer reads
 * 5.1.2027 and "Dienstag, 5. Januar 2027", never 1/5/2027, which is 1 May to
 * them. What the booking page posts stays the date the server reads.
 *
 * @package     Pinegrap
 * @link        https://github.com/kodpen/pinegrapcms
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * What a booking's texts say in each language on a site that writes the month
 * first: language => array(day, time of a booking that ends the next day).
 * In a process of its own: the site's languages are rows and constants.
 */
function booking_reader_date_test_said()
{
	return pg_test_php_run(<<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('DATE_FORMAT', 'month_day');
define('TIME_FORMAT', '24_hours');
define('TRANSLATION_READY', true);
define('LANGUAGE', 'en');
define('SOFTWARE_LANGUAGE', 'english');
class db { public static $con = null; }
function validate_email_address($address) { return true; }
function pg_phone_call_address($phone) { return ""; }
function pg_booking_policy() { return array("cancel_hours" => 0, "move_hours" => 0); }
function pg_booking_cancel_order_ended($row) { return false; }
function db_items($sql)
{
	$rows = array();
	if (strpos($sql, 'FROM site_languages') !== false) {
		foreach (array('de' => '', 'fr' => '', 'sv' => 'Y-m-d', 'xx' => '') as $code => $date) {
			$rows[] = array('code' => $code, 'label' => $code, 'enabled' => '1', 'prefix' => $code, 'locale_number' => '', 'locale_date' => $date);
		}
	}
	return $rows;
}
// A module gives way to what is defined above.
foreach (array('lang_files', 'lang', 'translate', 'core', 'organization_address', 'booking_links', 'bookings', 'booking_messages') as $module) {
	$defined = array_flip(get_defined_functions()['user']);
	eval('?>' . preg_replace_callback('/^function (\w+)\(/m', function ($found) use ($defined) {
		return 'function ' . (isset($defined[strtolower($found[1])]) ? 'module_' : '') . $found[1] . '(';
	}, str_replace('__DIR__', var_export($pg_dir . '/includes/fn', true), file_get_contents($pg_dir . '/includes/fn/' . $module . '.php'))));
}
$row = array('id' => 7, 'service_id' => 3, 'staff_id' => 1, 'start_at' => gmmktime(9, 0, 0, 1, 5, 2027), 'end_at' => gmmktime(9, 0, 0, 1, 6, 2027),
	'status' => 'cancelled', 'name' => 'Ada', 'email' => '', 'manage_token' => '', 'source' => 'site',
	'created_at' => 1792000000, 'updated_at' => 1792000000, 'service_name' => 'Haircut', 'staff_name' => 'Jo');
$say = function () use ($row) {
	$values = pg_booking_message_values($row, pg_booking_message_context($row));
	return array($values['date'], $values['time']);
};
$out = array();
foreach (array('en', 'de', 'fr', 'sv', 'xx') as $code) {
	$out[$code] = pg_tr_hold_language($code, $say);
}
$out['staff'] = pg_tr_hold_language('de', function () use ($say) { return pg_staff_lang($say); });
$out['none'] = $say();
echo json_encode($out);
PHP
	);
}

// The mail's and the text message's fields, the booking page, My Account, the
// receipt's deposit line: all write the day with the context's code.
function test_booking_reader_date_of_the_messages()
{
	$said = booking_reader_date_test_said();

	if ($said === null) {
		return;
	}

	pg_assert_same('', (string) ($said['error'] ?? ''));

	foreach (array(
		'de'    => '5.1.2027',
		'fr'    => '5/1/2027',
		'sv'    => '2027-01-05',
		'xx'    => '1/5/2027',
		'en'    => '1/5/2027',
		'staff' => '1/5/2027',
		'none'  => '1/5/2027',
	) as $who => $date) {
		pg_assert_same($date, $said[$who][0] ?? '', $who);
	}

	// The end on another day is named with its day too.
	pg_assert_contains('6.1.2027 ', $said['de'][1] ?? '');
	pg_assert_contains('1/6/2027 ', $said['staff'][1] ?? '');
}

// The bell is the staff's, whoever booked.
function test_booking_reader_date_leaves_the_bell_to_the_site()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_staff_bell.php');

	pg_assert_contains("get_date_format_code() . '/Y'", $source);
}

// The days offered are links and buttons whose values no language touches.
function test_booking_reader_date_leaves_what_is_posted()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("'&d=' . \$bm_free_day", $page);
	pg_assert_contains('name="start" value="\' . (int) $bm_start', $page);
	pg_assert_contains("->format(\$bm_context['date_code'])", $page);
}

// The mail a customer writes from the booking page is read by the shop, whose
// order may be the other one: its subject has the month as a word.
function test_booking_reader_date_of_the_mail_to_the_shop()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_manage.php');
	$start = strpos($page, '$bm_reach = pg_booking_contact_html(');
	$call = substr($page, $start, strpos($page, "\n", $start) - $start);

	pg_assert_contains('_pg_sw_long_date(', $call);
	pg_assert_false(strpos($call, "\$bm_times['date']"), 'no day in figures');
}

function test_booking_reader_date_heads_the_upcoming_list()
{
	$head = function ($language, $date_format, $locale, $date = '2027-01-05') {
		return pg_tr_hold_language($language, function () use ($date, $date_format, $locale) {
			return pg_calendar_upcoming_day($date, $date_format, '2026', $locale);
		});
	};

	pg_assert_same('Dienstag, 5. Januar 2027', $head('de', 'month_day', 'j.n.Y'), 'German on a month-first site');
	pg_assert_same('Dienstag, 29. Dezember', $head('de', 'month_day', 'j.n.Y', '2026-12-29'), 'this year stays unnamed');
	pg_assert_same('mardi 5 janvier 2027', $head('fr', 'month_day', 'j/n/Y'));
	pg_assert_same('martes, 5 de enero de 2027', $head('es', 'month_day', 'j/n/Y'));
	pg_assert_same('Tuesday, January 5, 2027', $head('en', 'day_month', 'n/j/Y'), 'English on a day-first site');
	pg_assert_same('Tuesday, January 5, 2027', $head('en', 'month_day', ''), 'the site\'s own language');
	pg_assert_same('Tuesday, 5 January 2027', $head('en', 'day_month', ''));
}
