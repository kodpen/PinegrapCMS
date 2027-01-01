<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an erasure in the texts the software copied by itself
 * (includes/fn/privacy_copied_texts.php) and for the list of what it leaves
 * (includes/fn/privacy_names_left.php): a text changes only where a record
 * ties it to the person, everything else that may name them is listed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');

// The product's functions over a database made of these rows.
function privacy_copied_texts_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_copied_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_copied_texts_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

function test_privacy_copied_name_pattern()
{
	$finds = function ($name, $text, $one = false) {
		$pattern = pg_privacy_names_pattern(array($name), $one);

		return ($pattern !== '') && (preg_match($pattern, $text) === 1);
	};

	pg_assert_true($finds('Defne Örnek', 'EFT DEFNE ORNEK CANTA'), 'capitals without Turkish letters');
	pg_assert_true($finds('Işıl Çiğdem', 'havale IŞIL ÇİĞDEM'), 'dotted and dotless i');
	pg_assert_true($finds('Işıl Çiğdem', mb_strtolower('İŞIL ÇİĞDEM', 'UTF-8')), 'a lower-cased dotted capital');
	pg_assert_true($finds('Defne Örnek', 'Örnek, Defne: çanta'), 'the last name first');
	pg_assert_true($finds('Defne Örnek', "Defne Örnek'in çantası"), 'with a suffix');
	pg_assert_false($finds('Defne Örnek', 'Defne Örnekçi'), 'not a part of a longer name');
	pg_assert_false($finds('Can Ak', 'Alican Akman'), 'nor of other words');
	pg_assert_false($finds('Can', 'you can do it'), 'one word is not looked for');
	pg_assert_true($finds('Can', 'Can Ak', true), 'unless asked for');
	pg_assert_same('', pg_privacy_names_pattern(array('', ' - ')), 'no name');
	pg_assert_same('(Deleted customer Su)', pg_privacy_name_replaced('(Ada Deniz Su)', pg_privacy_names_pattern(array('Ada Deniz')), 'Deleted customer'), 'only the name');
	pg_assert_same('by $1', pg_privacy_name_replaced('by Ada Deniz', pg_privacy_names_pattern(array('Ada Deniz')), '$1'), 'the new name is text');
}

