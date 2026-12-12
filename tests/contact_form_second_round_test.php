<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Contact screen's second ease round (includes/forms/contact_form.php):
 * the address two by two on a phone, labels that do not repeat their
 * group, the two fax boxes folded and opened by a stored value, look A's
 * cards and fields, the opt-in as a row of the form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

/**
 * The detail cards drawn for a stored contact, with the constants the
 * membership card reads.
 *
 * @param array $values
 * @return string
 */
function contact_form_second_round_test_cards($values)
{
	if (!defined('AFFILIATE_PROGRAM')) {
		define('AFFILIATE_PROGRAM', true);
	}

	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}

	if (!defined('AFFILIATE_DEFAULT_COMMISSION_RATE')) {
		define('AFFILIATE_DEFAULT_COMMISSION_RATE', 10);
	}

	return pg_contact_form_detail_cards($values, '', '', array());
}

function test_contact_form_second_round_address_two_by_two_on_a_phone()
{
	$html = pg_contact_form_address_fields(array('home_city' => 'İzmir'), 'home');

	foreach (array('home_city', 'home_state', 'home_zip_code', 'home_country') as $name) {
		pg_assert_true((bool) preg_match('/<div class="col-6 md:col-3 xl:col-6 my-3">\s*<label for="' . $name . '"/', $html), $name . ': half a row on a phone');
	}

	pg_assert_true((bool) preg_match('/<div class="col-12 my-3">\s*<label for="home_address_1"/', $html), 'the address line takes the row');
	pg_assert_contains('value="İzmir"', $html, 'the stored city');
}

function test_contact_form_second_round_labels_do_not_repeat_the_group()
{
	$html = contact_form_second_round_test_cards(array());

	foreach (array('Business Address', 'Business City', 'Business State', 'Business Zip Code', 'Business Country', 'Business Phone', 'Business Fax', 'Home Address', 'Home City', 'Home State', 'Home Zip Code', 'Home Country', 'Home Phone', 'Home Fax') as $label) {
		pg_assert_false(strpos($html, '>' . lang($label)) !== false, $label . ' is not repeated in its group');
	}

	pg_assert_contains('<label for="business_city" class="form-label pg-field-label">' . lang('City') . '</label>', $html, 'the work city');
	pg_assert_contains('<label for="home_phone" class="form-label pg-field-label">' . lang('Phone') . '</label>', $html, 'the home phone');
}

function test_contact_form_second_round_fax_folds()
{
	$html = contact_form_second_round_test_cards(array());
	pg_assert_contains('class="pg-set-fold-item" id="pg-fold-contact-home-fax"', $html, 'the home fax folded');
	pg_assert_true(strpos($html, 'id="pg-fold-contact-work"') < strpos($html, 'id="business_fax"'), 'the work fax inside More work fields');
	pg_assert_contains(lang('No fax number'), $html, 'the empty fold says so');

	$html = contact_form_second_round_test_cards(array('home_fax' => '0232 000 00 00', 'business_fax' => '0212 000 00 00'));
	pg_assert_contains('class="pg-set-fold-item is-open" id="pg-fold-contact-home-fax"', $html, 'a stored home fax opens its fold');
	pg_assert_contains('class="pg-set-fold-item is-open" id="pg-fold-contact-work"', $html, 'a stored work fax opens its fold');
	pg_assert_contains('0212 000 00 00', $html, 'the work fax in its line');
}

function test_contact_form_second_round_look_a_cards_and_fields()
{
	$html = pg_contact_form_name_card(array(), '') . contact_form_second_round_test_cards(array());

	pg_assert_contains('<div class="card pg-card mb-7">', $html, 'the cards take pg-card');
	pg_assert_true((bool) preg_match('/id="first_name" class="pg-input"/', $html), 'the fields take pg-input');
	pg_assert_true((bool) preg_match('/id="business_zip_code" class="pg-input" maxlength="10"/', $html), 'the zip keeps its limit');

	pg_assert_true((bool) preg_match('/<span class="pg-input">\s*<input value="" type="text" name="affiliate_commission_rate" id="affiliate_commission_rate"[^>]*>\s*<span class="pg-input-end" aria-hidden="true">%<\/span>\s*<\/span>/', $html), 'the rate with its unit in the look\'s wrapper');
	pg_assert_contains('<input type="checkbox" class="pg-switch" id="affiliate_approved"', $html, 'the approved switch');

	$card = pg_contact_form_groups_card('');
	pg_assert_contains('<section class="card pg-card mb-7" id="contact_groups_card"', $card, 'the groups card too');
}

function test_contact_form_second_round_mark_invalid_without_a_class()
{
	$html = '<span class="pg-input"><input value="" type="text" name="email_address" id="email_address" maxlength="100" /></span>';

	pg_assert_contains('<input class="is-invalid" value="" type="text" name="email_address" id="email_address"', pg_contact_form_mark_invalid($html, 'email_address'), 'a box in a wrapper gets the mark');
	pg_assert_contains('id="first_name" class="pg-input is-invalid"', pg_contact_form_mark_invalid('<input type="text" name="first_name" id="first_name" class="pg-input" />', 'first_name'), 'a box with a class keeps it');
}

function test_contact_form_second_round_opt_in_follows_its_group()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_groups.js');

	pg_assert_contains("cell.querySelector('[data-pg-contact-group-opt-in]')", $js, 'the script finds the opt-in row');
	pg_assert_contains('row.hidden = !box.checked;', $js, 'the row shows while the group is on');
}
