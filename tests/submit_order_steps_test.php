<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The steps submit_order() shares with other doors: the contact a checkout
 * takes and writes (includes/fn/checkout_contact.php), row by row, and the
 * checks before the payment (includes/fn/order_checks.php), in their order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

function _submit_steps_run($signed_in)
{
	static $runs = array();

	if (!isset($runs[(int) $signed_in])) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/submit_order_steps_run.php') . ' ' . (int) $signed_in . ' 2>&1', $lines);
		$runs[(int) $signed_in] = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($runs[(int) $signed_in]), implode("\n", $lines));
	}

	return (array) $runs[(int) $signed_in];
}

function test_submit_steps_a_guest_order_takes_and_fills_its_contact()
{
	$checkouts = _submit_steps_run(false)['checkouts'];
	$filled = array('Ann', "O'Neil", 'Austin', '555', '', '', 'ann@example.com', '1', '');

	foreach ($checkouts as $door => $cases) {
		$whole = ($door === 'express') ? '1' : '0';

		// No contact known, one that belongs to an account and one that is gone.
		foreach (array('new', "an account's", 'gone') as $case) {
			pg_assert_same(array(3, true, $filled), array($cases[$case]['contact'], $cases[$case]['made'], $cases[$case]['row']), $door . ', ' . $case);
			pg_assert_same(array('', '3', $whole), $cases[$case]['order'], $door . ', ' . $case . ': the order');
		}

		// The order's own contact is filled again; a fax and a tax number the form did not ask for stay.
		pg_assert_same(array(1, false, array('Ann', "O'Neil", 'Austin', '555', '11', 'T1', 'ann@example.com', '1', '')),
			array($cases["the order's"]['contact'], $cases["the order's"]['made'], $cases["the order's"]['row']), $door);
		pg_assert_same(array('joins 1 to 21', 'tax number of 7', 'opt-out kept', 'mail from gil@example.com to ann@example.com', 'update 1 Ann', 'consent 1 '), $cases["the order's"]['steps'], $door);
	}

	// The submit traces the empty row and then what filled it; the express
	// order traces the filled one itself.
	pg_assert_same(array('create 3 ', 'joins 3 to 21', 'tax number of 7', 'mail from  to ann@example.com', 'update 3 Ann', 'consent 3 true'), $checkouts['submit']['new']['steps']);
	pg_assert_same(array('joins 3 to 21', 'tax number of 7', 'mail from  to ann@example.com', 'consent 3 true'), $checkouts['express']['new']['steps']);
}

