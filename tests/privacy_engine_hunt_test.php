<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose records the personal data export reads, what the erasure
 * takes with a person and what the retention rules leave alone
 * (includes/fn/privacy.php, privacy_export.php, privacy_retention.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/email_sql.php');

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');

// A counter sale keeps the cashier in user_id, and a submission entered in
// the panel the staff member: neither is theirs, so an export of the cashier
// never holds the buyer's order or somebody else's submission.
function test_privacy_export_reads_only_the_persons_orders_and_forms()
{
	$orders = pg_privacy_export_orders_where(array(7), array(12), array('ali@example.com'), true);

	pg_assert_same("((`user_id` IN (7) AND (type <> 'local')) OR `contact_id` IN (12) OR `billing_email_address` = 'ali@example.com')", pg_test_email_sql_plain($orders), 'counter sales by contact or address only');
	pg_assert_same('(`user_id` IN (7))', pg_privacy_export_orders_where(array(7), array(), array(), false), 'a site without the type column');
	pg_assert_same('', pg_privacy_export_orders_where(array(), array(), array(), true), 'nothing to look for');

	$forms = pg_privacy_export_forms_where(array(7), array(12), array(40), 'f.');

	pg_assert_same('((`f`.`user_id` IN (7) AND (f.contact_id = 0) AND (f.ip_address <> 0)) OR `f`.`contact_id` IN (12) OR `f`.`id` IN (40))', $forms, 'sent from the site for nobody else');
	pg_assert_same('', pg_privacy_export_forms_where(array(), array(), array(), 'f.'), 'nothing to look for');

	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains("pg_privacy_export_orders_where(\$user_ids, \$contact_ids, \$emails, pg_schema_has('orders', 'type'), \$meant)", $collect, 'the orders section');
	pg_assert_contains("pg_privacy_export_forms_where(\$user_ids, \$contact_ids, \$form_ids, 'f.', \$erase_scope['member_ids'])", $collect, 'the submissions section');
	pg_assert_contains("(id <> '\" . \$walkin . \"')", pg_test_function_source('pg_privacy_person_accounts'), 'never the shared walk-in account, whose documents are everybody\'s');
}

// A form submission past its period loses only the files it owns: a library
// picture chosen for the record, or a file another record names, stays, and
// an upload only its History names goes with it, as in an erasure.
function test_privacy_forms_rule_deletes_only_the_files_the_record_owns()
{
	$files = pg_test_function_source('pg_privacy_erase_form_file_ids');

	pg_assert_contains('pg_record_files_owned(', $files, 'the uploads the records own');
	pg_assert_contains('pg_record_revision_files_unnamed(', $files, 'and those only their History names');

	$rule = pg_test_function_source('pg_privacy_rule_one');

	pg_assert_contains('pg_privacy_erase_form_file_ids(', $rule, 'the rule asks what the erasure asks');
	pg_assert_false(strpos($rule, 'SELECT file_id FROM form_data') !== false, 'never every file the answers name');
	pg_assert_contains('pg_privacy_erase_form_file_ids(', pg_test_function_source('pg_privacy_erase_scope'), 'the erasure scope');
}

// A person who booked, came to an appointment, wrote in the site's chat, by
// WhatsApp or to a mail box, or answered a survey in the period is not
// passive: none of these writes the contact, an order or a sign-in.
function test_privacy_passive_contacts_rule_reads_bookings_and_messages()
{
	$scope = array('order_ids' => array(4), 'form_ids' => array(5), 'contact_ids' => array(7), 'user_ids' => array(9), 'emails' => array('a@example.com'), 'phones' => array('905321112233'), 'feedback_hashes' => array('abc'));
	$checks = array();

	foreach (pg_privacy_rule_activity_checks($scope) as $check) {
		$checks[$check[0] . '.' . $check[1]] = pg_test_email_sql_plain($check[2]);
	}

	foreach (array('bookings.created_at', 'bookings.start_at') as $key) {
		pg_assert_same("(`user_id` IN (9) OR `email` = 'a@example.com')", $checks[$key] ?? '', $key);
	}

	pg_assert_same("(`party_email` = 'a@example.com' OR `initiator_user_id` IN (9))", $checks['chat_conversations.last_message_at'] ?? '', 'a chat on the site');
	pg_assert_same("(`from_number` IN ('905321112233') OR `contact_id` IN (7))", $checks['whatsapp_inbox.received_at'] ?? '', 'a WhatsApp message received');
	pg_assert_same("(`customer_email` = 'a@example.com' OR `contact_id` IN (7) OR `user_id` IN (9))", $checks['ws_mail_conversations.last_in_at'] ?? '', 'a mail received');
	pg_assert_same("(`contact_id` IN (7) OR `person_hash` IN ('abc'))", $checks['feedback_responses.answered_at'] ?? '', 'a survey answered');
}

// An erased account takes with it all that a deleted account takes: what
// pg_user_delete() removes is an entry of the erasure or done by its account
// step, so a thing added to one side fails here until the other has it.
function test_privacy_erase_account_takes_what_a_deleted_account_takes()
{
	$delete = pg_test_function_source('pg_user_delete');
	$step = pg_test_function_source('_pg_privacy_erase_apply_user');
	$tables = array_keys(pg_privacy_erase_tables());

	// The functions pg_user_delete() calls whose work an entry does.
	$entries = array(
		'pg_mfa_reset'               => 'user_mfa',
		'pg_signin_identities_forget' => 'user_identities',
		'pg_wishlist_forget_user'    => 'wishlist_items',
		'pg_comment_likes_forget_user' => 'comment_likes',
		'pg_record_likes_forget_user' => 'record_likes',
		'pg_stock_notify_forget_user' => 'stock_notify',
		'pg_site_push_forget_user'   => 'site_push_subscription',
		'pg_data_site_forget_user'   => 'ws_wtable_site_people',
		'pg_credit_forget_user'      => 'store_credit',
		'pg_course_forget_user'      => 'course_progress',
		'pg_privacy_own_notes_erase' => 'ws_notes',
		'pg_privacy_own_talks_erase' => 'ws_own_talks',
	);

	preg_match_all('/\b(\w*(?:_forget|_forget_user|_revoke_user|_mfa_reset|_user_deleted|_doors_close|_own_notes_erase|_own_talks_erase))\(/', $delete, $calls);
	pg_assert_true(count(array_unique($calls[1])) >= 12, 'the calls are read');

	foreach (array_unique($calls[1]) as $call) {
		if (isset($entries[$call])) {
			pg_assert_true(in_array($entries[$call], $tables, true), $call . ' is the entry ' . $entries[$call]);
		} else {
			pg_assert_contains($call . '(', $step, 'the account step calls ' . $call . '()');
		}
	}

	preg_match_all('/DELETE FROM (\w+)/', $delete, $deletes);

	foreach (array_unique($deletes[1]) as $table) {
		pg_assert_true(in_array($table, $tables, true) || (strpos($step, "'" . $table . "'") !== false), $table . ' rows go');
	}

	// The line a channel gets says somebody left, never the erased name.
	pg_assert_contains('ws_channels_user_deleted((int) $user_id, 0, $name)', $step, 'the replaced name');
}

// A back-in-stock request goes with the devices waiting for it, as
// pg_stock_notify_forget_user() removes them, found before the requests go.
function test_privacy_erase_stock_requests_take_their_device_waits()
{
	$step = pg_test_function_source('_pg_privacy_erase_apply_stock_notify');
	$waits = strpos($step, 'DELETE FROM site_push_watch');
	$requests = strpos($step, "_pg_privacy_erase_write('stock_notify'");

	pg_assert_true(($waits !== false) && ($requests !== false) && ($waits < $requests), 'the waits first, then the requests');
	pg_assert_contains('PG_SITE_PUSH_KIND_STOCK', $step, 'only the waits for stock requests');
}

// The person's picture goes with their contact: the photos their account
// menu stored, and an upload kept as the contact's picture. A library
// picture chosen for the contact, or one something else shows, stays.
function test_privacy_erase_takes_the_contacts_own_picture()
{
	pg_assert_same("^profile-(7|9)-[0-9a-f]{12}", pg_privacy_erase_photo_pattern(array(7, 9, 0)), 'the names pg_contact_photo_store() gives');
	pg_assert_same('', pg_privacy_erase_photo_pattern(array()), 'no account, no photo');
	pg_assert_contains("\$name = 'profile-' . (int) \$user_id . '-' . bin2hex(random_bytes(6))", pg_test_function_source('pg_contact_photo_store'), 'the names are still given that way');

	$scope = pg_test_function_source('pg_privacy_erase_scope');

	pg_assert_contains('pg_privacy_erase_picture_file_ids(', $scope, 'the scope takes them');
	pg_assert_contains("array('contacts' => _pg_privacy_export_in('id', \$scope['contact_ids']))", $scope, 'an answer\'s upload kept as the picture is not held by the contact that goes');

	$pictures = pg_test_function_source('pg_privacy_erase_picture_file_ids');

	pg_assert_contains('pg_record_files_owned(', $pictures, 'an upload nothing else names');
	pg_assert_contains('pg_record_files_named(', $pictures, 'a photo nothing else names');

	// The rows that go do not hold a file back; every other table still does.
	$used = pg_test_function_source('_pg_record_files_used_elsewhere');
	pg_assert_contains("isset(\$leaving_uses[\$table])", $used, 'rows of a table that go are left out');
	pg_assert_contains('_pg_record_files_used_elsewhere(', pg_test_function_source('pg_record_files_named'), 'every place is asked');
}

// A gift card line of an order keeps the sender's name and message and the
// recipient's address beside the card it issues: an erasure replaces them as
// it does on the card, and the export gives them with the line.
function test_privacy_gift_card_lines_are_erased_and_exported()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_same(
		array('find' => array('order_id' => 'order_ids', 'recipient_email_address' => 'emails'), 'action' => 'anonymise', 'fields' => array('from_name' => '', 'message' => '', 'recipient_email_address' => '')),
		$tables['order_item_gift_cards'] ?? null,
		'the entry'
	);

	// The buyer's part and the recipient's part, on both tables.
	foreach (array('gift_cards', 'order_item_gift_cards') as $table) {
		pg_assert_contains("_pg_privacy_erase_gift_parts('" . $table . "'", pg_test_function_source('_pg_privacy_erase_apply_' . $table), $table);
	}

	$parts = pg_test_function_source('_pg_privacy_erase_gift_parts');
	pg_assert_contains("array(array('order_id' => 'order_ids'), array('from_name', 'message'))", $parts, 'a card bought keeps its recipient');
	pg_assert_contains("array(array('recipient_email_address' => 'emails'), array('recipient_email_address'))", $parts, 'a card received keeps the sender');

	pg_assert_contains('FROM order_item_gift_cards WHERE', pg_test_function_source('pg_privacy_export_collect'), 'the export reads the lines');
}

