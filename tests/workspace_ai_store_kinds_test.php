<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store's writes an assistant proposes
 * (includes/workspace/ai_store_kinds.php): the permission Pinegrap AI's
 * application needs for each kind and the words that ask for it, the moves a
 * return takes and the fields each reads, a gift card issued or deleted, a
 * commission's status, a cart quote made or cancelled, the store kinds
 * search_records reads, and every kind asked one by one: never under a
 * leave, never at once for a channel agent, never undone from the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The two kinds as ws_ai_store_kinds() makes them, without the tables'
// probes: the literal of its source is not needed, a stand-in catalogue is.
function workspace_ai_store_kinds_test_types()
{
	$scopes = ws_ai_store_scopes();

	return array(
		'return'    => array('actions' => array('update'), 'tier3' => array('status', 'note', 'amount', 'method', 'reference', 'carrier', 'tracking_number'), 'ask_always' => true, 'scope' => $scopes['return']['read'],
			'fields' => array('status' => array('enum', ws_ai_store_return_statuses(), 'Status', 'status'), 'note' => array('long', 2000, 'Note', 'decision_note'), 'amount' => array('money', 0, 'Refund amount', ''))),
		'gift_card' => array('actions' => array('create', 'delete'), 'tier3' => array('amount', 'expiration_date', 'notes'), 'ask_always' => true, 'scope' => $scopes['gift_card']['read'],
			'fields' => array('amount' => array('money', 4294967295, 'Amount', 'amount'), 'notes' => array('long', 2000, 'Notes', 'notes'))),
		'note'      => array('actions' => array('create'), 'fields' => array('title' => array('text', 255, 'Title', 'title'))),
	);
}

// Pinegrap AI proposes a return only with orders:read and orders:write, a
// gift card only with gift_cards:write; the refusal names what is missing
// and where it is granted, with Claude's insufficient_scope hint.
function test_ws_ai_store_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_store_scope_refusal('return', array('orders:read', 'orders:write')), 'a return with both order permissions');
	pg_assert_same('', ws_ai_store_scope_refusal('gift_card', array('gift_cards:write')), 'a gift card with its write alone');
	pg_assert_same('', ws_ai_store_scope_refusal('product', array()), 'a kind of changes.php is not asked here');

	$refused = ws_ai_store_scope_refusal('return', array('orders:read'));
	pg_assert_contains('orders:write', $refused, 'the missing write is named');
	pg_assert_true(strpos($refused, 'orders:read ') === false, 'a permission held is not named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
	pg_assert_contains(pg_agent_guide_hint('insufficient_scope')['hint'], $refused, 'with the hint Claude gets');

	pg_assert_contains('gift_cards:write', ws_ai_store_scope_refusal('gift_card', array('gift_cards:read', 'orders:write')), 'reading gift cards is not writing them');
}

// No assistant key holds gift_cards:read (spendable codes), so a gift card
// change is never asked for it: an application's proposal needs the write.
function test_ws_ai_store_gift_card_needs_no_read_of_codes()
{
	$scopes = ws_ai_store_scopes();

	pg_assert_contains('gift_cards:read', api_assistant_scopes_left_out(), 'assistants\' keys are made without gift_cards:read');
	pg_assert_false(in_array('gift_cards:read', $scopes['gift_card'], true), 'a gift card change never asks gift_cards:read');
	pg_assert_same(array('gift_cards:write'), ws_proposal_scopes(array(array('type' => 'gift_card')), workspace_ai_store_kinds_test_types()), 'an application\'s proposal asks the kind\'s own scope');
	pg_assert_same(array('orders:read'), ws_proposal_scopes(array(array('type' => 'return')), workspace_ai_store_kinds_test_types()), 'a return is read with orders:read');
}

// The moves a return takes: what staff may move it to, a refund only once
// received, a rejection with its note, each move with its own fields.
function test_ws_ai_store_return_refusal_moves()
{
	$moves = pg_return_staff_actions('requested');

	pg_assert_same('', ws_ai_store_return_refusal('requested', array('status' => 'approved', 'note' => 'Send it back'), $moves), 'a request approved');
	pg_assert_same('', ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => 'Past the window'), $moves), 'a request rejected with its reason');
	pg_assert_same(lang('Tell the customer why the return is rejected.'), ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => ' '), $moves), 'a rejection needs its note');
	pg_assert_same(lang('Choose the status the return moves to.'), ws_ai_store_return_refusal('requested', array('note' => 'x'), $moves), 'a change with no status');
	pg_assert_contains('carrier', ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => 'x', 'carrier' => 'ups'), $moves), 'a field the move does not read is named');
	pg_assert_true(ws_ai_store_return_refusal('requested', array('status' => 'refunded', 'amount' => 100, 'method' => 'manual'), $moves) !== '', 'a request is not refunded');
	pg_assert_true(ws_ai_store_return_refusal('closed', array('status' => 'approved'), pg_return_staff_actions('closed')) !== '', 'a closed return is not approved');
}

