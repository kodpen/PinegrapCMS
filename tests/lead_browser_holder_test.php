<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose a browser of the visitor journey is once the contact it was
 * tied to is gone or its number became somebody else's
 * (includes/fn/lead_journey_store.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_lead_browser_is_its_contacts_while_the_tie_holds()
{
	$got = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/lead_browser_holder_run.php') . ' 2>&1'), true);
	pg_assert_true(is_array($got), 'the helper answers');

	if (!is_array($got) || !empty($got['skipped'])) {
		return;
	}

	$contacts = array_map(function ($visit) {
		return $visit[0];
	}, $got['visit']);
	pg_assert_same(array('there' => 5, 'gone' => 0, 'earlier' => 0, 'since' => 7, 'back' => 8, 'nobody' => 0), $contacts, 'the contact of the next visit');

	pg_assert_same(array($got['visit']['nobody'][1], $got['visit']['nobody'][2]), array($got['visit']['there'][1], $got['visit']['there'][2]), 'a tied browser asks no more than an untied one');
	pg_assert_same(array(4, 3), array_slice($got['visit']['there'], 1), 'the queries of a first and a second page, as before the rule');

	pg_assert_same(array(0, 0), $got['refused'], 'a refusal takes the visits made since the contact went');
	pg_assert_same(array('tie', 'same', 7, 7), $got['tied'], 'the next act of a new holder ties it to them');
	pg_assert_same(array(7, 0), $got['kept'], 'a tie without a day goes by the day of the browser');
}
