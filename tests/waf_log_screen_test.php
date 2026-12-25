<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Firewall Log screen (view_waf_log.php): a read the database
 * refused or cut off is told as such, never as a zero or an empty period.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function waf_log_screen_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_waf_log.php');
}

// One search box: the address's, which also narrows the figures.
function test_waf_log_screen_has_one_search_box()
{
	$source = waf_log_screen_test_source();

	pg_assert_same(1, substr_count($source, 'type="search"'), 'one box');
	pg_assert_contains('name="search" id="search"', $source, 'the one the links and mails fill');
	pg_assert_false(strpos($source, 'data-pg-list-search') !== false, 'no second box over the rows alone');
}

function test_waf_log_screen_unread_summary_is_no_zero()
{
	$source = waf_log_screen_test_source();

	pg_assert_false(strpos($source, "'rows_stored' => 0") !== false, 'no zeros stand in for a failed summary');
	pg_assert_contains("(\$summary === null) ? '—' : pg_format_number((int) \$summary[\$key], 0)", $source, 'a figure not read is a dash');

	foreach (array('total', 'rows_stored', 'blocked', 'would_block', 'addresses') as $key) {
		pg_assert_contains("\$figure('" . $key . "')", $source, 'the figure ' . $key . ' goes through it');
		pg_assert_false(strpos($source, "pg_format_number((int) \$summary['" . $key . "']") !== false, $key . ' is printed nowhere else');
	}
}

// The notice is made after the last read it speaks of: made earlier, it
// would stand on every visit.
function test_waf_log_screen_unread_notice_follows_the_reads()
{
	$source = waf_log_screen_test_source();
	$notice = strpos($source, '$unread_notice = ');

	pg_assert_true($notice !== false, 'the notice exists');
	pg_assert_contains("(\$summary === null || !\$suspects_read || !\$bans_read || \$list_unread)", $source, 'each read counts');

	foreach (array('$summary = $summary_result', '$flag_result = db_q(', '$order_result = ', '$ban_result = db_q(', '$list_page = ') as $read) {
		$at = strpos($source, $read);
		pg_assert_true($at !== false && $at < $notice, $read . ' comes before the notice');
	}

	pg_assert_true(strpos($source, 'echo $unread_notice') < strpos($source, '// Summary cards.'), 'it stands above the cards');
}

// Without the summary the list's own count says whether the period is empty.
function test_waf_log_screen_empty_period_is_a_count_that_was_read()
{
	$source = waf_log_screen_test_source();

	pg_assert_contains("(\$list_page !== false && (int) \$list_page['total'] === 0)", $source);
	pg_assert_same(1, substr_count($source, "(int) \$summary['rows_stored'] === 0"), 'the sentences and the sort menu ask $no_events');
}

// "None of the flagged addresses ..." is only said when every sign was read,
// and a failed MAX() read is not handed to mysqli_fetch_assoc().
function test_waf_log_screen_unread_signs_give_no_all_clear()
{
	$source = waf_log_screen_test_source();

	pg_assert_contains("} elseif (\$suspects_read && \$flagged && \$mode === 'monitor') {", $source);
	pg_assert_false(strpos($source, 'mysqli_fetch_assoc(mysqli_query(') !== false, 'the result is checked first');
}