// A refund: a received return, a method of the three, an amount above 0 for
// the payment service (a recorded refund may give back nothing more).
function test_ws_ai_store_return_refusal_refund()
{
	$moves = array_merge(pg_return_staff_actions('received'), array('refunded'));

	pg_assert_same('', ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 2500, 'method' => 'driver'), $moves), 'a received return refunded through the payment service');
	pg_assert_same('', ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 0, 'method' => 'manual', 'reference' => 'Bank 12'), $moves), 'a recorded refund of 0');
	pg_assert_same(lang('Choose how the money goes back: driver, credit or manual.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 100), $moves), 'a refund needs its method');
	pg_assert_same(lang('The refund amount must be greater than 0.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 0, 'method' => 'driver'), $moves), 'the payment service refunds more than 0');
	pg_assert_same(lang('The refund amount must be greater than 0.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'method' => 'manual'), $moves), 'a refund needs its amount');
	pg_assert_contains('reference', ws_ai_store_return_refusal('received', array('status' => 'closed', 'reference' => 'x'), $moves), 'a refund\'s field on a close is refused');
}

// A gift card issued holds an amount; one deleted was never spent from and
// is no customer's store credit.
function test_ws_ai_store_gift_card_refusal()
{
	pg_assert_same('', ws_ai_store_gift_card_refusal('create', null, array('amount' => 5000)), 'issued with an amount');
	pg_assert_same(lang('The amount must be greater than 0.'), ws_ai_store_gift_card_refusal('create', null, array('amount' => 0)), 'issued empty');
	pg_assert_same('', ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 5000, 'user_id' => 0), array()), 'deleted unspent');
	pg_assert_same(lang('A gift card that was spent from is not deleted.'), ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 1200, 'user_id' => 0), array()), 'spent from');
	pg_assert_same(lang('A store credit card is not deleted. Void it on the customer\'s screen.'), ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 5000, 'user_id' => 7), array()), 'a store credit');
	pg_assert_same(lang('That gift card could not be found.'), ws_ai_store_gift_card_refusal('delete', null, array()), 'no card');
}

// Both kinds are asked one by one: classed asks for a leave, tier 3 so the
// card offers no undo, and never applied at once for a channel agent even
// of tier 3, while another kind of that tier still is.
function test_ws_ai_store_kinds_always_ask()
{
	$types = workspace_ai_store_kinds_test_types();
	$leave = ws_talk_leave_kinds();

	foreach (array('return' => array('status'), 'gift_card' => array('amount')) as $kind => $fields) {
		pg_assert_same('asks', $leave[$kind] ?? '', $kind . ' is asked under a leave');
		$action = $types[$kind]['actions'][0];
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, $action, $fields, $types), $kind . ' is tier 3');

		$row = array('record_type' => $kind, 'record_id' => 4, 'action' => $action, 'fields' => json_encode(array(array('name' => $fields[0], 'from' => '', 'to' => 'x'))));
		pg_assert_false(ws_agent_applies_at_once(array($row), WS_TIER_IRREVERSIBLE, $types), $kind . ' waits for a person whatever the agent\'s tier');
		pg_assert_same(null, ws_agent_undo_reverse($row, $types), $kind . ' offers no undo');
	}

	$note = array('record_type' => 'note', 'record_id' => 0, 'action' => 'create', 'fields' => json_encode(array(array('name' => 'title', 'from' => '', 'to' => 'x'))));
	pg_assert_true(ws_agent_applies_at_once(array($note), WS_TIER_IRREVERSIBLE, $types), 'a kind without ask_always is still applied at once at its tier');
}

// The kinds join ws_change_types() through its hook, are checked by
// ws_change_check() and offered to Pinegrap AI through propose_change, which
// asks the application's permission before anything else of the change.
function test_ws_ai_store_kinds_are_wired()
{
	pg_assert_contains('ws_ai_store_kinds()', pg_test_function_source('ws_change_types'), 'ws_change_types() adds the kinds');
	pg_assert_contains('ws_ai_store_check(', pg_test_function_source('ws_change_check'), 'ws_change_check() checks them');
	pg_assert_contains('ws_ai_store_scope_refusal(', pg_test_function_source('ws_ai_propose_refusal'), 'propose_change asks the application\'s permission');
	pg_assert_contains('ws_ai_propose_refusal(', pg_test_function_source('ws_ai_propose_change'), 'for a change');
	pg_assert_contains('ws_ai_propose_refusal(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php'), 'and for each step of a chain');
	pg_assert_true(function_exists('ws_change_write_return') && function_exists('ws_change_write_gift_card'), 'each kind has its writer');
}

