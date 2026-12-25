<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The person an export or an erasure works on, when they have bought
 * something: the scope of their records reads no value it was not given.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

/**
 * The names of a function's variables that are read before anything gives
 * them a value: not a parameter, not assigned, not a foreach's own.
 */
function _privacy_person_unset_variables($source)
{
	$tokens = array_values(array_filter(token_get_all('<?php ' . $source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$known = array('$this' => true);
	$unset = array();
	$parameters = true;

	foreach ($tokens as $i => $token) {
		if ($token === '{') {
			$parameters = false;
		}

		if (!is_array($token) || ($token[0] !== T_VARIABLE)) {
			continue;
		}

		$before = is_array($tokens[$i - 1]) ? $tokens[$i - 1][0] : $tokens[$i - 1];
		$after = $tokens[$i + 1] ?? '';

		if ($parameters || ($after === '=') || in_array($before, array(T_AS, T_DOUBLE_ARROW), true) && ($after === ')' || (is_array($after) && ($after[0] === T_DOUBLE_ARROW)))) {
			$known[$token[1]] = true;
		} elseif (!isset($known[$token[1]])) {
			$unset[$token[1]] = $token[1];
		}
	}

	return array_values($unset);
}

function test_privacy_scope_of_a_buyer_has_every_value_it_reads()
{
	pg_assert_same(array('$b'), _privacy_person_unset_variables('function x($a) { foreach ($a as $k => $v) { $c = $v . $k; } return $a . $b . $c; }'), 'the reader finds one');
	pg_assert_same(array(), _privacy_person_unset_variables(pg_test_function_source('pg_privacy_erase_scope')), 'the scope reads nothing it was not given');
}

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
