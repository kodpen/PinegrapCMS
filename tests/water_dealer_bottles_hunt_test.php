<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One order of a delivery round named alike wherever it is read: the
 * customer's phone in My Account, the delivery form's questions on View
 * Order, the units of a pick list on a phone and the required mark of the
 * address type at the checkout.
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

function test_water_dealer_my_account_names_the_phone()
{
	foreach (array('my_account.php', 'my_account_system.php') as $template) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/templates/' . $template);

		pg_assert_contains("lang('Main Phone')", $source, $template . ': the phone is called a phone');
		pg_assert_same(false, strpos($source, "lang('Main')"), $template . ': not the word of a page\'s main content');
	}
}

function test_water_dealer_view_order_asks_the_shops_question()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains('" . pg_form_data_label_sql() . " AS label,', $source, 'the question is read with the answer');
	pg_assert_contains("['label'] = \$field['label'];", $source, 'and kept with it');
	pg_assert_contains("pg_form_answer_question(\$custom_field_value['label'] ?? '', \$custom_field_name),", $source, 'the card heads the answer with the question');
	pg_assert_same(false, strpos($source, "lang(ucfirst(str_replace('_', ' ', (string) \$custom_field_name)))"), 'not with the field\'s stored name');
}

function test_water_dealer_pick_list_units_stand_at_the_right_on_a_phone()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true(
		preg_match('/@media \(max-width: 575\.98px\) \{\s*\.pg-pick-label \{[^}]*\}[^@]*?\.pg-pick-units \{ margin-inline-start: auto; \}/', $source) === 1,
		'the units keep the right edge when the name goes to its own line'
	);
}

function test_water_dealer_required_address_type_has_its_star()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_express_order.php');

	pg_assert_contains("<td>' . h(lang('Address Type')) . '*</td>", $source, 'the choice the browser asks for is marked');
}
