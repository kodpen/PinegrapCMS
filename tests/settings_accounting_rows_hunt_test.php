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
