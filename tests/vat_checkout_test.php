<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the EU VAT check at checkout (includes/fn/vat_checkout.php): when
 * the check runs, what each answer writes on the order (tax_exempt, vat_id,
 * vat_checked_at, vat_request_id) and the text the customer is shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * An answer shaped like pg_vat_check()'s.
 */
function _vat_checkout_answer($status, $country = 'DE', $error = '')
{
	return array(
		'id'         => $country . '123456789',
		'country'    => $country,
		'number'     => '123456789',
		'status'     => $status,
		'name'       => '',
		'address'    => '',
		'request_id' => ($status === 'valid') ? 'WAPIAAAAW1234567' : '',
		'checked_at' => 1762200000,
		'error'      => $error,
		'cached'     => false,
	);
}

function test_vat_checkout_applies_only_across_member_states()
{
	pg_assert_true(pg_vat_checkout_applies('DE123456789', 'DE', 'FR'));
	pg_assert_true(pg_vat_checkout_applies(' 123456789 ', 'de', 'fr'));
	pg_assert_true(pg_vat_checkout_applies('EL123456789', 'GR', 'FR'));

	pg_assert_false(pg_vat_checkout_applies('', 'DE', 'FR'), 'no id typed');
	pg_assert_false(pg_vat_checkout_applies('   ', 'DE', 'FR'), 'blank id');
	pg_assert_false(pg_vat_checkout_applies('DE123456789', 'FR', 'FR'), 'same country');
	pg_assert_false(pg_vat_checkout_applies('1234567890', 'TR', 'FR'), 'billing outside the EU');
	pg_assert_false(pg_vat_checkout_applies('DE123456789', 'DE', 'TR'), 'site outside the EU');
	pg_assert_false(pg_vat_checkout_applies('DE123456789', 'DE', ''), 'no site country');
	pg_assert_false(pg_vat_checkout_applies('GB123456789', 'GB', 'FR'), 'GB is no member');
}