// What the bank's line gave goes from the payment, the account's movement
// and the ERP's own trail; the line stays, and so does what was typed.
function test_privacy_copied_bank_words()
{
	$words = 'EFT ORNEK DEFNE CANTA BED';
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array(
			'erp_accounts' => array(array('id' => 5, 'title' => 'Defne Örnek'), array('id' => 6, 'title' => 'Defne Örnek')),
			'erp_bank_statement_lines' => array(
				array('id' => 1, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => '2026-12-01', 'amount' => -5000, 'description' => $words, 'status' => 'recorded', 'cash_id' => 11),
				array('id' => 2, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => '2026-12-02', 'amount' => -7000, 'description' => $words, 'status' => 'recorded', 'cash_id' => 12),
				array('id' => 3, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => '2026-12-03', 'amount' => -100, 'description' => 'Defne Örnek', 'status' => 'matched', 'cash_id' => 13),
				array('id' => 4, 'statement_id' => 9, 'cash_account_id' => 2, 'doc_date' => '2026-12-04', 'amount' => 300, 'description' => 'DEFNE OR', 'status' => 'new', 'cash_id' => 0),
			),
			'erp_cash_transactions' => array(
				array('id' => 11, 'cash_account_id' => 2, 'doc_date' => '2026-12-01', 'direction' => 'out', 'amount' => 5000, 'account_id' => 5, 'doc_type' => 'payment', 'doc_id' => 11, 'description' => $words),
				array('id' => 12, 'cash_account_id' => 2, 'doc_date' => '2026-12-02', 'direction' => 'out', 'amount' => 7000, 'account_id' => 6, 'doc_type' => 'payment', 'doc_id' => 12, 'description' => $words),
				array('id' => 13, 'cash_account_id' => 2, 'doc_date' => '2026-12-03', 'direction' => 'out', 'amount' => 100, 'account_id' => 5, 'doc_type' => 'payment', 'doc_id' => 13, 'description' => 'Defne Örnek'),
				array('id' => 14, 'cash_account_id' => 2, 'doc_date' => '2026-12-04', 'direction' => 'in', 'amount' => 300, 'account_id' => 5, 'doc_type' => 'collection', 'doc_id' => 14, 'description' => 'DEFNE OR'),
			),
			'erp_account_transactions' => array(
				array('id' => 21, 'account_id' => 5, 'doc_type' => 'payment', 'doc_id' => 11, 'description' => $words),
				array('id' => 22, 'account_id' => 6, 'doc_type' => 'payment', 'doc_id' => 12, 'description' => $words),
				array('id' => 23, 'account_id' => 5, 'doc_type' => 'payment', 'doc_id' => 13, 'description' => 'Defne Örnek'),
			),
			'erp_audit_log' => array(
				array('id' => 31, 'created_at' => 1, 'event' => 'erp.receipt.created', 'object_type' => 'receipt', 'object_id' => 11, 'label' => '#11', 'detail' => json_encode(array('id' => 11, 'amount' => 5000, 'description' => $words))),
				array('id' => 32, 'created_at' => 1, 'event' => 'erp.receipt.created', 'object_type' => 'receipt', 'object_id' => 12, 'label' => '#12', 'detail' => json_encode(array('id' => 12, 'description' => $words))),
			),
		),
	));

	pg_assert_same(array(11, 14), array_map('intval', $out['found1']['cash']), 'the recorded line, and one opened again after a cancel');
	pg_assert_same('Bank statement line', $out['now']['erp_cash_transactions'][11], 'the payment');
	pg_assert_same('Bank statement line', $out['now']['erp_account_transactions'][21], 'the account movement');
	pg_assert_same('{"id":11,"amount":5000,"description":"Bank statement line"}', $out['now']['erp_audit_log'][31], 'its trail line keeps the amount');
	pg_assert_same($words, $out['now']['erp_bank_statement_lines'][1], 'the bank\'s own line stays');

	foreach (array('erp_cash_transactions' => 12, 'erp_account_transactions' => 22) as $table => $id) {
		pg_assert_same($words, $out['now'][$table][$id], $table . ': somebody of the same name');
	}

	pg_assert_same('Defne Örnek', $out['now']['erp_cash_transactions'][13], 'a payment typed by hand and matched later stays');
	pg_assert_same(array(4, 2), array((int) $out['left1']['bank_lines']['rows'], (int) $out['left1']['receipts']['rows']), 'the lines, the typed payment and the namesake\'s');
	pg_assert_same(array(9), array_map('intval', $out['left1']['bank_lines']['ids']), 'the statement to open');
	pg_assert_same(array(array(), array()), array($out['found2']['cash'], $out['found2']['trail']), 'a second run changes nothing');
}

