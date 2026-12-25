<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address of an ERP account beside its contact's
 * (includes/fn/erp_account_address.php): when the two differ, what is said
 * and offered, who may take it over, and that it is told of once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

function test_erp_account_address_offered()
{
	pg_assert_same('new@example.com', pg_erp_address_offered('old@example.com', 'new@example.com'), 'the contact moved');
	pg_assert_same('new@example.com', pg_erp_address_offered('', ' new@example.com '), 'an account without an address');
	pg_assert_same('', pg_erp_address_offered(' Ann@Example.com', 'ann@example.COM '), 'letter case and outer spaces');
	pg_assert_same('', pg_erp_address_offered('old@example.com', ''), 'an emptied contact address');
	pg_assert_same('', pg_erp_address_offered('old@example.com', null), 'a contact without one');
	pg_assert_same('', pg_erp_address_offered('old@example.com', 'ann at example.com'), 'not an address');
	pg_assert_same('', pg_erp_address_offered('old@example.com', str_repeat('a1', 32)), 'an erased person');
	pg_assert_same('muller@example.com', pg_erp_address_offered('müller@example.com', 'muller@example.com'), 'another letter is another address');

	if (pg_email_idn_ready()) {
		pg_assert_same('', pg_erp_address_offered('info@xn--r8jz45g.jp', 'info@例え.jp'), 'one domain in two spellings');
	}
}

function test_erp_account_address_text()
{
	$address = array('title' => 'Harbor', 'own' => 'old@example.com', 'invoice' => '', 'offered' => 'new@example.com');

	pg_assert_contains('new@example.com', pg_erp_account_address_text($address));
	pg_assert_same(pg_erp_account_address_text($address), pg_erp_account_address_text($address, true), 'invoices go to the account\'s address');

	// With an invoice address the account's own address takes the other mails.
	$address['invoice'] = 'books@example.com';
	$text = pg_erp_account_address_text($address, true);
	pg_assert_contains('old@example.com', $text, 'where the reminders go');
	pg_assert_contains('new@example.com', $text);
	pg_assert_true($text !== pg_erp_account_address_text($address), 'the letter is not an invoice');

	$bare = array('own' => '') + $address;
	pg_assert_same(4, count(array_unique(array(
		pg_erp_account_address_text($address), pg_erp_account_address_text($address, true), pg_erp_account_address_text($bare), pg_erp_account_address_text($bare, true),
	))), 'an account without an address has words of its own');
}

function test_erp_account_address_notice()
{
	$address = array('title' => 'Harbor', 'own' => 'old@example.com', 'invoice' => '', 'offered' => 'o\'new"<b>@example.com');

	pg_assert_same('', pg_erp_account_address_html(null, true), 'nothing to say');
	pg_assert_contains('value="' . h($address['offered']) . '"', pg_erp_account_address_html($address, true), 'the button sends the address it shows');
	pg_assert_false(strpos(pg_erp_account_address_html($address, true), '<b>'), 'escaped');
	pg_assert_contains(' form="other"', pg_erp_account_address_html($address, true, false, 'other'));

	$read = pg_erp_account_address_html($address, false);
	pg_assert_contains(h($address['offered']), $read, 'who may not edit still reads it');
	pg_assert_false(strpos($read, '<button'), 'without the button');
}

function test_erp_account_address_may_use()
{
	pg_assert_true(pg_erp_account_address_may_use(array('role' => 2)));
	pg_assert_true(pg_erp_account_address_may_use(array('role' => 3, 'manage_erp' => 1, 'manage_erp_readonly' => 0)));
	pg_assert_false(pg_erp_account_address_may_use(array('role' => 3, 'manage_erp' => 1, 'manage_erp_readonly' => 1)), 'the read-only accountant');
	pg_assert_false(pg_erp_account_address_may_use(array('role' => 3)), 'without the ERP right');
	pg_assert_false(pg_erp_account_address_may_use(null));
	pg_assert_false(pg_erp_account_address_use(1, array('role' => 3), 'new@example.com')['success'], 'the press asks before it reads');
}

