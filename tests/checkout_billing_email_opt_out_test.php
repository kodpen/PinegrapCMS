<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout writing the billing e-mail to the buyer's contact
 * (billing_information.php, submit_order.php, express_order.php): an address
 * that had unsubscribed stays unsubscribed where the e-mail box was not
 * drawn, and campaign e-mails that wait for their send time follow.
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
require_once(__DIR__ . '/helpers/checkout_source.php');

// The three checkout handlers, white space folded.
function _checkout_billing_email_sources()
{
	$sources = array();

	foreach (array('billing_information.php', 'submit_order.php', 'express_order.php') as $file) {
		$sources[$file] = (string) preg_replace('/\s+/', ' ', pg_test_checkout_source($file));
	}

	return $sources;
}

// The opt-out is looked at only where the box gave no answer to write (null:
// a contact found, box not drawn) and the address is another one. The
// contact's own 0 counts for a signed-in buyer only.
function test_checkout_billing_email_keeps_an_unsubscribe()
{
	foreach (_checkout_billing_email_sources() as $file => $source) {
		pg_assert_contains(
			"if (!\$opt_in_written['answered'] && " . array('submit_order.php' => '!$contact_made_here', 'express_order.php' => "!\$contact_taken['made']", 'billing_information.php' => "!\$contact_taken['made']")[$file] . " && pg_email_given(\$contact_old_email, \$liveform->get_field_value('billing_email_address'))) {"
				. " pg_email_keep_opt_out((int) \$contact_id, \$liveform->get_field_value('billing_email_address'), true, ((int) \$user_id > 0)); }",
			$source,
			$file . ': the opt-out holds');
		pg_assert_contains("pg_email_move_waiting_mail(\$contact_old_email, \$liveform->get_field_value('billing_email_address'));", $source, $file . ': the waiting e-mails');
	}
}

// The old address is read before the UPDATE; the opt-out is kept after it and
// before the contact's audit line, which then shows the value it ends with.
function test_checkout_billing_email_order_of_the_steps()
{
	foreach (_checkout_billing_email_sources() as $file => $source) {
		$at = 0;

		foreach (array(
			"\$contact_old_email = db_value(\"SELECT email_address FROM contacts WHERE id = '\" . (int) \$contact_id . \"'\");",
			'UPDATE contacts',
			"output_error('Query failed.');",
			'pg_email_keep_opt_out(',
			'pg_email_move_waiting_mail(',
			"pg_audit_site_record('update', 'contacts', (int) \$contact_id, \$audit_before);",
			'pg_consent_log_checkout(',
		) as $step) {
			$found = strpos($source, $step, $at);
			pg_assert_true($found !== false, $file . ': in its place: ' . $step);
			$at = ($found === false) ? $at : $found;
		}
	}
}

// What the drawn box writes is one function's, read before the contact takes
// the billing address; the address's other contacts come after the contact, and
// the consent log hears of the box only when it was answered.
function test_checkout_answer_is_one_functions()
{
	foreach (_checkout_billing_email_sources() as $file => $source) {
		$at = 0;

		foreach (array("\$opt_in_written = pg_checkout_opt_in((\$liveform->get_field_value('opt_in_displayed') === 'true'), ", 'UPDATE contacts', 'pg_email_keep_opt_out(',
			"pg_checkout_opt_in_spread(\$opt_in_written, (int) \$contact_id, \$liveform->get_field_value('billing_email_address'), \$user_id);",
			"\$contact_id, (\$opt_in_written['answered'] ? 'true' : '')") as $step) {
			$found = strpos($source, $step, $at);
			pg_assert_true($found !== false, $file . ': in its place: ' . $step);
			$at = ($found === false) ? $at : $found;
		}
	}
}

