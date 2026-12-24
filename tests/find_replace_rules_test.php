<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Find & Replace rules: the posted scope, the regular
 * expression built from the typed pattern (a "/" inside it, no empty match),
 * the LIKE term that lets a capital I find a dotless ı, the column limit a
 * replaced value must fit in and the screen's source pins.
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

function test_find_replace_rules_scope_none_is_none()
{
	$allowed = array('style' => array(), 'pregion' => array(), 'comments' => array());

	pg_assert_same(array(), pg_find_replace_scope(null, $allowed), 'no scope[] posted selects nothing, not everything');
	pg_assert_same(array(), pg_find_replace_scope('style', $allowed), 'a string is not a scope list');
	pg_assert_same(array('style', 'comments'), pg_find_replace_scope(array('style', 'comments', 'dregion', array('x')), $allowed), 'only known keys are kept');
	pg_assert_same(array('pregion'), pg_find_replace_scope(array('pregion', 'pregion'), $allowed), 'a key is kept once');
}

function test_find_replace_rules_regex_takes_a_slash()
{
	pg_assert_same('/a\/b/iu', pg_find_replace_regex('a/b', false), 'a bare slash is escaped for the delimiter');
	pg_assert_same('/a\/b/u', pg_find_replace_regex('a\/b', true), 'an escaped slash is kept as typed');
	pg_assert_same('/<\/p>/iu', pg_find_replace_regex('</p>', false), 'a closing tag works');
	pg_assert_same('/a\\\\\/b/iu', pg_find_replace_regex('a\\\\/b', false), 'an escaped backslash before a slash still needs the slash escaped');
	pg_assert_same('/[\/]x/iu', pg_find_replace_regex('[/]x', false), 'a slash in a class');
	pg_assert_same(1, preg_match(pg_find_replace_regex('a/b', false), 'x A/B y'), 'the pattern runs');
}

function test_find_replace_rules_regex_refusals()
{
	pg_assert_same('', pg_find_replace_regex_error('pg-[0-9]+', false), 'a valid pattern');
	pg_assert_same('', pg_find_replace_regex_error('a/b', false), 'a slash is not an error');
	pg_assert_same('invalid', pg_find_replace_regex_error('([', false), 'a broken pattern');
	foreach (array('x*', '^', 'a?', '$', '(?:)', 'b|') as $pattern) {
		pg_assert_same('empty', pg_find_replace_regex_error($pattern, false), $pattern . ' matches empty text');
	}
}

function test_find_replace_rules_empty_match_in_text()
{
	pg_assert_true(pg_find_replace_has_empty_match(pg_find_replace_regex('\b', false), 'one two'), 'a word boundary matches empty inside a text');
	pg_assert_true(pg_find_replace_has_empty_match(pg_find_replace_regex('(?=a)', false), 'bab'), 'a lookahead matches empty');
	pg_assert_false(pg_find_replace_has_empty_match(pg_find_replace_regex('a+', false), 'baab'), 'a non-empty match');
	pg_assert_false(pg_find_replace_has_empty_match(pg_find_replace_regex('\b', false), ''), 'nothing to match');
}

function test_find_replace_rules_like_term_capital_i()
{
	pg_assert_same('_rmak', pg_search_like_term('IRMAK'), 'a capital I stands for i or ı');
	pg_assert_same('_rmak', pg_search_like_term('ırmak'), 'a dotless ı stands for ı or I');
	pg_assert_same('istanbul', pg_search_like_term('İSTANBUL'), 'a capital İ lowercases as before');
	pg_assert_same('_stanbul', pg_search_like_term('ISTANBUL'), 'ISTANBUL fetches the İstanbul row too');
	pg_assert_same('a\%b\__', pg_search_like_term('a%b_I'), 'LIKE wildcards typed are escaped, the I is one character');
	pg_assert_same('', pg_search_like_term(''), 'empty term');
}

function test_find_replace_rules_capital_i_counts_dotted_capital()
{
	pg_assert_same(1, pg_search_ci_count('pgtD05c İstanbul', 'PGTD05C ISTANBUL'), 'ISTANBUL counts İstanbul');
	pg_assert_same(1, pg_search_ci_count('pgtD05c ırmak', 'PGTD05C IRMAK'), 'IRMAK counts ırmak');
	pg_assert_same(0, pg_search_ci_count('kir', 'kır'), 'a dotless ı still does not find a dotted i');
}

