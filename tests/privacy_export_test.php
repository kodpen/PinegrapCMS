<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/privacy_export.php: the sections of a personal data
 * pack, how a person is put together from the records found for them, who
 * may export whom, how rows are cleaned, the pack and its JSON, the file
 * name, the audit line and the PDF summary's HTML.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export_mail.php');

// The sections and their order are what the JSON file promises its reader; a
// change here is a change of the file's format.
function test_privacy_export_sections_are_pinned()
{
	pg_assert_same(
		array(
			'user', 'sessions', 'two_step', 'identities', 'passkeys', 'email_confirmations', 'push_subscriptions', 'site_push',
			'contact', 'contact_groups', 'tax_exemptions', 'address_book',
			'orders', 'order_items', 'ship_tos', 'order_documents', 'returns', 'withdrawals', 'refunds', 'order_proofs', 'gift_cards', 'subscriptions', 'private_access', 'event_tickets', 'cart_quotes',
			'form_submissions', 'signatures', 'applications', 'comments', 'comment_likes', 'record_likes', 'fediverse', 'prototype_reviews', 'watchers', 'wishlist', 'stock_notify', 'customer_rhythm', 'bookings', 'feedback', 'volunteers', 'volunteer_documents', 'volunteer_hours', 'queue', 'courses', 'journey_visits', 'journey', 'interest_score', 'journey_browsers', 'campaigns', 'consents', 'ad_conversions',
			'mail', 'mail_bounces', 'sms', 'whatsapp', 'whatsapp_received', 'chats', 'support_requests', 'conversations', 'erp_accounts', 'erp_documents', 'document_mails', 'workspace',
			'privacy_requests',
		),
		array_keys(pg_privacy_export_sections()),
		'section keys'
	);

	foreach (pg_privacy_export_sections() as $key => $label) {
		pg_assert_true(is_string($label) && ($label !== ''), 'label of ' . $key);
	}
}

// A workflow table row is exported by the cells that name the person, under
// their column names, with the table it is in; its other cells are the
// table owner's.
function test_privacy_export_wtable_row()
{
	$row = array('id' => 5, 'table_id' => 3, 'cells' => array('1' => 7, '2' => 'note', '9' => 7), 'hits' => array('1', '9'), 'created_at' => 100, 'updated_at' => 200);
	$columns = array('1' => array('name' => 'Owner', 'type' => 'person'), '2' => array('name' => 'Note', 'type' => 'text'));

	pg_assert_same(
		array('record' => 'table_row', 'id' => 5, 'table_id' => 3, 'table' => 'Leads', 'cells' => array('Owner' => 7, '9' => 7), 'created_at' => 100, 'updated_at' => 200, 'deleted_at' => 0),
		pg_privacy_export_wtable_row($row, 'Leads', $columns),
		'row'
	);

	// A row in a table's bin is given by its own id, with when it was
	// deleted; a row of a binned table by when the table was.
	$binned = array('id' => 40, 'row_id' => 5, 'deleted_at' => 300) + $row;

	pg_assert_same(5, pg_privacy_export_wtable_row($binned, 'Leads', $columns)['id'], 'the row\'s id, not the bin entry\'s');
	pg_assert_same(300, pg_privacy_export_wtable_row($binned, 'Leads', $columns)['deleted_at'], 'when the row was deleted');
	pg_assert_same(400, pg_privacy_export_wtable_row($row, 'Leads', $columns, 400)['deleted_at'], 'when its table was');
}

// A passkey is exported by what the person sees of it; the credential (its
// id and hash, public key, user handle, counter, algorithm) is never read.
function test_privacy_export_passkeys_leave_the_credential_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

	pg_assert_same(1, preg_match_all('/SELECT ([^"]*?) FROM user_passkeys/', $source, $matches), 'one read of user_passkeys');
	pg_assert_same(
		'id, user_id, name, aaguid, transports, backup_eligible, backup_state, created_at, last_used_at',
		isset($matches[1][0]) ? $matches[1][0] : '',
		'columns'
	);
}

// The person as asked for: one address in its normal form, positive ids only.
function test_privacy_export_seed()
{
	pg_assert_same(
		array('emails' => array('ali@example.com'), 'user_ids' => array(7), 'contact_ids' => array(12), 'actors' => array('https://mastodon.example/users/ali')),
		pg_privacy_export_seed(array('email' => ' Ali@Example.com ', 'user_id' => '7', 'contact_id' => 12, 'fediverse' => ' https://mastodon.example/users/ali#main-key ')),
		'all four'
	);

	pg_assert_same(
		array('emails' => array(), 'user_ids' => array(), 'contact_ids' => array(), 'actors' => array()),
		pg_privacy_export_seed(array('email' => 'not an address', 'user_id' => '-3', 'contact_id' => array(5), 'fediverse' => '@ali@mastodon.example')),
		'nothing usable'
	);

	pg_assert_true(pg_privacy_export_is_empty(pg_privacy_export_seed(array())), 'empty input');
	pg_assert_false(pg_privacy_export_is_empty(pg_privacy_export_seed(array('contact_id' => 1))), 'a contact is enough');
	pg_assert_false(pg_privacy_export_is_empty(pg_privacy_export_seed(array('fediverse' => 'https://mastodon.example/users/ali'))), 'a Fediverse account is enough');
}

// A Fediverse account as comments.remote_actor holds it.
function test_privacy_export_normalize_actor()
{
	pg_assert_same('https://mastodon.example/users/ali', pg_privacy_normalize_actor(' https://mastodon.example/users/ali#main-key'));
	pg_assert_same('http://social.example/@ali', pg_privacy_normalize_actor('http://social.example/@ali'));
	pg_assert_same('', pg_privacy_normalize_actor('@ali@mastodon.example'), 'a handle is not an address');
	pg_assert_same('', pg_privacy_normalize_actor('ftp://mastodon.example/users/ali'));
	pg_assert_same('', pg_privacy_normalize_actor('https://user@mastodon.example/'), 'no credentials');
	pg_assert_same('', pg_privacy_normalize_actor('https://mastodon.example/' . str_repeat('a', 255)));
	pg_assert_same('', pg_privacy_normalize_actor(array('https://mastodon.example/users/ali')));
}

