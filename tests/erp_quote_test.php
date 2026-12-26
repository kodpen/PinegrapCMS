<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for erp_quote_state() (includes/erp/quotes.php): what a quote reads
 * as on the screen, from its stored status, its date and its invoice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

// An open quote still running stays open.
function test_erp_quote_state_open_running()
{
	pg_assert_same('open', pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return erp_quote_state(array('status' => 'open', 'valid_until' => date('Y-m-d'), 'invoice_status' => ''));
	}));
}

// An open quote past its date reads as expired.
function test_erp_quote_state_open_past_its_date_is_expired()
{
	pg_assert_same('expired', erp_quote_state(array('status' => 'open', 'valid_until' => date('Y-m-d', strtotime('-1 day')), 'invoice_status' => '')));
}

// The e-mail calls a quote valid through its last day, never after it.
function test_erp_quote_mail_text_after_the_last_day()
{
	$text = function ($string) {
		return lang(array('string' => $string, 'vars' => prepare_form_data_for_output('2027-03-02', 'date', false)));
	};
	$quote = array('valid_until' => '2027-03-02');

	pg_assert_same($text('Please find our quote attached. It is valid until {var:1}.'), erp_quote_mail_text($quote, '2027-03-01'), 'the day before');
	pg_assert_same($text('Please find our quote attached. It is valid until {var:1}.'), erp_quote_mail_text($quote, '2027-03-02'), 'the last day');
	pg_assert_same($text('Please find our quote attached. It was valid until {var:1}.'), erp_quote_mail_text($quote, '2027-03-03'), 'the day after');
}

// An open quote without a date never expires.
function test_erp_quote_state_open_without_date_stays_open()
{
	pg_assert_same('open', erp_quote_state(array('status' => 'open', 'valid_until' => '0000-00-00', 'invoice_status' => '')));
}

// An invoiced quote with its draft or invoice in place stays invoiced.
function test_erp_quote_state_invoiced_with_invoice()
{
	pg_assert_same('invoiced', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => 'draft')));
	pg_assert_same('invoiced', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => 'issued')));
	pg_assert_same('invoiced', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => 'paid')));
}

// The draft was deleted: the quote is accepted again.
function test_erp_quote_state_invoiced_draft_deleted_is_accepted()
{
	pg_assert_same('accepted', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => '')));
	pg_assert_same('accepted', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01')));
}

// The invoice was cancelled: the quote is accepted again and can be invoiced once more.
function test_erp_quote_state_invoice_cancelled_is_accepted()
{
	pg_assert_same('accepted', erp_quote_state(array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => 'cancelled')));
}

// A decided quote keeps its decision whatever its date.
function test_erp_quote_state_decided_keeps_status()
{
	foreach (array('accepted', 'rejected', 'cancelled') as $status) {
		pg_assert_same($status, erp_quote_state(array('status' => $status, 'valid_until' => '2000-01-01', 'invoice_status' => '')));
	}
}

// The moves a quote's state allows by hand, as the screen's buttons and the
// external API ask erp_quote_status_refusal() before writing.
function test_erp_quote_status_refusal_follows_the_state()
{
	$open = array('status' => 'open', 'valid_until' => date('Y-m-d', strtotime('+1 day')), 'invoice_status' => '');
	$expired = array('status' => 'open', 'valid_until' => date('Y-m-d', strtotime('-1 day')), 'invoice_status' => '');
	$rejected = array('status' => 'rejected', 'valid_until' => '2000-01-01', 'invoice_status' => '');
	$invoiced = array('status' => 'invoiced', 'valid_until' => '2000-01-01', 'invoice_status' => 'draft');

	foreach (array('accepted', 'rejected', 'cancelled') as $to) {
		pg_assert_same('', erp_quote_status_refusal($open, $to), 'open to ' . $to);
		pg_assert_same('', erp_quote_status_refusal($expired, $to), 'expired to ' . $to);
	}

	pg_assert_same('', erp_quote_status_refusal($expired, 'open'), 'expired opened again');
	pg_assert_true(erp_quote_status_refusal($open, 'open') !== '', 'open to open is refused');
	pg_assert_same('', erp_quote_status_refusal($rejected, 'open'), 'rejected opened again');
	pg_assert_true(erp_quote_status_refusal($rejected, 'accepted') !== '', 'rejected straight to accepted is refused');

	foreach (array('open', 'accepted', 'rejected', 'cancelled') as $to) {
		pg_assert_true(erp_quote_status_refusal($invoiced, $to) !== '', 'invoiced to ' . $to . ' is refused');
	}
}
