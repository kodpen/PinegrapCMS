<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests along the year of an association that collects dues: a membership
 * sold at the counter to nobody is said, and a member whose account was
 * disabled gets no expiration warning.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership.php');

// A year's membership sold at the till to a walk-in customer, or to an
// accounting account without a contact, reaches nobody: the money was taken
// and the sale said nothing.
function test_association_dues_counter_sale_to_nobody_is_said()
{
	$dues = array(array('membership_renewal' => 365, 'quantity' => 1, 'grant_private_access' => 0, 'private_folder' => 0));
	$folder = array(array('membership_renewal' => 0, 'quantity' => 1, 'grant_private_access' => 1, 'private_folder' => 12));

	$said = pg_local_order_rights_warnings(0, 0, $dues);
	pg_assert_same(1, count($said), 'no contact: the membership is named');
	pg_assert_contains('membership', $said[0]);
	pg_assert_same(array(), pg_local_order_rights_warnings(7, 0, $dues), 'a contact without an account is a member all the same');

	$said = pg_local_order_rights_warnings(7, 0, $folder);
	pg_assert_same(1, count($said), 'no account: the folder access is named');
	pg_assert_contains('folder', $said[0]);
	pg_assert_same(array(), pg_local_order_rights_warnings(7, 3, $folder), 'the account opens it');

	pg_assert_same(2, count(pg_local_order_rights_warnings(0, 0, array_merge($dues, $folder))), 'both');
	pg_assert_same(array(), pg_local_order_rights_warnings(0, 0, array(array('membership_renewal' => 0, 'quantity' => 2))), 'a sale of goods says nothing');
}

function test_association_dues_counter_sale_carries_the_warning()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');

	pg_assert_contains("'warnings' => pg_local_order_rights_warnings(\$contact_id, \$buyer_id, \$site_lines),", $source, 'the sale\'s result starts with them');
	pg_assert_same(1, preg_match("/if \(!\\\$erp\) \{\s+return local_sale_ok\('', array\('result' => \\\$result, 'level' => empty\(\\\$result\['warnings'\]\)/", $source), 'with the ERP off too');
}

// A member who died or was put out has a disabled account: the job still
// wrote to the address that the membership was about to end.
function test_association_dues_no_warning_to_a_disabled_account()
{
	$sql = pg_membership_warning_account_sql(true);

	pg_assert_contains('user.user_contact = contacts.id', $sql, 'the member\'s own account');
	pg_assert_contains('user_disabled_at > 0', $sql, 'a disabled one stops the warning');
	pg_assert_contains('user_disabled_at = 0', $sql, 'unless another account of the contact is open');
	pg_assert_same('', pg_membership_warning_account_sql(false), 'before the column is there nobody is left out');

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/membership_job.php');
	pg_assert_same(2, substr_count($job, '" . $warning_account_sql'), 'the members warned and the count of those missed');
}