// Users bring their contact and address, contacts their address; ids sorted,
// addresses in the order met, duplicates once.
function test_privacy_export_merge_follows_the_ties()
{
	$person = pg_privacy_export_merge(
		pg_privacy_export_seed(array('email' => 'ali@example.com')),
		array(
			array('user_id' => '9', 'user_email' => 'ALI@example.com', 'user_contact' => '30'),
			array('user_id' => '4', 'user_email' => 'ali.work@example.com', 'user_contact' => '0'),
		),
		array(
			array('id' => '30', 'email_address' => 'ali.home@example.com'),
			array('id' => '11', 'email_address' => ''),
		)
	);

	pg_assert_same(array('ali@example.com', 'ali.work@example.com', 'ali.home@example.com'), $person['emails'], 'addresses');
	pg_assert_same(array(4, 9), $person['user_ids'], 'users');
	pg_assert_same(array(11, 30), $person['contact_ids'], 'contacts, a user without one adds none');
}

// The sessions screen's rule: an administrator exports anyone; others
// themselves and strictly lower roles only.
function test_privacy_export_allowed_by_role()
{
	$admin = array('user_id' => 1, 'user_role' => 0);
	$designer = array('user_id' => 2, 'user_role' => 1);
	$manager = array('user_id' => 3, 'user_role' => 2);
	$customer = array('user_id' => 4, 'user_role' => 3);

	pg_assert_true(pg_privacy_export_allowed(0, 1, array($admin, $designer, $manager, $customer)), 'administrator');
	pg_assert_true(pg_privacy_export_allowed(2, 3, array($customer)), 'manager, a customer');
	pg_assert_true(pg_privacy_export_allowed(2, 3, array($manager)), 'manager, themselves');
	pg_assert_true(pg_privacy_export_allowed(2, 3, array()), 'manager, a person without an account');
	pg_assert_false(pg_privacy_export_allowed(2, 3, array(array('user_id' => 8, 'user_role' => 2))), 'manager, another manager');
	pg_assert_false(pg_privacy_export_allowed(2, 3, array($customer, $designer)), 'manager, a designer among them');
	pg_assert_true(pg_privacy_export_allowed(1, 2, array($manager)), 'designer, a manager');
	pg_assert_false(pg_privacy_export_allowed(1, 2, array($admin)), 'designer, an administrator');
}

// Secrets by name, extra masks and drops, IP numbers as addresses, at any depth.
function test_privacy_export_clean_rows()
{
	$row = pg_privacy_export_clean(
		array(
			'user_username'            => 'ali',
			'user_password'            => '$2y$10$hash',
			'token'                    => '',
			'card_number'              => '4111',
			'card_verification_number' => null,
			'totp_secret'              => 'JBSW',
			'validator_hash'           => 'abc',
			'endpoint'                 => 'https://push.example/x',
			'strokes'                  => '[[1,2]]',
			'ip_address'               => '3232235777',
			'other_ip'                 => '3232235777',
			'fields'                   => array(
				array('name' => 'password', 'data' => 'kept as an answer', 'secret' => 'x'),
			),
		),
		array('endpoint'),
		array('strokes')
	);

	pg_assert_same('ali', $row['user_username'], 'plain column');
	pg_assert_same('***', $row['user_password'], 'password');
	pg_assert_same('', $row['token'], 'empty secret stays empty');
	pg_assert_same('***', $row['card_number'], 'card number');
	pg_assert_same(null, $row['card_verification_number'], 'null secret stays null');
	pg_assert_same('***', $row['totp_secret'], 'two-step secret');
	pg_assert_same('***', $row['validator_hash'], 'hash');
	pg_assert_same('***', $row['endpoint'], 'masked by the section');
	pg_assert_false(array_key_exists('strokes', $row), 'dropped by the section');
	pg_assert_same('192.168.1.1', $row['ip_address'], 'INET_ATON number');
	pg_assert_same('3232235777', $row['other_ip'], 'only ip_address is a stored number');
	pg_assert_same('kept as an answer', $row['fields'][0]['data'], 'a nested answer');
	pg_assert_same('***', $row['fields'][0]['secret'], 'a nested secret');

	pg_assert_same('', pg_privacy_export_clean(array('ip_address' => '0'))['ip_address'], 'no address');
	pg_assert_same('::1', pg_privacy_export_clean(array('ip_address' => '::1'))['ip_address'], 'text address kept');
	pg_assert_same('…7Q2C', pg_privacy_export_code_hint('ABCD7Q2C'), 'code hint');
	pg_assert_same('…', pg_privacy_export_code_hint('AB'), 'short code shows nothing');
	pg_assert_same('', pg_privacy_export_code_hint(''), 'no code');
}

// How a signature was given, beside what the export already said of it: the
// method, and the name of a typed one as it was typed. The strokes of a drawing
// stay out, and a record that holds none was drawn.
function test_privacy_export_signature_says_how_it_was_given()
{
	$row = array('id' => 4, 'form_id' => 9, 'consent_text' => 'I agree', 'ip_address' => '3232235777', 'stamp_token' => 'der');

	foreach (array('Şükrü Çağlayan Iğdır', 'Ada <b>Lovelace') as $name) {
		$typed = pg_privacy_export_signature_row($row + array('strokes' => pg_signature_typed_strokes($name)));

		pg_assert_same('typed', $typed['method'], 'method of ' . $name);
		pg_assert_same($name, $typed['typed_name'], 'name of ' . $name);
		pg_assert_false(array_key_exists('strokes', $typed), 'no strokes column of ' . $name);
	}

	foreach (array('a drawing' => '[[[1,2,0],[3,4,16]]]', 'no strokes' => '', 'null' => null) as $case => $strokes) {
		$drawn = pg_privacy_export_signature_row($row + array('strokes' => $strokes));

		pg_assert_same('drawn', $drawn['method'], 'method of ' . $case);
		pg_assert_same('', $drawn['typed_name'], 'name of ' . $case);
		pg_assert_false(array_key_exists('strokes', $drawn), 'no strokes of ' . $case);
	}

	$old = pg_privacy_export_signature_row($row);

	pg_assert_same('drawn', $old['method'], 'a record read without the column');
	pg_assert_false(array_key_exists('stamp_token', $old), 'the timestamp token stays out');
	pg_assert_same('192.168.1.1', $old['ip_address'], 'cleaned like every row');
	pg_assert_same('I agree', $old['consent_text'], 'the rest of the row is kept');
}