// A commission and a cart quote are asked under the scopes their Site API
// routes ask: commissions:read and :write, orders:read and :write.
function test_ws_ai_store_scope_refusal_commission_and_cart_quote()
{
	pg_assert_same('', ws_ai_store_scope_refusal('commission', array('commissions:read', 'commissions:write')), 'a commission with both');
	pg_assert_contains('commissions:write', ws_ai_store_scope_refusal('commission', array('commissions:read')), 'a commission without the write');
	pg_assert_same('', ws_ai_store_scope_refusal('cart_quote', array('orders:read', 'orders:write')), 'a cart quote with both');
	pg_assert_contains('orders:write', ws_ai_store_scope_refusal('cart_quote', array('orders:read')), 'a cart quote without the write');
	pg_assert_same(array('commissions:read'), ws_proposal_scopes(array(array('type' => 'commission')), array('commission' => array('scope' => ws_ai_store_scopes()['commission']['read']))), 'an application\'s proposal asks commissions:read');
}

// A commission is set to a status its screen offers, never a referral's.
function test_ws_ai_store_commission_refusal()
{
	$row = array('id' => 3, 'affiliate_code' => 'PARTNER1', 'status' => 'pending');

	pg_assert_same('', ws_ai_store_commission_refusal($row, array('status' => 'paid')), 'an affiliate\'s commission paid');
	pg_assert_same(lang('Please select a status.'), ws_ai_store_commission_refusal($row, array('status' => 'refunded')), 'a status the screen does not offer');
	pg_assert_same(lang('This is a referral\'s reward: its order sets the status, so it cannot be changed here.'),
		ws_ai_store_commission_refusal(array('affiliate_code' => 'RAB12-0123456789') + $row, array('status' => 'paid')), 'a referral\'s reward');
	pg_assert_same(lang('That record could not be found.'), ws_ai_store_commission_refusal(null, array('status' => 'paid')), 'no row');
}

// The model's lines ("12 x 3", "12:3", "12") reach the quote's own cleaner.
function test_ws_ai_store_cart_quote_lines()
{
	pg_assert_same(array(
		array('product_id' => '12', 'quantity' => '3'),
		array('product_id' => '14', 'quantity' => '2'),
		array('product_id' => '15', 'quantity' => '1'),
	), ws_ai_store_cart_quote_lines(array('12 x 3', '#14:2', '15')), 'three ways to write a line');

	$clean = pg_cart_quote_lines_clean(ws_ai_store_cart_quote_lines(array('shirt x 2')));
	pg_assert_same('quantity', $clean['problem'], 'a line that is no product is refused, not dropped');
}

// A new quote needs products and a last day not past and takes no status;
// the only update cancels a quote still open.
function test_ws_ai_store_cart_quote_refusal()
{
	$now = strtotime('2026-12-21 12:00:00');
	$open = array('id' => 5, 'status' => 'open', 'valid_until' => 0);

	pg_assert_same('', ws_ai_store_cart_quote_refusal('create', null, array('lines' => array('12 x 3'), 'valid_until' => '2026-12-31'), $now), 'a new quote');
	pg_assert_same(lang('Add at least one product.'), ws_ai_store_cart_quote_refusal('create', null, array('lines' => array()), $now), 'no products');
	pg_assert_contains('100000', ws_ai_store_cart_quote_refusal('create', null, array('lines' => array('12 x 0')), $now), 'a quantity of 0');
	pg_assert_same(lang('The last day of the link cannot be in the past.'), ws_ai_store_cart_quote_refusal('create', null, array('lines' => array('12'), 'valid_until' => '2026-12-20'), $now), 'a last day past');
	pg_assert_contains('status', ws_ai_store_cart_quote_refusal('create', null, array('lines' => array('12'), 'status' => 'cancelled'), $now), 'a new quote takes no status');

	pg_assert_same('', ws_ai_store_cart_quote_refusal('update', $open, array('status' => 'cancelled'), $now), 'an open quote cancelled');
	pg_assert_same(lang('Only an open cart quote can be cancelled.'), ws_ai_store_cart_quote_refusal('update', array('status' => 'ordered') + $open, array('status' => 'cancelled'), $now), 'an ordered quote');
	pg_assert_same(lang('Only an open cart quote can be cancelled.'), ws_ai_store_cart_quote_refusal('update', array('valid_until' => $now - 60) + $open, array('status' => 'cancelled'), $now), 'an expired quote');
	pg_assert_contains('lines', ws_ai_store_cart_quote_refusal('update', $open, array('status' => 'cancelled', 'lines' => array('12')), $now), 'an update changes no line');
	pg_assert_same(lang('The cart quote could not be found.'), ws_ai_store_cart_quote_refusal('update', null, array('status' => 'cancelled'), $now), 'no quote');
}

