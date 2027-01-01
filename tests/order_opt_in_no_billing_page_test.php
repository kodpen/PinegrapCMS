<?php

/**
 * Pinegrap
 *
 * What a checkout's e-mail box leaves in orders.opt_in, and what an order sent
 * from the order preview of a site without a billing page says.
 */

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');

function test_order_opt_in_answered_by_the_box()
{
	pg_assert_same(1, pg_order_opt_in_answered('false', ''), 'no box: the buyer is subscribed already');
	pg_assert_same(1, pg_order_opt_in_answered('true', '1'), 'the box ticked');
	pg_assert_same(0, pg_order_opt_in_answered('true', ''), 'the box left empty, or never seen');
	pg_assert_same(0, pg_order_opt_in_answered('', ''), 'staff are asked for nobody');
	pg_assert_same(0, pg_order_opt_in_answered(null, null), 'nothing posted');
}

function test_order_opt_in_every_checkout_asks_the_one_rule()
{
	foreach (array('billing_information.php' => 1, 'express_order.php' => 1, 'submit_order.php' => 1) as $file => $times) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($source, 'pg_order_opt_in_answered('), $file);
		pg_assert_false(strpos($source, "== 'false') || (\$liveform->get_field_value('opt_in')"), $file . ' has no rule of its own');
	}
}

function test_order_opt_in_without_a_billing_page_is_written()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$missing = strpos($source, '// A site without a page that takes the billing details asks them on');
	$block = substr($source, (int) $missing, (int) strpos($source, '// If billing info is not complete, show error.', (int) $missing) - (int) $missing);

	pg_assert_true($missing !== false, 'where such an order is let through');
	pg_assert_contains('pg_order_opt_in_unasked_write(', $block, 'its answer is written');
	pg_assert_contains('(USER_LOGGED_IN && !$ghost) ? (int) USER_CONTACT_ID : 0', $block, 'by the contact the billing page reads');
}

function test_order_opt_in_unasked_is_the_billing_pages_answer()
{
	$run = function (array $software, $contact_id) {
		return pg_test_php_run("define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
			. '$_SESSION = array("software" => ' . var_export($software, true) . ");\n\$contact = " . (int) $contact_id . ";\n" . <<<'PHP'
// Contact 1 is subscribed, contact 2 is not.
$GLOBALS['written'] = array();
function db_value($sql) { return (strpos($sql, "id = '1'") !== false) ? '1' : '0'; }
function db($sql) { $GLOBALS['written'][] = $sql; }
function pg_lead_session_is_staff($software) { return !empty($software['ghost']) || !empty($software['logged_in_as_different_user']); }
require(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');
pg_order_opt_in_unasked_write(7, $contact);
echo json_encode($GLOBALS['written']);
PHP
		);
	};
	$says = function ($answer) {
		return array("UPDATE orders SET opt_in = '" . $answer . "' WHERE id = '7'");
	};
	$staff = array('logged_in_as_different_user' => true);

	pg_assert_same($says(0), $run(array(), 0), 'a guest');
	pg_assert_same($says(1), $run(array(), 1), 'a subscribed member');
	pg_assert_same($says(0), $run(array(), 2), 'a member who is not');
	pg_assert_same($says(1), $run($staff, 1), 'staff as the subscribed member');
	pg_assert_same($says(0), $run($staff, 2), 'staff as the other');
}

function test_order_opt_in_of_an_api_order_nobody_was_asked_on()
{
	$run = function ($contact_id, $opt_in) {
		return pg_test_php_run("define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
			. '$_SESSION = array(); $contact = ' . (int) $contact_id . '; $answer = ' . var_export($opt_in, true) . ";\n"
			. 'require(' . var_export(__DIR__ . '/helpers/file_alone.php', true) . ");\n" . <<<'PHP'
// Contact 1 is subscribed, contact 2 is not.
$GLOBALS['said'] = null;
class liveform
{
	public function __construct($name) {}
	public function assign_field_value($name, $value) {}
	public function remove() {}
}
function db_value($sql) { return (strpos($sql, "id = '1'") !== false) ? '1' : '0'; }
function db_item($sql) { return array(); }
function db($sql) { if (preg_match("/opt_in = '([01])'/", $sql, $said)) { $GLOBALS['said'] = $said[1]; } return true; }
function db_q($sql, $params) { if (strpos($sql, 'SET opt_in = ?') !== false) { $GLOBALS['said'] = (string) $params[0]; } return true; }
function pg_order_billing_columns() { return array(); }
function pg_order_tax_own($order_id) { return array('tax_number' => '', 'tax_office' => ''); }
function pg_checkout_contact_take($order_id, $buyer, $contact_id, $whole) { return array('contact_id' => 5, 'made' => false); }
function pg_checkout_contact_write() {}
function pg_checkout_contact_announce() {}
function pg_lead_session_is_staff($software) { return false; }
require(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/fn/order_placing.php', array('liveform.class.php', 'checkout_contact.php', 'order_billing.php', 'order_tax_number.php'));
pg_order_placing_contact(7, $contact, $contact, $answer);
echo json_encode($GLOBALS['said']);
PHP
		);
	};

	pg_assert_same('1', $run(1, null), 'a subscribed customer, as on the website');
	pg_assert_same('0', $run(2, null), 'a customer who is not');
	pg_assert_same('0', $run(0, null), 'a guest');
	pg_assert_same('0', $run(1, false), 'an answer goes before it');
	pg_assert_same('1', $run(0, true));
}