// Every section is written, empty ones too, and rows are cleaned again even
// when a collector forgot.
function test_privacy_export_document_shape()
{
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com'), 'user_ids' => array('9', 9), 'contact_ids' => array(30)),
		array(
			'user'   => array('rows' => array(array('user_id' => '9', 'user_password' => 'x')), 'truncated' => false),
			'orders' => array('rows' => array(array('id' => '1'), array('id' => '2')), 'truncated' => true),
			'nope'   => array('rows' => array(array('id' => '1'))),
		),
		array('time' => 1760961600, 'site' => 'example.com', 'prepared_by' => 'admin')
	);

	pg_assert_same('pinegrap-personal-data', $document['format'], 'format');
	pg_assert_same(1, $document['version'], 'version');
	pg_assert_same('2025-10-20T12:00:00Z', $document['generated_at'], 'time in UTC');
	pg_assert_same(array(9), $document['person']['user_ids'], 'ids normalised');
	pg_assert_same(array_keys(pg_privacy_export_sections()), array_keys($document['sections']), 'every section, in order, nothing else');
	pg_assert_same('***', $document['sections']['user']['rows'][0]['user_password'], 'cleaned again');
	pg_assert_same(2, $document['sections']['orders']['count'], 'count');
	pg_assert_true($document['sections']['orders']['truncated'], 'truncated');
	pg_assert_same(0, $document['sections']['sms']['count'], 'empty section');

	$counts = pg_privacy_export_counts($document);
	pg_assert_same(3, array_sum($counts), 'counts');

	$json = pg_privacy_export_json($document);
	$decoded = json_decode($json, true);
	pg_assert_true(is_array($decoded), 'valid JSON');
	pg_assert_same($document['sections']['orders']['rows'], $decoded['sections']['orders']['rows'], 'round trip');

	$turkish = pg_privacy_export_json(array('name' => 'Şükrü Öztürk', 'broken' => "a\xC3"));
	pg_assert_contains('Şükrü Öztürk', $turkish, 'UTF-8 kept as it is');
	pg_assert_true(is_array(json_decode($turkish, true)), 'an invalid byte does not lose the file');
}

// ASCII only, after the first address, else the first id.
function test_privacy_export_filename()
{
	$time = mktime(12, 0, 0, 10, 20, 2026);

	pg_assert_same('personal-data-sukru-ozturk-example-com-2026-10-20.json', pg_privacy_export_filename(array('emails' => array('şükrü.öztürk@example.com')), 'json', $time), 'address');
	pg_assert_same('personal-data-user-7-2026-10-20.pdf', pg_privacy_export_filename(array('emails' => array(), 'user_ids' => array(7)), 'PDF', $time), 'user');
	pg_assert_same('personal-data-contact-3-2026-10-20.json', pg_privacy_export_filename(array('contact_ids' => array(3)), 'json', $time), 'contact');
	pg_assert_same('personal-data-2026-10-20.json', pg_privacy_export_filename(array(), 'j"s/on', $time), 'nobody, odd extension');
}

// The audit line names the address, keeps the token under a name the trail
// does not mask, and lists only the sections that held rows.
function test_privacy_export_audit_entry()
{
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com'), 'user_ids' => array(9), 'contact_ids' => array(30, 31)),
		array('orders' => array('rows' => array(array('id' => '1')))),
		array('time' => 1760961600)
	);

	$entry = pg_privacy_export_audit_entry($document, 'pdf');

	pg_assert_same('ali@example.com', $entry['label'], 'label');
	pg_assert_same('pdf', $entry['after']['format'], 'format');
	pg_assert_same('9', $entry['after']['user_ids'], 'users');
	pg_assert_same('30,31', $entry['after']['contact_ids'], 'contacts');
	pg_assert_same(array('orders' => 1), $entry['after']['sections'], 'sections with rows');

	$redacted = pg_audit_redact(array('person' => str_repeat('a', 64)));
	pg_assert_same(str_repeat('a', 64), $redacted['person'], 'the token survives the trail');

	$row = pg_audit_row('export', 'person', 0, array(), $entry['after'], $entry['label']);
	pg_assert_true(is_array($row), 'a line is written');
	pg_assert_same(null, $row['before_json'], 'no before side');

	$nobody = pg_privacy_export_audit_entry(pg_privacy_export_document(array('user_ids' => array(5)), array(), array()), 'json');
	pg_assert_same('#5', $nobody['label'], 'label without an address');
}

// Only mobile numbers, in the queue's form, once each.
function test_privacy_export_phones()
{
	pg_assert_same(
		array('905321234567', '4915112345678'),
		pg_privacy_export_phones(array(
			array('mobile_phone' => '0532 123 45 67', 'home_phone' => '0212 123 45 67'),
			array('phone_number' => '+90 532 123 4567'),
			array('billing_phone_number' => '+49 151 12345678'),
			'not a row',
		)),
		'numbers'
	);
}

// The conditions the collectors are built from (texts are escaped with the
// connection, so they are seen in a sandbox, not here).
function test_privacy_export_conditions()
{
	pg_assert_same('', _pg_privacy_export_in('user_id', array()), 'nothing to look for');
	pg_assert_same('`user_id` IN (3, 7)', _pg_privacy_export_in('user_id', array(3, 7, 3)), 'ids');
	pg_assert_same('`x`.`contact_id` IN (5)', _pg_privacy_export_in('x.contact_id', array(5)), 'alias');
	pg_assert_same('', _pg_privacy_export_any(array('', '')), 'no condition');
	pg_assert_same('(a OR b)', _pg_privacy_export_any(array('a', '', 'b')), 'joined');
	pg_assert_same(array(2, 5), _pg_privacy_export_column(array(array('id' => '5'), array('id' => '2'), array('id' => '0'), array()), 'id'), 'column ids');
}