// search_records reads the three kinds under their write's scopes, a gift
// card under gift_cards:write, and never gives a card's code whole.
function test_ws_ai_store_read_kinds()
{
	$kinds = ws_ai_store_read_kinds();

	pg_assert_same(array('gift_card', 'commission', 'cart_quote', 'product_attribute',
		'shipping_method', 'shipping_zone', 'tax_zone', 'country', 'state', 'arrival_date', 'ship_date_adjustment', 'verified_address', 'referral_source', 'currency'), array_keys($kinds), 'the kinds read');
	pg_assert_same('gift_cards:write', $kinds['gift_card']['scope'], 'a gift card is read under its write');
	pg_assert_true(ws_ai_store_read_right(array('ecommerce' => true), 'commission'), 'the store\'s right reads them');
	pg_assert_false(ws_ai_store_read_right(array('ecommerce' => false), 'gift_card'), 'without it none');

	$line = ws_ai_store_read_line('gift_card', array('id' => 9, 'code' => 'ABCD-EFGH-1234', 'amount' => 5000, 'balance' => 5000, 'expiration_date' => '0000-00-00', 'user_id' => 0, 'notes' => ''));
	pg_assert_same('…1234', $line['code'], 'only the last four characters');
	pg_assert_same('', $line['expiration_date'], 'no end is empty');
	pg_assert_false($line['store_credit'], 'a gift card is no store credit');

	$quote = ws_ai_store_read_line('cart_quote', array('id' => 5, 'contact_id' => 2, 'status' => 'open', 'valid_until' => 0, 'order_id' => 0, 'token_hash' => 'x'));
	pg_assert_false(isset($quote['token_hash']), 'a quote\'s link hash is not read');
	pg_assert_same('open', $quote['state'], 'its state');
}

// The new kinds are asked under a leave, joined to search_records and
// checked by ws_change_check().
function test_ws_ai_store_commission_and_cart_quote_wired()
{
	$leave = ws_talk_leave_kinds();

	pg_assert_same('asks', $leave['commission'] ?? '', 'a commission is asked');
	pg_assert_same('asks', $leave['cart_quote'] ?? '', 'a cart quote is asked');
	pg_assert_contains("case 'commission':", pg_test_function_source('ws_change_check'), 'ws_change_check() checks a commission');
	pg_assert_contains("case 'cart_quote':", pg_test_function_source('ws_change_check'), 'and a cart quote');
	pg_assert_contains('ws_ai_store_read_kinds()', pg_test_function_source('ws_record_site_kind_info'), 'search_records offers the kinds');
	pg_assert_contains('ws_ai_store_search(', pg_test_function_source('ws_record_site_search'), 'and searches them');
	pg_assert_contains('ws_ai_store_read(', pg_test_function_source('ws_record_site_read'), 'and reads one');
	pg_assert_true(function_exists('ws_change_write_commission') && function_exists('ws_change_write_cart_quote'), 'each kind has its writer');
}

// A card for a change to a store record names the record: none of the kinds
// has a tag, so "Tax rate 18 to 20" stood there without its zone and
// "Status: Paid" without its commission.
function test_ws_ai_store_card_names_the_record()
{
	pg_assert_same('', ws_ai_store_card_type('tax_zone', 'create'), 'a new record is named by its own fields');
	pg_assert_same('', ws_ai_store_card_type('product', 'update'), 'another kind has its tag');
	$kinds = ws_ai_setting_kinds();

	pg_assert_same('Marmara', ws_ai_store_name_of($kinds['tax_zone'], 3, array('name' => 'Marmara')), 'a zone by its name');
	pg_assert_same('Main St 1', ws_ai_store_name_of($kinds['verified_address'], 3, array('company' => '', 'address_1' => 'Main St 1')), 'the first name filled');
	pg_assert_same('#9', ws_ai_store_name_of(array('names' => array()), 9, array('code' => 'ABCD-1234')), 'a gift card never by its code');
	pg_assert_same(lang('Deleted record'), ws_ai_store_name_of($kinds['verified_address'], 9, array()), 'one that is gone is no number');
	pg_assert_same('', ws_ai_store_record_label('product', 9), 'another kind not here');
	pg_assert_contains('ws_ai_store_card_type(', pg_test_function_source('ws_assist_up_change_label'), 'the card asks the kind');
	pg_assert_contains('ws_ai_store_record_label(', pg_test_function_source('ws_assist_up_record_label'), 'and the name');
}

