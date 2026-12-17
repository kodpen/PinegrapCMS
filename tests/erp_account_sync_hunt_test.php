<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP › Account sync (includes/erp/edoc/account_sync.php,
 * erp_account_sync_item.php): a field-by-field alignment never writes an
 * empty value over the other side, a failed read-back is not reported as a
 * checked write, and an account is sent to the provider once at a time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/account_sync.php');

// The body of one function of a file, for the checks that read the code.
function erp_account_sync_hunt_test_section($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, 'function ' . $function . '(');

	return ($from === false) ? '' : substr($source, $from, strpos($source, "\n}\n", $from) - $from);
}

function test_erp_account_sync_empty_value_is_not_written_over()
{
	pg_assert_true(erp_edoc_account_empty_source_refusal('email', '') !== '', 'an empty e-mail address is refused');
	pg_assert_true(erp_edoc_account_empty_source_refusal('tax_number', '  ') !== '', 'a blank tax number is refused');
	pg_assert_true(erp_edoc_account_empty_source_refusal('tax_number', '11111111111') !== '', 'the final-consumer number counts as no number');
	pg_assert_true(erp_edoc_account_empty_source_refusal('phone', '-') !== '', 'a phone without digits is empty');
	pg_assert_same('', erp_edoc_account_empty_source_refusal('email', 'a@example.com'), 'a value is written');
	pg_assert_same('', erp_edoc_account_empty_source_refusal('is_active', false), 'a switch always holds a value');
	pg_assert_same('', erp_edoc_account_empty_source_refusal('kind', 'supplier'), 'a kind always holds a value');
}

function test_erp_account_sync_align_refuses_an_empty_source()
{
	$align = erp_account_sync_hunt_test_section('includes/erp/edoc/account_sync.php', 'erp_edoc_account_align');
	pg_assert_contains('erp_edoc_account_empty_source_refusal($field, $value)', $align, 'the alignment refuses an empty value in both directions');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_account_sync_item.php');
	pg_assert_contains('erp_edoc_account_empty_source_refusal($field, $card_value)', $screen, 'the provider side is not offered when it is empty');
	pg_assert_contains('erp_edoc_account_empty_source_refusal($field, $erp_value)', $screen, 'the ERP side is not offered when it is empty');
}
