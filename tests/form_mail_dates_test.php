<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the relative date of a submitted form
 * (^^field^^%%relative%%, prepare_form_data_for_output()): a page being
 * drawn says "A moment ago", an e-mail, HTML or plain text, prints the
 * absolute date and time, which stays right when it is read later.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// prepare_form_data_for_output() of $data as `relative`, drawn in $context
// (pg_sw_render_context()).
function form_mail_dates_test_output($context, $data, $type, $html)
{
	$previous = pg_sw_render_context($context);

	try {
		return prepare_form_data_for_output($data, $type, $html, 'relative');
	} finally {
		pg_sw_render_context($previous);
	}
}

function test_form_mail_dates_a_page_keeps_the_relative_time()
{
	$now = date('Y-m-d H:i:s');
	$moment = lang(array('string' => 'A moment {var:1}', 'vars' => array(lang('ago'))));

	pg_assert_contains($moment, form_mail_dates_test_output(array('email' => false), $now, 'date and time', true), 'HTML');
	pg_assert_same($moment, form_mail_dates_test_output(array('email' => false), $now, 'date and time', false), 'plain text');
}

function test_form_mail_dates_an_email_prints_the_absolute_date_and_time()
{
	$stored = '2026-12-23 14:10:00';
	$contexts = array(
		'the body of an HTML e-mail' => array('email' => true, 'form_id' => 7),
		'a subject, a plain text body, a campaign' => array(),
	);

	foreach ($contexts as $what => $context) {
		foreach (array(true, false) as $html) {
			$name = $what . ($html ? ', HTML' : ', plain text');

			pg_assert_same(date(pg_sw_default_date_format('date and time'), strtotime($stored)), form_mail_dates_test_output($context, $stored, 'date and time', $html), $name . ', date and time');
			pg_assert_same(date(pg_sw_default_date_format('date'), strtotime('2026-12-23')), form_mail_dates_test_output($context, '2026-12-23', 'date', $html), $name . ', date');
		}
	}
}

// A campaign or a product's page fills its variables in here, outside any
// page render.
function test_form_mail_dates_merge_fields_are_absolute()
{
	$fields = array(array('name' => 'when', 'data' => '2026-12-23 14:10:00', 'type' => 'date and time'));

	foreach (array('html', 'plain_text') as $format) {
		pg_assert_same(
			'On ' . date(pg_sw_default_date_format('date and time'), strtotime('2026-12-23 14:10:00')),
			replace_variables(array('content' => 'On ^^when^^%%relative%%', 'fields' => $fields, 'format' => $format)),
			$format
		);
	}
}

// What tells a page from an e-mail: get_page_content() names it for the
// whole render, so the views and widgets drawn inside it need no word of
// their own.
function test_form_mail_dates_the_render_names_what_it_draws()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("pg_sw_render_context(array('email' => (bool)\$email))", $source);
}

// A format of the design's own is written as given everywhere.
function test_form_mail_dates_other_formats_are_untouched()
{
	foreach (array(array(), array('email' => true), array('email' => false)) as $context) {
		$previous = pg_sw_render_context($context);
		$output = prepare_form_data_for_output('2026-12-23 14:10:00', 'date and time', true, 'Y/m/d H.i');
		pg_sw_render_context($previous);

		pg_assert_same('2026/12/23 14.10', $output);
	}
}

// A date of a record in formats that name its day and month, on a page and
// outside one, on a site in $language. A fresh PHP: a run loads one language.
// $member: the time zone of the signed-in person who reads it, '' for a guest.
function form_mail_dates_test_named($language, $member = '')
{
	$script = <<<'PHP'
$out = array();
foreach (array('page' => array('email' => false), 'mail' => array('email' => true), 'none' => array()) as $where => $context) {
	pg_sw_render_context($context);
	$out[$where] = array(
		prepare_form_data_for_output('2026-12-30', 'date', true, 'D'),
		prepare_form_data_for_output('2026-12-30 18:05:00', 'date and time', true, 'l j F Y, H:i'),
		prepare_form_data_for_output('2026-08-01', 'date', false, 'j M \D'),
		prepare_form_data_for_output('2026-12-30', 'date', true, 'd.m.Y'),
		prepare_form_data_for_output('2026-12-31 20:05:00', 'date and time', true, 'l j F Y, H:i e'),
	);
}
echo json_encode($out);
PHP;
	$file = tempnam(sys_get_temp_dir(), 'pgdatenames');
	file_put_contents($file, '<?php' . "\n"
		. "define('SOFTWARE_LANGUAGE', " . var_export($language, true) . ");\n"
		. "define('DATE_FORMAT', 'day_month');\n"
		. "date_default_timezone_set('Europe/Paris');\n"
		. (($member !== '') ? "define('USER_LOGGED_IN', true);\ndefine('USER_TIMEZONE', " . var_export($member, true) . ");\n" : '')
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. $script);
	$answer = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$out = json_decode($answer, true);
	pg_assert_true(is_array($out), $answer);

	return $out;
}

// The day block of a ride's card said "Wed" to a French visitor.
function test_form_mail_dates_a_page_names_days_and_months_in_its_language()
{
	$french = form_mail_dates_test_named('fr');
	$spanish = form_mail_dates_test_named('es');

	pg_assert_same(array('mer.', 'mercredi 30 décembre 2026, 18:05', '1 août D', '30.12.2026', 'jeudi 31 décembre 2026, 20:05 Europe/Paris'), $french['page'], 'French');
	pg_assert_same(array('mié', 'miércoles 30 diciembre 2026, 18:05', '1 ago D', '30.12.2026', 'jueves 31 diciembre 2026, 20:05 Europe/Paris'), $spanish['page'], 'Spanish');

	$english = array('Wed', 'Wednesday 30 December 2026, 18:05', '1 Aug D', '30.12.2026', 'Thursday 31 December 2026, 20:05 Europe/Paris');
	pg_assert_same($english, form_mail_dates_test_named('en')['page'], 'English');

	// A mail holds its reader's language itself; a form and the panel read
	// date()'s own names back.
	pg_assert_same($english, $french['mail'], 'a mail with no language held');
	pg_assert_same($english, $french['none'], 'outside a page');
}

// A format that names the zone is written in the reader's own, and its names
// are those of the moment there: the next day in Tokyo.
function test_form_mail_dates_a_member_reads_the_names_in_the_pages_language()
{
	$french = form_mail_dates_test_named('fr', 'Asia/Tokyo');

	pg_assert_same('vendredi 1 janvier 2027, 04:05 Asia/Tokyo', $french['page'][4], 'the page');
	pg_assert_same('mercredi 30 décembre 2026, 18:05', $french['page'][1], 'a format without the zone');
	pg_assert_same('Thursday 31 December 2026, 20:05 Europe/Paris', $french['mail'][4], 'a mail');
}
