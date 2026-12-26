<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the İYS MESAJ channel (includes/iys/client.php): the schema step
 * of contacts.iys_sms_status, the consent an SMS consent_log row becomes and
 * the number it is for, how İYS's SMS changes are read and matched to the
 * contacts' numbers, and when a pulled refusal is recorded. İYS is not called
 * and no database is used.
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
require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

function iys_sms_test_answer($status, $data)
{
	return pg_iys_answer(array('status' => $status, 'body' => (string) json_encode($data), 'error' => ''));
}

function iys_sms_test_function_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function . ' exists');
	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

// The column is added by the open version's step with the idempotent helpers,
// in the shape of iys_email_status, and the step is called.
function test_iys_sms_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_contact_iys_sms_status();', $file, 'the step is called');

	$step = iys_sms_test_function_source('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_contact_iys_sms_status');
	pg_assert_contains("'iys_sms_status' => \"VARCHAR(16) NOT NULL DEFAULT ''\"", $step);
	pg_assert_contains("install_add_column('contacts', \$column, \$definition)", $step);
	pg_assert_false(stripos($step, 'ALTER TABLE') !== false, 'no bare ALTER');
	pg_assert_false(stripos($step, 'db(') !== false, 'no direct query');
}

// İYS takes a Turkish mobile number as +905xxxxxxxxx; nothing else.
function test_iys_sms_recipient()
{
	pg_assert_same('+905321234567', pg_iys_sms_recipient('0532 123 45 67'));
	pg_assert_same('+905321234567', pg_iys_sms_recipient('+90 (532) 123-45-67'));
	pg_assert_same('+905321234567', pg_iys_sms_recipient('905321234567'));
	pg_assert_same('', pg_iys_sms_recipient('0212 123 45 67'), 'landline');
	pg_assert_same('', pg_iys_sms_recipient('+44 7700 900123'), 'abroad');
	pg_assert_same('', pg_iys_sms_recipient(''), 'none');
	pg_assert_same('', pg_iys_sms_recipient(null), 'null');
}

// An SMS answer becomes a MESAJ consent for the number; the e-mail body is
// unchanged.
function test_iys_sms_consent_body()
{
	pg_assert_same(array(
		'consentDate'   => '2026-10-26 13:00:00',
		'source'        => 'HS_WEB',
		'recipient'     => '+905321234567',
		'recipientType' => 'BIREYSEL',
		'status'        => 'ONAY',
		'type'          => 'MESAJ',
	), pg_iys_sms_consent_body('0532 123 45 67', 'granted', 1793008800));
	pg_assert_same('RET', pg_iys_sms_consent_body('05321234567', 'refused', 1793008800)['status']);
	pg_assert_same(null, pg_iys_sms_consent_body('0212 123 45 67', 'granted', 1793008800), 'landline');
	pg_assert_same(null, pg_iys_sms_consent_body('', 'granted', 1793008800), 'no number');
	pg_assert_same(null, pg_iys_sms_consent_body('05321234567', 'pending', 1793008800), 'pending');
	pg_assert_same(null, pg_iys_sms_consent_body('05321234567', 'granted', 0), 'no date');

	pg_assert_same('EPOSTA', pg_iys_consent_body('ayse@example.com', 'granted', 1793008800)['type'], 'the e-mail body stays');
}

// The number a row is for: the order's billing phone for a checkout answer
// (the box asked about that number), else the contact's mobile number.
function test_iys_sms_push_number()
{
	pg_assert_same('0532 123 45 67', pg_iys_push_number(array('source' => 'preferences', 'phone' => '0532 123 45 67', 'order_phone' => '0533 000 00 00')));
	pg_assert_same('0533 000 00 00', pg_iys_push_number(array('source' => 'checkout', 'phone' => '0532 123 45 67', 'order_phone' => '0533 000 00 00')));
	pg_assert_same('0532 123 45 67', pg_iys_push_number(array('source' => 'checkout', 'phone' => '0532 123 45 67', 'order_phone' => '0212 000 00 00')), 'a billing landline falls back');
	pg_assert_same('0532 123 45 67', pg_iys_push_number(array('source' => 'checkout', 'phone' => '0532 123 45 67', 'order_phone' => null)), 'no order');
	pg_assert_same('', pg_iys_push_number(array('source' => 'registration', 'phone' => null, 'order_phone' => null)));
}