// The record is named whole when its name holds a "<", as the other change
// cards name theirs: "Size <M>" was shown as "Size" and a name that begins
// with "<" by its number alone. These names are stored as plain text, so
// what looks like markup is part of the name too.
function test_ws_ai_store_card_names_the_record_whole()
{
	$attribute = array('names' => array('name'));
	$address = array('names' => array('company', 'address_1'));

	pg_assert_same('Size <M>', ws_ai_store_name_of($attribute, 3, array('name' => ' Size <M> ')), 'a size in signs');
	pg_assert_same('<M> & <L>', ws_ai_store_name_of($attribute, 3, array('name' => '<M> & <L>')), 'a name that begins with one');
	pg_assert_same('Cable <5 m', ws_ai_store_name_of($attribute, 3, array('name' => 'Cable <5 m')), 'a measure');
	pg_assert_same('Size <b>', ws_ai_store_name_of($attribute, 3, array('name' => 'Size <b>')), 'a size that reads as a tag');
	pg_assert_same('<img src=x onerror=alert(1)>', ws_ai_store_name_of($attribute, 3, array('name' => '<img src=x onerror=alert(1)>')), 'markup is text');
	pg_assert_same('Size', ws_ai_store_name_of($attribute, 3, array('name' => 'Size <@us<#task:3>er:5>')), 'a mention closed by taking out another tag');
	pg_assert_same('A &lt; B', ws_ai_store_name_of($attribute, 3, array('name' => 'A &lt; B')), 'a plain text is not decoded');
	pg_assert_same('Main St <1', ws_ai_store_name_of($address, 3, array('company' => ' ', 'address_1' => 'Main St <1')), 'the first name filled');
	pg_assert_same('Size', ws_ai_store_name_of($attribute, 3, array('name' => 'Size <@user:5>')), 'no mention');
	pg_assert_same('#3', ws_ai_store_name_of($attribute, 3, array('name' => '<@user:5>')), 'a mention alone is no name');
	pg_assert_same(120, mb_strlen(ws_ai_store_name_of($attribute, 3, array('name' => '<' . str_repeat('ş', 200)))), 'cut at 120 characters');
}

// A refund goes back in the order's currency: a EUR order's 50.00 reads as
// 50 euros on the card, in the decision, in the API's answer and in the
// difference drawer, never under the base currency's symbol.
function test_ws_ai_store_refund_is_shown_in_its_orders_currency()
{
	$euro = array('order_number' => '1002', 'charged_currency' => 'EUR');
	$base = array('order_number' => '1003', 'charged_currency' => '');

	pg_assert_same(ws_order_money_out($euro, 5000, array('EUR' => '€')), ws_ai_store_refund_text($euro, 5000, array('EUR' => '€')), 'the order\'s own currency');
	pg_assert_contains('€', ws_ai_store_refund_text($euro, 5000, array('EUR' => '€')));
	pg_assert_contains('EUR', ws_ai_store_refund_text($euro, 5000, array()), 'its code where the store lists no symbol');
	pg_assert_same(ws_money_out(5000), ws_ai_store_refund_text($base, 5000), 'a base order as every amount');
	pg_assert_same(pg_format_number(50, 2), ws_ai_store_refund_text(null, 5000), 'a return not known: no symbol at all');
	pg_assert_same(pg_format_number(50, 2), ws_ai_store_show('return', 'amount', 5000), 'nor without its number');

	pg_assert_same(lang('Recorded, made another way'), ws_change_enum_label('return', 'manual'), 'the method in the words of its screen');
	pg_assert_same(lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array(5, '1002'))), ws_ai_store_return_label(5, $euro));
	pg_assert_same(lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array(5, '77'))), ws_ai_store_return_label(5, array('order_id' => 77)), 'an order without a number by its id');
}

// Every place that prints a change's value tells ws_change_show() which
// record it is of, or the refund loses its currency there.
function test_ws_ai_store_refund_record_reaches_each_place()
{
	pg_assert_contains('ws_change_pair_show($type, $field, $item, ($uncut > 0) ? 0 : 300, (int) $row[\'record_id\'],', pg_test_function_source('ws_changes_map'), 'the card');
	pg_assert_contains('ws_change_item_show($type, $item, WS_CHANGE_WHOLE_MAX, $record_id)', pg_test_function_source('ws_change_pair_whole'), 'its values');
	pg_assert_contains('ws_change_item_show($type, $item, 120, $record_id)', pg_test_function_source('ws_change_decision_text'), 'the decision');
	pg_assert_contains('ws_change_pair_show($type, $field, $item, 300, $record_id,', pg_test_function_source('ws_api_change_field_present'), 'the API\'s answer');
	pg_assert_contains('(int) $row[\'record_id\'])', pg_test_function_source('ws_api_change_fields_present'));
	pg_assert_contains('ws_change_show($type, $name, $value, 60000, $record_id)', pg_test_function_source('ws_assist_diff_text'), 'the drawer');
	pg_assert_contains('ws_ai_setting_show($type, $name, $value, $record_id)', pg_test_function_source('ws_change_show'));
}

