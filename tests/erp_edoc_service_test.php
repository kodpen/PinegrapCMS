<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of the e-document service
 * (includes/erp/edoc/service.php): when a new send would duplicate a record
 * the provider already holds, when the repair form's carrier is refused,
 * and when a send that stopped may go again.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');

// A record the provider holds is never created a second time: a draft there,
// and one a later step failed on while its id is still on the row (the
// conversion job that failed at Paraşüt). Without an id nothing was written
// there, and a rejected document is answered with a new one.
function test_erp_edoc_invoice_held_refusal()
{
	pg_assert_contains('already at the provider as a draft', erp_edoc_invoice_held_refusal(array('edoc_status' => 'created', 'edoc_external_id' => '5001')));

	$held = erp_edoc_invoice_held_refusal(array('edoc_status' => 'error', 'edoc_external_id' => '5001'));
	pg_assert_contains('still holds the document (id 5001)', $held, 'a failed later step keeps the record');
	pg_assert_contains('Ask after its status', $held);
	pg_assert_contains('id 5001', erp_edoc_invoice_held_refusal(array('edoc_status' => 'error', 'edoc_external_id' => ' 5001 ')), 'the id trimmed');

	pg_assert_same('', erp_edoc_invoice_held_refusal(array('edoc_status' => 'error', 'edoc_external_id' => '')), 'a send that failed before the provider wrote anything');
	pg_assert_same('', erp_edoc_invoice_held_refusal(array('edoc_status' => 'error')), 'an old row without the column');
	pg_assert_same('', erp_edoc_invoice_held_refusal(array('edoc_status' => 'none', 'edoc_external_id' => '')));
	pg_assert_same('', erp_edoc_invoice_held_refusal(array('edoc_status' => 'rejected', 'edoc_external_id' => '5001')), 'a rejected document is answered with a new one');
}

// A send whose request ended inside the driver call leaves the row at
// 'sending' with no provider id, and nothing else ever writes it again. Past
// fifteen minutes it is taken for a send that stopped; a fresh one is a send
// still in flight (a second click stops at the gate), and one with an id is
// asked after at the provider.
function test_erp_edoc_invoice_send_stalled()
{
	$now = 1790000000;
	$row = array('edoc_status' => 'sending', 'edoc_external_id' => '', 'updated_at' => (string) ($now - 901));

	pg_assert_true(erp_edoc_invoice_send_stalled($row, $now), 'a send that stopped more than fifteen minutes ago');
	pg_assert_true(erp_edoc_invoice_send_stalled(array('edoc_status' => 'sending', 'edoc_external_id' => ' ', 'updated_at' => $now - 3600), $now), 'a blank id is no id');
	pg_assert_false(erp_edoc_invoice_send_stalled(array('updated_at' => (string) ($now - 900)) + $row, $now), 'fifteen minutes to the second is still in flight');
	pg_assert_false(erp_edoc_invoice_send_stalled(array('updated_at' => (string) ($now - 5)) + $row, $now), 'a send in flight');
	pg_assert_false(erp_edoc_invoice_send_stalled(array('edoc_external_id' => '5001') + $row, $now), 'a row with an id is asked after');

	foreach (array('none', 'error', 'created', 'sent', 'accepted', 'rejected', 'cancelled') as $status) {
		pg_assert_false(erp_edoc_invoice_send_stalled(array('edoc_status' => $status) + $row, $now), $status);
	}

	pg_assert_true(erp_edoc_invoice_send_stalled($row), 'judged by the clock when no time is given');
}

// The doors that refuse a 'sending' row let a stalled one through: the send
// gate (screen, order card, bulk send) and the order card's waiting step,
// whose status question a row without an id can never answer. What is asked
// before it goes again: test_erp_edoc_unclear_is_asked_on_every_screen().
function test_erp_edoc_stalled_send_is_offered_again()
{
	$service = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$from = strpos($service, 'function erp_edoc_invoice_can_send(');
	$gate = substr($service, $from, strpos($service, "\n}\n", $from) - $from);

	pg_assert_true(strpos($gate, "array('queued', 'sending', 'sent', 'accepted'), true) && !erp_edoc_invoice_send_stalled(\$invoice)) {") !== false, 'the send gate');

	$flow = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	pg_assert_true(strpos($flow, "elseif (in_array(\$status, array('queued', 'sending', 'sent'), true) && !erp_edoc_invoice_send_stalled(\$invoice)) {") !== false, 'the order card waits only for a send in flight');
}