// The push reads the SMS rows only when the column exists; the e-mail rows
// as before.
function test_iys_sms_push_rows_query()
{
	$rows = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_push_rows');
	pg_assert_contains("consent_log.channel IN ('email', 'sms')", $rows);
	pg_assert_contains("(consent_log.source NOT IN ('iys', 'erasure', 'upgrade'))", $rows);
	pg_assert_contains("((consent_log.channel <> 'email') OR (consent_log.source NOT IN ('panel', 'api', 'account_unproven')))", $rows, 'a push says the recipient answered on the site');
	pg_assert_contains("(consent_log.purpose = 'marketing')", $rows);

	$push = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_push');
	pg_assert_contains('iys_sms_status', $push);
	pg_assert_true(strpos($push, "if (!\$app['live'])") < strpos($push, 'pg_iys_token('), 'a dry run returns before any call');

	$run = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_run');
	pg_assert_true(strpos($run, "if (!\$app['live'])") < strpos($run, 'pg_iys_pull('), 'a dry run pulls nothing');
}

// Only MESAJ changes for a Turkish mobile number with a known status are
// read; the e-mail reader leaves them out as before.
function test_iys_sms_changes_parse()
{
	$answer = iys_sms_test_answer(200, array(
		'after' => 'cursor-2',
		'list'  => array(
			array('type' => 'MESAJ', 'status' => 'RET', 'recipient' => '+905321234567', 'consentDate' => '2026-10-26 13:00:00'),
			array('type' => 'MESAJ', 'status' => 'ONAY', 'recipient' => '+905339876543'),
			array('type' => 'EPOSTA', 'status' => 'RET', 'recipient' => 'ayse@example.com'),
			array('type' => 'ARAMA', 'status' => 'RET', 'recipient' => '+905321234567'),
			array('type' => 'MESAJ', 'status' => 'BEKLIYOR', 'recipient' => '+905321234567'),
			array('type' => 'MESAJ', 'status' => 'RET', 'recipient' => '+442071234567'),
			array('type' => 'MESAJ', 'status' => 'RET', 'recipient' => array('x')),
			'junk',
		),
	));

	pg_assert_same(array(
		array('number' => '905321234567', 'status' => 'refused', 'at' => 1793008800),
		array('number' => '905339876543', 'status' => 'approved', 'at' => 0),
	), pg_iys_sms_changes_parse($answer));
	pg_assert_same(array(array('email' => 'ayse@example.com', 'status' => 'refused', 'at' => 0)), pg_iys_changes_parse($answer)['changes'], 'the e-mail reader is unchanged');
	pg_assert_same(array(), pg_iys_sms_changes_parse(iys_sms_test_answer(500, array())));
}

// The stored forms a number may take once separators are dropped, so one
// query finds the contacts; pg_sms_number() confirms each.
function test_iys_sms_number_variants()
{
	$variants = pg_iys_number_variants('905321234567');

	foreach (array('5321234567', '05321234567', '905321234567', '+905321234567', '00905321234567', '+9005321234567') as $form) {
		pg_assert_true(in_array($form, $variants, true), $form);
		pg_assert_same('905321234567', pg_sms_number($form), $form . ' reads back');
	}

	pg_assert_same(array(), pg_iys_number_variants('447700900123'), 'only Turkish mobiles');
	pg_assert_same(array(), pg_iys_number_variants(''), 'none');
}