// The first submit that fills a new contact announces it, once.
function test_submit_steps_a_new_contact_is_announced_once()
{
	$announced = _submit_steps_run(false)['announced'];
	$line = array('announces 3 ann@example.com');
	pg_assert_same(array($line, array()), $announced['whole']);
	pg_assert_same(array(array(), $line, array()), $announced['refused first']);

	foreach (array('submit_order.php', 'express_order.php', 'billing_information.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strpos($source, 'pg_checkout_contact_announce(');
		pg_assert_true(($at !== false) && ($at > strpos($source, 'pg_checkout_contact_write(')), $file . ': once it is filled in');
		pg_assert_same(0, substr_count($source, 'pg_announce_contact_created('), $file);
	}
}

function test_submit_steps_a_signed_in_buyer_keeps_the_own_contact()
{
	foreach (_submit_steps_run(true)['checkouts'] as $door => $cases) {
		$whole = ($door === 'express') ? '1' : '0';
		pg_assert_same(array('Ann', "O'Neil", 'Austin', '555', '99', 'N9', 'ann@example.com', '1', '5'), $cases['own, box ticked']['row'], $door);
		pg_assert_same(array('5', '2', $whole), $cases['own, box ticked']['order'], $door);

		// Without the box the card stays, but for what an empty one takes.
		pg_assert_same(array('Own', '', '', '', '22', 'T2', 'own@example.com', '1', ''), $cases['own, not updated']['row'], $door);
		pg_assert_same(array('joins 2 to 21', 'tax number of 7', 'fills tax N9 traced', 'fills phone 555 traced', 'answers alone traced'), $cases['own, not updated']['steps'], $door);

		// A card that names nobody takes the block when the form had no box to
		// ask it, also one an earlier, refused submit made; it keeps a phone
		// and a tax number it has.
		$filled = array('Ann', "O'Neil", 'Austin', '555', '', '', 'ann@example.com', '1', '6');
		pg_assert_same($filled, $cases['none yet']['row'], $door);
		pg_assert_true(in_array('fills tax N9' . (($door === 'submit') ? ' traced' : ''), $cases['none yet']['steps'], true), $door . ': the tax number by its own rule');
		pg_assert_same(array('Ann', "O'Neil", 'Austin', '111', '', 'T3', 'ann@example.com', '0', '6'), $cases['made by a refused one']['row'], $door);

		// Billing data that is refused is not taken: the corrected one still can be.
		pg_assert_same(array('', '', ''), array_slice($cases['none yet, refused']['row'], 0, 3), $door);

		// An unticked box is the buyer's answer, and a card that names somebody is somebody's.
		pg_assert_same(array('', '', ''), array_slice($cases['none yet, unticked']['row'], 0, 3), $door);
		pg_assert_same('own@example.com', $cases['own, not drawn']['row'][6], $door);
		pg_assert_same('', $cases['own, company alone']['row'][6], $door);

		// An account without a contact is tied to the new one.
		pg_assert_same(array(3, true, 3, array('6', '3', $whole)), array($cases['none yet']['contact'], $cases['none yet']['made'], $cases['none yet']['user'], $cases['none yet']['order']), $door);
	}
}

function test_submit_steps_the_lines_are_checked_in_their_order()
{
	$lines = _submit_steps_run(false)['lines'];
	$order = array('base currency', 'tax rule', 'quantity', 'gift card limit', 'stock', 'places', 'pieces', 'answers gone', 'answers missing', 'free lines');

	pg_assert_same(array('steps' => $order, 'errors' => array(), 'notices' => 0), $lines['fine']);
	pg_assert_same(array('steps' => array('gift card limit', 'free lines'), 'errors' => array(), 'notices' => 0), $lines['returned'], 'back from a payment no line changes');

	// The line of a product that is off goes first; the one after it brings what it requires.
	$with = $order;
	array_splice($with, 9, 0, array('adds 30'));
	array_unshift($with, 'removes 1');
	pg_assert_same(array('steps' => $with, 'errors' => array(), 'notices' => 2), $lines['off']);
	pg_assert_same(array('steps' => $with, 'errors' => array('required_product'), 'notices' => 1), $lines['not sold']);

	// A free line that is collected is left; the next one is told.
	pg_assert_same(array('steps' => $order, 'errors' => array('', 'quantity[4]', 'f', 'free_order_item_error'), 'notices' => 3), $lines['told']);
}

function test_submit_steps_the_minimum_the_offers_and_the_stock()
{
	$steps = _submit_steps_run(false)['steps'];
	$expected = array(
		'minimum met' => array(array('ok' => true, 'asked' => 100), array('minimum'), array(), 0),
		'under it'    => array(array('ok' => false, 'message' => 'm', 'minimum' => 5, 'asked' => 100), array('minimum', 'logged'), array('minimum_order'), 0),
		'uses fine'   => array(array('ok', array('over' => array(), 'state' => 'ok')), array('offers', 'customer'), array(), 0),
		'offer gone'  => array(array('changed', array('over' => array(array('sentence' => 's')), 'state' => 'ok')), array('offers', 'customer'), array('customer_quantity_0'), 1),
		'both busy'   => array(array('busy', array('over' => array(), 'state' => 'busy')), array('offers', 'customer'), array('customer_quantity'), 1),
		'held'        => array(array('placed' => true), array('hold'), array(), 0),
		'not held'    => array(array('placed' => false, 'product_id' => 3), array('hold', 'stock', 'priced', 'offers applied', 'logged'), array(), 1),
	);

	foreach ($expected as $case => $answer) {
		pg_assert_same($answer, array_values($steps[$case]), $case);
	}
}

// The submit asks them around its own check of the total and the page's code,
// and no step redirects or reads the request, so a call without a page can ask it.
function test_submit_steps_stand_where_the_submit_needs_them()
{
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$at = 0;

	foreach (array('pg_checkout_contact_take(', 'pg_checkout_contact_write(', 'pg_order_lines_check(', "mark_error('total'", 'pg_order_minimum_check(',
		'eval(prepare_for_eval($pre_save_hook_code));', 'pg_order_uses_check(', "pg_sms_code_verify('cod'", '// if an error or notice exists, then send user back', 'pg_order_stock_hold_check(') as $step) {
		$found = strpos($submit, $step, $at);
		pg_assert_true($found !== false, $step . ' in its place');
		pg_assert_same(1, substr_count($submit, $step), $step . ' once');
		$at = ($found === false) ? $at : $found;
	}

	foreach (array('order_checks', 'checkout_contact') as $module) {
		$code = php_strip_whitespace(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_same(0, preg_match('/\bheader\(|\bgo\(|\$_(GET|POST|REQUEST|COOKIE)\b/', $code), $module);
		pg_assert_same(1, substr_count($code, 'exit'), $module . ': the gate alone');
	}
}

/**
 * The variables submit_order() writes itself until the payment starts, those
 * of its closures left out.
 */
function _submit_steps_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$source = substr($source, 0, (int) strpos($source, '// An order that charges nothing, today or later'));
	$tokens = array_values(array_filter(token_get_all($source), function ($token) { return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true); }));
	$names = array();
	$closure = 0;
	$depth = 0;
	$list = false;

	foreach ($tokens as $at => $token) {
		$text = is_array($token) ? $token[1] : $token;
		$open = ($text === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true));

		if ($open) {
			$depth++;
			$closure = (($closure === 0) && ($depth > 1) && _submit_steps_opens_closure($tokens, $at)) ? $depth : $closure;
		} elseif ($text === '}') {
			$closure = ($closure === $depth) ? 0 : $closure;
			$depth--;
		} elseif ($text === 'list') {
			$list = true;
		} elseif ($list && ($text === ')')) {
			$list = false;
		} elseif (is_array($token) && ($token[0] === T_VARIABLE) && ($closure === 0) && ($text !== '$_SESSION')
			&& ($list || ($tokens[$at + 1] === '=') || (is_array($tokens[$at - 1]) && in_array($tokens[$at - 1][0], array(T_AS, T_DOUBLE_ARROW), true) && ($tokens[$at + 1] !== '[') && _submit_steps_in_foreach($tokens, $at)))) {
			$names[substr($text, 1)] = true;
		}
	}

	return array_keys($names);
}