function test_find_replace_rules_too_long()
{
	$limits = array('short_description' => 100);

	pg_assert_false(pg_find_replace_too_long('short_description', str_repeat('ç', 100), $limits), '100 characters fit');
	pg_assert_true(pg_find_replace_too_long('short_description', str_repeat('ç', 101), $limits), '101 characters do not');
	pg_assert_false(pg_find_replace_too_long('full_description', str_repeat('a', 5000), $limits), 'a column with no limit');
}

function test_find_replace_rules_screen_pins()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');

	pg_assert_false(strpos($source, 'REGEXP BINARY') !== false, 'no REGEXP BINARY (MySQL 8 refuses it on utf8mb4)');
	pg_assert_false(strpos($source, "array_keys(\$all_table_defs)") !== false, 'no posted scope never means every table');
	pg_assert_contains('pg_find_replace_scope(', $source, 'the scope is read with the helper');
	pg_assert_contains('pg_search_like_term(', $source, 'the row filter uses the capital-I LIKE term');
	pg_assert_contains('data-confirm-content=', $source, 'Find & Replace asks before writing');
	pg_assert_contains("'name'  => 'scope[]'", $source, 'scope boxes are liveform fields and come back as ticked');
	pg_assert_contains("'touch'", $source, 'changed rows get their last-modified columns');
	pg_assert_contains("'columns'      => ['content', 'caption'],", $source, 'an ad\'s caption is searched with its content');
}

function test_find_replace_rules_snippet_ellipsis_only_when_cut()
{
	pg_assert_false(pg_find_replace_snippet_cut(10, 5, 80, 20), 'the text ends inside the context: no ellipsis');
	pg_assert_false(pg_find_replace_snippet_cut(10, 5, 80, 95), 'the context reaches the last character');
	pg_assert_true(pg_find_replace_snippet_cut(10, 5, 80, 96), 'one character left out');
}

function test_find_replace_rules_records_merge_by_key()
{
	$merged = pg_find_replace_merge_records(array(
		array('key' => 7, 'name' => 'Contact #A1', 'matches' => array(array('col' => 'title', 'count' => 1))),
		array('key' => 9, 'name' => 'Contact #B2', 'matches' => array(array('col' => 'body', 'count' => 2))),
		array('key' => 7, 'name' => 'Contact #A1', 'matches' => array(array('col' => 'body', 'count' => 3))),
	));

	pg_assert_same(2, count($merged), 'one record per submission');
	pg_assert_same(7, $merged[0]['key'], 'first seen order');
	pg_assert_same(array('title', 'body'), array_column($merged[0]['matches'], 'col'), 'the field rows of one submission stay together');
}

function test_find_replace_rules_screen_pins_results()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');

	pg_assert_contains('INNER JOIN page ON pregion.pregion_page = page.page_id', $source, 'a region whose page is gone is not searched');
	pg_assert_contains('pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false)', $source, 'regions of binned pages are left out');
	pg_assert_contains("pg_catalog_bin_live_sql('products')", $source, 'binned products are left out');
	pg_assert_contains("pg_catalog_bin_live_sql('product_groups')", $source, 'binned product groups are left out');
	pg_assert_contains("'column_labels'", $source, 'the Field column shows a translated label');
	pg_assert_false(strpos($source, "h(\$m['col'])") !== false, 'no raw column name in the Field column');
	pg_assert_contains('pg_find_replace_merge_records(', $source, 'submitted form rows are counted per submission');
	pg_assert_contains('$find_results_limit', $source, 'the results are capped per type');
}

