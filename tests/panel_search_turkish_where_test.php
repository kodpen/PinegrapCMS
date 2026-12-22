<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests pg_panel_search_match_sql() of the panel search box
 * (includes/panel/search.php): a record is found under the same Turkish
 * rule as the panel lists (pg_list_search_where()), so "yildiz" finds the
 * contact "Yıldız" and "ISIK" the page "Işık", and every type's query uses
 * it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

function test_panel_search_match_sql_plain()
{
	pg_assert_same(
		"(name LIKE '%iade%' OR description LIKE '%iade%')",
		pg_panel_search_match_sql(array('name', 'description'), 'iade', '')
	);
}

function test_panel_search_match_sql_escapes_quote_and_wildcards()
{
	$sql = pg_panel_search_match_sql(array('name'), "a'b%_", '');
	pg_assert_contains("\\'", $sql, 'quote escaped');
	pg_assert_contains('\\\\%', $sql, '% matched as a letter');
	pg_assert_contains('\\\\_', $sql, '_ matched as a letter');
}

function test_panel_search_match_sql_folds_turkish_i()
{
	$sql = pg_panel_search_match_sql(array('c.first_name'), 'yildiz', 'utf8mb4');
	pg_assert_contains("c.first_name LIKE '%yildiz%'", $sql, 'plain match kept');
	pg_assert_contains("REPLACE(REPLACE(CONVERT(c.first_name USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE '%yildiz%'", $sql, 'ı and İ read as i');

	$sql = pg_panel_search_match_sql(array('page_name'), 'ISIK', 'utf8mb4');
	pg_assert_contains('utf8mb4_turkish_ci', $sql, 'capital I read as ı');
}

function test_panel_search_every_type_uses_the_turkish_match()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
	pg_assert_same(0, preg_match("/LIKE '\\\$s'/", $php), 'no record query matches with the plain pattern');
	pg_assert_same(8, substr_count($php, 'pg_panel_search_match_sql(array('), 'the panel\'s own kinds read through the Turkish match');
	pg_assert_contains('pg_panel_search_match_sql(array_merge($names, $exact), $words, $turkish)', $php, 'and the shared kinds');
}
