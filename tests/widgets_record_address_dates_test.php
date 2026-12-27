<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site widgets: which widget reads the address segment of a page that shows
 * a record beside a product list, the account widget's dates on the site's
 * clock, and the long date of the event page in the page's language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A page's widgets as pg_sw_page_widgets() gives them, from short names.
function widgets_record_address_test_widgets(array $names)
{
	$configs = array(
		'record'     => array('regionType' => 'form_item_view', 'custom_form_page_id' => 7),
		'record8'    => array('regionType' => 'form_item_view', 'custom_form_page_id' => 8),
		'none'       => array('regionType' => 'catalog_listing', 'group_navigation' => 'none'),
		'drill_down' => array('regionType' => 'catalog_listing', 'group_navigation' => 'drill_down'),
		'page'       => array('regionType' => 'catalog_listing', 'group_navigation' => 'page'),
		'unset'      => array('regionType' => 'catalog_listing'),
		'product'    => array('regionType' => 'catalog_item_view'),
		'list'       => array('regionType' => 'form_list_view', 'custom_form_page_id' => 7),
	);
	$widgets = array();
	foreach ($names as $name) {
		$widgets[] = array('id' => count($widgets) + 1, 'cfg' => $configs[$name]);
	}
	return $widgets;
}

// Form 7 has pretty addresses on, form 8 has not.
function widgets_record_address_test_readers(array $names)
{
	$pretty = function ($form_page_id) {
		return $form_page_id === 7;
	};
	$widgets = widgets_record_address_test_widgets($names);
	return array(pg_sw_record_reads_segment($widgets, $pretty), pg_sw_catalog_reads_segment($widgets, $pretty));
}

function test_widgets_record_address_list_without_groups_leaves_it_to_the_record()
{
	pg_assert_same(array(true, false), widgets_record_address_test_readers(array('record', 'none')), 'the record view first');
	pg_assert_same(array(true, false), widgets_record_address_test_readers(array('none', 'record', 'none')), 'lists around it');
	pg_assert_same(array(true, false), widgets_record_address_test_readers(array('record')), 'no product list');
}

// Where both could read it, the list that opens groups by address wins.
function test_widgets_record_address_list_that_opens_groups_wins()
{
	foreach (array('drill_down', 'page', 'unset') as $list) {
		pg_assert_same(array(false, true), widgets_record_address_test_readers(array('record', $list)), $list);
		pg_assert_same(array(false, true), widgets_record_address_test_readers(array('record', 'none', $list)), $list . ' beside a list without groups');
	}
	pg_assert_same(array(false, true), widgets_record_address_test_readers(array('record', 'none', 'product')), 'a product detail widget');
}

function test_widgets_record_address_without_pretty_addresses_as_before()
{
	pg_assert_same(array(false, true), widgets_record_address_test_readers(array('record8', 'none')), 'pretty addresses off');
	pg_assert_same(array(false, true), widgets_record_address_test_readers(array('none')), 'no record view');
	pg_assert_same(array(false, true), widgets_record_address_test_readers(array('list', 'none')), 'a list of records is no record view');
	pg_assert_same(array(false, true), widgets_record_address_test_readers(array('record8', 'record', 'none')), 'the first record view decides');
	pg_assert_same(array(false, false), widgets_record_address_test_readers(array('list')), 'no catalog widget');
}

function widgets_record_address_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());
	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The router, the list and the record view ask the same rule; the record
// view's part is what answers 404 for a name no record has.
function test_widgets_record_address_rule_is_asked_everywhere()
{
	pg_assert_contains('pg_sw_catalog_reads_segment(', widgets_record_address_test_source('pg_sw_route_record_address'), 'the router');
	$list = widgets_record_address_test_source('_render_system_widget_catalog_listing');
	$asked = strpos($list, 'pg_sw_record_reads_segment(');
	pg_assert_true($asked !== false && $asked < strpos($list, 'pg_sw_segment_read(true)'), 'the list, before it marks the segment read');
	pg_assert_contains('$asked = !pg_sw_catalog_reads_segment(', widgets_record_address_test_source('_render_system_widget_form_item_view'), 'the record view');
}