// A product is the person's by its purchase; its audit lines lose the name,
// the product keeps what was typed and is listed.
function test_privacy_copied_product_trail()
{
	$side = json_encode(array('custom_field_1' => 'Defne Örnek, tel. 0', 'price' => 100), JSON_UNESCAPED_UNICODE);
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Defne Örnek'),
		'tables' => array(
			'erp_accounts' => array(array('id' => 5, 'title' => 'Defne Örnek'), array('id' => 6, 'title' => 'DEFNE ÖRNEK')),
			'erp_purchase_orders' => array(array('id' => 1, 'account_id' => 5, 'line_data' => '[{"product_id":70},{"product_id":72}]'), array('id' => 2, 'account_id' => 6, 'line_data' => '[{"product_id":72}]')),
			'products' => array(array('id' => 70, 'name' => 'Bag', 'custom_field_1' => 'Defne Örnek, tel. 0'), array('id' => 71, 'name' => 'Belt', 'custom_field_1' => 'Defne Örnek')),
			'audit_log' => array(
				array('id' => 1, 'created_at' => 1, 'username' => 'a', 'entity_type' => 'product', 'entity_id' => 70, 'label' => 'Bag', 'before_json' => '', 'after_json' => $side),
				array('id' => 2, 'created_at' => 1, 'username' => 'a', 'entity_type' => 'product', 'entity_id' => 71, 'label' => 'Belt', 'before_json' => '', 'after_json' => $side),
				array('id' => 3, 'created_at' => 1, 'username' => 'a', 'entity_type' => 'product', 'entity_id' => 72, 'label' => 'Hat', 'before_json' => '', 'after_json' => $side),
			),
		),
	));

	pg_assert_same('{"custom_field_1":"Deleted customer, tel. 0","price":100}', $out['now']['audit_log'][1], 'the name goes, the rest of the line stays');
	pg_assert_same($side, $out['now']['audit_log'][2], 'a product nothing ties to the person');
	pg_assert_same($side, $out['now']['audit_log'][3], 'one a namesake sold too');
	pg_assert_same('Defne Örnek, tel. 0', $out['now']['products'][70], 'the product keeps what was typed');
	pg_assert_same(array(70, 71), array_map('intval', $out['left1']['products']['ids']), 'and is listed');
	pg_assert_same(2, (int) $out['left1']['audit_lines']['rows'], 'the lines left are counted');
	pg_assert_same(array(1), array((int) $out['left1']['accounts']['rows']), 'the namesake\'s account');
	pg_assert_false(strpos(json_encode($out['entry1'], JSON_UNESCAPED_UNICODE), 'Defne') !== false, 'the erasure\'s own record holds no name');
	pg_assert_same('70,71', $out['entry1']['products']['ids'], 'but the records to finish');
}

// The site log has no record id: a line is the person's by the trail line
// written with it.
function test_privacy_copied_site_log()
{
	$line = 'erp account (Defne Örnek) was created';
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('contact_ids' => array(8), 'audit_ids' => array(1)),
		'contacts' => array(array('id' => 8, 'first_name' => 'Defne', 'last_name' => 'Örnek')),
		'trail' => array('41' => array('description' => 'erp account (Deleted customer) was created')),
		'tables' => array(
			'erp_audit_log' => array(array('id' => 41, 'created_at' => 1000, 'event' => 'log', 'object_type' => '', 'object_id' => 0, 'description' => $line)),
			'audit_log' => array(array('id' => 1, 'created_at' => 5000, 'username' => 'ada', 'entity_type' => 'contact', 'entity_id' => 8, 'label' => '', 'before_json' => '', 'after_json' => '{"first_name":"Defne","last_name":"Yılmaz"}')),
			'log' => array(
				array('log_id' => 1, 'log_description' => $line, 'log_user' => 'ada', 'log_timestamp' => 1001),
				array('log_id' => 2, 'log_description' => $line, 'log_user' => 'ada', 'log_timestamp' => 2000),
				array('log_id' => 3, 'log_description' => 'contact (Defne Yılmaz) was created', 'log_user' => 'ada', 'log_timestamp' => 5000),
				array('log_id' => 4, 'log_description' => 'contact (Defne Yılmaz) was created', 'log_user' => 'can', 'log_timestamp' => 5000),
				array('log_id' => 5, 'log_description' => 'page (home) was changed', 'log_user' => 'ada', 'log_timestamp' => 5000),
			),
		),
	));

	pg_assert_same('erp account (Deleted customer) was created', $out['now']['log'][1], 'the same sentence of the same moment');
	pg_assert_same($line, $out['now']['log'][2], 'the same sentence of another day may be a namesake\'s');
	pg_assert_same('contact (Deleted customer) was created', $out['now']['log'][3], 'beside the contact\'s audit line, by a name it had');
	pg_assert_same('contact (Defne Yılmaz) was created', $out['now']['log'][4], 'another user\'s line');
	pg_assert_same('page (home) was changed', $out['now']['log'][5], 'a line of something else');
	pg_assert_same(2, (int) $out['left1']['site_log']['rows'], 'the two left are counted');
	pg_assert_same(array(), $out['found2']['log'], 'a second run changes nothing');
}

