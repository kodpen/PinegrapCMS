<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stand-ins of includes/fn/contact_account.php for a helper that runs a
 * reader over made-up accounts: $GLOBALS['contact_accounts'] holds contact
 * number => its account ids, each of them the contact's, the first the one
 * their card names. $GLOBALS['undecided_accounts'] holds, in the same way,
 * those nobody can tell the holder of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// The product's file, loaded by its callers, stays empty beside these.
require_once(__DIR__ . '/stand_in_files.php');
pg_test_stand_in_files(array('/includes/fn/contact_account.php'));

function pg_contact_account_all($contact_id) { return $GLOBALS['contact_accounts'][(int) $contact_id] ?? array(); }
function pg_contact_accounts_all(array $contact_ids) { return array_filter(array_combine($contact_ids, array_map('pg_contact_account_all', $contact_ids))); }
function pg_contact_accounts_theirs(array $account_ids) { return array_values(array_filter($account_ids, 'pg_contact_of_account')); }
function pg_contact_account_id($contact_id) { return pg_contact_account_all($contact_id)[0] ?? 0; }
function pg_contact_account($contact_id)
{
	$id = pg_contact_account_id($contact_id);
	$undecided = $id ? array() : ($GLOBALS['undecided_accounts'][(int) $contact_id] ?? array());

	return array('state' => $id ? 'theirs' : ($undecided ? 'undecided' : 'none'), 'id' => $id, 'accounts' => $undecided, 'repair' => false);
}
function pg_contact_accounts(array $contact_ids)
{
	return array_filter(array_combine($contact_ids, array_map('pg_contact_account', $contact_ids)), function ($told) { return $told['state'] !== 'none'; });
}
function pg_contact_account_of_order(array $order) { return pg_contact_account($order['contact_id'] ?? 0); }
function pg_contact_account_earlier_sql($column) { return ''; }
function pg_contact_account_holder($account_id, $contact_id)
{
	if ((int) $contact_id <= 0) {
		return '';
	}

	return in_array((int) $account_id, pg_contact_account_all($contact_id), true) ? 'theirs'
		: (in_array((int) $account_id, pg_contact_account($contact_id)['accounts'], true) ? 'undecided' : 'earlier');
}
function pg_contact_of_account($account_id)
{
	foreach ($GLOBALS['contact_accounts'] ?? array() as $contact_id => $accounts) {
		if (in_array((int) $account_id, $accounts, true)) {
			return $contact_id;
		}
	}

	return 0;
}