// A line that waits for its order's payment has no day of access yet; the mark
// the software keeps in its place is not the person's data. Any other line is
// written as it is stored.
function test_privacy_export_order_lines_say_no_mark()
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE order_items (id INT, order_id INT, access_from TEXT, quantity INT)');
	$db->exec("INSERT INTO order_items VALUES (1, 7, '" . PG_ACCESS_WAITS_PAYMENT . "', 1), (2, 7, '" . PG_ACCESS_WAITS_PAYMENT_CARDS_SENT . "', 1),
		(3, 7, '2026-11-03', 2), (4, 7, NULL, 1), (5, 8, '2026-11-04', 1)");

	$rows = $db->query(_pg_privacy_export_order_items_sql('order_id IN (7)', true))->fetchAll(PDO::FETCH_ASSOC);

	pg_assert_same(array(null, null, '2026-11-03', null), array_column($rows, 'access_from'));
	pg_assert_same(array('id', 'order_id', 'access_from', 'quantity'), array_keys($rows[0]), 'the same columns');
	pg_assert_false(strpos(_pg_privacy_export_order_items_sql('order_id IN (7)', false), 'access_from') !== false, 'before the upgrade');
}

// The summary escapes what the records hold and lists every section.
function test_privacy_export_summary_html()
{
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com')),
		array(
			'contact'  => array('rows' => array(array('id' => '30', 'first_name' => '<script>x</script>', 'last_name' => 'Veli', 'home_city' => 'İzmir'))),
			'orders'   => array('rows' => array(array('id' => '1', 'order_number' => '1172', 'order_date' => '1760961600', 'status' => 'complete', 'total' => '4714', 'currency_code' => 'TRY'))),
			'consents' => array('rows' => array(
				array('id' => '2', 'created_at' => '200', 'channel' => 'email', 'purpose' => 'marketing', 'status' => 'refused', 'source' => 'account'),
				array('id' => '1', 'created_at' => '100', 'channel' => 'email', 'purpose' => 'marketing', 'status' => 'granted', 'source' => 'signup'),
			)),
		),
		array('time' => 1760961600, 'site' => 'example.com', 'prepared_by' => 'admin')
	);

	$html = pg_privacy_export_summary_html($document);

	pg_assert_false(strpos($html, '<script>') !== false, 'record text escaped');
	pg_assert_contains('&lt;script&gt;x&lt;/script&gt; Veli', $html, 'name shown escaped');
	pg_assert_contains('İzmir', $html, 'address');
	pg_assert_contains('1172', $html, 'order number');
	pg_assert_contains('47', $html, 'order total in major units');
	pg_assert_contains('email:marketing', $html, 'current consent');
	pg_assert_contains('account', $html, 'newest answer wins');
	pg_assert_false(strpos($html, 'signup') !== false, 'older answer not listed');
	pg_assert_true(strpos($html, '<meta charset="utf-8">') < strpos($html, '<title>'), 'charset before any text');

	foreach (pg_privacy_export_sections() as $label) {
		pg_assert_contains(h($label), $html, 'section ' . $label);
	}
}

// The money the books hold for the person is in their file beside the invoices:
// a receipt, a deposit held for them, what was paid back, a cheque.
function test_privacy_export_names_receipts_and_deposits()
{
	$sql = pg_privacy_export_money_sql('account_id IN (7)', true);

	pg_assert_same(array('receipt', 'cheque'), array_keys($sql), 'both books are read');
	pg_assert_contains('FROM erp_cash_transactions', $sql['receipt'], 'receipts and payments');
	pg_assert_contains('held_deposit', $sql['receipt'], 'the mark of a deposit');
	pg_assert_contains('account_id IN (7)', $sql['receipt'], 'of the person\'s accounts only');
	pg_assert_contains('account_id IN (7)', $sql['cheque'], 'cheques of the person\'s accounts only');
	pg_assert_false(strpos(pg_privacy_export_money_sql('account_id IN (7)', false)['receipt'], 'erp_account_transactions') !== false, 'before the site\'s update');
	pg_assert_same(array(), pg_privacy_export_money_sql('', true), 'no account, nothing read');

	$html = pg_privacy_export_summary_html(pg_privacy_export_document(
		array('emails' => array('member@example.com')),
		array('erp_documents' => array('rows' => array(
			array('document' => 'invoice', 'full_number' => 'INV-1', 'issue_date' => '2026-10-01', 'currency' => 'TRY', 'grand_total' => '1000'),
			array('document' => 'collection', 'held_deposit' => '1', 'full_number' => 'REC-1', 'issue_date' => '2026-10-02', 'currency' => 'TRY', 'grand_total' => '5000'),
			array('document' => 'collection', 'held_deposit' => '0', 'full_number' => 'REC-2', 'issue_date' => '2026-10-03', 'currency' => 'TRY', 'grand_total' => '700'),
			array('document' => 'payment', 'held_deposit' => '2', 'full_number' => 'PAY-1', 'issue_date' => '2026-10-04', 'currency' => 'TRY', 'grand_total' => '3000'),
			array('document' => 'cancel', 'held_deposit' => '0', 'full_number' => '', 'issue_date' => '2026-10-05', 'currency' => 'TRY', 'grand_total' => '700'),
			array('document' => 'note', 'full_number' => 'S-9', 'issue_date' => '2026-10-06', 'currency' => 'TRY', 'grand_total' => '900'),
		))),
		array('time' => 1760961600, 'site' => 'example.com', 'prepared_by' => 'admin')
	));

	foreach (array(array('Held deposit', 'REC-1'), array('Receipt', 'REC-2'), array('Payment', 'PAY-1'), array('Cancellation', ''), array('Promissory note', 'S-9')) as $row) {
		pg_assert_contains('<td>' . h(lang($row[0])) . '</td><td>' . $row[1] . '</td>', $html, $row[0]);
	}
}

// An invoice of several orders names the person's own orders alone.
function test_privacy_export_shared_invoice_names_their_orders()
{
	$rows = array(array('id' => '1', 'order_id' => '11'), array('id' => '3', 'order_id' => '0', 'full_number' => 'INV-3'), array('id' => '4', 'order_id' => '0'), array('id' => '5', 'order_id' => '0'));
	$out = pg_privacy_export_shared_invoices($rows, array(1 => array(11), 3 => array(22, 21, 40), 4 => array(), 5 => array(41)), array('21', '22', '11'));

	pg_assert_same($rows[0], $out[0], 'an invoice of one order as before');
	pg_assert_same($rows[1] + array('order_ids' => array(22, 21)), $out[1], 'order 40 is somebody else\'s');
	pg_assert_same($rows[2], $out[2], 'a typed one as before');
	pg_assert_same($rows[3] + array('order_ids' => array()), $out[3]);
}