// The mark of a hand-over that got no answer: read as a question, never shown.
function test_erp_edoc_hand_over_mark()
{
	pg_assert_same(array(true, 'The hand-over to GİB ended without an answer.'), array(erp_edoc_invoice_hand_over_unclear(array('edoc_error' => '[?]')), erp_edoc_invoice_last_message(array('edoc_error' => '[?]'))), 'the process died');
	pg_assert_same(array(true, 'timed out'), array(erp_edoc_invoice_hand_over_unclear(array('edoc_error' => '[?] timed out')), erp_edoc_invoice_last_message(array('edoc_error' => '[?] timed out'))), 'no answer');
	pg_assert_same(array(false, 'refused [?]'), array(erp_edoc_invoice_hand_over_unclear(array('edoc_error' => 'refused [?]')), erp_edoc_invoice_last_message(array('edoc_error' => 'refused [?]'))), 'an answer');
	pg_assert_same(array(false, ''), array(erp_edoc_invoice_hand_over_unclear(array()), erp_edoc_invoice_last_message(array())));

	pg_assert_false(erp_edoc_invoice_unclear_confirmed(41));
	erp_edoc_invoice_unclear_confirm(41);
	pg_assert_same(array(true, false), array(erp_edoc_invoice_unclear_confirmed(41), erp_edoc_invoice_unclear_confirmed(42)), 'a yes is for its own invoice');
}

