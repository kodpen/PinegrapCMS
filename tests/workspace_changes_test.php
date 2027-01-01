<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the record changes the Workspace writes
 * (includes/workspace/changes.php): the checks that need no database, and
 * the sentences a writer leaves on the record in the name of whoever made
 * the change - the assistant that proposed it, or a scheduled action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// With no source set, the sentence is the one written for Claude's proposal;
// a scheduled action names itself instead, and clearing the source brings
// Claude's sentence back.
function test_workspace_changes_sentence_names_the_scheduled_action()
{
	ws_change_source(false);

	pg_assert_same(lang('Cancelled in the Workspace, on Claude\'s proposal.'),
		ws_change_sentence('Cancelled in the Workspace, on Claude\'s proposal.', 'Cancelled in the Workspace by the scheduled action “{var:1}”.'),
		'a proposal being applied');

	ws_change_source(array('kind' => 'scheduled', 'name' => 'Pazartesi iptali'));

	$sentence = ws_change_sentence('Cancelled in the Workspace, on Claude\'s proposal.', 'Cancelled in the Workspace by the scheduled action “{var:1}”.');

	pg_assert_contains('Pazartesi iptali', $sentence, 'the action is named');
	pg_assert_false(strpos($sentence, 'Claude') !== false, 'and Claude is not');

	// The sentence's own variable comes first, the action's name second.
	$deleted = ws_change_sentence('Offer ({var:1}) was deleted in the Workspace, on Claude\'s proposal.', 'Offer ({var:1}) was deleted in the Workspace by the scheduled action “{var:2}”.', 'YAZ10');

	pg_assert_contains('YAZ10', $deleted, 'the offer code');
	pg_assert_contains('Pazartesi iptali', $deleted, 'and the action');

	ws_change_source(false);

	pg_assert_contains('YAZ10', ws_change_sentence('Offer ({var:1}) was deleted in the Workspace, on Claude\'s proposal.', 'Offer ({var:1}) was deleted in the Workspace by the scheduled action “{var:2}”.', 'YAZ10'), 'cleared: the proposal sentence with its variable');
	pg_assert_same(null, ws_change_source(), 'and no source');
}

// The stock writer stamps "out of stock since" only on the way in, and the
// product writer recomputes the flag when stock tracking is switched.
function test_workspace_changes_stock_flag_follows_the_product_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_write_stock(');
	$stock = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	pg_assert_contains("IF(out_of_stock = '1', out_of_stock_timestamp, UNIX_TIMESTAMP())", $stock, 'stamped once, when the product goes out of stock');
	pg_assert_true(strpos($stock, 'out_of_stock_timestamp') < strpos($stock, "out_of_stock = '"), 'read before the flag is written');

	$start = strpos($source, 'function ws_change_write_product(');
	$product = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);

	pg_assert_contains("array_key_exists('track_stock', \$values)", $product, 'switching tracking');
	pg_assert_contains("out_of_stock = IF(inventory = '1' AND inventory_quantity <= 0, '1', '0')", $product, 'recomputes the flag');
}

// A money field with a ceiling refuses an amount the column cannot hold,
// instead of letting the non-strict session clamp it; one without a ceiling
// (a BIGINT column) takes any amount.
function test_workspace_changes_money_stays_within_the_column()
{
	// The catalogue (ws_change_types()) reads the database to build itself,
	// so the two fields are written here as it defines them.
	$price = array('money', 2147483647, 'Price', 'price');
	$credit = array('money', 0, 'Credit limit', 'credit_limit');

	pg_assert_same(2147483647, ws_change_value($price, '2147483647'), 'the ceiling itself is taken');
	pg_assert_same(null, ws_change_value($price, '2147483648'), 'one more is refused');
	pg_assert_same(null, ws_change_value($price, -1), 'as is a negative amount');
	pg_assert_same(12550, ws_change_value($price, 12550), 'an ordinary price');
	pg_assert_same(900000000000, ws_change_value($credit, '900000000000'), 'a BIGINT column takes a large limit');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_contains("'price'                   => array('money', 2147483647, pg_typed_price_label(lang('Unit Price'), lang('Unit Price (with tax)')), 'price'),", $source, 'products.price carries the INT ceiling');
	pg_assert_contains("'extra_shipping_cost'     => array('money', 2147483647, lang('Extra Shipping Cost'), 'extra_shipping_cost'),", $source, 'and so does the shipping cost');
	pg_assert_contains("'credit_limit' => array('money', 0, lang('Credit limit'), 'credit_limit'),", $source, 'the BIGINT credit limit has none');
}