// The log of the e-mails an accounting document went out in keeps the
// address and the covering text ("Dear Ada Lovelace"): an erasure replaces
// them as it replaces the address on the invoice.
function test_privacy_document_mails_lose_the_person()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_same(
		array('last' => 1, 'find' => array('id' => 'document_mail_ids'), 'action' => 'anonymise', 'fields' => array('to_address' => '{token}', 'message' => '')),
		$tables['erp_document_mails'] ?? null,
		'the entry'
	);
	pg_assert_true(in_array('erp_document_mails', pg_privacy_rules_never_entries(), true), 'ERP records: no retention rule reaches them');

	$ali = pg_privacy_person_token('ali@example.com', 'k1');
	$ayse = pg_privacy_person_token('ayse@example.com', 'k1');

	// A document of the person's own account: every address goes.
	pg_assert_same(array('to_address' => $ali, 'message' => true), pg_privacy_erase_document_mail('ali@example.com', array(), true, 'k1'), 'their own document');
	pg_assert_same(array('to_address' => $ali . ', ' . $ayse, 'message' => true), pg_privacy_erase_document_mail('ali@example.com, ayse@example.com', array(), true, 'k1'), 'every address of their own document');

	// A company's document sent to the person too: only their address goes.
	pg_assert_same(array('to_address' => 'info@firm.example, ' . $ali, 'message' => false), pg_privacy_erase_document_mail('info@firm.example, Ali@example.com', array('ali@example.com'), false, 'k1'), 'the company\'s address and text stay');
	pg_assert_same(array('to_address' => $ali, 'message' => true), pg_privacy_erase_document_mail('ali@example.com', array('ali@example.com'), false, 'k1'), 'sent to them alone');
	pg_assert_same(null, pg_privacy_erase_document_mail('mali@example.com', array('ali@example.com'), false, 'k1'), 'another address that ends the same');
	pg_assert_same(null, pg_privacy_erase_document_mail($ali, array(), true, 'k1'), 'a second run changes nothing');
}

