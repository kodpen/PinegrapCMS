<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a Workspace record tag shows its reader
 * (includes/workspace/refs.php): the customer an order tag names, a contact
 * tag's name and line, and where a record was talked about on its
 * Workspace drawer. The cart quote's tag: tests/workspace_cart_quote_tag_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// An order tag names its billing company, else the billing person; the
// columns are NULL on an order whose billing form left them out.
function test_workspace_record_tags_order_customer()
{
	pg_assert_same('Kodpen', ws_order_ref_customer(array('billing_company' => 'Kodpen', 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Yılmaz')), 'the company');
	pg_assert_same('Ayşe Yılmaz', ws_order_ref_customer(array('billing_company' => null, 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Yılmaz')), 'no company (NULL): the person');
	pg_assert_same('Ayşe Yılmaz', ws_order_ref_customer(array('billing_company' => ' ', 'billing_first_name' => 'Ayşe', 'billing_last_name' => 'Yılmaz')), 'a blank company: the person');
	pg_assert_same('Ayşe', ws_order_ref_customer(array('billing_company' => '', 'billing_first_name' => 'Ayşe', 'billing_last_name' => null)), 'no last name');
	pg_assert_same('', ws_order_ref_customer(array('billing_company' => null, 'billing_first_name' => null, 'billing_last_name' => null)), 'nobody named');
}

// A contact tag reads as the person's name, else the company, else the
// e-mail address; its line is the company beside a name, else the address.
// Every one of these columns may be NULL.
function test_workspace_record_tags_contact_text()
{
	$row = array('first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'company' => 'Kodpen', 'email_address' => 'ayse@example.com');

	pg_assert_same(array('label' => 'Ayşe Yılmaz', 'meta' => 'Kodpen'), ws_contact_ref_text($row), 'a name and a company');
	pg_assert_same(array('label' => 'Ayşe Yılmaz', 'meta' => 'ayse@example.com'), ws_contact_ref_text(array('company' => null) + $row), 'no company (NULL): the address');
	pg_assert_same(array('label' => 'Kodpen', 'meta' => 'ayse@example.com'), ws_contact_ref_text(array('first_name' => null, 'last_name' => null) + $row), 'no name: the company');
	pg_assert_same(array('label' => 'ayse@example.com', 'meta' => ''), ws_contact_ref_text(array('first_name' => null, 'last_name' => null, 'company' => null) + $row), 'the address alone (NULL company), not twice');
	pg_assert_same(array('label' => 'ayse@example.com', 'meta' => ''), ws_contact_ref_text(array('first_name' => '', 'last_name' => '', 'company' => ' ') + $row), 'a blank company');
	pg_assert_same(array('label' => '+1 555 123 4567', 'meta' => ''), ws_contact_ref_text(array('first_name' => null, 'mobile_phone' => '', 'business_phone' => '+1 555 123 4567')), 'a phone number alone');
	pg_assert_same('Ayşe Yılmaz', ws_contact_ref_text($row + array('mobile_phone' => '+1 555 123 4567'))['label'], 'a name stands before the number');
	pg_assert_same(array('label' => '', 'meta' => ''), ws_contact_ref_text(array('first_name' => null, 'last_name' => null, 'company' => null, 'email_address' => null)), 'nothing known');
}

// Where the record's Workspace drawer says a message was written: the
// channel by its name; a direct message, whose row has no name, by the
// other person, under a lock as only its two people read it.
function test_workspace_record_tags_where_a_message_was_written()
{
	pg_assert_same(array('name' => 'sales', 'private' => false), ws_record_ref_where(array('name' => 'sales', 'kind' => 'public'), 'Ayşe Yılmaz'), 'a public channel');
	pg_assert_same(array('name' => 'board', 'private' => true), ws_record_ref_where(array('name' => 'board', 'kind' => 'private'), ''), 'a private channel');
	pg_assert_same(array('name' => 'Ayşe Yılmaz', 'private' => true), ws_record_ref_where(array('name' => '', 'kind' => 'direct'), 'Ayşe Yılmaz'), 'a direct message: the other person');
	pg_assert_same(array('name' => lang('Direct message'), 'private' => true), ws_record_ref_where(array('name' => '', 'kind' => 'direct'), ''), 'a direct message whose other person is gone');
}

// Who the record's Workspace drawer says wrote a message: sender_id is a
// user's id only for a user's message; an application's, a guest's or an
// e-mail's names its own row, and a system line names nobody.
function test_workspace_record_tags_who_wrote_a_message()
{
	$by_kind = array(
		'user'  => function ($id) { return 'person ' . $id; },
		'app'   => function ($id) { return 'app ' . $id; },
		'guest' => function ($id) { return 'guest ' . $id; },
		'mail'  => function ($id) { return 'mail ' . $id; },
	);

	pg_assert_same('person 7', ws_record_ref_sender(array('sender_kind' => 'user', 'sender_id' => '7'), $by_kind), 'a person');
	pg_assert_same('app 7', ws_record_ref_sender(array('sender_kind' => 'app', 'sender_id' => '7'), $by_kind), 'an application, not user 7');
	pg_assert_same('guest 7', ws_record_ref_sender(array('sender_kind' => 'guest', 'sender_id' => '7'), $by_kind), 'a guest, not user 7');
	pg_assert_same('mail 7', ws_record_ref_sender(array('sender_kind' => 'mail', 'sender_id' => '7'), $by_kind), 'an e-mail, not user 7');
	pg_assert_same('', ws_record_ref_sender(array('sender_kind' => 'system', 'sender_id' => '7'), $by_kind), 'a system line');
	pg_assert_same('person 7', ws_record_ref_sender(array('sender_id' => '7'), $by_kind), 'no kind read: a person, the column\'s default');
}

// The tag picker's search reads what is typed as a number only when it is
// one (1045 or #1045), as the cart quote's search does: "Q4 report" is a
// title and "A101" a company, never task 4 or order 101.
function test_workspace_record_tags_search_number()
{
	pg_assert_same('1045', ws_ref_search_number('1045'), 'a number');
	pg_assert_same('1045', ws_ref_search_number('#1045'), 'a number with #');
	pg_assert_same('1045', ws_ref_search_number(' 1045 '), 'spaces around it');
	pg_assert_same('', ws_ref_search_number('Q4 report'), 'a title with a digit');
	pg_assert_same('', ws_ref_search_number('A101'), 'a company with digits');
	pg_assert_same('', ws_ref_search_number('Release 2026.11'), 'a version in a title');
	pg_assert_same('', ws_ref_search_number(''), 'nothing typed');
	pg_assert_same('16212575071234', ws_ref_search_number('16212575071234'), 'a long order number');
	pg_assert_same('', ws_ref_search_number('123456789012345678901'), 'longer than an order number');
}

// The file manager's "Where used" names the messages that carry a file as
// the record's drawer does: a direct message by the other person, not by its
// row's empty name, and the writer by sender_kind, not by sender_id alone.
function test_workspace_record_tags_file_usage_names_like_the_drawer()
{
	$source = pg_test_function_source('ws_file_usage');

	pg_assert_true(strpos($source, 'ws_record_ref_where(') !== false, 'the carrying messages are named by ws_record_ref_where()');
	pg_assert_true(strpos($source, "\$channels[\$channel_id]['name']") === false, 'no channel row name read directly');
	pg_assert_true(strpos($source, 'ws_record_ref_sender(') !== false, 'the writer is read by sender kind');
	pg_assert_true(strpos($source, 'sender_kind') !== false, 'sender_kind is selected');
	pg_assert_same(array('user', 'app', 'guest', 'mail'), array_keys(ws_record_ref_senders(array())), 'one namer per sender kind');
}