// An import's report keeps whom it skipped.
function test_privacy_copied_import_report()
{
	$report = array('lines' => array(
		array('result' => 'skipped', 'kind' => 'contact', 'key' => 'shopify:email:defne@example.test', 'title' => 'Defne Örnek', 'reason' => 'Imported already.'),
		array('result' => 'skipped', 'kind' => 'contact', 'key' => 'shopify:customer:77', 'title' => 'Defne Ö.', 'reason' => 'x'),
		array('result' => 'skipped', 'kind' => 'contact', 'key' => 'shopify:email:adefne@example.test', 'title' => 'Ada Su', 'reason' => 'x'),
	), 'more' => 3);
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('contact_ids' => array(8), 'plain_emails' => array('defne@example.test')),
		'contacts' => array(array('id' => 8, 'first_name' => 'Defne', 'last_name' => 'Örnek')),
		'tables' => array(
			'imports' => array(array('id' => 1, 'status' => 'done', 'report' => json_encode($report)), array('id' => 2, 'status' => 'running', 'report' => json_encode($report)),
				array('id' => 3, 'status' => 'dry_run', 'report' => json_encode(array('dry' => array('counts' => array('contact' => 1), 'lines' => array(array('kind' => 'contact', 'title' => 'defne@example.test')),
					'unplaced' => array('groups' => array(array('kind' => 'contact', 'reason' => 'x', 'count' => 2)), 'lines' => array(array('group' => 0, 'kind' => 'contact', 'title' => 'Ada Su', 'email' => 'ada@example.test'), array('group' => 0, 'kind' => 'contact', 'title' => 'D. Ö.', 'email' => 'defne@example.test')))))))),
			'import_items' => array(array('id' => 1, 'import_id' => 1, 'kind' => 'contact', 'item_id' => 8, 'source_key' => 'shopify:customer:77')),
		),
	));
	$now = json_decode($out['now']['imports'][1], true);

	pg_assert_same(array('Deleted customer', 'Deleted customer', 'Ada Su'), array_column($now['lines'], 'title'), 'by the address, by the contact it made, and nobody else');
	pg_assert_same('shopify:email:' . hash('sha256', 'defne@example.test'), $now['lines'][0]['key'], 'the address in the key');
	pg_assert_same(array('Imported already.', 3), array($now['lines'][0]['reason'], $now['more']), 'the rest of the report');
	pg_assert_same('Deleted customer', json_decode($out['now']['imports'][3], true)['dry']['lines'][0]['title'], 'the check before an import');
	pg_assert_same(array(array('Ada Su', 'Deleted customer'), array('ada@example.test', 'Deleted customer')), array(array_column(json_decode($out['now']['imports'][3], true)['dry']['unplaced']['lines'], 'title'), array_column(json_decode($out['now']['imports'][3], true)['dry']['unplaced']['lines'], 'email')), 'the names of what it cannot place');
	pg_assert_same(json_encode($report), $out['now']['imports'][2], 'one still running is left');
	pg_assert_same(array(2), array_map('intval', $out['left1']['imports']['ids']), 'and listed');
}

function test_privacy_copied_one_word_name()
{
	$out = privacy_copied_texts_test_run(array(
		'scope' => array('account_ids' => array(5)),
		'titles' => array('Can'),
		'tables' => array(
			'erp_accounts' => array(array('id' => 5, 'title' => 'Can')),
			'erp_invoices' => array(array('id' => 1, 'account_id' => 5, 'direction' => 'sales', 'gib_number' => '', 'notes' => 'for Can'), array('id' => 2, 'account_id' => 6, 'direction' => 'sales', 'gib_number' => '', 'notes' => 'you can pay')),
		),
	));

	pg_assert_same(array(1), array_map('intval', $out['left1']['invoice_notes']['ids']), 'only the person\'s own records');
	pg_assert_contains('single word', $out['html1'], 'and the screen says so');
}