function test_vat_checkout_outcome_valid_sets_the_flag_and_the_proof()
{
	$check = _vat_checkout_answer('valid');
	$outcome = pg_vat_checkout_outcome($check, pg_vat_exempt_decision($check, 'DE', 'FR'));

	pg_assert_same(1, $outcome['tax_exempt']);
	pg_assert_same(array('vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => 'WAPIAAAAW1234567'), $outcome['fields']);
	pg_assert_same('', $outcome['error']);
	pg_assert_same('VAT id verified: the order is invoiced without VAT under the reverse charge, except goods delivered in the country of the seller, which are charged VAT.', $outcome['notice']);
}

function test_vat_checkout_outcome_unavailable_charges_vat_with_a_note()
{
	$check = _vat_checkout_answer('unavailable', 'DE', 'MS_UNAVAILABLE');
	$outcome = pg_vat_checkout_outcome($check, pg_vat_exempt_decision($check, 'DE', 'FR'));

	pg_assert_same(null, $outcome['tax_exempt'], 'the box stays as posted');
	pg_assert_same(pg_vat_order_fields_empty(), $outcome['fields']);
	pg_assert_same('', $outcome['error'], 'the order goes on');
	pg_assert_same('The EU VAT service (VIES) could not confirm the VAT id right now, so VAT is charged on this order.', $outcome['notice']);
}

function test_vat_checkout_outcome_refusals_stop_the_form()
{
	$cases = array(
		'invalid'       => array(_vat_checkout_answer('invalid'), 'DE', 'The EU VAT service (VIES) does not know this VAT id. Correct it, or clear the box to order with VAT.'),
		'malformed'     => array(_vat_checkout_answer('malformed', 'DE', 'format'), 'DE', 'This is not a valid VAT id for the billing country. Correct it, or clear the box to order with VAT.'),
		'other_country' => array(_vat_checkout_answer('valid', 'AT'), 'DE', 'The VAT id belongs to a member state other than the billing country.'),
	);

	foreach ($cases as $label => $case) {
		$outcome = pg_vat_checkout_outcome($case[0], pg_vat_exempt_decision($case[0], $case[1], 'FR'));
		pg_assert_same(null, $outcome['tax_exempt'], $label);
		pg_assert_same(pg_vat_order_fields_empty(), $outcome['fields'], $label);
		pg_assert_same($case[2], $outcome['error'], $label);
		pg_assert_same('', $outcome['notice'], $label);
	}
}

function test_vat_checkout_outcome_without_a_check_clears_the_proof()
{
	foreach (array('no_check', 'not_eu', 'same_country') as $reason) {
		$outcome = pg_vat_checkout_outcome(array(), array('exempt' => false, 'reason' => $reason));
		pg_assert_same(null, $outcome['tax_exempt'], $reason);
		pg_assert_same(pg_vat_order_fields_empty(), $outcome['fields'], $reason);
		pg_assert_same('', $outcome['error'], $reason);
		pg_assert_same('', $outcome['notice'], $reason);
	}
}

function test_vat_order_fields_fit_the_columns()
{
	pg_assert_same(array('vat_id' => '', 'vat_checked_at' => 0, 'vat_request_id' => ''), pg_vat_order_fields_empty());

	$check = _vat_checkout_answer('valid');
	$check['id'] = str_repeat('A', 30);
	$check['request_id'] = str_repeat('B', 40);
	$outcome = pg_vat_checkout_outcome($check, array('exempt' => true, 'reason' => 'exempt'));

	pg_assert_same(20, strlen($outcome['fields']['vat_id']), 'orders.vat_id is VARCHAR(20)');
	pg_assert_same(32, strlen($outcome['fields']['vat_request_id']), 'orders.vat_request_id is VARCHAR(32)');
}

function test_vat_checkout_tax_number_width()
{
	pg_assert_same(11, pg_vat_tax_number_width('TR'));
	pg_assert_same(20, pg_vat_tax_number_width('FR'));
	pg_assert_same(20, pg_vat_tax_number_width(''));
}

function test_vat_order_note_names_the_id_the_time_and_the_consultation_number()
{
	pg_assert_same('', pg_vat_order_note(array()), 'no id, no note');
	pg_assert_same('', pg_vat_order_note(array('vat_id' => ' ', 'vat_checked_at' => 1762200000)), 'a blank id is no id');

	$note = pg_vat_order_note(array('vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => 'WAPIAAAAW1234567'));

	pg_assert_true(strpos($note, 'DE123456789') !== false, 'the id');
	pg_assert_true(strpos($note, date('Y-m-d H:i', 1762200000)) !== false, 'the time of the check');
	pg_assert_true(strpos($note, 'WAPIAAAAW1234567') !== false, 'the consultation number');

	$bare = pg_vat_order_note(array('vat_id' => 'DE123456789', 'vat_checked_at' => 0, 'vat_request_id' => ''));

	pg_assert_true(strpos($bare, 'DE123456789') !== false, 'the id without a time');
	pg_assert_true(strpos($bare, date('Y-m-d', 0)) === false, 'no epoch date for a missing time');
}

function test_vat_tax_number_attrs_fit_keeps_a_turkish_box_and_widens_others()
{
	$attrs = array(
		array('name' => 'inputmode', 'value' => 'numeric'),
		array('name' => 'maxlength', 'value' => '11'),
		array('name' => 'pattern', 'value' => '[0-9]{10,11}'),
		array('name' => 'autocomplete', 'value' => 'off'),
	);

	pg_assert_same($attrs, pg_vat_tax_number_attrs_fit($attrs, 'TR'), 'a Turkish store keeps the digits box');
	pg_assert_same('', pg_vat_tax_number_hint('TR'), 'and its hint');

	pg_assert_same(array(
		array('name' => 'inputmode', 'value' => 'text'),
		array('name' => 'maxlength', 'value' => '20'),
		array('name' => 'autocomplete', 'value' => 'off'),
	), pg_vat_tax_number_attrs_fit($attrs, 'DE'), 'elsewhere: no pattern, the column width, text input');
	pg_assert_true(pg_vat_tax_number_hint('DE') !== '', 'elsewhere: the VAT id hint');
}

function test_vat_express_order_tax_number_box_fitted_in_a_designed_tree()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'col-12'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
				array('name' => 'maxlength', 'value' => '11'),
				array('name' => 'pattern', 'value' => '[0-9]{10,11}'),
			), '_bindings' => array('eo_field' => 'tax_number')), 'children' => array()),
			array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'form-text', 'text' => '11 digits for a person, 10 for a company.'), 'children' => array()),
		)),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'text' => '11 digits for a person, 10 for a company.'), 'children' => array()),
	));

	$turkish = $tree;
	_eo_fit_tax_number_field($turkish, 'TR');
	pg_assert_same($tree, $turkish, 'a Turkish store leaves the tree as designed');

	_eo_fit_tax_number_field($tree, 'FR');
	$box = $tree['children'][0]['children'][0]['props']['_attrs'];
	pg_assert_same(array(array('name' => 'maxlength', 'value' => '20')), $box, 'the pattern goes, the box widens');
	pg_assert_same(pg_vat_tax_number_hint('FR'), $tree['children'][0]['children'][1]['props']['text'], 'the hint beside the box changes');
	pg_assert_same('11 digits for a person, 10 for a company.', $tree['children'][1]['props']['text'], 'a text away from the box stays');
}

