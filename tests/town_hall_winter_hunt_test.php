<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a small town hall in Spain meets between the parts of the software:
 * the figures of a panel in Spanish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

/**
 * The Spanish panel writes 1.234,56, as the site's own table of languages
 * does; a store in a country that writes a decimal point keeps the point.
 */
function test_town_hall_spanish_figures_follow_the_store_country()
{
	$pack = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/es/0.json'), true);
	$known = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/store.php');

	pg_assert_same('1.234,56', $pack['1,234.56']);
	pg_assert_contains("'es'    => array('Spanish', 'Español', 'es_ES', '" . $pack['1,234.56'] . "'", $known, 'one format in both places');

	foreach (array('ES', 'AR', 'CL', 'CO', 'UY', '') as $country) {
		pg_assert_same('1.234,56', pg_number_sample_for_country('es', '1.234,56', $country), 'comma: ' . $country);
	}

	foreach (array('MX', 'GT', 'HN', 'SV', 'NI', 'PA', 'DO', 'PE', 'PR', 'US') as $country) {
		pg_assert_same('1,234.56', pg_number_sample_for_country('es', '1.234,56', $country), 'point: ' . $country);
	}

	// Every other language keeps its own sample wherever the store is.
	pg_assert_same('1.234,56', pg_number_sample_for_country('de', '1.234,56', 'MX'));
	pg_assert_same('1,234.56', pg_number_sample_for_country('en', '1,234.56', 'ES'));
	pg_assert_same('1.234,56', pg_number_sample_for_country('tr', '1.234,56', 'US'));
}

/**
 * A fee that is taken from a field is not owed when the form's own rules hide
 * that field, or when the answer is one of the form's own choices worth 0.
 */
function test_town_hall_fee_not_asked_for_these_answers()
{
	$settings = pg_form_fee_settings_clean(array('product_id' => 7, 'amount_source' => 'field', 'amount_field' => 'fee', 'offline' => 1));
	$fields = array(
		array('id' => 5, 'name' => 'kind', 'type' => 'pick list'),
		array('id' => 6, 'name' => 'fee', 'type' => 'pick list'),
	);
	$typed = array($fields[0], array('id' => 6, 'name' => 'Fee', 'type' => 'text box'));
	$typed[1]['name'] = 'fee';

	pg_assert_true(pg_form_fee_unasked($settings, $fields, array(5 => 'Party', 6 => ''), array('6' => true)), 'hidden by a rule');
	pg_assert_true(pg_form_fee_unasked($settings, $typed, array(6 => ''), array(6 => true)), 'hidden, typed');

	foreach (array('0', '0,00', '0.00', array('0')) as $zero) {
		pg_assert_true(pg_form_fee_unasked($settings, $fields, array(6 => $zero), array()), 'a choice of nothing');
	}

	// A person who types 0, chooses nothing or chooses a sum is asked as before.
	pg_assert_false(pg_form_fee_unasked($settings, $typed, array(6 => '0'), array()));
	pg_assert_false(pg_form_fee_unasked($settings, $fields, array(6 => ''), array()));
	pg_assert_false(pg_form_fee_unasked($settings, $fields, array(6 => '30,00'), array()));
	pg_assert_false(pg_form_fee_unasked($settings, array($fields[0]), array(5 => 'Party'), array()), 'the field is gone');

	// A product's own price does not depend on the answers.
	pg_assert_false(pg_form_fee_unasked(array('amount_source' => 'product') + $settings, $fields, array(6 => '0'), array(6 => true)));

	foreach (array('form_payment_step', 'form_finish', 'typed_submission_fee') as $module) {
		pg_assert_contains('pg_form_fee_unasked(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'), $module);
	}
}

/**
 * The payment part of the form hides with the amount's field.
 */
