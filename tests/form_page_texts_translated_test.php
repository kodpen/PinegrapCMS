<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the texts of a custom form's own settings in the other site
 * languages (includes/translate/content.php: pg_tr_form_owner_segments()):
 * the label of its button and the message shown to whoever answered it, and
 * the save of those settings (edit_page.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

/**
 * What is offered of two forms in SQLite, in a process of its own.
 *
 * @return array|null page id => field => text; null when this PHP has no SQLite
 */
function form_page_texts_run()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$copied = '';

	foreach (array('pg_tr_form_owner_segments', 'pg_tr_form_field_segments') as $function) {
		$copied .= function_exists($function) ? pg_test_function_source($function) . "\n" : '';
	}

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$db = new PDO("sqlite::memory:");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT, submit_button_label TEXT, confirmation_message TEXT, return_message TEXT, submitter_email INTEGER, submitter_email_subject TEXT, submitter_email_format TEXT, submitter_email_body TEXT)");
$db->exec("CREATE TABLE form_fields (id INTEGER, page_id INTEGER, sort_order INTEGER, label TEXT, information TEXT, validation_message TEXT)");
$db->exec("CREATE TABLE form_field_options (id INTEGER, form_field_id INTEGER, label TEXT)");
$db->exec("INSERT INTO custom_form_pages VALUES (9, \'Contact\', \'Send it\', \'Thank you.\', \'You have answered already.\', 0, \'\', \'html\', \'\'), (10, \'Survey\', \'\', \'\', \'\', 0, \'\', \'html\', \'\')");
$db->exec("INSERT INTO form_fields VALUES (14, 9, 0, \'Message\', \'\', \'\')");
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_tr_has_column() { return true; }
function pg_tr_form_mail_body_segments() { return array(); }
function pg_tr_field_segments($field, $text, &$position) { return ($text === "") ? array() : array(array("text" => $text, "field" => $field, "position" => $position++)); }
' . $copied . '
$all = pg_tr_form_owner_segments();
echo json_encode(array("texts" => array_map(function ($segments) { return array_column($segments, "text", "field"); }, $all), "positions" => array_column($all[9], "position"), "one" => array_keys(pg_tr_form_owner_segments(10))));
');
}

function test_form_page_texts_button_label_is_offered()
{
	$found = form_page_texts_run();

	if ($found === null) {
		return;
	}

	pg_assert_same('Send it', $found['texts'][9]['submit_button_label'] ?? null, 'the words on the button');
	pg_assert_same('Message', $found['texts'][9]['label:14'] ?? null, 'the fields as before');
	pg_assert_same(range(0, count($found['positions']) - 1), $found['positions'], 'every text has its place');
	pg_assert_same(array('form_name' => 'Survey'), $found['texts'][10], 'an empty setting is nothing to translate');
	pg_assert_same(array(10), $found['one']);
}

function test_form_page_texts_already_answered_message_is_offered()
{
	$found = form_page_texts_run();

	if ($found === null) {
		return;
	}

	pg_assert_same('You have answered already.', $found['texts'][9]['return_message'] ?? null, 'what a member who answered reads');
	pg_assert_same('Thank you.', $found['texts'][9]['confirmation_message'] ?? null);
}

function test_form_page_texts_saved_settings_go_to_the_engine()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_page.php');
	$written = strpos($screen, 'create_or_update_page_type_record($_POST[\'type\'], $properties);');
	$sent = strpos($screen, "pg_tr_owner_auto_saved('form', (int) \$_POST['id']");
	pg_assert_true(($written !== false) && ($sent !== false) && ($written < $sent), '"Translate on save" reads the settings after they are written');
}