// The erasure reads before it writes: what ties a text goes with it.
function test_privacy_copied_entries_run_before_what_finds_them()
{
	$order = array_flip(array_keys(pg_privacy_erase_tables()));
	pg_assert_true($order['site_log'] < $order['erp_audit_log'], 'the log before the trail whose old words find it');
	pg_assert_true($order['erp_audit_log'] < $order['erp_bank_cash'], 'the trail before the movement');
	pg_assert_true($order['erp_bank_ledger'] < $order['erp_bank_cash'], 'the account\'s row before the movement');
	pg_assert_true($order['erp_bank_cash'] < $order['erp_accounts'], 'before the account');

	foreach (array('site_log', 'product_audit', 'import_reports', 'erp_bank_ledger', 'erp_bank_cash') as $key) {
		pg_assert_true(isset(pg_privacy_erase_labels()[$key]), $key . ' has its name');
		pg_assert_true(in_array($key, pg_privacy_rules_never_entries(), true), $key . ': no retention rule reaches it');
	}

	foreach (array('site_log', 'product_audit', 'import_reports') as $key) {
		pg_assert_true(function_exists('_pg_privacy_erase_apply_' . $key), $key . ' is written row by row');
	}
}

// The answer to an erasure request tells the person which records of theirs
// are kept; a cleaned copy of a text is not one of them.
function test_privacy_copied_texts_stay_out_of_the_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
	$tables = array('orders' => array('action' => 'anonymise', 'rows' => 2));

	foreach (array('site_log', 'product_audit', 'import_reports', 'erp_bank_ledger', 'erp_bank_cash') as $key) {
		$tables[$key] = array('action' => 'anonymise', 'rows' => 1);
	}

	pg_assert_same(array(pg_privacy_erase_labels()['orders'] => 2), pg_privacy_request_gather_lists('erase', array('tables' => $tables))['kept'], 'the orders alone');
}

// A guest's comment holds a name and no address: listed, never changed.
function test_privacy_names_left_guest_comments()
{
	$comment = function ($id, $name, $published = 1, $user = 0, $actor = '') {
		return array('id' => $id, 'name' => $name, 'published' => $published, 'created_user_id' => $user, 'remote_actor' => $actor);
	};
	$comments = array($comment(1, 'Defne Örnek'), $comment(2, '  DEFNE ORNEK ', 0), $comment(3, 'Defne Örnek Su'), $comment(4, 'Defne'),
		$comment(5, 'Defne Örnek', 1, 7), $comment(6, 'Defne Örnek', 1, 0, 'https://social.example/defne'));

	for ($id = 10; $id < 2400; $id++) {
		$comments[] = $comment($id, 'Can');
	}

	$left = function ($first, $last) use ($comments) {
		return privacy_copied_texts_test_run(array('scope' => array(), 'contacts' => array(array('id' => 8, 'first_name' => $first, 'last_name' => $last)), 'tables' => array('comments' => $comments)));
	};
	$out = $left('Defne', 'Örnek');

	pg_assert_same(array(1, 2), array_map('intval', $out['left1']['guest_comments']['ids']), 'exactly the name in any case, waiting or not; no account\'s, no Fediverse one');
	pg_assert_same(array('rows' => 2, 'ids' => '1,2'), $out['entry1']['guest_comments'], 'kept by id');

	$out = $left('Can', '');
	pg_assert_same(array(2000, true), array((int) $out['left1']['guest_comments']['rows'], $out['left1']['guest_comments']['more']), 'a common name is counted up to the limit');
	pg_assert_same(100, count(explode(',', $out['entry1']['guest_comments']['ids'])), 'and linked up to the limit');
}

/**
 * What a person typed about somebody on a paper of the shop's own or on
 * another person's booking or contact is left, and so it is listed.
 */