// A refused value is named for what is wrong with it: a number the field
// cannot hold is out of range, anything else is of the wrong kind, and a
// value the field takes has no refusal at all.
function test_workspace_changes_refusal_names_a_value_out_of_range()
{
	$price = array('money', 2147483647, 'Price', 'price');
	$stock = array('int', array(0, 9999999), 'Stock', 'inventory_quantity');
	$weight = array('decimal', array(0, 99999, 2, true), 'Weight', 'weight');
	$range = lang(array('string' => '{var:1}: the value is out of range.', 'vars' => 'price'));
	$kind = lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => 'price'));

	pg_assert_same('', ws_change_value_refusal($price, 12550, 'price'), 'a price the column holds');
	pg_assert_same($range, ws_change_value_refusal($price, 2147483648, 'price'), 'one over the INT ceiling');
	pg_assert_same($range, ws_change_value_refusal($price, '2147483648', 'price'), 'the same as text');
	pg_assert_same($range, ws_change_value_refusal($price, -1, 'price'), 'a negative amount');
	pg_assert_same($range, ws_change_value_refusal($price, '1e30', 'price'), 'far beyond any integer');
	pg_assert_same($kind, ws_change_value_refusal($price, 'ucuz', 'price'), 'a word is the wrong kind');
	pg_assert_contains(' 3100', ws_change_value_refusal($price, 125.5, 'price'), 'a fraction is told how an amount is sent');
	pg_assert_same($kind, ws_change_value_refusal($price, array(1), 'price'), 'and a list');
	pg_assert_same($kind, ws_change_value_refusal($price, true, 'price'), 'and a yes/no');

	pg_assert_contains('Stock', ws_change_value_refusal($stock, -3, 'Stock'), 'the label is the one the caller gives');
	pg_assert_same(lang(array('string' => '{var:1}: the value is out of range.', 'vars' => 'Stock')), ws_change_value_refusal($stock, -3, 'Stock'), 'stock below zero');
	pg_assert_same(lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => 'Stock')), ws_change_value_refusal($stock, '2.5', 'Stock'), 'half a piece');

	pg_assert_same('', ws_change_value_refusal($weight, '12,5', 'Weight'), 'a weight with a decimal comma');
	pg_assert_same(lang(array('string' => '{var:1}: the value is out of range.', 'vars' => 'Weight')), ws_change_value_refusal($weight, '100000,5', 'Weight'), 'a weight over the maximum');
	pg_assert_same(lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => 'Weight')), ws_change_value_refusal($weight, 'ağır', 'Weight'), 'a weight in words');

	// Text fields have no range: their refusal stays the wrong kind.
	pg_assert_same(lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => 'Name')), ws_change_value_refusal(array('text', 100, 'Name', 'name'), array('a'), 'Name'), 'a list given for a text');
}

// The writers that check a value against its field say why it was refused.
function test_workspace_changes_writers_use_the_refusal_sentence()
{
	foreach (array('changes.php' => 'return $refuse(ws_change_value_refusal(', 'bulk.php' => 'return $fail(ws_change_value_refusal(', 'scheduled.php' => 'return $fail(ws_change_value_refusal(') as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

		pg_assert_same(($file === 'bulk.php') ? 3 : 1, substr_count($source, $call), $file . ' names the refusal');
	}
}

