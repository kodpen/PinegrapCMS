<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a customer known by phone alone in the boxes that pick a
 * customer: found by the number however it is written, and shown with it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

function test_phone_customer_hunt_search_sql()
{
	$sql = pg_phone_search_or_sql(array('mobile_phone', 'home_phone'), '+90 532 111 22 33');

	// The digits in their order stand before the dear comparison without
	// the separators.
	$loose = " LIKE '%5%3%2%1%1%1%2%2%3%3%' AND ";
	pg_assert_same(' OR (mobile_phone' . $loose . pg_sms_number_sql('mobile_phone') . " LIKE '%5321112233%') OR (home_phone" . $loose . pg_sms_number_sql('home_phone') . " LIKE '%5321112233%')", $sql);
	pg_assert_same($sql, pg_phone_search_or_sql(array('mobile_phone', 'home_phone'), '0532-111-2233'), 'one number, however it is written');
	pg_assert_same('', pg_phone_search_or_sql(array('mobile_phone'), 'Ayşe'), 'a name adds nothing');
	pg_assert_same('', pg_phone_search_or_sql(array('mobile_phone'), '532'), 'too short to tell');
	pg_assert_same('', pg_phone_search_or_sql(array('mobile_phone'), "5321112233' OR 1"), 'no quote gets in');
}

function test_phone_customer_hunt_shown_number()
{
	$keys = array('mobile_phone', 'business_phone', 'home_phone');
	$row = array('mobile_phone' => '0532 111 22 33', 'business_phone' => null, 'home_phone' => '(0212) 444 55 66');

	pg_assert_same('0532 111 22 33', pg_phone_search_shown($row, $keys), 'the first filled');
	pg_assert_same('(0212) 444 55 66', pg_phone_search_shown($row, $keys, '02124445566'), 'the one that was looked for');
	pg_assert_same('0532 111 22 33', pg_phone_search_shown($row, $keys, 'Ayşe'));
	pg_assert_same('', pg_phone_search_shown(array('mobile_phone' => ' '), $keys));
}

function test_phone_customer_hunt_account_picker()
{
	$rows = array(
		array('id' => 1, 'title' => 'Ayşe', 'tax_number' => '', 'email' => '', 'phone' => '0532 111 22 33'),
		array('id' => 2, 'title' => 'Can', 'tax_number' => '', 'email' => '', 'phone' => '0532 999 22 33'),
	);

	pg_assert_same(array(1), array_column(pg_picker_erp_account_matches($rows, '+905321112233'), 'id'));
	pg_assert_same(array(), pg_picker_erp_account_matches($rows, '532'), 'a part too short finds nobody');
	pg_assert_contains(pg_phone_search_or_sql(array('phone'), '05321112233'), pg_picker_erp_account_search_sql('05321112233'));
}

function test_phone_customer_hunt_assistant_search()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');

	pg_assert_contains(pg_phone_search_or_sql(array('c.mobile_phone'), '05321112233'), ws_search_ai_customer_sql('0532 111 22 33', array(), 10));
}

// The boxes whose query sits in the screen.
function test_phone_customer_hunt_boxes_search_the_phone()
{
	$contact = "pg_phone_search_or_sql(array('%1\$smobile_phone', '%1\$sbusiness_phone', '%1\$shome_phone'), ";
	$places = array(
		'add_order.php' => array(sprintf($contact, 'c.'), "pg_phone_search_or_sql(array('phone'), "),
		'add_cart_quote.php' => array(sprintf($contact, '')),
		'includes/erp/accounts.php' => array(sprintf($contact, 'c.'), "pg_phone_search_or_sql(array('phone'), "),
		'includes/erp/edoc/account_sync.php' => array("pg_phone_search_or_sql(array('a.phone'), "),
		'includes/erp/api_resources.php' => array("pg_phone_search_or_sql(array('a.phone'), "),
	);

	foreach ($places as $file => $calls) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($calls as $call) {
			pg_assert_contains($call, $source, $file);
		}
	}
}