// A pending group consent (a double opt-in mail not answered) is shown as waiting, never as given.
function test_privacy_export_summary_pending_consent()
{
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com')),
		array(
			'consents' => array('rows' => array(
				array('id' => '3', 'created_at' => '300', 'channel' => 'email', 'purpose' => 'group:7', 'status' => 'pending', 'source' => 'form'),
				array('id' => '4', 'created_at' => '300', 'channel' => 'email', 'purpose' => 'marketing', 'status' => 'granted', 'source' => 'account'),
			)),
		),
		array('time' => 1760961600, 'site' => 'example.com', 'prepared_by' => 'admin')
	);

	$html = pg_privacy_export_summary_html($document);

	pg_assert_contains('<td>email:group:7</td><td>' . h(lang('Waiting for confirmation')) . '</td>', $html, 'pending');
	pg_assert_contains('<td>email:marketing</td><td>' . h(lang('Given')) . '</td>', $html, 'granted');
}

// A section read in several parts (accounting documents, Workspace) holds no
// more rows than one read may: the joined rows are cut at the row limit and
// the section is marked truncated, as the summary's "+" promises.
function test_privacy_export_join_keeps_the_row_limit()
{
	$limit = pg_privacy_export_row_limit();
	$part = function ($count, $kind, $truncated = false) {
		$rows = array();

		for ($i = 1; $i <= $count; $i++) {
			$rows[] = array('document' => $kind, 'id' => $i);
		}

		return array('rows' => $rows, 'truncated' => $truncated);
	};

	$joined = pg_privacy_export_join(array($part($limit - 1, 'invoice'), $part(2, 'quote'), $part(3, 'waybill')));
	pg_assert_same($limit, count($joined['rows']), 'cut at the limit');
	pg_assert_true($joined['truncated'], 'marked truncated');
	pg_assert_same(array('document' => 'quote', 'id' => 1), $joined['rows'][$limit - 1], 'parts kept in order');

	$joined = pg_privacy_export_join(array($part(2, 'invoice'), $part(1, 'quote')));
	pg_assert_same(3, count($joined['rows']), 'under the limit, all rows');
	pg_assert_false($joined['truncated'], 'not truncated');

	pg_assert_true(pg_privacy_export_join(array($part(1, 'invoice', true)))['truncated'], 'a cut part stays cut');
	pg_assert_same(array('rows' => array(), 'truncated' => false), pg_privacy_export_join(array()), 'no part');
}

// A web order's total is kept in the store's base currency, the unit every
// payment driver charges; orders.currency_code is only the currency the
// visitor was shown prices in. A marketplace order keeps the marketplace's
// own currency in that column, and its total is in it.
function test_privacy_export_order_total_currency()
{
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('type' => 'online', 'currency_code' => 'EUR'), 'TRY'), 'web order browsed in EUR');
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('currency_code' => 'EUR'), 'TRY'), 'site without the type column');
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('type' => 'local', 'currency_code' => ''), 'TRY'), 'counter sale');
	pg_assert_same('EUR', _pg_privacy_export_order_currency(array('type' => 'marketplace', 'currency_code' => 'EUR'), 'TRY'), 'marketplace order');
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('type' => 'marketplace', 'currency_code' => ''), 'TRY'), 'marketplace order without a code');
}

// An order charged in another currency than the base keeps its amounts in it:
// orders.charged_currency names it, whatever currency_code says.
function test_privacy_export_order_charged_currency()
{
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('type' => 'online', 'currency_code' => 'TRY', 'charged_currency' => 'TRY'), 'USD'), 'market order');
	pg_assert_same('TRY', _pg_privacy_export_order_currency(array('type' => 'online', 'currency_code' => 'EUR', 'charged_currency' => 'TRY'), 'USD'), 'market order browsed in EUR');
	pg_assert_same('USD', _pg_privacy_export_order_currency(array('type' => 'online', 'currency_code' => 'EUR', 'charged_currency' => ''), 'USD'), 'base order browsed in EUR');
	pg_assert_same('GBP', _pg_privacy_export_order_currency(array('type' => 'marketplace', 'currency_code' => 'GBP', 'charged_currency' => 'GBP'), 'USD'), 'marketplace order');
	pg_assert_same('GBP', _pg_privacy_export_order_currency(array('type' => 'marketplace', 'currency_code' => 'GBP', 'charged_currency' => ''), 'USD'), 'older marketplace order');
}

// Both outputs name the currency an order's amounts are in: the summary after
// the total, the data file in the order's own "currency".
function test_privacy_export_outputs_name_the_charged_currency()
{
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com')),
		array('orders' => array('rows' => array(
			array('id' => '1', 'type' => 'online', 'total' => '251600', 'currency_code' => 'XTS', 'charged_currency' => 'XTS'),
			array('id' => '2', 'type' => 'online', 'total' => '4714', 'currency_code' => 'XTS', 'charged_currency' => ''),
		))),
		array('time' => 1760961600)
	);
	$base = defined('BASE_CURRENCY_CODE') ? pg_order_currency_code(BASE_CURRENCY_CODE) : '';

	pg_assert_same(array('XTS', $base), array_column($document['sections']['orders']['rows'], 'currency'), 'data file');
	pg_assert_contains(h(pg_format_number(2516, 2) . ' XTS'), pg_privacy_export_summary_html($document), 'summary');
	pg_assert_false(strpos(pg_privacy_export_summary_html($document), h(pg_format_number(47.14, 2) . ' XTS')) !== false, 'base order not named in the shown currency');
}