// An order's status moves by the store's rule (pg_order_status_move()), as
// the external API moves it: a move the rule refuses is refused when it is
// proposed, applied, bulk-run or scheduled, before anything is written.
function test_workspace_changes_order_status_follows_the_store_rule()
{
	$viewer = array('id' => 1, 'role' => 0);
	$complete = array('id' => 7, 'status' => 'complete');
	$cancelled = array('id' => 7, 'status' => 'cancelled');
	$cart = array('id' => 7, 'status' => 'incomplete');

	pg_assert_same(pg_order_status_move_refusal('complete', 'incomplete'), ws_change_check($viewer, 'order', 'update', $complete, array('status' => 'incomplete')), 'an order is not turned into a basket');
	pg_assert_same(pg_order_status_move_refusal('cancelled', 'incomplete'), ws_change_check($viewer, 'order', 'update', $cancelled, array('status' => 'incomplete')), 'nor a cancelled one');
	pg_assert_true(ws_change_check($viewer, 'order', 'update', $cart, array('status' => 'complete')) !== '', 'a basket is not completed');
	pg_assert_true(ws_change_check($viewer, 'order', 'update', $cart, array('status' => 'cancelled')) !== '', 'nor cancelled');

	pg_assert_same('', ws_change_check($viewer, 'order', 'update', $complete, array('status' => 'exported')), 'complete to exported');
	pg_assert_same('', ws_change_check($viewer, 'order', 'update', $complete, array('status' => 'cancelled')), 'a cancellation');
	pg_assert_same('', ws_change_check($viewer, 'order', 'update', $cancelled, array('status' => 'complete')), 'a restore');
	pg_assert_same('', ws_change_check($viewer, 'order', 'update', $cart, array('notes' => 'Aranacak')), 'a note on a basket');
	pg_assert_same('', ws_change_check($viewer, 'order', 'update', $cart, array()), 'the drawer opening a basket');
}

// The order writer decides by the same rule and never writes a status into
// or out of cancelled by hand: the cancellation and the restore are the
// store's helpers, and its one status write is a plain move that lands only
// while the order still has the status it was read with.
function test_workspace_changes_order_writer_uses_the_helpers()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, "\nfunction ws_change_write_order(");
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);

	pg_assert_true(($start !== false) && ($end !== false), 'ws_change_write_order() is in changes.php');

	$writer = substr($source, $start, $end - $start);

	pg_assert_contains('$move = ($status === null) ? \'none\' : pg_order_status_move((string) $record[\'status\'], (string) $status);', $writer, 'the move is the rule\'s');
	pg_assert_contains("if (\$move === 'refuse') {", $writer, 'a refused move fails');
	pg_assert_contains('process_order_cancellation((int) $record[\'id\'], $reason, true, (int) $viewer[\'id\'], null, $stock[\'here\'], null, false,', $writer, 'a cancel through the cancellation');
	pg_assert_contains("array_key_exists('cancel_booking', \$values) ? (bool) \$values['cancel_booking'] : null, array('sent_stock_back' => \$stock['sent']))", $writer, 'the booking goes with it only when the change says so');
	pg_assert_contains('pg_order_restore_cancelled((int) $record[\'id\'], $status, $restore_refusal, $restore_found)', $writer, 'a restore through the restore');
	pg_assert_contains('pg_order_restore_sentences((int) $record[\'id\'], $restore_found, true)', $writer, 'and its sentences');
	pg_assert_contains('$say($restored_said[\'text\'], $restored_said[\'names\'])', $writer, 'each with the records it names');

	preg_match_all('/UPDATE\s+orders\s+SET[^"]*\bstatus\s*=[^;]*;/', $writer, $writes);

	pg_assert_same(1, count($writes[0]), 'one status write of its own');
	pg_assert_contains("AND status = '\" . e(\$record['status']) . \"'", isset($writes[0][0]) ? $writes[0][0] : '', 'guarded by the status it was read with');
}

// A user's new e-mail address is refused when it is another account's
// address or its username: either signs in, so one identifier would match two
// accounts (the namespace pg_user_write_problem() keeps on the panel).
function test_workspace_changes_user_email_checked_against_usernames()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_change_check(');
	$check = substr($source, $start, strpos($source, "\nfunction ", $start + 1) - $start);
	$user = substr($check, strpos($check, "case 'user':"), strpos($check, "case 'form':") - strpos($check, "case 'user':"));

	pg_assert_contains("pg_email_address_sql('user_email', \$values['email'])", $user, 'another account\'s address');
	pg_assert_contains("pg_email_address_sql('user_username', \$values['email'])", $user, 'and another account\'s username');
	pg_assert_contains("user_id <> '\" . (int) \$record['id'] . \"'", $user, 'the account itself excluded');
}

