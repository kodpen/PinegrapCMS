<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the gift card routes (includes/api/resources/gift_cards.php)
 * answer the code of a store credit card as its last four digits and find it
 * by those or by the whole code, and leave other gift cards as they were. No
 * database is used.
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

// escape() falls back to addslashes() without a connection.
if (!class_exists('db')) {
	class db
	{
		public static $con;
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/gift_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit.php');

function api_gift_card_code_shown_test_row($more = array())
{
	return $more + array('id' => '5', 'code' => '1234567890123456', 'amount' => '900', 'balance' => '900',
		'expiration_date' => '0000-00-00', 'notes' => '', 'order_id' => '0', 'from_name' => '', 'recipient_email_address' => '',
		'message' => '', 'delivery_date' => '0000-00-00', 'created_timestamp' => '0', 'last_modified_timestamp' => '0');
}

function test_api_gift_card_code_shown_of_a_store_credit_card()
{
	$card = api_gift_card_present(api_gift_card_code_shown_test_row(array('user_id' => '17')));

	pg_assert_same('************3456', $card['code']);
	pg_assert_same('****-****-****-3456', $card['code_display']);
	pg_assert_true(strpos(json_encode($card), '9012') === false, 'no other digit anywhere in the answer');
}

function test_api_gift_card_code_shown_of_another_gift_card()
{
	foreach (array(array(), array('user_id' => '0')) as $more) {
		$card = api_gift_card_present(api_gift_card_code_shown_test_row($more));

		pg_assert_same('1234567890123456', $card['code']);
		pg_assert_same('1234-5678-9012-3456', $card['code_display']);
	}
}

// Every answer with a card goes through the presenter.
function test_api_gift_card_code_shown_by_one_presenter()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/gift_cards.php');

	pg_assert_same(1, substr_count($source, "'code_display'    => \$bound"), 'one place writes it');
	pg_assert_same(3, substr_count($source, 'api_gift_card_present('), 'the function, the single card and the list');
}

function test_api_gift_card_code_search()
{
	pg_assert_same("code LIKE '%3456%'", api_gift_card_code_search_sql('3456', false), 'before the store credit update');

	$sql = api_gift_card_code_search_sql('3456', true);

	pg_assert_contains("(user_id = 0 AND code LIKE '%3456%')", $sql, 'any part of a gift card\'s code');
	pg_assert_contains("(user_id > 0 AND (code = '3456' OR RIGHT(code, 4) = '3456'))", $sql, 'the whole code or its end');
}

function test_api_gift_card_code_shown_in_the_reference()
{
	$found = 0;

	foreach (api_schema() as $endpoint) {
		if (in_array($endpoint['id'], array('gift_cards.list', 'gift_cards.get', 'gift_cards.update'), true)) {
			pg_assert_contains('last four digits', $endpoint['description'], $endpoint['id']);
			$found++;
		}
	}

	pg_assert_same(3, $found);
}