// A pulled refusal is recorded only for a contact whose last SMS answer here
// is a yes, so sending stops; an approval never records a yes.
function test_iys_sms_refusal_needed()
{
	pg_assert_true(pg_iys_sms_refusal_needed(array('sms:marketing' => array('status' => 'granted'))));
	pg_assert_false(pg_iys_sms_refusal_needed(array('sms:marketing' => array('status' => 'refused'))), 'already refused');
	pg_assert_false(pg_iys_sms_refusal_needed(array()), 'never asked');
	pg_assert_false(pg_iys_sms_refusal_needed(array('email:marketing' => array('status' => 'granted'))), 'the e-mail answer is not the SMS one');

	$apply = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_apply_sms_changes');
	pg_assert_contains("'channel'    => 'sms'", $apply);
	pg_assert_contains("'source'     => 'iys'", $apply);
	pg_assert_contains("\$change['status'] === 'refused'", $apply);
}

// A pulled change reaches every contact sending to the number would read: a
// contact whose checkout answer was about the billing phone of their latest
// order (and whose own mobile number is another one, or none) is found as
// well, each contact once per number.
function test_iys_sms_change_reaches_checkout_contacts()
{
	$grouped = pg_iys_sms_contacts_by_number(array(
		array('id' => '4', 'email_address' => 'a@example.com', 'phone' => '0532 123 45 67'),
		array('id' => '7', 'email_address' => 'b@example.com', 'phone' => '+90 (532) 123-45-67'),
		array('id' => '4', 'email_address' => 'a@example.com', 'phone' => '05321234567'),
		array('id' => '9', 'email_address' => 'c@example.com', 'phone' => '0212 123 45 67'),
		'not a row',
	));

	pg_assert_same(array('905321234567'), array_map('strval', array_keys($grouped)), 'a landline is no SMS number');
	pg_assert_same(array(4, 7), array_map('intval', array_column($grouped['905321234567'], 'id')), 'each contact once');
	pg_assert_same(array(), pg_iys_sms_contacts_by_number(array()), 'none');

	$apply = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_apply_sms_changes');
	pg_assert_contains("pg_sms_number_sql('mobile_phone')", $apply, 'contacts by their mobile number');
	pg_assert_contains("pg_sms_number_sql('orders.billing_phone_number')", $apply, 'contacts by the billing phone of their latest order');
	pg_assert_contains("pg_sms_checkout_order_sql('orders')", $apply, 'the latest placed order only');
	pg_assert_contains("(consent_log.source = 'checkout')", $apply, 'only a contact who answered at a checkout');
	pg_assert_contains('pg_iys_sms_contacts_by_number($found)', $apply);

	// The same contacts the permission check reads before sending.
	$permission = iys_sms_test_function_source('includes/fn/sms.php', 'pg_sms_marketing_contacts_found');
	pg_assert_contains("pg_sms_number_sql('orders.billing_phone_number')", $permission);
	pg_assert_contains("(consent_log.source = 'checkout')", $permission);
}

// The billing phone a checkout answer was about is the one of the contact's
// latest placed order: a logged-in visitor's open basket (an incomplete order
// linked to the contact) is passed over, and the push, the permission check
// and the İYS changes read the same order.
function test_iys_sms_checkout_order_skips_open_basket()
{
	$sql = pg_sms_checkout_order_sql('orders');
	pg_assert_contains("(orders.status <> 'incomplete')", $sql, 'the order itself is placed');
	pg_assert_contains("SELECT MAX(latest.id) FROM orders AS latest WHERE (latest.contact_id = orders.contact_id) AND (latest.status <> 'incomplete')", $sql, 'the latest placed order');
	pg_assert_contains('(other.id = (SELECT MAX(latest.id) FROM orders AS latest WHERE (latest.contact_id = other.contact_id)', pg_sms_checkout_order_sql('other'), 'the alias is used');

	$functions = array(
		array('includes/fn/sms.php', 'pg_sms_marketing_contacts_found'),
		array('includes/iys/client.php', 'pg_iys_apply_sms_changes'),
		array('includes/iys/client.php', 'pg_iys_push_rows'),
	);

	foreach ($functions as $function) {
		$source = iys_sms_test_function_source($function[0], $function[1]);
		pg_assert_contains("pg_sms_checkout_order_sql('orders')", $source, $function[1] . ' reads the latest placed order');
		pg_assert_true(strpos($source, 'ORDER BY orders.id DESC') === false, $function[1] . ' has no own latest-order rule');
		pg_assert_true(strpos($source, 'WHERE latest.contact_id = orders.contact_id)') === false, $function[1] . ' has no own latest-order rule');
	}
}