// A currency without decimals is written without them; a stored fraction is
// never hidden.
function test_privacy_export_money_decimals()
{
	pg_assert_same(pg_format_number(2516, 0) . ' JPY', _pg_privacy_export_money('251600', 'JPY'), 'yen');
	pg_assert_same(pg_format_number(2516.5, 2) . ' JPY', _pg_privacy_export_money('251650', 'JPY'), 'yen stored with a fraction');
	pg_assert_same(pg_format_number(2516, 2) . ' TRY', _pg_privacy_export_money('251600', 'TRY'), 'lira');
	pg_assert_same(pg_format_number(47.14, 2), _pg_privacy_export_money('4714', ''), 'no currency known');
}

// A support request carries the number the customer sees in a subject, the
// box's name, its columns and its mails, in that order.
function test_privacy_export_request_row()
{
	$row = pg_privacy_export_request_row(array('id' => 42, 'box_id' => 3, 'subject' => 'Broken lid', 'status' => 'waiting'), 'Support',
		array(5 => array('id' => 9, 'direction' => 'in'), 7 => array('id' => 11, 'direction' => 'out')));

	pg_assert_same(array('number', 'box', 'id', 'box_id', 'subject', 'status', 'mails'), array_keys($row), 'keys in order');
	pg_assert_same('#T42', $row['number'], 'the subject tag\'s number');
	pg_assert_same('Support', $row['box']);
	pg_assert_same(array(9, 11), array_column($row['mails'], 'id'), 'the mails, in and out, as a list');
	pg_assert_same(array(), pg_privacy_export_request_row(array('id' => 1), '', array())['mails'], 'no mails');
}

// The person's own privacy requests are found by contact and user (and by
// address, escaped with the connection, so seen in a sandbox); an unproven
// row is never read, nor staff's own columns.
function test_privacy_export_requests_sql()
{
	pg_assert_same('', pg_privacy_export_requests_sql(array(), array(), array()), 'nothing to find the person by');

	$sql = pg_privacy_export_requests_sql(array(9, 9), array(4), array());

	pg_assert_contains('FROM privacy_requests', $sql, 'table');
	pg_assert_contains("(status <> 'unproven') AND (received_at > 0)", $sql, 'proven rows only');
	pg_assert_contains('(`contact_id` IN (4) OR `user_id` IN (9))', $sql, 'contact and user ids');

	foreach (array('kind', 'status', 'result', 'message', 'answer', 'received_at', 'closed_at') as $column) {
		pg_assert_contains($column, $sql, 'reads ' . $column);
	}

	foreach (array('assigned_user_id', 'created_by', 'verified_at', 'reminded') as $column) {
		pg_assert_false(strpos($sql, $column) !== false, 'staff column ' . $column . ' not read');
	}
}

// The private folders the person's accounts may open are in their file, with
// what they may do there and the last day; no account, nothing read.
function test_privacy_export_private_access()
{
	pg_assert_same('', pg_privacy_export_access_sql(array()), 'no account');

	$sql = pg_privacy_export_access_sql(array('9', 9, 4));

	pg_assert_contains('FROM aclfolder', $sql, 'the access rows');
	pg_assert_contains('`aclfolder_user` IN (9, 4)', $sql, 'of the person\'s accounts only');
	pg_assert_contains('folder.folder_name', $sql, 'the folder by its name');

	pg_assert_same(
		array(
			array('user_id' => '9', 'folder_id' => '3', 'folder_name' => 'Archive', 'access' => 'view', 'last_day' => '2027-05-06'),
			array('user_id' => '9', 'folder_id' => '4', 'folder_name' => 'Drafts', 'access' => 'edit', 'last_day' => ''),
		),
		pg_privacy_export_access_rows(array(
			array('user_id' => '9', 'folder_id' => '3', 'folder_name' => 'Archive', 'access' => '1', 'last_day' => '2027-05-06'),
			array('user_id' => '9', 'folder_id' => '4', 'folder_name' => 'Drafts', 'access' => '2', 'last_day' => '0000-00-00'),
		)),
		'the right in a word, and no day where it never ends'
	);
}

// A Fediverse account's follower row and reactions are read by its actor
// address, each row marked by kind; the follower row's inboxes are not read,
// and nothing is read without an actor.
function test_privacy_export_fediverse_sql()
{
	pg_assert_same(array('followers' => '', 'reactions' => ''), pg_privacy_export_fediverse_sql(array()), 'no actor');
	pg_assert_same(array('followers' => '', 'reactions' => ''), pg_privacy_export_fediverse_sql(array('')), 'an empty actor');

	$sql = pg_privacy_export_fediverse_sql(array('https://social.example/users/ana', 'https://social.example/users/ana'));
	$in = "`actor_id` IN ('https://social.example/users/ana')";

	pg_assert_contains('FROM ap_followers WHERE ' . $in, $sql['followers'], 'follower row by actor');
	pg_assert_contains("'follow' AS kind", $sql['followers'], 'follower row marked');

	foreach (array('name', 'avatar', 'followed_at') as $column) {
		pg_assert_contains($column, $sql['followers'], 'reads ' . $column);
	}

	pg_assert_false(strpos($sql['followers'], 'inbox') !== false, 'inboxes not read');
	pg_assert_contains('FROM ap_reactions WHERE ' . $in, $sql['reactions'], 'reactions by actor');

	foreach (array('kind', 'object_id', 'activity_id', 'created_at') as $column) {
		pg_assert_contains($column, $sql['reactions'], 'reads ' . $column);
	}

	pg_assert_contains("\\'", pg_privacy_export_fediverse_sql(array("https://x.example/u/o'n"))['followers'], 'escaped');
}

// A person whose only record is a privacy request is found: the pack counts
// it, and an information request's gather lists it, so the prepared answer
// does not say the site keeps nothing.
function test_privacy_export_only_a_request()
{
	$request = array('id' => '3', 'kind' => 'information', 'status' => 'open', 'result' => '', 'name' => 'Ali', 'email' => 'ali@example.com', 'message' => 'What do you keep?', 'answer' => '', 'received_at' => '1760961600');
	$document = pg_privacy_export_document(
		array('emails' => array('ali@example.com')),
		array('privacy_requests' => array('rows' => array($request))),
		array('time' => 1760961600, 'site' => 'example.com', 'prepared_by' => 'admin')
	);

	pg_assert_same(1, array_sum(pg_privacy_export_counts($document)), 'counted');
	pg_assert_same('What do you keep?', $document['sections']['privacy_requests']['rows'][0]['message'], 'the person\'s text');

	$lists = pg_privacy_request_gather_lists('export', array('counts' => pg_privacy_export_counts($document)));

	pg_assert_same(array(lang('Privacy requests') => 1), $lists['found'], 'gathered');

	$text = pg_privacy_request_answer_text('information', 'Ali', 'example.com', $lists);

	pg_assert_false(strpos($text, lang('We keep no personal data about you.')) !== false, 'the answer does not say nothing is kept');

	$html = pg_privacy_export_summary_html($document);

	pg_assert_contains(h(lang('Information')), $html, 'the kind in words in the summary');
	pg_assert_contains('2025-10-20', $html, 'received');
}