// The list and the order's card name the reason instead of offering the step;
// the invoice screen alone asks and sends the yes. None prints the column raw.
function test_erp_edoc_unclear_is_asked_on_every_screen()
{
	foreach (array('erp_invoices.php', 'includes/erp/order_flow.php', 'edit_erp_invoice.php', 'includes/erp/api_edocument.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('erp_edoc_invoice_send_unclear($invoice)', $source, $file);
		pg_assert_contains('erp_edoc_invoice_hand_over_unclear($invoice)', $source, $file);
		pg_assert_same(in_array($file, array('edit_erp_invoice.php', 'includes/erp/api_edocument.php'), true), strpos($source, 'erp_edoc_invoice_unclear_confirm(') !== false, $file . ': who may confirm');
	}

	foreach (array('edit_erp_invoice.php', 'includes/erp/api_edocument.php', 'includes/erp/drawer.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), "['edoc_error']"), $file);
	}
}

// A number whose check digits do not add up is refused before the provider is
// asked: it costs a request (İşbaşı counts its reads) and the answer, "not
// registered for e-Invoice, goes as an e-Archive", sends a mistyped number on
// as a valid buyer. The refusal comes before the provider is looked up.
function test_erp_edoc_taxpayer_lookup_refuses_wrong_check_digits()
{
	$vkn = erp_edoc_taxpayer_lookup('1234567891');
	pg_assert_false($vkn['success'], 'a VKN with a wrong check digit');
	pg_assert_contains('check digits', $vkn['error']);

	$tckn = erp_edoc_taxpayer_lookup('10000000147');
	pg_assert_false($tckn['success'], 'a TCKN with a wrong check digit');
	pg_assert_contains('check digits', $tckn['error']);

	pg_assert_contains('10 digits', erp_edoc_taxpayer_lookup('123')['error'], 'the length is still told first');

	pg_assert_true(erp_edoc_tax_number_valid('1234567808'), 'the test VKN passes the check');
	pg_assert_true(erp_edoc_tax_number_valid('10000000146'), 'the test TCKN passes the check');
	pg_assert_false(strpos(erp_edoc_taxpayer_lookup('1234567808')['error'], 'check digits') !== false, 'a valid number goes on');
}

// The repair form posts both carrier keys even when it does not draw the
// carrier boxes, as empty strings. A buyer-only repair is not held back by the
// carrier already stored on the invoice; a carrier that was typed is checked
// as the pair it will be sent as, the empty box completed from the stored one.
function test_erp_edoc_fix_carrier_refusal_only_for_a_typed_carrier()
{
	$blank = array('tax_office' => 'Kadıköy', 'carrier_title' => '', 'carrier_vkn' => '');
	$mistyped = array('carrier_title' => 'Aras Kargo', 'carrier_vkn' => '1234567891');
	$courier = array('carrier_title' => 'Kurye', 'carrier_vkn' => '10000000146');

	pg_assert_same(null, erp_edoc_fix_carrier_refusal($blank, $mistyped), 'a stored carrier that fails the check digits does not block the buyer');
	pg_assert_same(null, erp_edoc_fix_carrier_refusal($blank, $courier), 'a stored TCKN with a one-word title does not block the buyer');
	pg_assert_same(null, erp_edoc_fix_carrier_refusal(array('tax_office' => 'Kadıköy'), $mistyped), 'no carrier keys at all');
	pg_assert_same(null, erp_edoc_fix_carrier_refusal(array('carrier_title' => ' ', 'carrier_vkn' => ' '), $mistyped), 'spaces are not a typed carrier');

	$vkn = erp_edoc_fix_carrier_refusal(array('carrier_title' => '', 'carrier_vkn' => '1234567891'), array('carrier_title' => 'Aras Kargo', 'carrier_vkn' => ''));
	pg_assert_same('carrier_vkn', $vkn['field'] ?? '', 'a typed VKN is still checked');
	pg_assert_contains('check digits', $vkn['error'] ?? '');
	pg_assert_false($vkn['success'] ?? true);

	$title = erp_edoc_fix_carrier_refusal(array('carrier_title' => 'Kurye', 'carrier_vkn' => ''), array('carrier_title' => '', 'carrier_vkn' => '10000000146'));
	pg_assert_same('carrier_title', $title['field'] ?? '', 'a typed title is paired with the stored TCKN');
	pg_assert_contains('first name and surname', $title['error'] ?? '');

	pg_assert_same('carrier_vkn', erp_edoc_fix_carrier_refusal(array('carrier_vkn' => erp_edoc_final_consumer_tckn()), array())['field'] ?? '', 'the final-consumer number is never the carrier');

	pg_assert_same(null, erp_edoc_fix_carrier_refusal(array('carrier_title' => 'Ali Veli', 'carrier_vkn' => ''), $courier), 'a person with the stored TCKN');
	pg_assert_same(null, erp_edoc_fix_carrier_refusal(array('carrier_title' => '', 'carrier_vkn' => '1234567808'), $mistyped), 'a corrected VKN with the stored title');
}

// Cancelling an invoice whose send got no answer ('error', no provider id)
// asks the driver, which may find the record that send wrote and take it
// back; its refusal stops the cancel. A row the provider never saw ('none')
// and one it answered with a rejection are still let go without a call.
function test_erp_edoc_provider_cancel_asks_the_driver_after_an_unanswered_send()
{
	$service = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$from = strpos($service, 'function erp_edoc_invoice_provider_cancel(');
	$cancel = substr($service, $from, strpos($service, "\n}\n", $from) - $from);
	$early = strpos($cancel, "if ((\$external_id === '') && in_array((string) \$invoice['edoc_status'], array('none', 'error', 'rejected'), true)) {");
	$asked = strpos($cancel, "if (((string) \$invoice['edoc_status'] === 'error') && (\$provider !== '') && erp_edoc_supports('cancel_invoice', \$provider)) {");
	$called = strpos($cancel, "\$result = erp_edoc_call('cancel_invoice', array(\$invoice, (string) \$reason), \$provider);");
	$refused = strpos($cancel, "? array('success' => false, 'message' => '', 'error' => (string) \$result['error'])");
	$check = strpos($cancel, '$check = erp_edoc_invoice_cancellable($invoice);');

	pg_assert_true(($early !== false) && ($asked !== false) && ($early < $asked), 'an error row without an id goes to the driver');
	pg_assert_true(($called !== false) && ($asked < $called) && ($called < $check), 'before the general path');
	pg_assert_true(($refused !== false) && ($called < $refused), 'the driver\'s refusal stops the cancel');
}

// The row is marked 'sending' only where it still stands as the gate read
// it: two sends that both passed the gate (a double click, a bulk send beside
// the invoice screen) would otherwise both reach the provider and leave two
// records there. The second one's UPDATE matches no row and it stops.
function test_erp_edoc_invoice_send_claim_where()
{
	$where = erp_edoc_invoice_send_claim_where(array('id' => '42', 'edoc_status' => 'none', 'edoc_external_id' => '', 'updated_at' => '1700000000'));
	pg_assert_contains("id = '42'", $where);
	pg_assert_contains("edoc_status = 'none'", $where, 'the status the gate read');
	pg_assert_contains("edoc_external_id = ''", $where, 'the id the gate read');
	pg_assert_contains("updated_at = '1700000000'", $where, 'a stalled send is claimed once: the first claim moves updated_at');

	$where = erp_edoc_invoice_send_claim_where(array('id' => 7, 'edoc_status' => 'rejected', 'edoc_external_id' => "50'01", 'updated_at' => 5));
	pg_assert_contains("edoc_status = 'rejected'", $where);
	pg_assert_contains("edoc_external_id = '50\\'01'", $where, 'escaped');

	$where = erp_edoc_invoice_send_claim_where(array('id' => 9));
	pg_assert_contains("edoc_status = 'none'", $where, 'an old row without the columns');
	pg_assert_contains("updated_at = '0'", $where);
}

// The send claims the row with that condition and stops when it matched none.
function test_erp_edoc_invoice_send_stops_when_the_claim_fails()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$start = strpos($source, "\nfunction erp_edoc_invoice_send(");
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
	$claim = strpos($body, 'erp_edoc_invoice_send_claim_where($invoice)');
	$affected = strpos($body, 'mysqli_affected_rows(db::$con) !== 1');
	$call = strpos($body, "erp_edoc_call('send_invoice'");

	pg_assert_true(($claim !== false) && ($affected !== false) && ($claim < $affected) && ($affected < $call), 'claimed before the provider is called');
}

// A line at 0% VAT with no exemption code is refused before anything is
// written: before the row is claimed (it stays as it was, to be sent again
// once a code is set) and before the driver is called, so no record is
// opened at the provider. The codes are resolved before the driver reads the
// lines, so a store default set since the issue goes with the document.
function test_erp_edoc_invoice_send_refuses_a_zero_rated_line_without_a_code_first()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$start = strpos($source, "\nfunction erp_edoc_invoice_send(");
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
	$lines = strpos($body, 'erp_edoc_invoice_lines_exemption($lines)');
	$refused = strpos($body, "if (\$exemption['refusal'] !== '') {");
	$claim = strpos($body, 'erp_edoc_invoice_send_claim_where($invoice)');
	$call = strpos($body, "erp_edoc_call('send_invoice', array(\$invoice, \$exemption['lines']");

	pg_assert_true(($lines !== false) && ($refused !== false) && ($lines < $refused), 'the lines are checked');
	pg_assert_true(($claim !== false) && ($refused < $claim), 'before the row is claimed');
	pg_assert_true(($call !== false) && ($claim < $call), 'the driver gets the resolved lines');

	$from = strpos($source, "\nfunction erp_edoc_invoice_lines_exemption(");
	pg_assert_true($from !== false, 'one check for every driver');
	$helper = ($from !== false) ? substr($source, $from, strpos($source, "\n}\n", $from) - $from) : '';
	$resolve = strpos($helper, 'erp_vat_line_exemption_code($line)');
	$refusal = strpos($helper, 'erp_vat_exemption_missing_refusal(');
	$write = strpos($helper, 'UPDATE erp_invoice_items');

	pg_assert_true(($resolve !== false) && ($refusal !== false) && ($resolve < $refusal), 'resolved as the issue resolves it, then checked');
	pg_assert_true(($write !== false) && ($refusal < $write), 'nothing is written when a line is refused');
}

