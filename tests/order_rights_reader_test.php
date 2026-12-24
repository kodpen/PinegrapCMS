<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order's rights are its buyer's (pg_order_rights_user_id()): the pages
 * and readers that ask whose an order is take the account from there, never
 * from orders.user_id. The runner has no connection, so the reader is called
 * with full rows and the endpoints are read as source.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses_admin.php');

function _order_rights_reader_source($file)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);
}

function _order_rights_reader_function($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return pg_test_lf(implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function test_order_rights_reader_site_and_guest_orders_keep_their_account()
{
	pg_assert_same(12, pg_order_rights_user_id(array('user_id' => '12', 'type' => '', 'contact_id' => '5')), 'a site order');
	pg_assert_same(12, pg_order_rights_user_id(array('user_id' => '12', 'type' => null, 'contact_id' => '5')), 'a site order without a type');
	pg_assert_same(0, pg_order_rights_user_id(array('user_id' => '0', 'type' => '', 'contact_id' => '5')), 'a guest order');
	pg_assert_same(0, pg_order_rights_user_id(array('user_id' => '12', 'type' => 'local', 'contact_id' => '0')), 'a walk-in sale');
}

function test_order_rights_reader_cancel()
{
	$source = _order_rights_reader_source('cancel_order.php');

	pg_assert_contains('$owner_id = is_array($owner) ? pg_order_rights_user_id($owner) : 0;', $source, 'the account the rights belong to');
	pg_assert_contains('SELECT id, user_id, order_number FROM orders', $source, 'the row holds the id the reader needs');
	pg_assert_same(false, strpos($source, "\$owner['user_id']"), 'never the row\'s user_id');
}

function test_order_rights_reader_return_and_label()
{
	$source = _order_rights_reader_source('order_return.php');
	$read = 'SELECT id, order_number, user_id FROM orders';

	pg_assert_same(2, substr_count($source, $read), 'the label and the request each read the order');
	pg_assert_same(2, substr_count($source, "\$order['user_id'] = pg_order_rights_user_id(\$order);"), 'and each resolves its account');

	$label = substr($source, 0, (int) strpos($source, 'pg_post_body_discarded()'));
	$post = substr($source, (int) strpos($source, 'pg_post_body_discarded()'));

	pg_assert_true(strpos($label, 'pg_order_rights_user_id($order)') < strpos($label, "((int) \$order['user_id'] === \$user_id)"), 'the label: before the comparison');
	pg_assert_true(strpos($label, 'pg_order_rights_user_id($order)') < strpos($label, 'pg_shipment_label_customer_refusal('), 'the label: before the refusal reads the row');
	pg_assert_true(strpos($post, 'pg_order_rights_user_id($order)') < strpos($post, "((int) \$order['user_id'] !== \$user_id)"), 'the request: before the comparison');
}

function test_order_rights_reader_legal_document()
{
	$source = _order_rights_reader_source('legal_document.php');

	pg_assert_contains("\$order['user_id'] = pg_order_rights_user_id(\$order);", $source, 'the account the rights belong to');
	pg_assert_true(strpos($source, 'pg_order_rights_user_id($order)') < strpos($source, 'pg_legal_document_may_view($order)'), 'before the check');
}

function test_order_rights_reader_reorder()
{
	$source = _order_rights_reader_source('order_history_reorder.php');

	pg_assert_contains("\$order_user_id = pg_order_rights_user_id(array('id' => \$old_order_id, 'user_id' => \$row['user_id']));", $source, 'the account the rights belong to');
}

function test_order_rights_reader_push()
{
	$source = _order_rights_reader_function('pg_site_push_order_watch');

	pg_assert_contains("\$order['user_id'] = pg_order_rights_user_id(\$order);", $source, 'the account the rights belong to');
	pg_assert_true(strpos($source, 'pg_order_rights_user_id($order)') < strpos($source, 'pg_site_push_order_may_watch($order'), 'before the check');
}

function test_order_rights_reader_receipt_member_number()
{
	$source = _order_rights_reader_function('pg_order_receipt_notes');

	pg_assert_contains('SELECT id, status, user_id, contact_id,', $source, 'the row holds the id the reader needs');
	pg_assert_true(strpos($source, "\$order['user_id'] = pg_order_rights_user_id(\$order);") < strpos($source, "pg_order_rights_contact_id(\$order['user_id'], 0)"), 'before the contact is looked for');
	pg_assert_contains("\$order['user_id'] = pg_order_rights_user_id(\$order);", $source, 'the account the rights belong to');
}

function test_order_rights_reader_course_member_orders()
{
	$source = _order_rights_reader_function('pg_course_member_orders');

	pg_assert_contains('" . pg_order_rights_orders_sql($user_id) . "', $source, 'the account\'s site orders and the counter sales made to it');
	pg_assert_same(false, strpos($source, 'orders.user_id'), 'never by user_id here');
}

function test_order_rights_reader_course_learners()
{
	$source = _order_rights_reader_function('pg_course_learners');

	pg_assert_contains('pg_course_first_orders($ids, $folder_id)', $source, 'the enrolment days come from one reader');
	pg_assert_same(false, strpos($source, 'orders.user_id'), 'never by user_id here');

	$with = pg_course_first_orders_sources('3,4', true);

	pg_assert_same(2, count($with), 'site orders and counter sales');
	pg_assert_same('orders.user_id', $with[0]['account'], 'a site order: its own account');
	pg_assert_contains('orders.user_id IN (3,4)', $with[0]['where']);
	pg_assert_contains("NOT (orders.type <=> 'local')", $with[0]['where'], 'no counter sale among them');
	pg_assert_same('user.user_id', $with[1]['account'], 'a counter sale: the account of its contact');
	pg_assert_contains('user.user_contact = orders.contact_id', $with[1]['join']);
	pg_assert_contains("orders.type = 'local'", $with[1]['where']);
	pg_assert_contains('orders.contact_id > 0', $with[1]['where'], 'a walk-in sale is nobody\'s');
	pg_assert_contains('user.user_id IN (3,4)', $with[1]['where']);

	pg_assert_same(array(array('account' => 'orders.user_id', 'join' => '', 'where' => '(orders.user_id IN (3,4))')), pg_course_first_orders_sources('3,4', false), 'without the type column: as before');
}

function test_order_rights_reader_course_first_day_is_the_earliest()
{
	$rows = array(
		array('user_id' => '3', 'first_at' => '200'),
		array('user_id' => '4', 'first_at' => '50'),
		array('user_id' => '3', 'first_at' => '100'),
		array('user_id' => '4', 'first_at' => '70'),
	);

	pg_assert_same(array(3 => 100, 4 => 50), pg_course_first_orders_earliest($rows));
	pg_assert_same(array(), pg_course_first_orders_earliest(array()));
}