function test_tax_exempt_box_counts_only_where_the_store_offers_it()
{
	// The box is offered with tax on and exemption on; a posted value
	// counts only then, so a hand-made post cannot drop the tax.
	pg_assert_same(1, pg_tax_exempt_box('1', true, true));
	pg_assert_same(1, pg_tax_exempt_box(1, true, true));
	pg_assert_same(0, pg_tax_exempt_box('', true, true));
	pg_assert_same(0, pg_tax_exempt_box(null, true, true));
	pg_assert_same(0, pg_tax_exempt_box('1', true, false));
	pg_assert_same(0, pg_tax_exempt_box('1', false, true));
	pg_assert_same(0, pg_tax_exempt_box('1', false, false));
}

function test_vat_tax_exempt_box_start_leaves_a_vies_reverse_charge_unticked()
{
	pg_assert_same('1', pg_tax_exempt_box_start(array('tax_exempt' => '1', 'vat_id' => '')), 'the customer ticked the box');
	pg_assert_same('1', pg_tax_exempt_box_start(array('tax_exempt' => 1)), 'a site without the VAT columns');
	pg_assert_same('', pg_tax_exempt_box_start(array('tax_exempt' => '0', 'vat_id' => '')), 'not exempt');
	pg_assert_same('', pg_tax_exempt_box_start(array()), 'no order');
	pg_assert_same('', pg_tax_exempt_box_start(null), 'no row');
	// The flag came from a VAT id VIES confirmed: a box drawn ticked from it
	// would keep the order untaxed after the country or the id changes.
	pg_assert_same('', pg_tax_exempt_box_start(array('tax_exempt' => '1', 'vat_id' => 'DE123456789')), 'the reverse charge is not the box');
}

