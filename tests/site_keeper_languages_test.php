<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the Site keeper's posts in the site's other languages
 * (includes/workspace/site_keeper_languages.php): the texts of the one record
 * it put on the site are read into the translations, and its next run is told
 * which languages are missing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_languages.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_languages_lacking_is_asked_a_language()
{
	$done = array(array('string_id' => '4', 'language' => 'tr'), array('string_id' => '5', 'language' => 'tr'), array('string_id' => '4', 'language' => 'de'));
	pg_assert_same(array('de', 'fr'), ws_keeper_languages_lacking(array(4, 5), $done, array('tr', 'de', 'fr')), 'one text missing is a language missing');
	pg_assert_same(array(), ws_keeper_languages_lacking(array(4), $done, array('tr', 'de')));
}

function test_site_keeper_languages_are_told_to_the_next_run()
{
	$said = ws_keeper_posts_said(array(), array(), array(array('id' => 8, 'title' => 'Tea', 'codes' => array('tr', 'de'))));
	pg_assert_contains('<#form:8> Tea (tr, de)', $said);
	pg_assert_contains('write_translation', $said);
	pg_assert_same('', ws_keeper_posts_said(array(), array(), array()));

	$source = pg_test_function_source('ws_keeper_post_languages');
	pg_assert_contains("ws_assist_gate(\$job, 'record_translation', 'update'", $source, 'only what the permission lets it write');
	pg_assert_contains('ws_keeper_shown_texts(', $source, 'only texts the run is given');
	pg_assert_contains('pg_tr_update_open(', $source, 'nothing an engine is writing');
}

// Right after the write, the keeper's own or a person's press on its card:
// both go through ws_change_apply().
function test_site_keeper_languages_texts_are_read_after_the_write()
{
	$source = pg_test_function_source('ws_change_apply');
	$at = strpos($source, 'ws_keeper_texts_collect(');
	pg_assert_true(($at !== false) && ($at > strpos($source, 'ws_change_write(')), 'after it is written');
	pg_assert_true(strpos($source, "if (pg_user_id_is_keeper(\$change['requested_by']) && in_array(\$type, array('form', 'record_new'), true))") !== false, 'only a change of the keeper\'s');
	pg_assert_contains('!ws_keeper_article_own($id)', pg_test_function_source('ws_keeper_texts_collect'), 'and only of an article it made');
}

// A duty that may translate does not leave its article in one language unsaid.
function test_site_keeper_languages_the_record_says_what_is_not_included()
{
	$source = pg_test_function_source('ws_keeper_texts_collect');
	pg_assert_contains('ws_assist_log((int) $job_id, \'not_translated\'', $source);
	pg_assert_true(strpos($source, "'not_translated'") < strpos($source, 'pg_tr_scope_extract('), 'and nothing is read');
	pg_assert_contains("case 'not_translated':", pg_test_function_source('ws_assist_record_sentence'));
}

// The place it is turned on, for who may change the design alone.
function test_site_keeper_languages_the_link_to_the_switch()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');
	$source = pg_test_function_source('ws_keeper_translated_url');
	pg_assert_contains('!pg_designer_is_full($viewer)', $source);
	pg_assert_true(strpos($source, 'pg_designer_is_full(') < strpos($source, 'pg_tr_record_form_page('), 'asked before any page is looked for');
	pg_assert_same(0, preg_match('/pg_sw_widget_pages\(/', $source), 'the page is found by the translations module alone');
	pg_assert_contains('ws_keeper_translated_link(', pg_test_function_source('ws_keeper_allow_duty_html'));
	pg_assert_contains('ws_keeper_translated_link(', pg_test_function_source('ws_keeper_run_html'));
}

// By the function "Update translations" reads a scope with, never the form's
// other records and never the whole site.
function test_site_keeper_languages_one_reader_for_the_button_and_the_keeper()
{
	pg_assert_contains('pg_tr_scope_extract(\'record:\' . $id)', pg_test_function_source('ws_keeper_texts_collect'));
	pg_assert_contains('pg_tr_scope_extract(', pg_test_function_source('pg_tr_update'));
	pg_assert_same(0, preg_match('/pg_tr_(?:update|auto_update|job_create|extract_all|extract_form_records)\(/', pg_test_function_source('ws_keeper_texts_collect')), 'no job, no engine, no scan');
}

/** pg_tr_extract_form_record() and what writes for it, the statements kept. */
function site_keeper_languages_test_store()
{
	if (!class_exists('PgKeeperLanguagesTest\S', false)) {
		$source = '';

		foreach (array('pg_tr_extract_form_record', 'pg_tr_form_record_segments', 'pg_tr_record_value_segments', 'pg_tr_plain_segments', 'pg_tr_store_owner_segments', 'pg_tr_uses_replace', 'pg_tr_uses_rewrite') as $name) {
			$source .= pg_test_function_source($name) . "\n";
		}

		eval('namespace PgKeeperLanguagesTest; class S { public static $sql = array(), $forms = array(27); } ' . $source . '
			function pg_tr_record_forms() { return S::$forms; }
			function pg_tr_has_column() { return false; }
			function pg_tr_normalize($text) { return trim($text); }
			function pg_tr_translatable($text) { return true; }
			function pg_tr_hash($text) { return md5($text); }
			function pg_tr_translated_ids($ids) { return array(); }
			function pg_tr_use_previous_id() { return 0; }
			function pg_tr_addresses_hand_over() {}
			function e($text) { return addslashes($text); }
			function db($sql) { S::$sql[] = $sql; }
			function db_q($sql, $values = array()) { S::$sql[] = $sql; return true; }
			function db_value($sql) { return "41"; }
			function db_items($sql) {
				S::$sql[] = $sql;
				if (strpos($sql, "FROM form_data") !== false) { return array(array("form_id" => "8", "form_field_id" => "2", "data" => "Tea", "type" => "text box", "wysiwyg" => "0")); }
				return (strpos($sql, "FROM translation_strings") !== false) ? array(array("id" => "953", "hash" => md5("Tea"))) : array();
			}');
	}

	\PgKeeperLanguagesTest\S::$sql = array();
}

function test_site_keeper_languages_one_record_leaves_the_others_as_they_are()
{
	site_keeper_languages_test_store();
	pg_assert_same(1, \PgKeeperLanguagesTest\pg_tr_extract_form_record(27, 8));
	$sql = implode("\n", \PgKeeperLanguagesTest\S::$sql);
	pg_assert_contains("AND forms.id = '8'", $sql, 'only its answers are read');
	pg_assert_contains("DELETE FROM translation_uses WHERE owner_type = 'form_records' AND owner_id = '27' AND LEFT(field, 3) = 'r8:'", $sql, 'only its rows go');
	pg_assert_contains("('953', 'form_records', '27', 'record', 'r8:2', '42'", $sql, 'after the others');

	// A blog no widget includes in the translation is left alone.
	site_keeper_languages_test_store();
	pg_assert_same(0, \PgKeeperLanguagesTest\pg_tr_extract_form_record(30, 8));
	pg_assert_same(array(), \PgKeeperLanguagesTest\S::$sql);
}