// A return moved with what its screen moves it with: the return code of the
// carrier named on an approval goes with it, and an empty carrier on a
// parcel sent back does not clear the approval's.
function test_ws_ai_store_return_options()
{
	$suggested = array('carrier' => 'ups', 'carrier_code' => 'UPS-1');
	$codes = array('ups' => 'UPS-1', 'dhl' => 'DHL-7');

	pg_assert_same(array('note' => 'Pack it well', 'carrier' => 'ups', 'carrier_code' => 'UPS-1'), ws_ai_store_return_options('approved', array('status' => 'approved', 'note' => 'Pack it well'), $suggested, $codes), 'no carrier: the screen\'s suggestion');
	pg_assert_same(array('carrier' => 'dhl', 'carrier_code' => 'DHL-7'), ws_ai_store_return_options('approved', array('carrier' => 'dhl'), $suggested, $codes), 'a carrier named: its code');
	pg_assert_same('', ws_ai_store_return_options('approved', array('carrier' => 'fedex'), $suggested, $codes)['carrier_code'], 'never another carrier\'s code');
	pg_assert_same(array('tracking_number' => 'T1'), ws_ai_store_return_options('shipped', array('carrier' => '', 'tracking_number' => 'T1'), array(), array()), 'an empty carrier keeps the approval\'s');
	pg_assert_same(array('carrier' => 'dhl'), ws_ai_store_return_options('shipped', array('carrier' => 'dhl'), array(), array()));
	pg_assert_contains('ws_ai_store_return_options(', pg_test_function_source('ws_change_write_return'), 'the writer moves it with these');
}

// The carrier of a proposed approval or parcel is read by its key or its name,
// in any letter case: kept as the shop's key, with its latest return code. One
// the shop does not know stays the text that was sent.
function test_ws_ai_store_return_carrier_by_name()
{
	$codes = array('yurtici' => 'Y-100', 'City Couriers' => 'C-7');

	foreach (array('Yurtiçi Kargo', 'YURTİÇİ KARGO', 'yurtici', 'Yurtici', ' yurtici kargo ') as $sent) {
		pg_assert_same(array('carrier' => 'yurtici', 'carrier_code' => 'Y-100'), ws_ai_store_return_options('approved', array('carrier' => $sent), array(), $codes), $sent);
		pg_assert_same(array('carrier' => 'yurtici'), ws_ai_store_return_options('shipped', array('carrier' => $sent), array(), array()), $sent . ' on a parcel sent back');
	}

	pg_assert_same(array('carrier' => 'CITY couriers', 'carrier_code' => 'C-7'), ws_ai_store_return_options('approved', array('carrier' => 'CITY couriers'), array(), $codes), 'a typed carrier keeps its text and finds its code');
	pg_assert_same(array('carrier' => 'Aras Ekspres', 'carrier_code' => ''), ws_ai_store_return_options('approved', array('carrier' => 'Aras Ekspres'), array(), $codes), 'an unknown carrier stays as sent');
	pg_assert_same(array('carrier' => '', 'carrier_code' => ''), ws_ai_store_return_options('approved', array('carrier' => ''), array(), $codes), 'no carrier, no code');
}

// A refund the payment service gave no clear answer to is not "applied": the
// person reads what the return's screen says, to look on the service's own
// screen before anything else.
function test_ws_ai_store_unclear_refund_is_told()
{
	$unclear = array('ok' => false, 'code' => 'unclear', 'unclear' => true, 'error' => 'No clear answer came from Stripe');

	pg_assert_same(array('ok' => false, 'error' => 'No clear answer came from Stripe', 'id' => 5), ws_ai_store_refund_answer($unclear, 5));
	pg_assert_same(array('ok' => true, 'error' => '', 'id' => 5), ws_ai_store_refund_answer(array('ok' => true, 'error' => '', 'code' => ''), 5));
	pg_assert_contains('return ws_ai_store_refund_answer($done, $id)', pg_test_function_source('ws_change_write_return'));
	pg_assert_false(strpos(pg_test_function_source('ws_change_write_return'), "'unclear'") !== false, 'no exception made for it');
}

// A new cart quote's card names its products: "12 x 3" did not say what the
// link sells.
function test_ws_ai_store_cart_quote_names_its_products()
{
	$lines = ws_ai_store_cart_quote_lines(array('12 x 3', '14', '15:2'));
	$products = array(12 => array('id' => 12, 'name' => 'TS-1', 'short_description' => 'Blue shirt'), 14 => array('id' => 14, 'name' => 'MUG', 'short_description' => ''));

	pg_assert_same('Blue shirt (#12) × 3, MUG (#14) × 1, ' . lang('Deleted product') . ' (#15) × 2', ws_ai_store_cart_quote_text($lines, $products));
	pg_assert_contains('ws_ai_store_cart_quote_text(', pg_test_function_source('ws_ai_store_show'), 'the card and the decision show it');
}

