<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a contact is named in the order of its own country: the order
 * screen's text, and every SELECT whose row pg_contact_heading_name()
 * (includes/fn/contacts.php) names reads the contact's business_country.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

// The PHP files of the software that hold one of the names, path => source.
function contact_name_country_test_sources($names)
{
	static $sources = null;

	if ($sources === null) {
		$sources = array();
		$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
			function ($file) {
				return $file->isDir() ? !in_array($file->getFilename(), array('vendor', 'node_modules', 'assets', 'data', 'language'), true) : ($file->getExtension() === 'php');
			}));

		foreach ($files as $file) {
			$source = (string) file_get_contents($file->getPathname());

			if (strpos($source, 'contact') !== false) {
				$sources[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $source;
			}
		}
	}

	return array_filter($sources, function ($source) use ($names) {
		return preg_match('/\b(?:' . implode('|', $names) . ')\s*\(/', $source) === 1;
	});
}

// The named functions of a source and the code outside them ('' as its
// name): each with the names it calls and the text of its string literals,
// a statement an item.
function contact_name_country_test_parts($source)
{
	$parts = array('' => array('calls' => array(), 'strings' => array()));
	$name = '';
	$depth = 0;
	$opened = 0;
	$text = '';
	$tokens = token_get_all($source);

	foreach ($tokens as $i => $token) {
		$kind = is_array($token) ? $token[0] : $token;

		if (($kind === T_FUNCTION) && ($name === '') && is_array($tokens[$i + 2] ?? null) && ($tokens[$i + 2][0] === T_STRING)) {
			$name = $tokens[$i + 2][1];
			$opened = $depth;
			$parts[$name] = array('calls' => array(), 'strings' => array());
		} elseif (($kind === T_STRING) && (($tokens[$i + 1] ?? '') === '(') && ($token[1] !== $name)) {
			$parts[$name]['calls'][$token[1]] = true;
		} elseif (($kind === T_CONSTANT_ENCAPSED_STRING) || ($kind === T_ENCAPSED_AND_WHITESPACE)) {
			$text .= ' ' . $token[1];
		} elseif (in_array($kind, array('{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) {
			$depth++;
		}

		if (in_array($kind, array(';', '{', '}'), true)) {
			$parts[$name]['strings'][] = $text;
			$text = '';
		}

		if ($kind === '}') {
			$depth--;

			if (($name !== '') && ($depth === $opened)) {
				$name = '';
			}
		}
	}

	$parts[$name]['strings'][] = $text;

	return $parts;
}

// Whether a statement reads the names of contacts to call one by them.
function contact_name_country_test_reads($text)
{
	return (preg_match('/\bSELECT\b/', $text) === 1)
		&& (preg_match('/\b(?:FROM|JOIN)\s+contacts\b/', $text) === 1)
		&& (preg_match('/\bfirst_name\b/', $text) === 1)
		&& (preg_match('/\bcompany\b/', $text) === 1);
}

function test_contact_name_country_order_screen()
{
	pg_assert_same('Nagy János', pg_order_view_contact_text(7, 'János', 'Nagy', 'Kodpen', '', 'HU'), 'a contact of Hungary');
	pg_assert_same('Nagy János', pg_order_view_contact_text(7, 'János', 'Nagy', 'Kodpen', '', 'Hungary'), 'its country by name');
	pg_assert_same('Ayşe Yılmaz', pg_order_view_contact_text(7, 'Ayşe', 'Yılmaz', '', '', 'TR'), 'a contact of Türkiye');
	pg_assert_same('Kodpen', pg_order_view_contact_text(7, '', '', 'Kodpen', 'a@example.com', 'HU'), 'no name: the company');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_true(strpos($source, 'contacts.business_country AS contact_country') !== false, 'read with the contact');
	pg_assert_same(
		substr_count($source, 'pg_order_view_contact_text('),
		substr_count($source, '$contact_email_address, $contact_country)'), 'the card and the head hand it on');
}

// The callers are found in the source, not listed: a function (or the code
// of a screen) that names a contact, itself or through a function that hands
// the row on, and reads the contact in its own SELECT.
function test_contact_name_country_every_select_beside_a_caller()
{
	$names = array('pg_contact_heading_name' => 'pg_contact_heading_name');
	$found = 0;
	$forgot = array();

	foreach (contact_name_country_test_sources($names) as $source) {
		foreach (contact_name_country_test_parts($source) as $name => $part) {
			// One that reads the row itself is no way for another's row.
			if (($name !== '') && isset($part['calls']['pg_contact_heading_name']) && !array_filter($part['strings'], 'contact_name_country_test_reads')) {
				$names[$name] = $name;
			}
		}
	}

	pg_assert_true(isset($names['ws_contact_ref_text'], $names['pg_order_view_contact_text']), 'the functions a row is handed to are found');

	foreach (contact_name_country_test_sources($names) as $file => $source) {
		foreach (contact_name_country_test_parts($source) as $name => $part) {
			if (!array_intersect_key($names, $part['calls'])) {
				continue;
			}

			foreach (array_filter($part['strings'], 'contact_name_country_test_reads') as $text) {
				$found++;

				if (strpos($text, 'business_country') === false) {
					$forgot[] = $file . ' ' . (($name !== '') ? $name . '()' : 'the screen');
				}
			}
		}
	}

	pg_assert_true($found >= 20, 'the SELECTs are found (' . $found . ')');
	pg_assert_same(array(), $forgot, 'a SELECT that names a contact reads its country');
}

// The rows read in one function and named in another.
function test_contact_name_country_rows_read_elsewhere()
{
	foreach (array('', 'my_contacts_by_business_address', 'my_contacts_by_home_address', 'all_duplicate_contacts') as $filter) {
		pg_assert_same(1, substr_count(pg_contact_list_select($filter), 'contacts.business_country,'), 'the contact list, once: ' . $filter);
	}

	foreach (array(
		'includes/fn/user_list.php'               => 'contacts.business_country as contact_country',
		'includes/fn/person_records.php'          => 'email_address, business_country, member_id',
		'includes/api/resources/cart_quotes.php'  => 'c.company, c.business_country, o.order_number',
		'includes/explorer/handle_file_usage.php' => 'company, email_address, business_country',
		'includes/erp/accounts.php'               => 'c.company, c.business_country," . ($groups',
		'includes/panel/search.php'               => 'contacts.email_address, contacts.business_country,',
	) as $file => $columns) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $columns) !== false, $file . ' reads the country');
	}

	pg_assert_same('Nagy János · Kodpen', pg_cart_quote_contact_text(array('first_name' => 'János', 'last_name' => 'Nagy', 'company' => 'Kodpen', 'business_country' => 'HU')), 'a cart quote');
}
