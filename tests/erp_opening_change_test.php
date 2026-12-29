<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the correction of an opening balance
 * (includes/fn/erp_opening_change.php): what the form reads, when the entry
 * may no longer change, and what the log keeps of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php');

function erp_opening_change_test_money($kurus, $currency)
{
	return $kurus . ' ' . $currency;
}

function erp_opening_change_test_entry($more = array())
{
	return $more + array('id' => 7, 'account_id' => 3, 'title' => 'Cari 3', 'doc_date' => '2026-12-31', 'direction' => 'debit', 'amount' => 125005,
		'currency' => 'TRY', 'exchange_rate' => '1.00000000', 'exchange_rate_date' => '2026-12-31', 'exchange_rate_source' => 'base');
}

// The form's boxes become the line's new figures; a box that is empty is no
// figure, and 0 is one: nothing was owed after all.
function test_erp_opening_change_reads_the_form()
{
	$rate = function () {
		return array('rate' => 51.5, 'date' => '2026-12-30', 'rate_date' => '2026-12-30', 'source' => 'tcmb');
	};
	$read = function ($typed, $entry) use ($rate) {
		return erp_opening_change_read($typed + array('date' => '2026-12-30'), $entry, 'TRY', $rate);
	};

	$new = $read(array('side' => 'credit', 'amount' => '1.350,00'), erp_opening_change_test_entry());
	pg_assert_same('', $new['error']['message'] ?? '', 'no error');
	pg_assert_same(array(-135000, '2026-12-30'), array($new['new']['amount'], $new['new']['doc_date']), 'side, amount and date');

	$zero = $read(array('side' => 'debit', 'amount' => '0'), erp_opening_change_test_entry());
	pg_assert_same(0, $zero['new']['amount'], 'nothing was owed');

	foreach (array('', 'abc', '-5') as $wrong) {
		pg_assert_same('amount', $read(array('side' => 'debit', 'amount' => $wrong), erp_opening_change_test_entry())['error']['field'], 'refused: ' . $wrong);
	}

	$euro = erp_opening_change_test_entry(array('currency' => 'EUR', 'exchange_rate' => '50.10000000', 'exchange_rate_source' => 'manual'));
	$kept = $read(array('side' => 'debit', 'amount' => '100', 'rate' => erp_fx_rate_text('50.10000000')), $euro)['new'];
	pg_assert_same(array(50.1, 'manual', '2026-12-30'), array((float) $kept['exchange_rate'], $kept['exchange_rate_source'], $kept['exchange_rate_date']), 'a rate typed by hand stays');
	pg_assert_same(51.5, (float) $read(array('side' => 'debit', 'amount' => '100', 'rate' => erp_fx_rate_text('50.10000000')), array('exchange_rate_source' => 'tcmb') + $euro)['new']['exchange_rate'], 'a recorded one follows the day');
	pg_assert_same(51.5, (float) $read(array('side' => 'debit', 'amount' => '100', 'rate' => ''), $euro)['new']['exchange_rate'], 'an emptied box takes the recorded rate of the day');
}

// How much of the opening is spoken for: the part the account's position no
// longer holds beside its open documents.
function test_erp_opening_change_covered()
{
	pg_assert_same(0, erp_opening_change_covered(125005, 125005), 'untouched');
	pg_assert_same(0, erp_opening_change_covered(125005, 200000), 'more is owed besides');
	pg_assert_same(25005, erp_opening_change_covered(125005, 100000), 'a part paid');
	pg_assert_same(125005, erp_opening_change_covered(125005, 0), 'all paid');
	pg_assert_same(0, erp_opening_change_covered(0, 0), 'an opening of nothing');
}

// What to undo first is named; money that has no receipt is told as such.
function test_erp_opening_change_refusal_says_what_to_undo()
{
	pg_assert_same('', erp_opening_change_covered_text(0, 'TRY', array(), 'erp_opening_change_test_money'), 'free');
	$named = erp_opening_change_covered_text(25005, 'TRY', array('PGFR1', 'PGFR2'), 'erp_opening_change_test_money');
	pg_assert_contains('PGFR1, PGFR2', $named, 'the receipts');
	pg_assert_true($named !== erp_opening_change_covered_text(25005, 'TRY', array(), 'erp_opening_change_test_money'), 'no receipt to name');
}

// Both days stand outside the locked period, the old one and the new one.
function test_erp_opening_change_asks_the_lock_for_both_days()
{
	$locked = function ($day) {
		return ($day <= '2026-12-31') ? 'locked ' . $day : '';
	};

	pg_assert_same('locked 2026-12-31', erp_opening_change_lock_refusal('2026-12-31', '2027-01-02', $locked), 'the old day');
	pg_assert_same('locked 2026-12-30', erp_opening_change_lock_refusal('2027-01-02', '2026-12-30', $locked), 'the new day');
	pg_assert_same('', erp_opening_change_lock_refusal('2027-01-01', '2027-01-02', $locked), 'neither');
}

// The log keeps what the line said before and what it says now.
function test_erp_opening_change_is_written_in_the_log()
{
	$key = 'erp opening balance of account #{var:1} ({var:2}) was changed from {var:3} to {var:4}';
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');
	pg_assert_true(array_key_exists($key, erp_audit_open_sentence_keys()), 'the audit trail knows the line');
	pg_assert_contains($key, (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_change.php'), 'and it is written');
	$entry = erp_opening_change_test_entry(array('currency' => erp_base_currency()));
	$old = erp_opening_change_log_words($entry, 'erp_opening_change_test_money');
	$new = erp_opening_change_log_words(array('direction' => 'credit') + $entry, 'erp_opening_change_test_money');
	pg_assert_contains('2026-12-31', $old, 'the day');
	pg_assert_true($old !== $new, 'and the side');
}

// An opening sent in another currency was booked at a rate of 1.
function test_erp_api_opening_takes_the_rate_of_its_day()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	pg_assert_same(0, preg_match("/'doc_date' => \\\$opening_date,\s+'currency' => \\\$currency,\s+'exchange_rate' => 1,/", $source), 'not at par');
	pg_assert_same(3, substr_count($source, 'erp_api_account_opening_rate('), 'asked where one is opened and where one is moved');
}

// The API once booked an opening in another currency at a rate of 1.
function test_erp_opening_change_points_at_a_rate_nobody_gave()
{
	$doubt = function ($more, $rate = 50.1) {
		return erp_opening_change_rate_doubt($more + erp_opening_change_test_entry(array('currency' => 'EUR', 'exchange_rate' => '1.00000000', 'exchange_rate_source' => '')), 'TRY', function () use ($rate) {
			return $rate ? array('rate' => $rate, 'rate_date' => '2026-12-31', 'source' => 'tcmb') : false;
		});
	};

	pg_assert_same(50.1, $doubt(array()), 'the rate it should have had');
	pg_assert_same(0.0, $doubt(array(), 0), 'none is recorded for the day');
	pg_assert_same(0.0, $doubt(array('exchange_rate_source' => 'manual')), 'somebody typed the 1');
	pg_assert_same(0.0, $doubt(array('exchange_rate' => '50.00000000')), 'booked at a rate');
	pg_assert_same(0.0, $doubt(array('currency' => 'TRY')), 'the store\'s own currency');
	pg_assert_same(0.0, $doubt(array('currency' => '')), 'an old row without a currency');
	pg_assert_same(0.0, $doubt(array('amount' => 0)), 'nothing was owed');
}
