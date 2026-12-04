<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO pass over public records (includes/fn/seo_record.php): the order it
 * audits them in, when a saved record's audit is stale, which records lose
 * their rows, and the meta half's view of a record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

function seo_record_pass_test_source($file, $name)
{
	require_once(PG_FUNCTIONS_DIR . '/' . $file);

	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function seo_record_pass_test_row($id, $audited_at, $views = 0, $modified = 100, $current = '1')
{
	return array(
		'id' => $id,
		'audited_at' => $audited_at,
		'seo_struct_current' => $current,
		'last_modified_timestamp' => $modified,
		'views' => $views,
	);
}

// Never audited first (most viewed among them first), then the most viewed of
// the due ones, then the oldest audit; the id breaks a tie.
function test_seo_record_queue_order()
{
	$refresh_before = 5000;

	$rows = array(
		seo_record_pass_test_row(1, 1000, 3),     // due by age, 3 views
		seo_record_pass_test_row(2, 0, 0),        // never audited
		seo_record_pass_test_row(3, 2000, 40),    // due by age, 40 views
		seo_record_pass_test_row(4, 6000, 900),   // fresh: not due
		seo_record_pass_test_row(5, 0, 7),        // never audited, viewed
		seo_record_pass_test_row(6, 1500, 3),     // due by age, 3 views, newer than 1
		seo_record_pass_test_row(7, 900, 3),      // due by age, 3 views, oldest
		seo_record_pass_test_row(8, 0, 0),        // never audited, tie with 2
	);

	pg_assert_same(array(5, 2, 8, 3, 7, 1, 6), pg_seo_record_queue($rows, $refresh_before), 'new, then views, then oldest audit, then id');
}

// A fresh audit stays out of the queue unless the record was saved since.
function test_seo_record_queue_takes_a_saved_record()
{
	$rows = array(
		seo_record_pass_test_row(10, 6000, 0, 5000),
		seo_record_pass_test_row(11, 6000, 0, 6500),
		seo_record_pass_test_row(12, 6000, 2, 100, '0'),
	);

	pg_assert_same(array(12, 11), pg_seo_record_queue($rows, 5000), 'saved after the audit, or marked, is due');
	pg_assert_same(array(), pg_seo_record_queue(array(seo_record_pass_test_row(0, 0)), 5000), 'no id, no audit');
}

// The stale mark: a save after the audit (or in its second), or the column
// set to 0. A record never audited is new, not stale.
function test_seo_record_stale_mark()
{
	pg_assert_true(pg_seo_record_stale(seo_record_pass_test_row(1, 1000, 0, 1200)), 'saved after the audit');
	pg_assert_true(pg_seo_record_stale(seo_record_pass_test_row(1, 1000, 0, 1000)), 'saved in the audit\'s second');
	pg_assert_false(pg_seo_record_stale(seo_record_pass_test_row(1, 1000, 0, 999)), 'saved before the audit');
	pg_assert_true(pg_seo_record_stale(seo_record_pass_test_row(1, 1000, 0, 10, '0')), 'marked stale');
	pg_assert_false(pg_seo_record_stale(seo_record_pass_test_row(1, 0, 0, 5000)), 'never audited is not stale');
}

// Every save of a record moves its last modified time: the panel's save
// writes it, so the save marks the audit.
function test_seo_record_panel_save_moves_the_mark()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('last_modified_timestamp = UNIX_TIMESTAMP()', $source, 'Edit Submitted Form');
}

// A record the sitemap no longer lists loses its rows; a public one keeps them.
function test_seo_record_clean_up()
{
	pg_assert_same(array(3, 9), pg_seo_record_departed(array(9, 4, 3, 4, 0, '7'), array(4, '7', 12)), 'stored but not public');
	pg_assert_same(array(), pg_seo_record_departed(array(4), array(4)), 'still public');
	pg_assert_same(array(4), pg_seo_record_departed(array(4), array()), 'nothing public: every row goes');

	$source = seo_record_pass_test_source('includes/fn/seo_record.php', 'pg_seo_record_clean');
	pg_assert_contains('pg_seo_record_delete($chunk)', $source, 'scores, findings and links go together');
	pg_assert_contains("entity_type = 'record'", $source, 'findings of a record without a score row too');
	pg_assert_contains("from_type = 'record'", $source, 'links of a record without a score row too');
}

// The pass clears before it audits, and audits only what the sitemap lists.
function test_seo_record_pass_reads_the_sitemap()
{
	$pass = seo_record_pass_test_source('includes/fn/seo_record.php', 'pg_seo_record_pass');
	pg_assert_true(strpos($pass, 'pg_seo_record_clean($public)') < strpos($pass, 'pg_seo_record_audit('), 'clean-up first');
	pg_assert_contains('microtime(true) > $deadline', $pass, 'inside the time budget');

	pg_assert_contains('get_sitemap_info($records)', seo_record_pass_test_source('includes/fn/seo_record.php', 'pg_seo_record_public'), 'one rule: the sitemap\'s');

	$batch = seo_record_pass_test_source('seo_structure.php', 'pg_seo_analyze_batch');
	pg_assert_contains('pg_seo_record_pass($started + $time_budget)', $batch, 'the structure job walks the records');
	pg_assert_contains('$remaining += $records_left;', $batch, 'records left bring the job back');
}

// The score has all four groups, as a page's.
function test_seo_record_audit_composes_four_groups()
{
	$audit = seo_record_pass_test_source('includes/fn/seo_record.php', 'pg_seo_record_audit');

	pg_assert_contains('pg_seo_compose((int) $result[\'score\'], $structure_score, $link_score, $speed_result[\'score\'])', $audit, 'meta, structure, links, speed');
	pg_assert_contains("pg_seo_store_issues('record', \$id, \$findings, 'structure')", $audit, 'findings of kind record');
	pg_assert_contains("pg_seo_process_links('record', \$id", $audit, 'links of kind record');
	pg_assert_contains("'r' => (string) \$record['reference_code']", $audit, 'at its own address');
	pg_assert_false(strpos($audit, 'a11y') !== false, 'the accessibility pass is not widened');
}

// The meta half reads what the record page printed for the record.
function test_seo_record_entity()
{
	$entity = pg_seo_record_entity('14', 'first-post', ' Caf&eacute; &amp; <b>tea</b> ', 'A &quot;short&quot; note');

	pg_assert_same('record', $entity['type']);
	pg_assert_same(14, $entity['id']);
	pg_assert_same('first-post', $entity['slug']);
	pg_assert_same('Café & tea', $entity['title'], 'entities decoded, tags dropped');
	pg_assert_same('A "short" note', $entity['description']);
	pg_assert_false($entity['searchable'], 'no keyword check');
}

// The link graph counts a record's links as incoming links of the pages they
// reach, in SQL, and never walks the click path through a record.
function test_seo_record_links_count_in_the_graph()
{
	$graph = seo_record_pass_test_source('seo_links.php', 'pg_seo_build_link_graph');

	pg_assert_contains("(CONCAT(from_type) <> 'record')", $graph, 'records are not loaded edge by edge');
	pg_assert_contains("WHERE (CONCAT(from_type) = 'record') AND (CONCAT(to_type) = 'page') AND (to_id > 0)", $graph, 'counted per page');
	pg_assert_contains('GROUP BY to_id', $graph);
}