// An applied proposal's decision is read by every member of the channel, also
// those without the contacts right: a contact is named by its tag (or, once
// deleted, its number) and none of its values is posted (#10778).
function test_workspace_changes_decision_names_a_contact_without_its_values()
{
	$fields = array(
		array('name' => 'first_name', 'from' => 'Ada', 'to' => 'Augusta'),
		array('name' => 'email', 'from' => 'old@example.com', 'to' => 'new@example.com'),
	);
	$values = array('first_name' => 'Augusta', 'email' => 'new@example.com');
	$types = array('contact' => array('label' => 'Contact', 'tag' => 'contact', 'fields' => pg_test_ws_change_types()['contact']['fields']));
	$record = array('id' => 5, 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email_address' => 'old@example.com');

	foreach (array('create', 'update') as $action) {
		$decision = ws_change_decision_text($types, 'contact', $action, $fields, $values, $record, 5, array('ok' => true, 'id' => 5));

		pg_assert_contains('<#contact:5>', $decision['body'], $action . ': the contact is tagged');
		pg_assert_same(array(), $decision['lines'], $action . ': no value lines');

		foreach (array('old@example.com', 'new@example.com', 'Augusta', 'Ada') as $value) {
			pg_assert_false(strpos($decision['body'], $value) !== false, $action . ': ' . $value . ' is not posted');
		}
	}

	foreach (array(false, true) as $binned) {
		$decision = ws_change_decision_text($types, 'contact', 'delete', $fields, array(), $record, 5, array('ok' => true, 'binned' => $binned));

		pg_assert_contains('#5', $decision['body'], 'delete: the contact is named by its number');
		pg_assert_same(array(), $decision['lines'], 'delete: no value lines');

		foreach (array('old@example.com', 'Ada', 'Lovelace', 'It held') as $value) {
			pg_assert_false(strpos($decision['body'], $value) !== false, 'delete: ' . $value . ' is not posted');
		}
	}
}

// A contact and a current account leave their values out; the rest keep their value
// lines, and a quote turned into an invoice still tags the draft.
function test_workspace_changes_decision_keeps_the_lines_of_other_kinds()
{
	foreach (array_keys(pg_test_ws_change_types()) as $kind) {
		pg_assert_same(in_array($kind, array('contact', 'erp_account'), true), ws_change_decision_private($kind), $kind);
	}

	$decision = ws_change_decision_text(pg_test_ws_change_types(), 'erp_quote', 'invoice', array(), array(), array(), 7, array('ok' => true, 'invoice_id' => 9));

	pg_assert_same(array('<#invoice:9>'), $decision['lines'], 'the invoice draft is tagged');
	pg_assert_contains('<#invoice:9>', $decision['body'], 'and posted');
}

// A bundle's stock is a cache of its components' (includes/fn/bundles.php):
// the Workspace's Stock change refuses it, as the API's inventory route and
// the panel's quick stock cells do; a plain product is not refused.
function test_workspace_changes_stock_refuses_a_bundle()
{
	pg_assert_same(
		lang('This product is a bundle: its stock follows the products in it. Change their stock instead.'),
		ws_change_check(array('id' => 1, 'role' => 0), 'stock', 'update', array('id' => 7, 'recycled' => '0', 'bundle' => '1'), array('quantity' => 5)),
		'a bundle');
	pg_assert_same('', ws_change_check(array('id' => 1, 'role' => 0), 'stock', 'update', array('id' => 7, 'recycled' => '0', 'bundle' => '0'), array('quantity' => 5)), 'a plain product');
	pg_assert_same('', ws_change_check(array('id' => 1, 'role' => 0), 'product', 'update', array('id' => 7, 'recycled' => '0', 'bundle' => '1'), array('notes' => 'x')), 'the product change of a bundle');
}

// A record is named whole when its name holds a "<", as Orders names a
// product (pg_product_title_text()); a text editor's markup goes from a
// product's name alone, every other name is typed as plain text.
function test_workspace_changes_name_keeps_a_less_than_sign()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

	$product = array('names' => array('short_description', 'name'));
	$contact = array('names' => array('first_name', 'last_name', 'company', 'email_address'));

	pg_assert_same('Cable <5 m, red', ws_change_record_name('product', array('short_description' => ' Cable <5 m, red ', 'name' => 'CBL-5'), $product), 'a measure');
	pg_assert_same('Size <M> & <L>', ws_change_record_name('product', array('short_description' => 'Size <M> & <L>'), $product), 'sizes');
	pg_assert_same('Mocha & Chair', ws_change_record_name('product', array('short_description' => '<p class="x">Mocha & <b>Chair</b></p>'), $product), 'markup goes');
	pg_assert_same('CBL-5', ws_change_record_name('product', array('short_description' => '<p><br></p>', 'name' => 'CBL-5'), $product), 'markup alone is no name');
	pg_assert_same('Ada <3 Lovelace', ws_change_record_name('contact', array('first_name' => 'Ada <3', 'last_name' => 'Lovelace', 'company' => 'Engine'), $contact), 'a contact by both names');
	pg_assert_same('Size <b>', ws_change_record_name('product_attribute', array('name' => ' Size <b> '), array('names' => array('name'))), 'a plain name that reads as markup');
	pg_assert_same('SKU <b>', ws_change_record_name('product', array('short_description' => '', 'name' => 'SKU <b>'), $product), 'a product\'s code');
	pg_assert_same(120, mb_strlen(ws_change_record_name('product', array('short_description' => '<' . str_repeat('ş', 200)), $product)), 'still cut at 120 characters');
}