// A change pulled from İYS that is older than the contact's own latest answer
// here is passed over: a person who refused through İYS in the morning and
// opted in again at a checkout that afternoon had the morning refusal read
// after the afternoon's ONAY was pushed, and was opted out of e-mail (and
// refused for SMS) although their newest answer was a yes.
function test_iys_change_older_than_answer_here_is_passed_over()
{
	$current = array(
		'email:marketing' => array('status' => 'granted', 'created_at' => 1793030400),
		'sms:marketing'   => array('status' => 'granted', 'created_at' => 1793030400),
	);

	pg_assert_true(pg_iys_change_outdated($current, 'email:marketing', 1793008800), 'older refusal');
	pg_assert_true(pg_iys_change_outdated($current, 'sms:marketing', 1793008800), 'older SMS refusal');
	pg_assert_false(pg_iys_change_outdated($current, 'email:marketing', 1793030400), 'the answer pushed from here');
	pg_assert_false(pg_iys_change_outdated($current, 'email:marketing', 1793052000), 'newer');
	pg_assert_false(pg_iys_change_outdated($current, 'email:marketing', 0), 'no date: applied as before');
	pg_assert_false(pg_iys_change_outdated(array(), 'email:marketing', 1793008800), 'no answer here');

	// Both appliers read it for every contact before writing anything.
	foreach (array('pg_iys_apply_change' => "'email:marketing'", 'pg_iys_apply_sms_changes' => "'sms:marketing'") as $function => $key) {
		$source = iys_sms_test_function_source('includes/iys/client.php', $function);
		pg_assert_true(strpos($source, 'pg_iys_change_outdated(') !== false, $function);
		pg_assert_true(strpos($source, $key) !== false, $function);
	}
}

// A refusal goes to İYS for every number marketing to the contact is sent
// to: the mobile number and the checkout billing phone. Pushed for one
// number alone, the yes a checkout pushed for the billing phone stayed in
// İYS after the person said no on another screen or by a stop word.
function test_iys_sms_push_numbers()
{
	$yes = array('source' => 'account', 'status' => 'granted', 'phone' => '0532 123 45 67', 'order_phone' => '0533 000 00 00');
	pg_assert_same(array('0532 123 45 67'), pg_iys_push_numbers($yes), 'a yes goes with the number it was asked about');
	pg_assert_same(array('0533 000 00 00'), pg_iys_push_numbers(array('source' => 'checkout') + $yes), 'a checkout yes with the billing phone');
	pg_assert_same(array(), pg_iys_push_numbers(array('source' => 'signup', 'status' => 'granted', 'phone' => null, 'order_phone' => null)), 'no number');

	$no = array('source' => 'message', 'status' => 'refused', 'phone' => '0532 123 45 67', 'order_phone' => '0533 000 00 00');
	pg_assert_same(array('0532 123 45 67', '0533 000 00 00'), pg_iys_push_numbers($no), 'a refusal for both numbers');
	pg_assert_same(array('0533 000 00 00'), pg_iys_push_numbers(array('phone' => '') + $no), 'a contact with the billing phone alone');
	pg_assert_same(array('0532 123 45 67'), pg_iys_push_numbers(array('order_phone' => '+90 532 123 4567') + $no), 'one number in two forms once');
	pg_assert_same(array('0532 123 45 67'), pg_iys_push_numbers(array('order_phone' => '0212 000 00 00') + $no), 'a landline is no İYS recipient');
	pg_assert_same(array(), pg_iys_push_numbers(array('phone' => null, 'order_phone' => null) + $no), 'none');

	// The rows carry the billing phone for a refusal of a contact who
	// answered at a checkout, and the push sends each number's consent.
	$rows = iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_push_rows');
	pg_assert_contains("(consent_log.status = 'refused')", $rows);
	pg_assert_contains("(asked.source = 'checkout')", $rows);
	pg_assert_contains('pg_iys_push_numbers($row)', iys_sms_test_function_source('includes/iys/client.php', 'pg_iys_push'));
}