// The screen lists the sections holding a record, in the file's order; the
// others are only counted under the table.
function test_privacy_export_screen_sections()
{
	$sections = array(
		'user'     => array('label' => 'User account', 'count' => 0),
		'contact'  => array('label' => 'Contact', 'count' => 1),
		'orders'   => array('label' => 'Orders', 'count' => 3, 'truncated' => false),
		'mail'     => array('label' => 'E-mail', 'count' => 0),
		'workspace' => array('label' => 'Workspace'),
	);

	$split = pg_privacy_export_screen_sections($sections);

	pg_assert_same(array('contact', 'orders'), array_keys($split['listed']), 'the sections holding a record, in order');
	pg_assert_same(3, $split['listed']['orders']['count'], 'the section is passed whole');
	pg_assert_same(3, $split['empty'], 'the empty ones are counted');

	$none = pg_privacy_export_screen_sections(array('user' => array('count' => 0)));

	pg_assert_same(array(), $none['listed'], 'nothing listed');
	pg_assert_same(1, $none['empty'], 'one empty');
}

// The role rule also covers the accounts that hold one of the person's
// addresses without being tied to them (a contact opened by id that has an
// administrator's address): the pack reads that address's orders, mail and
// requests, so the export and an information request's gather refuse such
// a person as the erasure does.
function test_privacy_export_checks_accounts_holding_the_address()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$check = pg_test_function_source('pg_privacy_export_check_users');
	pg_assert_contains("_pg_privacy_export_users(_pg_privacy_export_in('user_email', \$found['person']['emails']))", $check, 'accounts by address');

	pg_assert_contains("pg_privacy_export_allowed(\$operator['role'] ?? 3, \$operator['id'] ?? 0, pg_privacy_export_check_users(\$found))", pg_test_function_source('pg_privacy_export_build'), 'the export checks them');
	pg_assert_contains("pg_privacy_export_allowed(\$operator['role'] ?? 3, \$operator['id'] ?? 0, pg_privacy_export_check_users(\$found))", pg_test_function_source('pg_privacy_request_gather'), 'the gather checks them');
}

// An export found by a Fediverse account alone names that account in its
// audit line and in the PDF summary: without it the line named nobody.
function test_privacy_export_fediverse_names_the_account()
{
	$actor = 'https://mastodon.example/users/ali';
	$document = pg_privacy_export_document(
		array('actors' => array($actor)),
		array('comments' => array('rows' => array(array('id' => '4', 'message' => 'Hi')))),
		array('time' => 1760961600)
	);

	$entry = pg_privacy_export_audit_entry($document, 'json');

	pg_assert_same($actor, $entry['label'], 'label');
	pg_assert_same($actor, $entry['after']['actors'], 'the account in the after side');

	$both = pg_privacy_export_audit_entry(pg_privacy_export_document(array('emails' => array('ali@example.com'), 'actors' => array($actor)), array(), array()), 'json');
	pg_assert_same('ali@example.com', $both['label'], 'an address comes first');
	pg_assert_same($actor, $both['after']['actors'], 'the account kept beside it');

	pg_assert_contains(h($actor), pg_privacy_export_summary_html($document), 'the summary says whom it is about');
}

// The WhatsApp messages sent to the person and those they sent, found as the
// erasure finds them (by number or contact). A sent message is read without
// its payload, which can carry an offer's key code.
function test_privacy_export_whatsapp_messages()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

	pg_assert_same(1, preg_match('/\$whatsapp_where = ([^;]*?);\s*\$sections\[\'whatsapp\'\] = _pg_privacy_export_select\("SELECT ([^"]*?) FROM whatsapp_outbox /', $source, $sent), 'one read of whatsapp_outbox');
	pg_assert_same(
		'id, created_at, send_after, status, attempts, sent_at, kind, recipient, reference, contact_id, template_name, template_language, category, delivery, delivered_at, read_at',
		isset($sent[2]) ? $sent[2] : '',
		'sent columns'
	);
	pg_assert_contains("pg_privacy_address_where('whatsapp_outbox', 'recipient', \$phones, \$number_meant)", isset($sent[1]) ? $sent[1] : '', 'sent by number');
	pg_assert_contains("\$by_contact('whatsapp_outbox')", isset($sent[1]) ? $sent[1] : '', 'sent by contact');

	pg_assert_same(1, preg_match('/\$whatsapp_where = ([^;]*?);\s*\$sections\[\'whatsapp_received\'\] = _pg_privacy_export_select\("SELECT ([^"]*?) FROM whatsapp_inbox /', $source, $received), 'one read of whatsapp_inbox');
	pg_assert_same(
		'id, wamid, received_at, from_number, profile_name, contact_id, type, body, media_mime',
		isset($received[2]) ? $received[2] : '',
		'received columns'
	);
	pg_assert_contains("pg_privacy_address_where('whatsapp_inbox', 'from_number', \$phones, \$number_meant)", isset($received[1]) ? $received[1] : '', 'received by number');
	pg_assert_contains("\$by_contact('whatsapp_inbox')", isset($received[1]) ? $received[1] : '', 'received by contact');
}

// Text and WhatsApp messages are found by the person's own numbers, as the
// erasure finds them: their contacts' and their orders' billing number, not
// an address book's or a shipment's, which may be another person's.
function test_privacy_export_messages_by_own_numbers()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains("\$phones = pg_privacy_export_phones(array_merge(\$contacts, isset(\$sections['orders']) ? \$sections['orders']['rows'] : array()));", $collect, 'own numbers');
	pg_assert_false(strpos($collect, "\$sections['address_book']['rows'], \$sections['orders']['rows']") !== false, 'no address book or shipment numbers');
}