// "12 x 2" twice kept 2 units, where the same lines sent to the API add up to
// 4; the card says the sum the link will carry.
function test_ws_ai_store_cart_quote_adds_up_a_product_named_twice()
{
	$field = array('lines', array(PG_CART_QUOTE_MAX_LINES, 40), 'Products', '', 'each');
	$products = array(12 => array('id' => 12, 'name' => 'TS-1', 'short_description' => 'Blue shirt'));
	$twice = ws_change_value($field, array('12 x 2', '12 x 2'));

	pg_assert_contains("lang('Products'), '', 'each')", pg_test_function_source('ws_ai_store_kinds'));
	pg_assert_same(array(array('product_id' => 12, 'quantity' => 4)), pg_cart_quote_lines_clean(ws_ai_store_cart_quote_lines($twice))['lines'], 'what is written');
	pg_assert_same(array(array('product_id' => 12, 'quantity' => 4)), ws_ai_store_cart_quote_sums($twice), 'what the card shows');
	pg_assert_same('Blue shirt (#12) × 4', ws_ai_store_cart_quote_text(ws_ai_store_cart_quote_sums($twice), $products));
	pg_assert_same(array(array(12, ' × 4')), ws_change_named_numbers('lines', $field, $twice), 'and to a reader without the products');
	pg_assert_contains('ws_ai_store_cart_quote_sums(', pg_test_function_source('ws_ai_store_show'));
	pg_assert_same(array(array('product_id' => '', 'quantity' => '')), ws_ai_store_cart_quote_sums(array('shirt')), 'lines the quote refuses stay as they were given');
}

function test_ws_ai_store_cart_quote_reads_its_lines_in_one_text()
{
	$field = array('lines', array(PG_CART_QUOTE_MAX_LINES, 40), 'Products', '', 'each');
	$two = array(array('product_id' => 12, 'quantity' => 2), array('product_id' => 14, 'quantity' => 1));

	foreach (array('12 x 2, 14 x 1', "12 x 2\n14 x 1", "12 x 2,\r\n14 x 1\n", array('12 x 2', '14 x 1')) as $sent) {
		pg_assert_same($two, ws_ai_store_cart_quote_sums(ws_change_value($field, $sent)), json_encode($sent));
	}

	foreach (array('12 x 2,14 x 1', '12 x 1,5', array('12 x 2', 'shirt')) as $sent) {
		pg_assert_contains('100000', ws_ai_store_cart_quote_refusal('create', null, array('lines' => ws_change_value($field, $sent)), 1798000000), 'refused, not guessed: ' . json_encode($sent));
	}
}

function test_ws_ai_store_return_goods_named_twice_are_refused()
{
	pg_assert_contains("lang('Goods in Stock'), '__goods', 'each')", pg_test_function_source('ws_ai_store_kinds'));

	$field = array('lines', array(100, 320), 'Goods in Stock', '__goods', 'each');
	$read = function ($sent) use ($field) {
		return ws_ai_store_return_goods(ws_change_value($field, $sent));
	};

	foreach (array(array('12 fit=2', '12 fit=2'), "12 fit=2\n12 fit=2", '12 fit=2, 12 fit=2', array('12/40 fit=1', '12/40 fit=1')) as $sent) {
		pg_assert_same(null, $read($sent), json_encode($sent));
	}

	foreach (array('12 fit=2, 13 fit=1', "12 fit=2\n13 fit=1", array('12 fit=2', '13 fit=1')) as $sent) {
		pg_assert_same(array(12, 13), array_keys((array) $read($sent)), json_encode($sent));
	}
}

function test_ws_ai_store_return_goods_reason_takes_no_entry_in()
{
	$field = array('lines', array(100, 320), 'Goods in Stock', '__goods', 'each');
	$read = function ($sent) use ($field) {
		return ws_ai_store_return_goods(ws_change_value($field, $sent));
	};

	// In a list the reason keeps its comma; in one text the comma ends the
	// entry, and what is left of the reason cannot be read.
	pg_assert_same('wet, torn', $read(array('12 fit=1 reason=wet, torn'))[12]['reason']);
	pg_assert_same('wet,2 torn', $read('12 fit=1 reason=wet,2 torn')[12]['reason']);
	pg_assert_same(null, $read('12 fit=1 reason=wet, torn'));

	foreach (array('12 fit=1 reason=wet,13 fit=2', '12 fit=1 reason=wet,12/40 kept=1', array('12 fit=1 reason=wet, 13 fit=2')) as $sent) {
		pg_assert_same(null, $read($sent), 'the second entry is not lost in the reason: ' . json_encode($sent));
	}
}

