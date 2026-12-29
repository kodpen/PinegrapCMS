<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the save of a designed form's settings does with an empty
 * box (pg_cf_write_form_settings()): the addresses of the choices are written
 * to without a notification address, and a message after submission that was
 * emptied is not the old one again.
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

// The columns one save writes for $settings, with $choices the number of the
// form's choices that carry an address.
function _test_form_widget_written($settings, $choices = 0)
{
	$got = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$wrote = "";
		function e($value) { return addslashes((string) $value); }
		function db($sql) { global $wrote; $wrote = $sql; return true; }
		function db_item($sql) { return array("administrator_email_body" => "own", "submitter_email_body" => "own"); }
		function db_value($sql) { return strpos($sql, "form_field_options") !== false ? ' . (int) $choices . ' : 0; }
		require($pg_dir . "/includes/fn/custom_form.php");
		pg_cf_write_form_settings(3, ' . var_export($settings, true) . ', array(), array());
		echo json_encode(array($wrote));');

	return is_array($got) && isset($got[0]) ? (string) $got[0] : json_encode($got);
}

function test_form_widget_choice_addresses_get_the_answer_without_a_notification_address()
{
	pg_assert_contains("administrator_email = '1'", _test_form_widget_written(array('notify_email' => ''), 2), 'a choice has an address: the notification goes out');
	pg_assert_contains("administrator_email = '0'", _test_form_widget_written(array('notify_email' => ''), 0), 'nobody to tell');
	pg_assert_contains("administrator_email = '1'", _test_form_widget_written(array('notify_email' => 'a@example.test'), 0), 'its own address');
	pg_assert_false(strpos(_test_form_widget_written(array('confirm_email' => 1), 2), 'administrator_email ='), 'a save that says nothing of it changes nothing');
}

function test_form_widget_message_can_be_emptied()
{
	pg_assert_contains("confirmation_message = ''", _test_form_widget_written(array('confirmation_message' => ' ')), 'emptied: the program\'s own thanks is shown');
	pg_assert_contains("confirmation_message = 'Thanks'", _test_form_widget_written(array('confirmation_message' => 'Thanks ')));
	pg_assert_false(strpos(_test_form_widget_written(array('confirm_email' => 1)), 'confirmation_message'), 'left out of the save: kept');
}

// What an empty box shows in grey is what goes out.
function test_form_widget_empty_boxes_name_what_is_sent()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	foreach (array('notify_subject', 'confirm_subject') as $key) {
		pg_assert_true(preg_match('/data-s="' . $key . '"[^\n]*placeholder="\' \+ esc\(_cfMailSubjectEmpty\(_cfFS\)\)/', $js) === 1, $key . ': the form\'s name, as pg_cf_form_mail_subject() does');
	}
	pg_assert_true(preg_match('/data-s="confirmation_message"[^\n]*placeholder="\' \+ esc\(_sdT\(\'Thank you\. Your message has been received\.\'\)\)/', $js) === 1, 'the words of pg_cf_confirmation_message_or_default()');
}
