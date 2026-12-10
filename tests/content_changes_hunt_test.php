<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the Waiting Content Changes screen
 * (content_changes.php, includes/fn/content_proposals_compare.php): page
 * settings named as the page settings panel names them, switches read as
 * On and Off, the number of changes as Compare lists them, and a deleted
 * account still named.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals_compare.php');

function test_content_changes_every_setting_has_a_label()
{
	foreach (pg_content_proposals_field_keys() as $key) {
		$label = pg_content_proposals_compare_field_label($key);

		pg_assert_true($label !== $key, $key . ' is named in words, not by its key');
		pg_assert_true(strpos($label, '_') === false, $key . ' label has no key spelling');
	}

	pg_assert_same('Close to Search Engines (noindex)', pg_content_proposals_compare_field_label('page_noindex'));
	pg_assert_same('Page Title', pg_content_proposals_compare_field_label('page_title'));
	pg_assert_same('unknown_key', pg_content_proposals_compare_field_label('unknown_key'), 'a key the list does not know stays as it is');
}

function test_content_changes_switch_reads_on_and_off()
{
	// The editor sends a switch as true or false; the page keeps '1' or '0'.
	pg_assert_same('On', pg_content_proposals_compare_field_shown('page_noindex', true));
	pg_assert_same('Off', pg_content_proposals_compare_field_shown('page_noindex', false));
	pg_assert_same('On', pg_content_proposals_compare_field_shown('pg_comments', '1'));
	pg_assert_same('Off', pg_content_proposals_compare_field_shown('pg_comments', '0'));
	pg_assert_same('Off', pg_content_proposals_compare_field_shown('page_sitemap', null));
	pg_assert_same('Hello', pg_content_proposals_compare_field_shown('page_title', 'Hello'), 'a text setting is shown as it is');

	$line = pg_content_proposals_compare_line(pg_content_proposals_compare_field_label('page_noindex'),
		pg_content_proposals_compare_field_shown('page_noindex', '0'), pg_content_proposals_compare_field_shown('page_noindex', true));

	pg_assert_contains('Off', $line);
	pg_assert_contains('On', $line);
	pg_assert_true(strpos($line, '(empty)') === false, 'a switch turned off is not shown empty');
}

function test_content_changes_count_is_the_lines_of_compare()
{
	$ops = array(
		array('op' => 'text', 'node' => 'n1', 'text' => 'B', 'was' => 'A'),
		array('op' => 'fields', 'fields' => array('page_title' => 'T', 'page_noindex' => true, 'pg_comments' => true), 'was' => array('page_title' => '', 'page_noindex' => '0', 'pg_comments' => '0')),
	);

	pg_assert_same(4, pg_content_proposals_compare_count($ops), 'three settings and one text');
	pg_assert_same(0, pg_content_proposals_compare_count(null));
	pg_assert_same('1 change', pg_content_proposals_compare_count_text(1));
	pg_assert_same('4 changes', pg_content_proposals_compare_count_text(4));
}

function test_content_changes_deleted_account_is_named()
{
	pg_assert_same('Former user', pg_content_proposals_compare_person(null), 'an account deleted since (LEFT JOIN gives null)');
	pg_assert_same('Former user', pg_content_proposals_compare_person(''));
	pg_assert_same('ayse', pg_content_proposals_compare_person('ayse'));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/content_changes.php');

	pg_assert_contains("pg_content_proposals_compare_person(\$row['editor_name'])", $screen, 'the editor is named through it');
	pg_assert_contains("pg_content_proposals_compare_person(\$row['decider_name'])", $screen, 'the designer is named through it');
	pg_assert_contains('pg_content_proposals_compare_count(', $screen, 'the count is the lines of Compare');
}

function test_content_changes_email_page_is_named()
{
	$names = array(12 => 'Thanks', 15 => 'Replies');

	pg_assert_same('Replies', pg_content_proposals_compare_field_shown('pg_comments_email_page', 15, $names), 'the page by its name');
	pg_assert_same('— No e-mail —', pg_content_proposals_compare_field_shown('pg_comments_email_page', 0, $names), 'none chosen');
	pg_assert_same('#40', pg_content_proposals_compare_field_shown('pg_comments_email_page', '40', $names), 'a page deleted since by its number');
	pg_assert_same(array(12, 15), pg_content_proposals_compare_page_ids(array(
		array('op' => 'fields', 'fields' => array('pg_comments_email_page' => 15), 'was' => array('pg_comments_email_page' => 12)),
		array('op' => 'text', 'text' => 'x', 'was' => 'y'),
	)));
}