function test_privacy_names_left_typed_on_other_records()
{
	$out = privacy_copied_texts_test_run(array(
		'scope'    => array('account_ids' => array(5), 'contact_ids' => array(8), 'emails' => array('ayla@example.test'), 'user_ids' => array(3), 'booking_ids' => array(42), 'other_booking_ids' => array(45)),
		'contacts' => array(array('id' => 8, 'first_name' => 'Ayla', 'last_name' => 'Örnek')),
		'tables'   => array(
			'erp_waybills'            => array(array('id' => 21, 'account_id' => 5, 'notes' => ''), array('id' => 22, 'account_id' => 6, 'notes' => '')),
			'erp_waybill_items'       => array(
				array('id' => 1, 'waybill_id' => 21, 'description' => 'Night guard, Örnek'),
				array('id' => 2, 'waybill_id' => 22, 'description' => 'Mould for Ayla Örnek'),
				array('id' => 3, 'waybill_id' => 23, 'description' => 'Mould for Örnek'),
			),
			'erp_expense_recurrences' => array(array('id' => 1, 'source_expense_id' => 31, 'supplier' => 'Lab', 'description' => 'Aligners of Ayla Örnek'), array('id' => 2, 'source_expense_id' => 32, 'supplier' => 'Lab', 'description' => 'Rent')),
			'erp_makes'               => array(array('id' => 51, 'note' => 'Splint for ayla örnek', 'cancel_reason' => ''), array('id' => 52, 'note' => '', 'cancel_reason' => 'Ayla Örnek cancelled'), array('id' => 53, 'note' => 'Stock', 'cancel_reason' => '')),
			'bookings'                => array(
				array('id' => 40, 'user_id' => 0, 'email' => 'ayla@example.test', 'name' => 'Ayla Örnek', 'notes' => 'Ayla Örnek'),
				array('id' => 41, 'user_id' => 3, 'email' => '', 'name' => 'Ayla Örnek', 'notes' => 'Ayla Örnek'),
				array('id' => 42, 'user_id' => 0, 'email' => '', 'name' => 'Ayla Örnek', 'notes' => 'Ayla Örnek'),
				array('id' => 43, 'user_id' => 0, 'email' => 'can@example.test', 'name' => 'Can Örnek', 'notes' => 'Comes with Ayla Örnek'),
				array('id' => 44, 'user_id' => 0, 'email' => 'can@example.test', 'name' => 'Can Örnek', 'notes' => 'Comes alone'),
				array('id' => 45, 'user_id' => 3, 'email' => 'can@example.test', 'name' => 'Can Örnek', 'notes' => 'Booked by Ayla Örnek'),
			),
			'contacts'                => array(array('id' => 8, 'first_name' => 'Ayla', 'last_name' => 'Örnek', 'description' => 'Ayla Örnek'), array('id' => 9, 'first_name' => 'Can', 'last_name' => 'Örnek', 'description' => 'Son of Ayla Örnek'), array('id' => 10, 'first_name' => 'Efe', 'last_name' => 'Deneme', 'description' => '')),
		),
	));
	$ids = array_map(function ($found) {
		return array_map('intval', $found['ids']);
	}, $out['left1']);

	pg_assert_same(array(21, 22), $ids['waybill_lines'] ?? null, 'one word on the person\'s own note, the whole name elsewhere');
	pg_assert_same(array(31), $ids['repeating_expenses'] ?? null, 'the expense that repeats');
	pg_assert_same(array(51, 52), $ids['makes'] ?? null, 'the note and the reason');
	pg_assert_same(array(43, 45), $ids['booking_notes'] ?? null, 'those the erasure empties are not listed');
	pg_assert_same(array(9), $ids['contact_notes'] ?? null, 'the person\'s own contact is not listed');
	pg_assert_contains('href="edit_booking.php?id=43"', $out['html1'], 'each with its screen');
}

// What a waiting event says in the words typed on an order goes as the
// order's own columns do.
function test_privacy_waiting_order_event_loses_what_was_typed()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
	$fields = pg_privacy_erase_tables()['orders']['fields'];

	pg_assert_same(array($fields['cancellation_reason'], ''), array(pg_privacy_webhook_fields('order.cancelled')['reason'] ?? null, $fields['cancellation_reason']));
	pg_assert_same(false, array_key_exists('reason', pg_privacy_webhook_fields('order.return.requested')), 'a return\'s is one of a list');
}