// A draft the provider holds is handed to GİB only for an invoice that still
// stands here. An invoice cancelled while its draft was at the provider (a
// send that answered after the cancel) kept the Hand to GİB button and the
// bulk action, and the hand-over made a legal document of a cancelled one.
function test_erp_edoc_invoice_submit_refusal()
{
	$row = array('status' => 'issued', 'edoc_provider' => 'isbasi', 'edoc_external_id' => '1966', 'edoc_status' => 'created');

	pg_assert_same('', erp_edoc_invoice_submit_refusal($row), 'a draft at the provider');
	pg_assert_same('', erp_edoc_invoice_submit_refusal(array('status' => 'paid') + $row), 'a paid invoice');
	pg_assert_contains('cancelled here', erp_edoc_invoice_submit_refusal(array('status' => 'cancelled') + $row), 'a cancelled invoice');
	pg_assert_true(erp_edoc_invoice_submit_refusal(array('status' => 'draft') + $row) !== '', 'a draft invoice');
	pg_assert_contains('has not been sent', erp_edoc_invoice_submit_refusal(array('edoc_external_id' => '') + $row));
	pg_assert_contains('has not been sent', erp_edoc_invoice_submit_refusal(array('edoc_provider' => '') + $row));
	pg_assert_contains('already gone', erp_edoc_invoice_submit_refusal(array('edoc_status' => 'sent') + $row));
	pg_assert_contains('already gone', erp_edoc_invoice_submit_refusal(array('edoc_status' => 'accepted') + $row));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	pg_assert_true(strpos($screen, "(\$edoc_status === 'created') && (erp_edoc_invoice_submit_refusal(\$invoice) === '')") !== false, 'the screen offers the hand-over by the same gate');
	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_invoices.php');
	pg_assert_true((strpos($list, "!== 'created')") !== false) && (strpos($list, 'erp_edoc_invoice_submit_refusal($invoice)') !== false), 'so does the bulk action');
}