function test_vat_order_note_only_on_an_order_without_vat()
{
	$order = array('vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => '');

	pg_assert_true(pg_vat_order_note($order + array('tax_exempt' => '1')) !== '', 'a reverse-charge order');
	pg_assert_same('', pg_vat_order_note($order + array('tax_exempt' => '0')), 'an order charged VAT is no reverse charge');
}

function test_vat_customer_billing_shows_the_reverse_charge_whatever_the_exempt_setting()
{
	$vies = array('tax_exempt' => '1', 'vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => '');

	foreach (array(true, false) as $offered) {
		$billing = pg_vat_customer_billing($vies, $offered);
		pg_assert_true($billing['tax_exempt'], 'a VIES reverse charge is tax-exempt, box offered: ' . var_export($offered, true));
		pg_assert_same(pg_vat_order_note($vies), $billing['note'], 'the order note is shown, box offered: ' . var_export($offered, true));
		pg_assert_true($billing['note'] !== '', 'the note is not empty');
	}

	$ticked = array('tax_exempt' => '1');
	pg_assert_same(array('tax_exempt' => true, 'note' => ''), pg_vat_customer_billing($ticked, true), 'a ticked box the store offers');
	pg_assert_same(array('tax_exempt' => false, 'note' => ''), pg_vat_customer_billing($ticked, false), 'a box the store does not offer shows no line');

	$charged = array('tax_exempt' => '0', 'vat_id' => 'DE123456789', 'vat_checked_at' => 1762200000, 'vat_request_id' => '');
	pg_assert_same(array('tax_exempt' => false, 'note' => ''), pg_vat_customer_billing($charged, false), 'an id kept on an order charged VAT is no reverse charge');
	pg_assert_same(array('tax_exempt' => false, 'note' => ''), pg_vat_customer_billing(array('tax_exempt' => '0'), true), 'an ordinary order');
}

/**
 * A line as update_order_item_taxes() gathers it: 10.00 at 19 %.
 */
function _vat_rc_line($ship_to_id, $country, $amount = 1000, $rate = 19.0)
{
	return array('amount' => $amount, 'rate' => $rate, 'country' => $country, 'ship_to_id' => $ship_to_id, 'alone' => false);
}

function test_vat_order_tax_mode_tells_the_box_from_the_reverse_charge()
{
	pg_assert_same('taxed', pg_vat_order_tax_mode('0', ''), 'an ordinary order');
	pg_assert_same('taxed', pg_vat_order_tax_mode('', 'DE123456789'), 'an id kept on an order charged VAT');
	pg_assert_same('exempt', pg_vat_order_tax_mode('1', ''), 'the ticked tax-exempt box');
	pg_assert_same('exempt', pg_vat_order_tax_mode(1, ' '), 'a blank id is no id');
	pg_assert_same('reverse_charge', pg_vat_order_tax_mode('1', 'FR12345678901'), 'a VAT id VIES confirmed');
}

function test_vat_reverse_charge_every_line_to_the_shops_country_is_taxed()
{
	// Billing in France with a confirmed FR id, the shop in Germany, every
	// line delivered in Germany: a domestic sale, VAT due as without an id.
	$lines = array(
		11 => _vat_rc_line(5, 'DE'),
		12 => _vat_rc_line(5, 'de', 2550),
	);
	$taxed = pg_vat_reverse_charge_lines($lines, 'reverse_charge', 'DE');

	pg_assert_same($lines[11]['rate'], $taxed[11]['rate'], 'the rate is kept');
	pg_assert_same('DE', $taxed[11]['country'], 'the line stays taxed in Germany');
	pg_assert_same(array(11 => 190, 12 => 485), pg_order_line_taxes($taxed), 'VAT in minor units');
}

function test_vat_reverse_charge_every_line_to_another_member_state_stays_exempt()
{
	$lines = array(
		11 => _vat_rc_line(5, 'FR'),
		12 => _vat_rc_line(6, 'AT'),
	);
	$taxed = pg_vat_reverse_charge_lines($lines, 'reverse_charge', 'DE');

	pg_assert_same(array(11 => 0, 12 => 0), pg_order_line_taxes($taxed), 'no VAT');
	pg_assert_same('', $taxed[11]['country'], 'no member state of taxation');
	pg_assert_same(0.0, (float) $taxed[12]['rate'], 'charged at no rate');
}

function test_vat_reverse_charge_mixed_order_taxes_only_the_domestic_line()
{
	$lines = array(
		11 => _vat_rc_line(5, 'DE', 1999),
		12 => _vat_rc_line(6, 'FR', 1999),
	);
	$taxes = pg_order_line_taxes(pg_vat_reverse_charge_lines($lines, 'reverse_charge', 'DE'));

	pg_assert_same(380, $taxes[11], 'the line delivered in Germany: 19.99 at 19 % is 3.80');
	pg_assert_same(0, $taxes[12], 'the line delivered in France');
}

function test_vat_reverse_charge_line_without_a_recipient_stays_exempt()
{
	// A service or a digital product: the buyer's country decides, as before.
	$lines = array(11 => _vat_rc_line(0, 'FR'));
	$taxed = pg_vat_reverse_charge_lines($lines, 'reverse_charge', 'DE');

	pg_assert_same(array(11 => 0), pg_order_line_taxes($taxed));
	pg_assert_false(pg_vat_line_reverse_charged(0, 'DE', 'DE'), 'no recipient, billed in the shop country: no reverse charge applies anyway');
	pg_assert_true(pg_vat_line_reverse_charged(0, 'FR', 'DE'), 'no recipient, billed abroad');
	pg_assert_false(pg_vat_line_reverse_charged(7, 'DE', 'DE'), 'a recipient in the shop country');
	pg_assert_false(pg_vat_line_reverse_charged(7, 'EL', 'GR'), 'Greece by either code');
	pg_assert_true(pg_vat_line_reverse_charged(7, 'US', 'DE'), 'a recipient outside the EU');
}

function test_vat_reverse_charge_ticked_box_exempts_the_whole_order()
{
	$lines = array(
		11 => _vat_rc_line(5, 'DE'),
		12 => _vat_rc_line(0, 'FR'),
	);
	$taxed = pg_vat_reverse_charge_lines($lines, 'exempt', 'DE');

	pg_assert_same(array(11 => 0, 12 => 0), pg_order_line_taxes($taxed), 'the box exempts every line');
	pg_assert_same('', $taxed[11]['country']);
	pg_assert_same($lines, pg_vat_reverse_charge_lines($lines, 'taxed', 'DE'), 'an ordinary order is left as it is');
}

function test_vat_line_split_reads_the_lines_own_tax()
{
	// With the column: a line taxed in a member state is taxed; '' or NULL
	// (an order placed before the rule) is reverse-charged.
	$stored = array(
		array('ship_to_id' => 5, 'ship_country' => 'DE', 'tax_country' => 'DE'),
		array('ship_to_id' => 6, 'ship_country' => 'FR', 'tax_country' => ''),
		array('ship_to_id' => 5, 'ship_country' => 'DE', 'tax_country' => null),
	);
	pg_assert_same(array('exempt' => 2, 'taxed' => 1), pg_vat_line_split($stored, 'DE', true));

	// Without it the recipient decides.
	$bare = array(
		array('ship_to_id' => 5, 'ship_country' => 'DE'),
		array('ship_to_id' => 0, 'ship_country' => null),
	);
	pg_assert_same(array('exempt' => 1, 'taxed' => 1), pg_vat_line_split($bare, 'DE', false, 'FR'));
}

function test_vat_order_note_follows_the_lines()
{
	$order = array('tax_exempt' => '1', 'vat_id' => 'FR12345678901', 'vat_checked_at' => 1762200000, 'vat_request_id' => '');

	pg_assert_same('', pg_vat_order_note($order + array('vat_lines' => array('exempt' => 0, 'taxed' => 2))), 'every line taxed: no reverse charge note');

	$all = pg_vat_order_note($order + array('vat_lines' => array('exempt' => 2, 'taxed' => 0)));
	$mixed = pg_vat_order_note($order + array('vat_lines' => array('exempt' => 1, 'taxed' => 1)));

	pg_assert_contains('FR12345678901', $all);
	pg_assert_contains('FR12345678901', $mixed);
	pg_assert_true(strlen($mixed) > strlen($all), 'a mixed order says which part is taxed');
	pg_assert_same($all, pg_vat_order_note($order), 'without the lines the note stands as before');

	$billing = pg_vat_customer_billing($order + array('vat_lines' => array('exempt' => 0, 'taxed' => 2)), true);
	pg_assert_same(array('tax_exempt' => false, 'note' => ''), $billing, 'an order whose every line is taxed is not shown tax-exempt');
	pg_assert_false(pg_vat_order_tax_exempt_shown($order + array('vat_lines' => array('exempt' => 0, 'taxed' => 1))), 'view order: not tax-exempt');
	pg_assert_true(pg_vat_order_tax_exempt_shown($order + array('vat_lines' => array('exempt' => 1, 'taxed' => 1))), 'view order: a mixed order');
	pg_assert_true(pg_vat_order_tax_exempt_shown(array('tax_exempt' => '1', 'vat_id' => '')), 'view order: the box');
	pg_assert_false(pg_vat_order_tax_exempt_shown(array('tax_exempt' => '0')), 'view order: an ordinary order');
}

function test_vat_checkout_notice_names_the_taxed_part()
{
	$notice = pg_vat_checkout_outcome(_vat_checkout_answer('valid', 'FR'), array('exempt' => true, 'reason' => 'exempt'))['notice'];

	pg_assert_contains('country of the seller', $notice, 'the exempt notice says domestic goods are taxed');
}

function test_vat_both_express_paths_tax_after_the_check()
{
	// Both express order doors run the check before the lines are taxed, and
	// the taxes go through the per-line rule.
	foreach (array('express_order.php', 'submit_order.php') as $file) {
		$body = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$check = strpos($body, 'pg_vat_checkout_apply(');
		$tax = strpos($body, 'update_order_item_taxes();', (int) $check);
		pg_assert_true(($check !== false) && ($tax !== false), $file . ': taxes taken after the VAT check');
	}

	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_true(strpos($fn, 'pg_vat_reverse_charge_lines(') !== false, 'update_order_item_taxes() applies the per-line rule');
}
