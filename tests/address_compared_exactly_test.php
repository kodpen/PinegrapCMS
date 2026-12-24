<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person or an account taken by an e-mail address is compared exactly with
 * the stored address, through one function: pg_email_address_sql(), or
 * pg_email_addresses_sql() for several addresses. Every comparison of an
 * address column written beside it is listed here with its reason, so a new
 * lookup that misses the function fails. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The comparisons of an address column (or of a user name, which may be an
 * address) with a given value that a source writes itself.
 *
 * @param string $source
 * @return string[]
 */
function address_exact_test_lookups($source)
{
	$columns = '(?:user_email|user_username|email_address|billing_email_address|recipient_email_address|customer_email|from_email|party_email|approver_email|email)';

	preg_match_all('/(?:(?:WHERE|AND|OR|ON|\|\|)\s+|(?:\[\]\s*=\s*|array\()")[^\S\n]*(?:\(|NOT\s|\s)*(?:BINARY\s+|LOWER\(|TRIM\()*`?(?:[a-z_]+\.)?' . $columns . '`?\)*\s*(?:=|IN)\s*\(?(?:\?|\'?"\s*\.|\'\s*\.)/', $source, $found);

	return $found[0];
}

function test_address_exact_scan_sees_a_lookup()
{
	foreach (array(
		'WHERE user_email = ?', 'WHERE user.user_email = \'" . e($a) . "\'', "AND (email_address = ?)", 'OR ((email_address = ?) AND',
		'WHERE LOWER(email) = \'" . e($a) . "\'', "WHERE\n                email_address IN (\" . \$in . \")", '|| ((email_address = ?)',
		'$where[] = "email = \'" . e($a) . "\'"',
	) as $lookup) {
		pg_assert_same(1, count(address_exact_test_lookups($lookup)), $lookup);
	}

	foreach (array('WHERE " . pg_email_address_sql(\'user_email\', $a)', "SET email_address = ?", "WHERE email_address != ''", 'WHERE contacts.id = ?') as $other) {
		pg_assert_same(0, count(address_exact_test_lookups($other)), $other);
	}
}

function test_address_exact_every_lookup_asks_the_function()
{
	// file => how many it writes itself, and why that is right.
	$left = array(
		// The name a new account gets: one that only looks taken is numbered.
		'includes/fn/core.php'                  => 1,
		// Its unique key folds accents, so the row the insert met is read alike.
		'includes/fn/application_reviewers.php' => 1,
		// A list staff read: where the company's old address is still in use.
		'includes/fn/company_address_left.php'  => 1,
		// The rows of one request; pg_support_request_item_visible() then
		// compares each exactly.
		'includes/fn/support_requests.php'      => 1,
		// How many mails and messages one sender sent within the hour.
		'includes/workspace/mail.php'           => 1,
		'includes/workspace/mail_phone.php'     => 1,
		// An AI agent's alias, never an address.
		'includes/workspace/mcp.php'            => 1,
		// The account signed in to an installation before its upgrade.
		'install/index.php'                     => 1,
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|includes/(phpmailer|migrations|templates|local|vendor))/~', $path)) {
			continue;
		}

		$lookups = address_exact_test_lookups((string) file_get_contents($file->getPathname()));

		if ($lookups) {
			$found[$path] = count($lookups);
		}
	}

	ksort($found);
	ksort($left);
	pg_assert_same($left, $found);
}
