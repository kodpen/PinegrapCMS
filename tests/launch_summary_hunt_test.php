<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the agency summary: the customer's page
 * (launch_summary.php), the "Agency summary" drawer
 * (assets/js/pg_dash_cards_launch.js) and the lines' state
 * (includes/fn/launch_summary.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');

function launch_summary_hunt_test_page()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/launch_summary.php');
}

function launch_summary_hunt_test_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_launch.js');
}

// The customer's page drew each line and step in the one-line list head, so
// a line longer than the column ("Please send the full legal name of the
// company as it should appear ...") ended in an ellipsis: the customer could
// not read what was asked. On a phone even "Which domain should the site
// use?" was cut. Every head on the page wraps.
function test_launch_summary_hunt_page_heads_wrap()
{
	$page = launch_summary_hunt_test_page();

	pg_assert_same(0, preg_match_all('/class="pg-list-row-head"/', $page), 'no head keeps its title on one line');
	pg_assert_same(3, preg_match_all('/class="pg-list-row-head pg-list-row-head-wrap"/', $page), 'the step, the text line and the file line heads wrap');
}
