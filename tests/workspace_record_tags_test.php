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
