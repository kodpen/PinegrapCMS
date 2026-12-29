<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people who save the Decisions tab at the same moment: the second one's
 * save writes no row whose decision is no longer the one its page showed
 * (pg_application_decide(), includes/fn/application_decisions.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_application_decide_leaves_a_row_decided_meanwhile()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/application_decide_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));
	pg_assert_same(array('1 by 30', '2 by 30', '2 by 40', '0 by 0'), $got['stored'], 'a decision made meanwhile stays');
	pg_assert_same(array('changed' => 1, 'overtaken' => 1, 'called' => array()), $got['result']);
}

function test_application_decide_is_told_what_the_page_showed()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');

	pg_assert_contains("pg_application_decide(\$ap_program, \$ap_eids, \$ap_code, (int) \$user['id'], \$ap_shown)", $page);
	pg_assert_contains("\$ap_overtaken += \$ap_result['overtaken'];", $page);
}