// A visual design's code is drawn from its tree on every designer save and
// its edit link (edit_custom_style.php) refuses a design: Page Styles reads
// only the styles whose code is their own.
function test_find_replace_rules_page_styles_leave_out_designs()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');
	$start = strpos($source, "'style' => [");
	$end = strpos($source, "'pregion' => [");
	$def = substr($source, (int) $start, (int) $end - (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the Page Styles definition is found');
	pg_assert_contains("'base_where'", $def, 'Page Styles has a fixed condition');
	pg_assert_contains("<> 'visual_designer'", $def, 'a visual design is not searched or replaced');
}

function test_find_replace_rules_record_ids_once_each()
{
	$rows = array(
		array('id' => 1, 'form_id' => '7'),
		array('id' => 2, 'form_id' => 9),
		array('id' => 3, 'form_id' => '7'),
		array('id' => 4, 'form_id' => '0'),
		array('id' => 5),
	);

	pg_assert_same(array(7, 9), pg_find_replace_record_ids($rows, 'form_id'), 'each submission once, in first-seen order; no id is none');
	pg_assert_same(array(), pg_find_replace_record_ids(array(), 'form_id'), 'no rows');
}

// A changed submission is saved as an edit is: its Last Modified, and a
// revision of a collection item taken before the first write.
function test_find_replace_rules_submission_revision_and_last_modified()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');
	$before = strpos($source, 'pg_record_revision_before(');
	$write = strpos($source, 'list($def, $item) = $update;');
	$after = strpos($source, "pg_record_revision_after(");

	pg_assert_true(($before !== false) && ($write !== false) && ($after !== false), 'before, writes, after');
	pg_assert_true(($before < $write) && ($write < $after), 'the state is taken before the first write and recorded after the last');
	pg_assert_contains('last_modified_timestamp = UNIX_TIMESTAMP()', $source, 'the submission shows it was modified');
}

// A replaced title renames the submission as every other save of it does: its
// address name is made again (the earlier one kept) after the last field is
// written and before the revision that records it.
function test_find_replace_rules_submission_address_follows_the_title()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');
	$touched = strpos($source, 'last_modified_timestamp = UNIX_TIMESTAMP()');
	$pretty = strpos($source, 'check_if_pretty_urls_are_enabled(');
	$name = strpos($source, 'update_submitted_form_address_name(');
	$after = strpos($source, 'pg_record_revision_after(');

	pg_assert_true(($touched !== false) && ($pretty !== false) && ($name !== false) && ($after !== false), 'the address name is made again');
	pg_assert_true(($touched < $pretty) && ($pretty < $name) && ($name < $after), 'after the fields, before the revision');
}

// The success message counts a submission once, as the results list does,
// not once per field row the replace changed in it.
function test_find_replace_rules_items_count_submissions()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/find_and_replace.php');

	pg_assert_contains('$number_of_items += count($submission_before);', $source, 'submissions are counted once each');
	pg_assert_contains("if (\$def['table'] !== 'form_data') {\n                \$number_of_items++;", $source, 'a field row is not an item');
}

// A shared component the replace rewrites is traced as the designer's own
// saves trace it: the row read before the update, the line written after.
function test_find_replace_rules_shared_component_audit()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/tree_search.php');
	$start = strpos($source, 'function pg_tree_search_save_component(');
	$body = substr($source, (int) $start, (int) strpos($source, 'function pg_tree_search_components(') - (int) $start);
	$read = strpos($body, "pg_audit_fetch('shared_components', \$component_id)");
	$update = strpos($body, 'UPDATE shared_components SET tree_json');
	$record = strpos($body, "pg_audit_record('update', 'shared_components', \$component_id, \$before)");

	pg_assert_true(($read !== false) && ($update !== false) && ($record !== false), 'read, update and record');
	pg_assert_true(($read < $update) && ($update < $record), 'read before the update, record after it');
}

// The snippet marks the place the pattern matched, not the first place its
// matched text occurs: "(?<=b)a" in "a ba" matches the last "a".
function test_find_replace_rules_first_match_place()
{
	pg_assert_same(array(3, 'a'), pg_find_replace_first_match(pg_find_replace_regex('(?<=b)a', false), 'a ba'), 'the lookbehind match, not the first a');
	pg_assert_same(array(6, 'Çay'), pg_find_replace_first_match(pg_find_replace_regex('ç\w+', false), 'şeker Çay'), 'characters, not bytes, before the match');
	pg_assert_same(array(2, 'İstanbul'), pg_find_replace_first_match(pg_search_ci_pattern('istanbul'), 'a İstanbul'), 'the plain case-insensitive pattern');
	pg_assert_same(null, pg_find_replace_first_match(pg_find_replace_regex('x+', false), 'abc'), 'no match');
}