// The accounting documents' e-mails and the ad services' rows without an
// order are the ones the erasure finds, never those of a second rule.
function test_privacy_export_reads_document_mails_and_leads_as_the_erasure()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains('$erase_scope = pg_privacy_erase_scope($found, true);', $collect, 'the erasure\'s scope');
	pg_assert_contains("_pg_privacy_export_in('id', \$erase_scope['ad_conversion_ids'])", $collect, 'Lead and sign-up rows');
	pg_assert_contains("_pg_privacy_export_in('order_id', \$order_ids)", $collect, 'the orders\' rows stay');
	pg_assert_contains('_pg_privacy_erase_document_mail_rows($erase_scope)', $collect, 'the document e-mails');

	pg_assert_same(1, preg_match('/"SELECT ([^"]*?) FROM erp_document_mails /', $collect, $read), 'one read of erp_document_mails');
	pg_assert_same('id, doc_type, doc_id, mode, status, to_address, subject, message, attachments, created_at, sent_at', $read[1], 'neither the staff member nor the mail server\'s error');
}

// An e-mail of the person's own document is given whole; on another
// account's document the other recipients are left out.
function test_privacy_export_document_mail_addresses()
{
	$row = array('id' => 4, 'to_address' => 'info@firm.example, Ali@example.com', 'subject' => 'Invoice A-1', 'message' => 'Hello');

	pg_assert_same($row, pg_privacy_export_document_mail($row, true, array('ali@example.com')), 'their own document');
	pg_assert_same(
		array('id' => 4, 'to_address' => 'Ali@example.com', 'subject' => 'Invoice A-1', 'message' => 'Hello'),
		pg_privacy_export_document_mail($row, false, array('ali@example.com')),
		'a company\'s document'
	);
	pg_assert_same('', pg_privacy_export_document_mail(array('to_address' => 'mali@example.com'), false, array('ali@example.com'))['to_address'], 'another address that ends the same');
}

// The two short columns fit a phone instead of standing outside the card.
function test_privacy_screens_tables_fit_a_phone()
{
	foreach (array('privacy_erase.php', 'privacy_export.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(substr_count($source, 'pg-card-table'), 2 * substr_count($source, 'pg-card-table pg-card-table-fit'), $file);
		pg_assert_contains('pg-card-table pg-card-table-fit', $source, $file);
	}
}

// A file the person sent is named in the pack, wherever its row sits: a bare
// number says nothing to them or to the staff who send the files along.
function test_privacy_export_names_the_files()
{
	pg_assert_true(function_exists('pg_privacy_export_name_files'), 'the files are named');

	if (!function_exists('pg_privacy_export_name_files')) {
		return;
	}

	$sections = array(
		'contact' => array('rows' => array(array('id' => '1', 'file_id' => '0')), 'truncated' => false),
		'orders' => array('rows' => array(array('id' => '4', 'form_answers' => array(array('name' => 'Prescription', 'file_id' => '7')))), 'truncated' => false),
		'form_submissions' => array('rows' => array(array('id' => '5', 'fields' => array(array('name' => 'CV', 'data' => '', 'file_id' => '8'), array('name' => 'Old', 'file_id' => '9')))), 'truncated' => true),
		'chats' => array('rows' => array(array('id' => '6', 'messages' => array(array('attachment_file_id' => '8')))), 'truncated' => false),
	);
	$files = array(
		7 => array('id' => '7', 'name' => 'recete-1.pdf', 'description' => 'Reçete Ğ.pdf', 'size' => '12', 'attachment' => '1'),
		8 => array('id' => '8', 'name' => 'cv.pdf', 'description' => 'a note of the library', 'size' => '34', 'attachment' => '0'),
	);

	pg_assert_same(array(7, 8, 9), pg_privacy_export_file_ids($sections), 'every file once, at any depth, 0 is none');

	$named = pg_privacy_export_name_files($sections, $files);

	pg_assert_same(array('name' => 'recete-1.pdf', 'description' => 'Reçete Ğ.pdf', 'size' => 12), $named['orders']['rows'][0]['form_answers'][0]['file'], 'a product form answer, with the name the customer gave it');
	pg_assert_same(array('name' => 'cv.pdf', 'description' => '', 'size' => 34), $named['form_submissions']['rows'][0]['fields'][0]['file'], 'a form\'s upload; a library file\'s text is the staff\'s');
	pg_assert_same('cv.pdf', $named['chats']['rows'][0]['messages'][0]['file']['name'], 'a chat\'s attachment');
	pg_assert_false(isset($named['form_submissions']['rows'][0]['fields'][1]['file']), 'a file that is gone is not named');
	pg_assert_same($sections['contact'], $named['contact'], 'a row without a file is as it was');
	pg_assert_true($named['form_submissions']['truncated'], 'the section says it was cut');
	pg_assert_contains('return pg_privacy_export_name_files($sections, ', pg_test_function_source('pg_privacy_export_collect'), 'the collector names them');
}

function test_privacy_export_support_mail_names_its_files()
{
    $mails = pg_privacy_export_mail_files(
        array(array('id' => '7', 'subject' => 'Broken lamp'), array('id' => '8', 'subject' => 'Thanks')),
        array(
            array('sender_id' => '7', 'file_id' => '41', 'file_name' => 'Fiş Ğ.jpg'),
            array('sender_id' => '7', 'file_id' => '42', 'file_name' => 'lamp.jpg'),
            array('sender_id' => '9', 'file_id' => '43', 'file_name' => 'other.pdf'),
        )
    );

    pg_assert_same(array(
        array('file_id' => 41, 'file_name' => 'Fiş Ğ.jpg'),
        array('file_id' => 42, 'file_name' => 'lamp.jpg'),
    ), $mails[0]['files'], 'the files sent with the mail');
    pg_assert_same(array(), $mails[1]['files'], 'a mail without a file says so');
    pg_assert_same(array(41, 42), pg_privacy_export_file_ids($mails), 'they are named like any other file');
}
