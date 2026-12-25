<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the erasure of a person who has bought something leaves of them in the
 * bell: the line of a new order holds the buyer's name and address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

/**
 * The statements the orders' step of an erasure runs, over three orders: its
 * source declared in a namespace, where stand-ins take the db() family's
 * place.
 *
 * @return string[]|null null when the step does not exist
 */
function _privacy_person_orders_step()
{
	static $said = false;

	if ($said !== false) {
		return $said;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'));

	if (!preg_match('/^function _pg_privacy_erase_apply_orders\(.*?^\}$/ms', $source, $match)) {
		return $said = null;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

	eval('namespace PgPrivacyOrdersStep;
		class said { public static $sql = array(); }
		function db($sql) { said::$sql[] = $sql; }
		function db_values($sql) { return array("4", "9", "12"); }
		function _pg_privacy_erase_write($table, $where, array $fields, $name) { said::$sql[] = "write " . $table . " " . $where; }
		' . $match[0]);

	call_user_func('PgPrivacyOrdersStep\_pg_privacy_erase_apply_orders', "id IN ('4','9','12')", array('billing_first_name' => '{name}'), array(), 'Deleted customer');

	return $said = \PgPrivacyOrdersStep\said::$sql;
}

function test_privacy_erasing_an_order_empties_the_buyer_in_its_bell_line()
{
	$said = _privacy_person_orders_step();
	pg_assert_true(is_array($said), 'orders have a step of their own');

	if ($said === null) {
		return;
	}

	pg_assert_same(2, count($said), 'the bell and the orders');
	pg_assert_contains("UPDATE notifications SET user = '' WHERE (action = 'new_order')", $said[0], 'only the line of a new order names the buyer');
	pg_assert_true(preg_match("/order_id\W+IN \('4', ?'9', ?'12'\)/", $said[0]) === 1, 'the lines of these orders: ' . $said[0]);
	pg_assert_same("write orders id IN ('4','9','12')", $said[1], 'the orders themselves, last');
}