// A name is posted in a decision, where "<@user:5>" would mention a person
// and "<#task:3>" stand for a record: a name never carries such a tag.
function test_workspace_changes_name_carries_no_message_tag()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

	pg_assert_same('Cable', ws_change_name_text('Cable <@user:5>'), 'a mention');
	pg_assert_same('Cable red', ws_change_name_text('Cable <#task:3>red'), 'a record');
	pg_assert_same('Cable', ws_change_name_text('Cable <@us<#task:3>er:5>'), 'a tag closed by taking out another');
	pg_assert_same('Cable', ws_change_name_text('Cable <@us<b>er:5>', 'short_description'), 'a tag closed by taking out markup');
	pg_assert_same('Cable <#5 wire>', ws_change_name_text('Cable <#5 wire>'), 'a number sign alone is part of the name');
}

// The value of a field that names the record is shown whole on the card and
// in the decision too, and so is a plain text; a rich one shows its words.
function test_workspace_changes_show_keeps_a_name_whole()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

	pg_assert_contains('ws_change_name_value(', pg_test_function_source('ws_change_show'), 'a field that names the record is read as a name');
	pg_assert_same(0, substr_count(pg_test_function_source('ws_change_record_name'), 'strip_tags('), 'the name is never stripped');

	pg_assert_same('Kablo <5 m', ws_change_show('calendar_event', 'name', 'Kablo <5 m'), 'an event by its name');
	pg_assert_same('Soft wire', ws_change_show('product', 'full_description', '<p>Soft <em>wire</em></p>'), 'a description');
	pg_assert_same('5 < 7, size <M> & <script>x</script>', ws_change_show('calendar_event', 'short_description', '5 < 7, size <M> & <script>x</script>'), 'a plain text is shown as it is stored');
	pg_assert_same('Ask', ws_change_show('calendar_event', 'short_description', 'Ask <@user:5>'), 'but mentions nobody in a decision');
	pg_assert_same(lang('(empty)'), ws_change_show('calendar_event', 'name', ''), 'no name');
	pg_assert_same('Size <M>', ws_change_show('calendar_event', 'name', 'Size <M>'), 'a size');
	pg_assert_same('Size <b>', ws_change_show('calendar_event', 'name', 'Size <b>'), 'a name that reads as markup');

	$kind = array('names' => array('name', 'short_description'), 'plain' => array('label'));

	pg_assert_same('Size <M>', ws_change_name_value($kind, array('text', 255, 'Label', 'label'), " Size \n <M> "), 'a label the kind lists as plain');
	pg_assert_same('Size', ws_change_name_value($kind, array('text', 255, 'Label', 'label'), 'Size <@user:5>'), 'it mentions nobody');
	pg_assert_same('A &amp; B', ws_change_name_value($kind, array('text', 100, 'Name', 'name'), 'A &amp; B'), 'a plain text is not decoded');
	pg_assert_same('Mocha & Chair', ws_change_name_value($kind, array('long', 100, 'Name', 'short_description'), '<b>Mocha</b> &amp; Chair'), 'a text editor\'s name is');
	pg_assert_same(null, ws_change_name_value($kind, array('long', 2000, 'Notes', 'notes'), 'Size <M>'), 'any other field');
	pg_assert_same(null, ws_change_name_value($kind, array('text', 100, 'Remark', ''), 'Size <M>'), 'a field without a column');
}

