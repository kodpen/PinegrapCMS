<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Accounting rows: faults found in a hunt of the folded rows,
 * each kept from coming back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_settings_fold.php');

// A walk-in account that left the select's list (made inactive, or turned
// into a supplier) is kept as a picked option, so a save of any other field
// does not post None and wipe it.
function test_settings_accounting_rows_walkin_kept_outside_list()
{
	$accounts = array(array('id' => 4, 'title' => 'Retail customer'));

	pg_assert_same('', pg_accounting_walkin_option($accounts, 4, 'Retail customer'), 'an account in the list adds nothing');
	pg_assert_same('', pg_accounting_walkin_option($accounts, 0, ''), 'none picked adds nothing');
	pg_assert_same('', pg_accounting_walkin_option($accounts, 9, null), 'a deleted account adds nothing');

	$kept = pg_accounting_walkin_option($accounts, 9, 'Old <shop>');
	pg_assert_contains('value="9"', $kept, 'the stored id is posted');
	pg_assert_contains('selected', $kept, 'it is the picked option');
	pg_assert_contains('Old &lt;shop&gt;', $kept, 'the title, escaped');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	pg_assert_contains('pg_accounting_walkin_option(', $source, 'the pane adds the kept account to the select');
}

// Reminders and notices holds both: with the overdue reminder off and a
// notice switched on, the pill reads On, not Off.
function test_settings_accounting_rows_notices_pill_follows_notices()
{
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), pg_accounting_fold_notices(0, 'daily', 9, 2)['pill'], 'notices on, reminder off');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), pg_accounting_fold_notices(0, 'daily', 9, 0)['pill'], 'nothing on');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), pg_accounting_fold_notices(0, 'daily', 9, null)['pill'], 'nothing on, before the notices\' columns');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), pg_accounting_fold_notices(7, 'daily', 9, 0)['pill'], 'reminder on');
}

// The Foreign currency line names only currencies the row offers as ticks:
// one no longer in the store's currencies is not ticked and the next save
// drops it, so the line does not claim it.
function test_settings_accounting_rows_currency_line_listed_only()
{
	pg_assert_same('EUR', pg_accounting_fold_currency(true, 'TRY', array('USD', 'EUR'), array('EUR', 'GBP'))['line'], 'a currency no longer listed is left out');
	pg_assert_same(lang(array('string' => 'No currency picked beside {var:1}', 'vars' => array('TRY'))),
		pg_accounting_fold_currency(true, 'TRY', array('USD', 'EUR'), array())['line'], 'none of the stored ones listed');
	pg_assert_same('USD, EUR', pg_accounting_fold_currency(true, 'TRY', array('USD', 'EUR'))['line'], 'no list given keeps the stored ones');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.php');
	pg_assert_contains('pg_accounting_fold_currency($erp_fx_enabled === 1, BASE_CURRENCY_CODE, $erp_fx_selected, $accounting_fx_listed)', $source, 'the pane passes the listed currencies');
}

// The save stores an empty series while the module is off, and issuing then
// stops at "No invoice series is set."; the Documents line says so rather
// than showing PGF beside an empty field.
function test_settings_accounting_rows_empty_series_not_pgf()
{
	$line = pg_accounting_fold_documents('', 'gib', 0)['line'];
	pg_assert_contains(lang('No invoice series'), $line, 'an empty series is named');
	pg_assert_false(strpos($line, 'PGF') !== false, 'PGF is not claimed');
	pg_assert_contains(lang(array('string' => 'Series {var:1}', 'vars' => array('ABC'))), pg_accounting_fold_documents(' ABC ', 'gib', 0)['line'], 'a series is shown trimmed');
}
