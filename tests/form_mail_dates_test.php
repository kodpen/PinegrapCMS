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