// Two hand-overs of one draft at once: the row says 'sent' only after the
// provider answered, so the second one read a draft as well and handed it over
// again. One lock an invoice, taken without a wait before the row is read, and
// no caller reaches the driver beside it.
function test_erp_edoc_invoice_submit_is_held_to_one_at_a_time()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$start = strpos($source, "\nfunction erp_edoc_invoice_submit(");
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
	$lock = strpos($body, "erp_start_lock('edoc_submit', (int) \$invoice_id, 0)");
	$run = strpos($body, 'erp_edoc_invoice_submit_now(');
	$free = strpos($body, "erp_start_unlock('edoc_submit'");

	pg_assert_true(($lock !== false) && ($run !== false) && ($lock < $run), 'the lock comes first, without a wait');
	pg_assert_true(($free !== false) && (strpos($body, 'finally') !== false) && ($run < $free), 'given back whatever happens');
	pg_assert_true(strpos(substr($body, 0, (int) $lock), 'SELECT') === false, 'the row is not read before the lock');
	pg_assert_same(1, substr_count($source, 'erp_edoc_invoice_submit_now((int)'), 'reached through the lock alone');
	pg_assert_same(1, substr_count($source, "erp_edoc_call('submit_invoice'"), 'one place calls the driver');
}

// A send still in flight (marked 'sending' a moment ago, no provider id yet)
// is not cancelled under it: the drivers saw no id and said "nothing there",
// the invoice was cancelled here, and the send then wrote its draft onto the
// cancelled row. A send that stopped long ago is the driver's to look for.
function test_erp_edoc_invoice_cancellable_waits_for_a_send_in_flight()
{
	$row = array('edoc_provider' => 'isbasi', 'edoc_external_id' => '', 'edoc_status' => 'sending', 'updated_at' => (string) (time() - 5));

	$check = erp_edoc_invoice_cancellable($row);
	pg_assert_false($check['ok'], 'a send in flight');
	pg_assert_contains('being sent', $check['reason']);
	pg_assert_same('isbasi', $check['provider']);
}

// When the provider will not take the document back (an e-Invoice that has
// gone to GİB, a send in flight), the invoice screen used to drop the
// Cancel button without a word. Its reason is printed under a disabled one.
function test_erp_edoc_invoice_screen_says_why_it_is_not_cancelled()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');

	pg_assert_true(strpos($screen, "'provider_reason'  => empty(\$provider_cancellable['ok']) ? (string) \$provider_cancellable['reason'] : '',") !== false, 'the provider\'s reason is the note');
	pg_assert_true(strpos($screen, "((!\$can_cancel && (\$cancel_note !== ''))\n                            ? '<button type=\"button\" class=\"btn my-1 btn-outline theme-danger\" disabled aria-describedby=\"erp_cancel_note\">") !== false, 'a disabled button beside it');
	pg_assert_true(strpos($screen, "((\$can_return || \$can_cancel || (\$cancel_note !== ''))") !== false, 'the button row is drawn for it');
}