// The screens load nothing else for it, so the file brings what it calls.
function test_checkout_opt_in_file_stands_alone()
{
	$code = "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . "); require(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');"
		. "echo json_encode(array_filter(array('pg_contact_refused_sql', 'pg_contact_opt_in_sql', 'pg_marketing_address_refused', 'pg_email_address_proven_by', 'pg_email_contacts_where', 'pg_email_opt_in_write', 'pg_email_answer_keep'), function (\$name) { return !function_exists(\$name); }));";

	pg_assert_same('[]', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1')), 'nothing missing');
}

// Every checkout screen fills both boxes from the one function.
function test_checkout_boxes_start_from_one_function()
{
	foreach (array('get_billing_information.php' => 1, 'get_express_order.php' => 2, 'includes/fn/widgets_billing_information.php' => 1, 'includes/fn/widgets_express_order.php' => 1) as $file => $times) {
		$source = pg_test_checkout_source($file);
		pg_assert_same($times, substr_count($source, "pg_marketing_box_value('email', "), $file . ': e-mail');
		pg_assert_same($times, substr_count($source, "pg_marketing_box_value('sms', "), $file . ': SMS');
		pg_assert_same(0, preg_match("/'opt_in(_sms)?'(, |\\] = )'1'/", $source), $file . ': no tick of its own');
	}
}

// The server prints opt_in_displayed beside a layout, which may have lost the
// box: only a control the visitor can answer counts as drawn.
function test_checkout_layout_draws_the_opt_in_box()
{
	$draws = function ($html) {
		return function_exists('pg_layout_asks_opt_in') ? pg_layout_asks_opt_in($html) : null;
	};

	pg_assert_same(true, $draws('<label><input type="checkbox" name="opt_in" value="1"> News</label>'), 'the shipped box');
	pg_assert_same(true, $draws("<input\n value='1' name='opt_in' type='checkbox' checked>"), 'other quotes and order');
	pg_assert_same(true, $draws('<select class="a" name="opt_in"><option value="1">Yes</option></select>'), 'a list');
	pg_assert_same(true, $draws('<INPUT NAME=opt_in TYPE=radio value=1>'), 'no quotes, capitals');
	pg_assert_same(false, $draws('<input type="text" name="billing_first_name">'), 'without the box');
	pg_assert_same(false, $draws('<input type="hidden" name="opt_in" value="0">'), 'a hidden field');
	pg_assert_same(false, $draws('<button name="opt_in" value="1">Buy</button><input type="submit" name="opt_in">'), 'a button');
	pg_assert_same(false, $draws('<!-- <input type="checkbox" name="opt_in" value="1"> -->'), 'commented out');
	pg_assert_same(false, $draws('<input type="checkbox" name="opt_in_sms" value="1"><input type="hidden" name="opt_in_displayed" value="true">'), 'names that begin alike');
	pg_assert_same(false, $draws('<input type="checkbox" data-name="opt_in" name="news">'), 'another attribute');
}

function test_checkout_opt_in_marker_follows_the_layout()
{
	$marker = '<input type="hidden" name="opt_in_displayed" value="true">';
	$mark = function ($html) {
		return function_exists('pg_layout_opt_in_marker') ? pg_layout_opt_in_marker($html) : null;
	};

	pg_assert_same('<form><input type="checkbox" name="opt_in">' . $marker . '</form>', $mark('<form><input type="checkbox" name="opt_in">' . $marker . '</form>'), 'drawn');
	pg_assert_same('<form><input type="hidden" name="opt_in_displayed" value=""></form>', $mark('<form>' . $marker . '</form>'), 'not drawn: no answer');
	pg_assert_same('<form>' . str_replace('true', 'false', $marker) . '</form>', $mark('<form>' . str_replace('true', 'false', $marker) . '</form>'), 'not offered');

	// After the form's values are filled in: they hold the last post's marker.
	foreach (array('get_billing_information.php' => '$output', 'get_express_order.php' => '$content') as $file => $name) {
		$source = (string) preg_replace('/\s+/', ' ', pg_test_checkout_source($file));
		pg_assert_contains($name . ' = pg_layout_opt_in_marker($form->prepare(' . $name . '));', $source, $file);
	}
}
