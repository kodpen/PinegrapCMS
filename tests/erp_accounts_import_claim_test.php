<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the ERP accounts CSV import's plan when two rows of one file name
 * one stored account by different keys (one by its tax number, a later one
 * by its e-mail or name): the later row is a repeat, not a second update.
 * Also the upload of a multi-file post (file[]=), which reached the string
 * checks as an array.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

function test_erp_import_claim_existing_marks_the_second_row_on_one_account()
{
	$claimed = array();

	pg_assert_same(0, erp_import_claim_existing(7, 2, $claimed), 'the first row on account 7 updates it');
	pg_assert_same(0, erp_import_claim_existing(9, 3, $claimed), 'another account is no repeat');
	pg_assert_same(2, erp_import_claim_existing(7, 5, $claimed), 'a later row on account 7 repeats row 2');
	pg_assert_same(2, erp_import_claim_existing(7, 8, $claimed), 'and so does every row after it');
}

function test_erp_import_claim_existing_ignores_rows_that_match_nothing()
{
	$claimed = array();

	pg_assert_same(0, erp_import_claim_existing(0, 2, $claimed), 'a new account is no repeat');
	pg_assert_same(0, erp_import_claim_existing(0, 3, $claimed), 'nor is a second new one');
	pg_assert_same(array(), $claimed, 'nothing is claimed');
}

function test_erp_import_plan_asks_for_the_claim()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

	pg_assert_true(strpos($source, "erp_import_claim_existing(\$existing['id'], \$entry['line'], \$claimed)") !== false, 'the plan checks the account each row matched');
}

function test_erp_import_screen_drops_a_multi_file_upload()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_accounts_import.php');
	$drop = strpos($source, "if (isset(\$_FILES['file']) && !is_string(\$_FILES['file']['name'] ?? null)) {");

	pg_assert_true($drop !== false, 'a file[]= post is no file');
	pg_assert_true($drop < strpos($source, "pg_sheet_import_upload('file'"), 'before the upload is read');
}