function test_erp_account_address_recipient_follows()
{
	pg_assert_same('new@example.com', pg_erp_address_followed('Old@example.com', 'old@example.com', 'new@example.com'));
	pg_assert_same('new@example.com, boss@example.com', pg_erp_address_followed('old@example.com; boss@example.com', 'old@example.com', 'new@example.com'), 'the others stay');
	pg_assert_same('books@example.com', pg_erp_address_followed('books@example.com', 'old@example.com', 'new@example.com'), 'the invoice address stays');
	pg_assert_same('new@example.com', pg_erp_address_followed('old@example.com, new@example.com', 'old@example.com', 'new@example.com'), 'named once');
	pg_assert_same('boss@example.com', pg_erp_address_followed('boss@example.com', '', 'new@example.com'));
	pg_assert_same('', pg_erp_address_followed(' ', 'old@example.com', 'new@example.com'), 'an empty box stays empty');
}

function test_erp_account_address_told_once()
{
	$accounts = array(
		4 => array('title' => 'A <b>', 'own' => 'a@example.com', 'offered' => 'New@example.com'),
		5 => array('title' => 'B', 'own' => '', 'offered' => 'b@example.com'),
	);
	$told = function ($address) {
		return array(array('object_id' => '4', 'detail' => json_encode(array('mark' => pg_erp_address_mark($address, 'key')))));
	};

	pg_assert_same(array(4, 5), array_keys(pg_erp_account_addresses_new($accounts, array(), 'key')), 'nobody was told of yet');
	pg_assert_same(array(5), array_keys(pg_erp_account_addresses_new($accounts, $told('new@example.com'), 'key')), 'told of with this address');
	pg_assert_same(array(4, 5), array_keys(pg_erp_account_addresses_new($accounts, $told('older@example.com'), 'key')), 'the contact moved again');
	pg_assert_same(array(4, 5), array_keys(pg_erp_account_addresses_new($accounts, array(array('object_id' => '4', 'detail' => '')), 'key')), 'a line without a mark');
	pg_assert_same(1, preg_match('/^[0-9a-f]{4}$/', pg_erp_address_mark('new@example.com', 'key')), 'too short to name an address');

	pg_assert_same('', pg_erp_account_addresses_digest_html(array()));

	if (defined('HOSTNAME_SETTING') && defined('URL_SCHEME') && defined('PATH')) {
		$html = pg_erp_account_addresses_digest_html($accounts);
		pg_assert_contains('A &lt;b&gt;', $html);
		pg_assert_false(stripos($html, 'new@example.com'), 'the addresses stay in the panel');
	}
}

// The line is kept once the digest has gone out, not before.
function test_erp_account_address_told_after_the_send()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

	$source = pg_test_function_source('erp_overdue_send');
	$told = strpos($source, 'pg_erp_account_addresses_told(');

	pg_assert_true(($told !== false) && ($told > strpos($source, "if (\$result['email'])")) && ($told > strpos($source, 'erp_overdue_notify_digest_html(')));
}

function test_erp_account_address_list_filter()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

	pg_assert_same('address', pg_erp_account_list_filter('address'));
	pg_assert_contains('pg_erp_account_addresses()', pg_test_function_source('pg_erp_account_list_address_ids'), 'the filter asks the shared question');
}

function test_erp_account_address_in_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

	pg_assert_same('NULL', erp_api_account_contact_email_sql(array('erp:read'), array('id' => 1, 'role' => 0)), 'a key without customers:read');

	$all = erp_api_account_contact_email_sql(array('customers:read', 'erp:read'), array('id' => 1, 'role' => 2));
	pg_assert_contains('c.id = a.contact_id', $all);
	pg_assert_false(strpos($all, 'users_contact_groups_xref'), 'a manager opens every contact');
	pg_assert_contains("user_id = '7'", erp_api_account_contact_email_sql(array('customers:read', 'erp:read'), array('id' => 7, 'role' => 3)), 'a user only those of their groups');
	pg_assert_same('string?', erp_api_account_schema()['contact_email']);
}

// The assistant reads without an application: it gives the person who asked.
function test_erp_account_address_for_the_asker()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

	$before = api_current_scopes();
	api_current_scopes(array('customers:read', 'erp:read'));
	$manager = erp_api_account_select(array('id' => 1, 'role' => 1));
	$clerk = erp_api_account_select(array('id' => 7, 'role' => 3));
	api_current_scopes($before);

	pg_assert_false(strpos($manager, 'users_contact_groups_xref'), 'a manager reads every contact');
	pg_assert_contains("user_id = '7'", $clerk, 'a clerk those of their own groups');

	foreach (array('erp_api_accounts_list', 'erp_api_accounts_get') as $handler) {
		pg_assert_same($handler . '_for', ws_report_ai_runner($handler), $handler);
	}
}