function test_ws_ai_store_cart_quote_keeps_a_less_than_sign()
{
	$products = array(12 => array('id' => 12, 'name' => 'C5', 'short_description' => 'Cable <5 m, red'));

	pg_assert_same('Cable <5 m, red (#12) × 3', ws_ai_store_cart_quote_text(ws_ai_store_cart_quote_lines(array('12 x 3')), $products));
}

// A refund is proposed against what the order had refunded then: the figure is
// kept with the amount, and the writer refuses the refund when it has moved, or
// the customer gets the money twice.
function test_ws_ai_store_refund_keeps_the_refunded_amount()
{
	$amount = array('name' => 'amount', 'from' => null, 'to' => 4000);
	$kept = ws_change_item_kept('return', $amount, array('id' => 5, 'order_id' => 9, '__order_refunded' => 1500));

	pg_assert_same($amount + array('from_refunded' => 1500), $kept);
	pg_assert_same(0, ws_change_item_kept('return', $amount, array('__order_refunded' => 0))['from_refunded'], 'nothing refunded yet is a figure too');
	pg_assert_same($amount, ws_change_item_kept('return', $amount, array('id' => 5)), 'an order that could not be read');
	pg_assert_same($amount, ws_change_item_kept('gift_card', $amount, array('__order_refunded' => 1500)), 'no other kind');

	$method = array('name' => 'method', 'from' => null, 'to' => 'driver');
	pg_assert_same($method, ws_change_item_kept('return', $method, array('__order_refunded' => 1500)), 'no other field');

	pg_assert_false(ws_change_item_moved('return', $kept, array('__order_refunded' => 5500)), 'refused in the words of the refund, not as out of date');
}

function test_ws_ai_store_refund_reads_the_figure_kept()
{
	$fields = array(array('name' => 'status', 'from' => 'received', 'to' => 'refunded'), array('name' => 'amount', 'from' => null, 'to' => 4000, 'from_refunded' => 1500));
	$change = array('record_type' => 'return', 'record_id' => '5', 'fields' => json_encode($fields));

	pg_assert_same(1500, ws_ai_store_refunded_was($change, 5));
	pg_assert_same(null, ws_ai_store_refunded_was($change, 6), 'another return');
	pg_assert_same(null, ws_ai_store_refunded_was(array('record_type' => 'order') + $change, 5), 'another kind');
	pg_assert_same(null, ws_ai_store_refunded_was(array(), 5), 'no card in hand');
	pg_assert_same(null, ws_ai_store_refunded_was(array('fields' => 'no json') + $change, 5));

	unset($fields[1]['from_refunded']);
	pg_assert_same(null, ws_ai_store_refunded_was(array('fields' => json_encode($fields)) + $change, 5), 'a card kept without the figure is not compared');

	pg_assert_contains("'refunded_was' => ws_ai_store_refunded_was(ws_assist_up_in_hand(), \$id)", pg_test_function_source('ws_change_write_return'));
	pg_assert_contains('__order_refunded', pg_test_function_source('ws_ai_store_record_of'), 'the figure is read with the record');
}

// The card says a move writes to the customer: a mail that did not go is
// told to who applied it, a move that writes to nobody is not.
function test_ws_ai_store_return_unmailed()
{
	$failed = array('ok' => true, 'mailed' => false, 'mail_error' => 'Relay denied');
	$told = ws_ai_store_return_unmailed('approved', $failed)['told'] ?? array('');

	pg_assert_contains(lang('The customer could not be told by e-mail.'), $told[0]);
	pg_assert_contains('Relay denied', $told[0], 'the reason with it');

	pg_assert_same(array('Less went back.', $told[0]), ws_ai_store_return_unmailed('refunded', $failed, 'Less went back.')['told'], 'a refund of less than was asked for');
	pg_assert_same(array('Less went back.'), ws_ai_store_return_unmailed('refunded', array('mailed' => true) + $failed, 'Less went back.')['told']);
	pg_assert_same(array(), ws_ai_store_return_unmailed('refunded', array('ok' => false) + $failed, 'Less went back.'));

	foreach (array(array('received', $failed), array('', $failed), array('refunded', array('mailed' => true) + $failed), array('refunded', array('mailed' => null) + $failed), array('approved', array('ok' => false) + $failed)) as $case) {
		pg_assert_same(array(), ws_ai_store_return_unmailed($case[0], $case[1]));
	}
}

// The card names a return's carrier as the return's own screen does.
function test_ws_ai_store_return_carrier_by_its_name()
{
	$carriers = pg_shipping_carriers();

	pg_assert_true(isset($carriers['yurtici']['name']));
	pg_assert_same($carriers['yurtici']['name'], ws_change_show('return', 'carrier', 'yurtici'));
	pg_assert_same('own courier', ws_change_show('return', 'carrier', 'own courier'));
}
