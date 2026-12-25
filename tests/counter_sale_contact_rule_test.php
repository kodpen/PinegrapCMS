<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale is billed to a contact its maker may open
 * (pg_local_order_contact_scope_sql(), pg_local_order_customer()): the
 * Customer box, the picked customer, POST /orders and the sale's completion.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_counter_sale_contact_rule_is_the_contacts_own()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_same('', pg_local_order_contact_scope_sql(array('id' => 5, 'role' => $role), 'c.id'), 'every contact from the manager role up');
	}

	pg_assert_same(' AND (' . pg_contact_owner_sql(5, 'c.id') . ')', pg_local_order_contact_scope_sql(array('id' => '5', 'role' => '3'), 'c.id'), 'the contacts of the groups given to the person');
	pg_assert_same(' AND (' . pg_contact_owner_sql(5, 'c.id') . ')', pg_local_order_contact_scope_sql(array('id' => 5), 'c.id'), 'a row without a role is the user role');
}