function test_town_hall_payment_part_hides_with_its_amount()
{
	$settings = pg_form_fee_settings_clean(array('product_id' => 7, 'amount_source' => 'field', 'amount_field' => 'Fee'));
	$map = array(
		'kind' => array('id' => '5', 'name' => 'kind', 'type' => 'pick list', 'rules' => null),
		'fee' => array('id' => '6', 'name' => 'Fee', 'type' => 'pick list', 'rules' => json_encode(array(
			'shown_when' => array('field' => 'kind', 'answers' => array('Market "A"'))))),
	);
	$rule = function ($field, $op, $answers) {
		return ' data-pg-group-rule="' . h(json_encode(array('join' => 'all', 'conds' => array(array('field' => $field, 'op' => $op, 'answers' => $answers))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"';
	};

	pg_assert_same('<div' . $rule('5', 'is', array('Market "A"')) . '><i></i></div>', pg_form_payment_ruled_html('<i></i>', $settings, $map, array()));
	pg_assert_same('<div' . $rule('5', 'is', array('Market "A"')) . '><div' . $rule('6', 'is_not', array('0', '0,00')) . '><i></i></div></div>',
		pg_form_payment_ruled_html('<i></i>', $settings, $map, array('0', '30,00', '0,00')));

	// Nothing hides it: the box as before.
	$map['fee']['rules'] = null;
	pg_assert_same('<i></i>', pg_form_payment_ruled_html('<i></i>', $settings, $map, array('30,00')));
	pg_assert_same('<i></i>', pg_form_payment_ruled_html('<i></i>', array('amount_source' => 'product') + $settings, $map, array('0')));
	pg_assert_contains('pg_form_payment_ruled(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'));
}

/**
 * The order of a form's fee keeps the language the form was sent in: the
 * payment may be recorded weeks later, by staff or by a bank's message, and
 * the held e-mails read the language from the order.
 */
function test_town_hall_fee_order_keeps_the_sender_language()
{
	$json = pg_form_payment_order_language('ca', 1800000000);
	$read = pg_order_legal_acceptance_read($json, '', 0, array('ca'));

	pg_assert_same('ca', $read['language']);
	pg_assert_same(array(), $read['types'], 'no document was shown, none is accepted');
	pg_assert_false($read['shown']);
	pg_assert_same('', pg_order_legal_acceptance_read($json, '', 0, array('fr'))['language'], 'a language no longer served');
	$own = pg_order_legal_acceptance_read(pg_form_payment_order_language('', 1800000000), '', 0, array('ca'));
	pg_assert_same('', $own['language'], 'the site\'s own language');
	pg_assert_false($own['shown'], 'no document was shown there either');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_payments.php');
	$insert = substr($source, (int) strpos($source, 'function pg_form_payment_order_insert('), 1400);
	pg_assert_contains("pg_form_payment_order_language(pg_tr_active() ? pg_tr_language() : '', time())", $insert);
}

/**
 * A paid fee prints in the words of the page, and a filter that holds either
 * the query's "Paid" or the printed word finds the paid records.
 */
function test_town_hall_paid_fee_prints_in_the_page_words()
{
	$paid = lang('Paid');
	$sql = 'CASE WHEN (forms.paid_at > 0) THEN "Paid" ELSE "" END';

	pg_assert_same($paid, pg_form_standard_shown('paid', 'Paid'));
	pg_assert_same('', pg_form_standard_shown('paid', ''));
	pg_assert_same('Paid', pg_form_standard_shown('newest_comment', 'Paid'), 'a text somebody wrote stays');

	pg_assert_same('Paid', pg_form_paid_filter_value($sql, 'Paid'));
	pg_assert_same('Paid', pg_form_paid_filter_value($sql, ' ' . mb_strtoupper($paid, 'UTF-8') . ' '));
	pg_assert_same('', pg_form_paid_filter_value($sql, ''));
	pg_assert_same($paid, pg_form_paid_filter_value('forms.tracking_code', $paid), 'another field is compared as typed');

	// Each writer of a view or a mail goes through the one function.
	foreach (array('includes/fn/widgets.php', 'includes/fn/content.php', 'get_form_list_view.php') as $file) {
		pg_assert_contains('pg_form_standard_shown(', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function town_hall_node($tag, $class, $attrs = array(), $children = array(), $id = '')
{
	$list = array();

	foreach ($attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}

	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'id' => $id, 'cssClass' => $class, '_attrs' => $list), 'children' => $children);
}

/**
 * A hint under a field is read with the field.
 */
function test_town_hall_hint_is_named_by_its_control()
{
	$hint = array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'cssClass' => 'small form-text', 'text' => 'Where exactly?'), 'children' => array());
	$named = $hint;
	$named['props']['id'] = 'place-help';
	$described = function ($node) {
		$attrs = _pg_cf_node_attrs($node);

		return $attrs['aria-describedby'] ?? '';
	};

	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		// A hint with an id, one without, a box in a group, an error first.
		town_hall_node('div', 'mb-3', array(), array(town_hall_node('textarea', '', array(), array(), 'place'), $named)),
		town_hall_node('div', 'mb-3', array(), array(town_hall_node('input', '', array('type' => 'text'), array(), 'since'), $hint)),
		town_hall_node('div', 'mb-3', array(), array(
			town_hall_node('div', 'input-group', array(), array(
				town_hall_node('input', '', array('type' => 'email', 'aria-describedby' => 'mail-feedback'), array(), 'mail'),
				town_hall_node('input', '', array('type' => 'submit'), array(), 'send'),
			)), $hint)),
		// Several controls: the group takes it; a plain box does not guess.
		town_hall_node('fieldset', '', array(), array(
			town_hall_node('input', '', array('type' => 'radio'), array(), 'by-1'),
			town_hall_node('input', '', array('type' => 'radio'), array(), 'by-2'), $hint)),
		town_hall_node('div', 'row', array(), array(
			town_hall_node('input', '', array('type' => 'text'), array(), 'a'),
			town_hall_node('input', '', array('type' => 'text'), array(), 'b'), $hint)),
	));

	pg_cf_link_hints($tree);
	$once = $tree;
	pg_cf_link_hints($tree);
	pg_assert_same($once, $tree, 'a second pass changes nothing');

	$rows = $tree['children'];
	pg_assert_same('place-help', $described($rows[0]['children'][0]));
	pg_assert_same('since-hint', $described($rows[1]['children'][0]));
	pg_assert_same('since-hint', $rows[1]['children'][1]['props']['id']);
	pg_assert_same('mail-feedback mail-hint', $described($rows[2]['children'][0]['children'][0]));
	pg_assert_same('by-1-hint', $described($rows[3]));
	pg_assert_same('', $described($rows[3]['children'][0]));
	pg_assert_same('', $described($rows[4]['children'][0]));
	pg_assert_same('', $described($rows[4]['children'][1]));
	pg_assert_contains('pg_cf_link_hints($tree_decoded);', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'));
}