// FROM_UNIXTIME() alone reads a row of the other season an hour off.
function test_widgets_account_dates_on_the_site_clock()
{
	$account = widgets_record_address_test_source('_render_system_widget_my_account');
	pg_assert_contains("pg_site_datetime_sql('user.user_timestamp')", $account, 'Registration');
	pg_assert_contains("pg_site_datetime_sql('forms.submitted_timestamp')", $account, 'Submitted');
	foreach (array('widgets.php', 'widgets_catalog.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), 'FROM_UNIXTIME(') !== false, $file);
	}
}

// A date and time without a format of its own takes the site's clock, not
// the one a language file wrote beside the date.
function test_widgets_default_date_and_time_follows_the_site_clock()
{
	$day = pg_sw_default_date_format('date');
	pg_assert_same($day . ' H:i', pg_sw_default_date_format('date and time', 'twenty_four_hours'), '24 hours');
	pg_assert_same($day . ' g:i A', pg_sw_default_date_format('date and time', 'twelve_hours'), '12 hours');
	pg_assert_same($day . ' ' . pg_time_format_code(), pg_sw_default_date_format('date and time'), 'the site\'s setting');
	pg_assert_same($day, pg_sw_default_date_format('date', 'twenty_four_hours'), 'a day has no clock');
	pg_assert_same('', pg_sw_default_date_format('text'), 'not a date');
}

function test_widgets_long_date_order_of_a_format()

{
	foreach (array('j/n/Y' => 'day_month', 'j. n. Y' => 'day_month', 'd M Y' => 'day_month', 'n/j/Y' => 'month_day', 'F j, Y' => 'month_day',
		'Y-m-d' => '', 'Y. n. j.' => '', '' => '', 'Y' => '', '\d\e n/j/Y' => 'month_day') as $format => $order) {
		pg_assert_same($order, _pg_sw_date_order($format), $format);
	}
}

function test_widgets_long_date_pattern_per_language()
{
	// The page's language decides, whatever order the site has.
	foreach (array('day_month', 'month_day') as $site) {
		pg_assert_same('l j F Y', _pg_sw_long_date_pattern('fr', $site, 'j/n/Y'), 'French');
		pg_assert_same('l, j. F Y', _pg_sw_long_date_pattern('de', $site, 'j.n.Y'), 'German');
		pg_assert_same('j F Y l', _pg_sw_long_date_pattern('tr', $site, 'j.n.Y'), 'Turkish');
		pg_assert_same('l, F j, Y', _pg_sw_long_date_pattern('en', $site, 'n/j/Y'), 'English');
		pg_assert_same('l, j F Y', _pg_sw_long_date_pattern('it', $site, 'j/n/Y'), 'a language without a pattern');
	}
	// The site's own language: the order the site chose.
	pg_assert_same('l, F j, Y', _pg_sw_long_date_pattern('en', 'month_day'), 'the site, month first');
	pg_assert_same('l, j F Y', _pg_sw_long_date_pattern('en', 'day_month'), 'the site, day first');
	pg_assert_same('j F Y l', _pg_sw_long_date_pattern('tr', 'day_month'), 'a Turkish site');
	// A year-first number format says nothing of the written order.
	pg_assert_same('l, j F Y', _pg_sw_long_date_pattern('sv', 'day_month', 'Y-m-d'), 'Swedish on a day-first site');
}

// The dates as drawn, in a PHP of its own for each language.
function widgets_long_date_test_drawn($language, $date_format)
{
	$file = @tempnam(sys_get_temp_dir(), 'pglongdate');
	if ($file === false) {
		return null;
	}
	file_put_contents($file, '<?php' . "\n"
		. 'define("SOFTWARE_LANGUAGE", ' . var_export($language, true) . ");\n"
		. 'define("DATE_FORMAT", ' . var_export($date_format, true) . ");\n"
		. 'define("TIME_FORMAT", "twenty_four_hours");' . "\n"
		. 'date_default_timezone_set("UTC");' . "\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'echo json_encode(array(_pg_sw_long_date(strtotime("2026-12-27 10:00")), _pg_sw_long_date(strtotime("2026-05-04 10:00"))));' . "\n");
	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	@unlink($file);
	$drawn = json_decode(implode("\n", $lines), true);
	return is_array($drawn) ? $drawn : implode("\n", $lines);
}

function test_widgets_long_date_drawn()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || PHP_BINARY === '') {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}
	pg_assert_same(array('dimanche 27 décembre 2026', 'lundi 4 mai 2026'), widgets_long_date_test_drawn('fr', 'day_month'), 'French');
	pg_assert_same(array('Sonntag, 27. Dezember 2026', 'Montag, 4. Mai 2026'), widgets_long_date_test_drawn('de', 'day_month'), 'German');
	pg_assert_same(array('domingo, 27 de diciembre de 2026', 'lunes, 4 de mayo de 2026'), widgets_long_date_test_drawn('es', 'day_month'), 'Spanish');
	pg_assert_same(array('27 Aralık 2026 Pazar', '4 Mayıs 2026 Pazartesi'), widgets_long_date_test_drawn('tr', 'day_month'), 'Turkish');
	pg_assert_same(array('Sunday, December 27, 2026', 'Monday, May 4, 2026'), widgets_long_date_test_drawn('en', 'month_day'), 'English');
}

// "Back to Calendar" leads to the page the visitor saw the calendar on. A
// refused reservation's error screen draws the calendar too, at the address
// of the endpoint it was posted to.
function test_widgets_calendar_back_address_is_a_page_opened_with_get()
{
	pg_assert_true(pg_sw_page_address_kept('GET', '/calendar?view=week&date=2026-12-01'), 'a page');
	pg_assert_true(pg_sw_page_address_kept('HEAD', '/fr/calendar'), 'HEAD');
	pg_assert_true(pg_sw_page_address_kept('get', '/'), 'the home page');
	pg_assert_true(pg_sw_page_address_kept('GET', '/index.php?page=calendar'), 'a site without address rewriting');
	pg_assert_true(pg_sw_page_address_kept('GET', '/calendar?send_to=/pinegrap/logout.php'), 'a script in the query is no endpoint');
	pg_assert_same(false, pg_sw_page_address_kept('POST', '/calendar'), 'a page posted to');
	pg_assert_same(false, pg_sw_page_address_kept('POST', '/pinegrap/reserve_calendar_event.php'), 'the endpoint');
	pg_assert_same(false, pg_sw_page_address_kept('GET', '/pinegrap/reserve_calendar_event.php?id=1'), 'the endpoint with GET');
	pg_assert_same(false, pg_sw_page_address_kept('GET', '/pinegrap/logout.PHP'), 'any case');
	pg_assert_same(false, pg_sw_page_address_kept('GET', '/pinegrap/api.php/calendar'), 'a path after the script');
	pg_assert_same(false, pg_sw_page_address_kept('', '/calendar'), 'no request');
	pg_assert_same(false, pg_sw_page_address_kept('GET', ''), 'no address');
}

function test_widgets_calendar_back_address_has_one_writer()
{
	pg_assert_contains('pg_sw_keep_calendar_address($kept);', widgets_record_address_test_source('_render_system_widget_calendar_view'), 'the widget');
	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_view_screen_content.php');
	pg_assert_contains('pg_sw_keep_calendar_address();', $classic, 'the classic page');
	pg_assert_false(strpos($classic, "['last_calendar_view_url'] =") !== false, 'the classic page writes nothing itself');
}