// The decision's value lines and a deletion's card hold the name whole; the
// difference drawer lays it out the same way.
function test_workspace_changes_decision_holds_a_plain_name_whole()
{
	$types = array('product_attribute' => array(
		'label' => 'Product attribute', 'tag' => '', 'names' => array('name'), 'plain' => array('label'),
		'fields' => array('name' => array('text', 100, 'Name', 'name'), 'label' => array('text', 255, 'Label', 'label')),
	));
	$record = array('id' => 3, 'name' => 'Size <b>', 'label' => 'Size <M>');

	$body = ws_change_decision_text($types, 'product_attribute', 'delete', array(), array(), $record, 3, array('ok' => true))['body'];
	pg_assert_contains('“Size <b>” (Product attribute #3)', $body, 'a deletion');

	$body = ws_change_decision_text($types, 'product_attribute', 'update', array(), array('label' => 'x'), $record, 3, array('ok' => true))['body'];
	pg_assert_contains('“Size <b>” (Product attribute)', $body, 'a change');

	pg_assert_same('Size <M>', ws_assist_diff_text('calendar_event', 'name', ws_change_field(ws_change_types()['calendar_event'], 'name'), 'Size <M>'), 'the difference drawer');
	pg_assert_same('', ws_assist_diff_text('calendar_event', 'name', ws_change_field(ws_change_types()['calendar_event'], 'name'), ''), 'an empty side stays empty');
	pg_assert_contains("'plain'    => array('label'),", pg_test_function_source('ws_ai_store_kinds'), 'an attribute\'s Label is one');
}

// A message has no tag for a calendar: a new event's decision, its card in
// the palette and the record drawer's line name it.
function test_workspace_changes_calendar_is_named()
{
	pg_assert_contains("if (\$field[1] === 'calendar') {\n        return ws_change_calendar_names(\$ids);", pg_test_function_source('ws_change_ids_tokens'), 'the decision');
	pg_assert_contains('return ws_change_calendar_names($value);', pg_test_function_source('ws_change_show'), 'and the card');
	pg_assert_contains("!empty(\$types[(string) \$field[1]]['tag'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php'), 'chips only for a kind with a tag');

	// Every other kind an ids field names has a tag of its own.
	foreach (ws_change_types() as $type => $kind) {
		foreach (array('fields', 'create', 'members') as $part) {
			foreach ((array) ($kind[$part] ?? array()) as $name => $field) {
				if (($field[0] === 'ids') && !in_array($field[1], array('person', 'label', 'contact_group', 'calendar'), true)) {
					pg_assert_true((string) (ws_change_types()[$field[1]]['tag'] ?? '') !== '', $type . '.' . $name);
				}
			}
		}
	}
}

// A role that takes the person out of the team passes on the channels they
// own, as Edit User's save does (pg_user_update()); a new address does not
// ask.
function test_workspace_changes_role_passes_the_channels_on()
{
	$source = pg_test_function_source('ws_change_write_user');
	$before = strpos($source, '$was_in_team = pg_user_ws_in_team(');
	$write = strpos($source, 'UPDATE user SET user_role');
	$left = strpos($source, 'if ($was_in_team && !pg_user_ws_in_team(');
	$pass = strpos($source, "ws_channels_user_left_team((int) \$record['id'], (int) \$viewer['id'])");

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');", $source, 'the rule is the account save\'s');
	pg_assert_true(($before !== false) && ($before < $write), 'the team is asked before the write');
	pg_assert_true(($left !== false) && ($left > $write), 'and after it');
	pg_assert_true(($pass !== false) && ($pass > $left) && ($pass < strpos($source, "'email', \$values")), 'then the channels pass on, for a role alone');
}

// A member raised to the panel starts with the notifications kept so far
// read, as after Edit User's save.
function test_workspace_changes_role_reads_the_old_notifications()
{
	$source = pg_test_function_source('ws_change_write_user');
	$before = strpos($source, '$was_in_panel = pg_panel_entry_open(');
	$write = strpos($source, 'UPDATE user SET user_role');
	$seed = strpos($source, "pg_notification_seed_user((int) \$record['id'])");

	pg_assert_true(($before !== false) && ($before < $write), 'asked before the write');
	pg_assert_true(($seed !== false) && ($seed > $write) && ($seed < strpos($source, "'email', \$values")), 'and written after it, for a role alone');
	pg_assert_contains('if (!$was_in_panel && pg_panel_entry_open(', $source, 'only for who was not in the panel');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');", $source);
}