// "Erase and send" keeps the answer with the anonymised request: the text
// greets the person by name, so the copy kept no longer holds the name or
// the address; the e-mail itself goes as written.
function test_privacy_erasure_answer_is_kept_without_the_person()
{
	$request = array('name' => 'Ada Lovelace', 'email' => 'ada@example.com');
	$text = "Hello Ada Lovelace,\n\nWe have erased your personal data for ADA@example.com.\n\nKind regards,\nShop";

	pg_assert_same(
		"Hello Deleted customer,\n\nWe have erased your personal data for Deleted customer.\n\nKind regards,\nShop",
		pg_privacy_request_answer_kept($text, array($request), 'Deleted customer'),
		'name and address replaced'
	);
	pg_assert_same('Hello Çağrı Işık,', pg_privacy_request_answer_kept('Hello Çağrı Işık,', array(array('name' => '', 'email' => '')), 'x'), 'nothing to replace');
	pg_assert_same('Dear x, Adana', pg_privacy_request_answer_kept('Dear Ada, Adana', array(array('name' => 'Ada', 'email' => '')), 'x'), 'whole words only');
	pg_assert_same('Hello x,', pg_privacy_request_answer_kept('Hello Çağrı Işık,', array(array('name' => 'Çağrı Işık', 'email' => '')), 'x'), 'Turkish letters');

	$send = pg_test_function_source('pg_privacy_request_send');

	pg_assert_contains("pg_privacy_request_answer_kept(\$text, array_merge(array(\$request), \$siblings), \$erased_word)", $send, 'the copy kept, in the sibling requests too');
	pg_assert_contains("lang('Deleted customer')", $send, 'its word in the language of the answer');
	pg_assert_true(strpos($send, 'pg_privacy_request_answer_kept(') > strpos($send, 'email(array('), 'the e-mail goes as written');
}
