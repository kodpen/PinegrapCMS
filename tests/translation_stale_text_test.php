<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a translation handed back for a text the site has changed since
 * is told as stale: the old wording keeps its row in translation_strings,
 * with no place that uses it (includes/translate/store.php, jobs.php, api.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

// The importer in a namespace where the store holds two texts: 'a…' is on a
// page, 'b…' was changed and is on none.
function _translation_stale_load()
{
	if (function_exists('PgTranslationStale\\pg_tr_csv_import')) {
		return;
	}

	eval('namespace PgTranslationStale;
		function db_items($sql) {
			$rows = array();
			foreach (array("a" => 1, "b" => 0) as $letter => $uses) {
				$hash = str_repeat($letter, 40);
				if ((strpos($sql, $hash) !== false) && ($uses || (strpos($sql, "translation_uses") === false))) {
					$rows[] = array("id" => ord($letter), "hash" => $hash, "source_text" => "Gönder", "format" => "text");
				}
			}
			return $rows;
		}
		function db_value($sql) { return null; }
		function pg_tr_keep_terms($language) { return array(); }
		function pg_tr_save_translation($string_id) { $GLOBALS["_translation_stale"][] = $string_id; }
		' . pg_test_function_source('pg_tr_strings_by_hash') . "\n" . pg_test_function_source('pg_tr_csv_import'));
}

function test_translation_stale_text_import_counts_a_changed_text()
{
	_translation_stale_load();
	$GLOBALS['_translation_stale'] = array();
	$summary = \PgTranslationStale\pg_tr_csv_import('en', "hash;translation\n" . str_repeat('a', 40) . ";Send\n" . str_repeat('b', 40) . ";Submit\n");

	pg_assert_same(array(1, 1, 0), array($summary['written'], $summary['stale'], $summary['rejected']), 'one written, one whose text changed');
	pg_assert_same(array(ord('a')), $GLOBALS['_translation_stale'], 'nothing written for the text no page has');
}

// "a hash the site no longer has is stale and skipped", as the endpoints say.
function test_translation_stale_text_api_asks_for_texts_in_use()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

	pg_assert_contains("pg_tr_strings_by_hash(array_map(function (\$item) { return \$item['hash']; }, \$items), true)", $source, 'POST translations');
	pg_assert_contains('pg_tr_strings_by_hash($hashes, true)', $source, 'the state of translations');
}
