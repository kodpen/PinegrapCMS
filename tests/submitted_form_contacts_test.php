<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Deleting submitted forms: their waiting messages leave the queue, and the
 * question says which of their contacts may go too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_contacts.php');

function pg_test_submitted_form_contact(array $row = array())
{
	return $row + array('first_sent_at' => 1000, 'sent_at' => 2000, 'timestamp' => 2001, 'description' => '', 'member_id' => null,
		'affiliate_code' => '', 'affiliate_approved' => '0', 'parasut_contact_id' => '', 'erp_account_id' => '0');
}

function test_submitted_form_contacts_row_reason()
{
	$reason = function (array $row) {
		return pg_submitted_form_contact_row_reason(pg_test_submitted_form_contact($row));
	};

	pg_assert_same('', $reason(array()), 'written by its submission');
	pg_assert_same('', $reason(array('timestamp' => 1000)), 'by the first of two');
	pg_assert_same('', $reason(array('description' => 'typed in the form')), 'a note the form filled in');
	pg_assert_same('note', $reason(array('timestamp' => 5000, 'description' => 'call back')), 'a note written since');
	pg_assert_same('changed', $reason(array('timestamp' => 5000)), 'changed since');
	pg_assert_same('changed', $reason(array('timestamp' => 999)), 'there before the form');
	pg_assert_same('membership', $reason(array('member_id' => 'M1')));
	pg_assert_same('affiliate', $reason(array('affiliate_code' => 'ab')));
	pg_assert_same('erp', $reason(array('erp_account_id' => '4')));
}

// The holders come from the merge's list: one named a trace here must be on
// it, and what a person or the shop made keeps the contact, a holder added
// later included.
function test_submitted_form_contacts_holders()
{
	$holders = array_keys(pg_contact_holders());

	pg_assert_same(array(), array_values(array_diff(pg_submitted_form_contact_traces(), $holders)), 'every trace is a holder');

	foreach (array('orders', 'ws_channels', 'ws_mail_conversations', 'ws_events', 'cart_quotes', 'privacy_requests', 'waiting_tickets', 'volunteers', 'ws_wtable_cells') as $key) {
		pg_assert_true(in_array($key, $holders, true) && !in_array($key, pg_submitted_form_contact_traces(), true), $key . ' keeps the contact');
	}

	$places = pg_submitted_form_contact_address_tables();

	pg_assert_same(array('table' => 'bookings', 'column' => 'email'), $places['bookings'] ?? null, 'a booking names its guest by the address');
	pg_assert_same(array('table' => 'orders', 'column' => 'billing_email_address'), $places['orders'] ?? null);
	pg_assert_false(isset($places['mail_outbox']) || isset($places['email_recipients']), 'what the erasure deletes is no record');
}

function test_submitted_form_contacts_reasons_text()
{
	pg_assert_same('', pg_submitted_form_contacts_reasons_text(array()));
	pg_assert_same(lang('an order') . ' (2), ' . lang('a note') . ' (1)', pg_submitted_form_contacts_reasons_text(array(4 => 'note', 5 => 'order', 9 => 'order')));

	foreach (array('order', 'booking', 'ticket', 'record') as $reason) {
		pg_assert_true(isset(pg_submitted_form_contact_reasons()[$reason]), $reason . ' has words');
	}
}

function test_submitted_form_contacts_question()
{
	pg_assert_same(array('stay' => '', 'check' => null), pg_submitted_form_contacts_question(0, array(), true), 'no contact, no word');

	$question = pg_submitted_form_contacts_question(34, array(7 => 'order', 8 => 'order'), true);
	pg_assert_contains('34', $question['stay'], 'the switch off: all stay');
	pg_assert_contains('32', $question['check']['content'], 'the switch on');
	pg_assert_contains(lang('an order') . ' (2)', $question['check']['content'], 'and why two stay');

	pg_assert_same(null, pg_submitted_form_contacts_question(34, array(), false)['check'], 'no switch without the right');
	pg_assert_contains('34', pg_submitted_form_contacts_question(34, array(), false)['stay'], 'but the number');
	pg_assert_same(null, pg_submitted_form_contacts_question(1, array(7 => 'order'), true)['check'], 'nor when none could go');
}

// The queue is cleared in the one function every door deletes through, and by
// the erasure and the retention rule, which delete the rows themselves.
function test_submitted_form_contacts_messages_leave_with_the_form()
{
	pg_assert_contains('pg_submitted_form_mails_drop(array($form_id));', pg_test_function_source('pg_submitted_form_delete'));

	$privacy = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
	pg_assert_contains('pg_submitted_form_mails_drop($form_ids);', substr($privacy, strpos($privacy, 'function _pg_privacy_erase_apply_forms('), 900));

	// A submission kept for other people's answers loses its texts, and a
	// waiting e-mail would still send them.
	$kept = pg_test_function_source('_pg_privacy_erase_apply_kept_forms');
	pg_assert_contains('pg_submitted_form_mails_drop($form_ids);', $kept);
	pg_assert_true(strpos($kept, 'pg_submitted_form_mails_drop(') < strpos($kept, 'pg_privacy_kept_replace('), 'before the texts go');

	$drop = pg_test_function_source('pg_submitted_form_mails_drop');
	pg_assert_same(3, substr_count($drop, "status = 'queued'"), 'one being sent, sent or given up is left');

	// The mark the queue is searched by is the one the encoder writes, and a
	// message whose own text quotes it does not carry it.
	pg_assert_contains('"source":"form:12"', pg_mail_properties_encode(array('body' => 'x', 'source' => 'form:12')));
	pg_assert_false(strpos(pg_mail_properties_encode(array('body' => '"source":"form:12"')), '"source":"form:12"'));
}

// Delete All Forms has no switch, so its question says how many stay.
function test_submitted_form_contacts_delete_all_names_them()
{
	$list = file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');

	pg_assert_contains("pg_submitted_form_contacts_question((int) (\$mass_contacts_row['contacts'] ?? 0), array(), false)['stay']", $list);
	pg_assert_contains('COUNT(DISTINCT contacts.id)', $list, 'a contact deleted before is not counted');
	pg_assert_contains("pg_form_fee_delete_confirm(trim(\$mass_question . ' ' . \$mass_fee['text']), \$mass_fee['check'])", $list);
}

// The delete screen: nothing goes unasked, the right is asked again, and the
// contacts are read before the forms go and judged after.
function test_submitted_form_contacts_delete_screen()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/delete_submitted_forms.php');

	pg_assert_contains("!empty(\$_POST['delete_contacts']) && (validate_contacts_access(\$user, true) == true)", $source);
	pg_assert_true(strpos($source, '$form_contacts = pg_submitted_form_contacts_read(') < strpos($source, 'pg_submitted_form_delete($form_id, '), 'read before');
	pg_assert_true(strpos($source, 'pg_submitted_form_delete($form_id, ') < strpos($source, 'pg_submitted_form_contacts_delete('), 'deleted after');
	pg_assert_contains('pg_submitted_form_contacts_kept($contacts, array(), $user, $unused)', pg_test_function_source('pg_submitted_form_contacts_delete'), 'asked again at the delete');

	foreach (array('edit_submitted_form.php', 'includes/api/resources/forms.php', 'includes/fn/submitted_form_writes.php') as $door) {
		pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/' . $door), 'pg_submitted_form_contacts_delete'), $door . ' never deletes a contact');
	}
}
