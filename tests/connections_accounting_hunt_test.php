<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the accounting pages of Connections and the
 * accounting sync's Events card.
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

function connections_accounting_hunt_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// Paraşüt's two folds (the client from before the Developer Portal and
// Advanced) are drawn as the panel's folded sub-row, with a chevron: as bare
// details with a block label for summary they showed no marker and read as
// headings over nothing.
function test_connections_accounting_hunt_parasut_folds_show_they_open()
{
	$fields = connections_accounting_hunt_test_body('includes/fn/parasut.php', 'parasut_page_fields_html');

	pg_assert_true($fields !== '', 'parasut_page_fields_html is there');
	pg_assert_true(strpos($fields, '<summary') === false, 'no summary of its own');
	pg_assert_contains("pg_sub_fold(lang('A client from before the Developer Portal')", $fields);
	pg_assert_contains("pg_sub_fold(lang('Advanced')", $fields);
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php')", $fields);
}

// Paraşüt's company number (Firma No) is digits. Anything else typed in the
// Advanced box keeps the saved number: it was stored as typed, every later
// call went to a company path Paraşüt does not know, and the token's owner
// stamp no longer matched, so the store showed as disconnected.
function test_connections_accounting_hunt_parasut_company_number_digits_only()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

	pg_assert_same('830533', parasut_company_id_for_save('abc', '830533'));
	pg_assert_same('830533', parasut_company_id_for_save('115/../1', '830533'));
	pg_assert_same('830533', parasut_company_id_for_save('-5', '830533'));
	pg_assert_same('', parasut_company_id_for_save('12a', ''));
	pg_assert_same('115', parasut_company_id_for_save(' 115 ', '830533'));

	pg_assert_true(parasut_company_id_refused('abc'));
	pg_assert_true(!parasut_company_id_refused(''));
	pg_assert_true(!parasut_company_id_refused(' 115 '));

	$save = connections_accounting_hunt_test_body('includes/fn/parasut.php', 'parasut_page_save');
	pg_assert_contains('parasut_company_id_refused(', $save);
}
