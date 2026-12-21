<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Translations screen's figures read in fewer passes: every language's
 * translated count in one query, the bulk dialogs' four counts in one, the
 * groups of the rail in one, and the list's total taken from the scope's
 * figures when they already hold it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');

function translations_screen_counts_test_sql($sql)
{
	return trim(preg_replace('/\s+/', ' ', (string) $sql));
}

function test_translations_languages_translated_sql_is_one_grouped_read()
{
	$sql = translations_screen_counts_test_sql(pg_tr_languages_translated_sql(array('fr', 'de', 'fr', ''), "u.owner_type NOT IN ('ui', 'file')"));

	pg_assert_true(strpos($sql, "t.language IN ('fr', 'de')") !== false, 'each language once, the empty one left out');
	pg_assert_true(strpos($sql, 'GROUP BY t.language') !== false, 'one row a language');
	pg_assert_true(strpos($sql, "AND (u.owner_type NOT IN ('ui', 'file'))") !== false, 'the owners of the whole site');
	pg_assert_true(strpos($sql, 'u.string_id > 0') !== false, 'a use with no text is not counted');
	pg_assert_same('', pg_tr_languages_translated_sql(array(), 'x'), 'no language, no query');
}

function test_translations_scope_counts_sql_reads_the_clear_rows()
{
	$sql = translations_screen_counts_test_sql(pg_tr_scope_translation_counts_sql('de', "(u.owner_type = 'page' AND u.owner_id = '7')"));

	pg_assert_true(strpos($sql, "t.language = 'de'") !== false, 'the language');
	pg_assert_true(strpos($sql, "SUM(t.status = 'machine' AND t.suspicious = 0)") !== false, 'what Approve marks');
	pg_assert_true(strpos($sql, "SUM(t.status = 'machine')") !== false, 'the machine ones, flagged too');
	pg_assert_true(strpos($sql, 'COUNT(*) AS total') !== false, 'every translation of the scope');
	pg_assert_true(strpos($sql, "AND ((u.owner_type = 'page' AND u.owner_id = '7'))") !== false, 'the scope');

	$where = translations_screen_counts_test_sql(pg_tr_clear_where('de', 'all', true));
	pg_assert_true(strpos($sql, 'EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id') !== false
		&& (strpos($where, 'EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id') !== false), 'the same rows as Clear translations');
}

function test_translations_group_stats_sql_puts_each_use_in_its_group()
{
	$sql = translations_screen_counts_test_sql(pg_tr_group_stats_sql('de', array(
		'catalog' => "(u.owner_type = 'product')",
		'forms'   => "(u.owner_type = 'form')",
		'empty'   => '',
		'Bad key' => "(u.owner_type = 'x')",
	)));

	pg_assert_true(strpos($sql, "WHEN ((u.owner_type = 'product')) THEN 'catalog'") !== false, 'the catalog');
	pg_assert_true(strpos($sql, "WHEN ((u.owner_type = 'form')) THEN 'forms'") !== false, 'the forms');
	pg_assert_true(strpos($sql, "'empty'") === false, 'a group with no condition is left out');
	pg_assert_true(strpos($sql, "'Bad key'") === false, 'a key that is not a plain name is left out');
	pg_assert_true(strpos($sql, "t.language = 'de'") !== false, 'the language');
	pg_assert_true(strpos($sql, 'GROUP BY g.group_key') !== false, 'one row a group');
	pg_assert_same('', pg_tr_group_stats_sql('de', array()), 'no group, no query');
}

function test_translations_known_total_comes_from_the_scope_figures()
{
	$stats = array('total' => 120, 'translated' => 90, 'reviewed' => 50, 'machine' => 40, 'pending' => 30, 'suspicious' => 3);

	pg_assert_same(120, pg_tr_screen_known_total('all', '', $stats), 'all');
	pg_assert_same(30, pg_tr_screen_known_total('pending', '', $stats), 'pending');
	pg_assert_same(40, pg_tr_screen_known_total('machine', '', $stats), 'machine');
	pg_assert_same(50, pg_tr_screen_known_total('reviewed', '', $stats), 'reviewed');
	pg_assert_same(null, pg_tr_screen_known_total('all', 'hello', $stats), 'a search counts its rows');
	pg_assert_same(null, pg_tr_screen_known_total('suspicious', '', $stats), 'suspicious counts its rows');
	pg_assert_same(null, pg_tr_screen_known_total('blocking', '', $stats), 'blocking counts its rows');
	pg_assert_same(null, pg_tr_screen_known_total('all', '', array()), 'no figures');
}

function test_translations_screen_reads_no_language_whole_for_the_menu()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/translations.php');

	pg_assert_true(strpos($source, 'pg_tr_language_stats($code)') === false, 'no full count per language in the menu');
	pg_assert_true(strpos($source, 'pg_tr_languages_translated(') !== false, 'the menu reads every language in one query');
	pg_assert_true(strpos($source, 'pg_tr_review_all_count(') === false && strpos($source, 'pg_tr_clear_count(') === false, 'the bulk counts come from one read');
}
