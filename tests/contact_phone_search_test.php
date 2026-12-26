<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for finding a contact by its phone numbers in the panel's search box
 * and the Workspace's (pg_contact_phone_search_sql(), the contact entry of
 * ws_record_kinds()): any spelling, enough digits, the reader's own contacts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_phone_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

// Both boxes' conditions of the kind contact.
function _cps_sql($query)
{
	return array(
		'panel'     => pg_panel_search_record_sql('contact', $query, ''),
		'workspace' => ws_record_search_where('contact', $query, function ($names, $exact, $words) {
			return ws_ref_search_like_sql($words, $names, $exact, '');
		}),
	);
}

function test_contact_phone_search_any_spelling_in_every_phone()
{
	foreach (array(
		'2079460011' => array('+44 20 7946 0011', '020 7946 0011'),
		'2125550147' => array('+1 212 555 0147', '(212) 555-0147'),
		'5321112233' => array('+90 532 111 22 33', '0532 111 22 33'),
	) as $digits => $spellings) {
		foreach ($spellings as $typed) {
			foreach (_cps_sql($typed) as $box => $sql) {
				foreach (array('mobile_phone', 'business_phone', 'home_phone') as $column) {
					$holds = strpos($sql, pg_sms_number_sql('contacts.' . $column) . " LIKE '%" . $digits . "%'") !== false;
					pg_assert_true($holds, $typed . ', ' . $column . ', ' . $box);
				}
			}
		}
	}
}

// Fewer digits than the contact list's own phone search takes would match
// half the table.
function test_contact_phone_search_leaves_short_numbers_and_words_alone()
{
	foreach (array('55', '555014', '0958', 'Jane Smith', 'jane@example.com', '%', '+') as $typed) {
		pg_assert_same('(0 = 1)', pg_contact_phone_search_sql($typed), $typed);
	}
}

// The condition is closed in brackets, so the reader's groups narrow all of it.
function test_contact_phone_search_keeps_the_readers_scope()
{
	pg_assert_same(' AND ' . pg_contact_owner_sql(5, 'contacts.id'), ws_record_search_scope('contact', array('id' => 5, 'role' => 3)));

	foreach (_cps_sql('+1 212 555 0147') as $box => $sql) {
		$depth = 0;
		$closed = 0;

		foreach (str_split((string) preg_replace("/'[^']*'/", "''", $sql)) as $at => $char) {
			$depth += ($char === '(') ? 1 : (($char === ')') ? -1 : 0);
			$closed += ($depth === 0) ? 1 : 0;
		}

		pg_assert_same('(', $sql[0], $box);
		pg_assert_same(array(0, 1), array($depth, $closed), 'one pair of brackets around it, ' . $box);
	}
}