function _submit_steps_opens_closure($tokens, $at)
{
	while (!in_array($tokens[--$at], array(';', '}', '{'), true)) {
		if (is_array($tokens[$at]) && ($tokens[$at][0] === T_FUNCTION)) {
			return true;
		}
	}

	return false;
}

function _submit_steps_in_foreach($tokens, $at)
{
	while (!in_array($tokens[--$at], array(';', '}', '{'), true)) {
		if (is_array($tokens[$at]) && ($tokens[$at][0] === T_FOREACH)) {
			return true;
		}
	}

	return false;
}

// A page's own pre-save and post-save code runs inside submit_order() and reads
// its variables; one that is gone reads as empty there, without an error. A
// move out of the function hands the name back, or lists it here with the reason.
function test_submit_steps_a_pages_own_code_finds_its_variables()
{
	$kept = array(
		'type_value', 'page_id', 'payment_blik_code', 'posted_page_id', 'settings_page_id', 'liveform', 'ghost', 'payment_return_method', 'go_to_step',
		'ask_shipping_again', 'shipping_changes', 'incomplete_recipient_id', 'billing_complete', 'billing_block', 'user_id', 'contact_id', 'contact_made_here',
		'return_customer', 'gift_card_balance', 'credit_balance', 'applied_gift_cards', 'gift_card_plural_suffix', 'key', 'card_rate',
		'applied_gift_card', 'gift_card', 'balance', 'error_message', 'custom_field_1_label', 'custom_field_1_required', 'custom_field_2_label',
		'custom_field_2_required', 'form', 'opt_in', 'tax_exempt', 'vat_id_shown', 'vat_notices', 'address_verified', 'opt_in_written', 'billing_salutation',
		'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
		'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'custom_field_1', 'custom_field_2',
		'po_number', 'offline_payment_allowed', 'reference_code', 'order_affiliate_code', 'special_offer_code', 'vat_notice', 'include_tax', 'products',
		'nonrecurring_products', 'recurring_products', 'recurring_transaction', 'total_at', 'total_day', 'product', 'subtotal', 'tax', 'transaction_id', 'authorization_code',
		'payment_status', 'payment_installment', 'installment_charge', 'commission', 'charged_lines', 'money_step', 'donation_items', 'quantity',
		'total_price', 'total_tax', 'discount', 'original_tax', 'shipping_costs', 'shipping', 'settled', 'ship_to_id', 'ship_to_cost', 'total',
		'gift_card_discount', 'total_without_surcharge', 'surcharge', 'nonrecurring_transaction', 'express_refusal', 'terms_page_name',
		'offline_payment_always_allowed', 'auto_registration', 'pre_save_hook_code', 'post_save_hook_code', 'order_receipt_email',
		'order_receipt_email_subject', 'order_receipt_email_format', 'order_receipt_email_header', 'order_receipt_email_footer',
		'order_receipt_email_page_id', 'next_page_id', 'erp_on_account_requested', 'erp_on_account', 'payment_hosted_card_driver', 'message', 'known_payment_methods',
		'posted_payment_method', 'matched_payment_method', 'known_payment_method', 'allowed_payment_methods', 'erp_on_account_refusal', 'later_start_driver',
		'expiration_single', 'card_number', 'card_number_prefix4', 'card_number_prefix6', 'card_number_prefix2', 'card_number_length', 'card_type',
		'valid_credit_card', 'checksum', 'location', 'digit', 'expiration_month', 'expiration_year', 'current_year', 'current_month', 'legal_type',
		'legal_label', 'payment_returned', '_pg_inst_chosen', '_pg_inst_method', '_pg_skip_total_check', 'old_total', 'minimum_order', 'offer_use',
		'customer_quantity', 'stock_hold', 'stock_hold_order_id', 'sms_code_posted', 'sms_code_kept', 'sms_code_refusal',
	);
	// Not kept, with the reason. All but the last three stand in
	// order_checks.php and checkout_contact.php now.
	$not_kept = array(
		'product_description' => 'the words of a notice, already on the form',
		'tax_rule_notice'     => 'a loop over notices, already on the form',
		'over_line_id'        => 'a loop over errors, already on the form',
		'over_line_error'     => 'a loop over errors, already on the form',
		'form_field_name'     => 'a loop over errors, already on the form',
		'form_field_error'    => 'a loop over errors, already on the form',
		'index'               => 'a loop over $customer_quantity, which is kept',
		'over'                => 'a loop over $customer_quantity, which is kept',
		'lines_in_order'      => 'the line ids before a required product was added',
		'required_product'    => 'the name of the last required product added',
		'free_line'           => 'a loop over the free lines, the first of them on the form',
		'sql_fax'             => 'a piece of the contact\'s UPDATE',
		'sql_tax'             => 'a piece of the contact\'s UPDATE',
		'sql_opt_in'          => 'a piece of the contact\'s UPDATE; $opt_in_written is kept',
		'contact_old_email'   => 'the contact\'s address before the UPDATE, for its waiting mail',
		'audit_before'        => 'the contact before the UPDATE, for the audit trail',
		'query'               => 'whichever query ran last',
		'result'              => 'whichever query ran last',
		'row'                 => 'whichever query ran last',
	);
	$still_written = array('query', 'result', 'row');
	$names = _submit_steps_names();

	pg_assert_same(19, count($not_kept), 'the list is closed');
	pg_assert_same(array(), array_values(array_diff($kept, $names)), 'a name a page may read is gone');
	pg_assert_same(array(), array_values(array_diff($names, $kept, $still_written)), 'a name in neither list');
	pg_assert_same(array(), array_values(array_diff(array_intersect(array_keys($not_kept), $names), $still_written)), 'back again: list it as kept');
}
