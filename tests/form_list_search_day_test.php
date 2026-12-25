<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_sw_list_search_day() and pg_sw_list_search_found()
 * (includes/fn/widgets_list_search.php): a day typed into a list's search
 * box the way the page prints it finds the answers that store it, in the
 * order of the page's own dates, and a text that is no day asks nothing more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');

// The day of each country's writing: Portugal, the United States, Germany,
// Czechia, Hungary, Japan, Sweden, an Arabic keyboard.
function test_list_search_day_follows_the_pages_dates()
{
	foreach (array(
		array('4/3/2027', 'j/n/Y', '2027-03-04'),
		array('04/03/2027', 'j/n/Y', '2027-03-04'),
		array('4/3/2027', 'n/j/Y', '2027-04-03'),
		array('4.3.2027', 'j.n.Y', '2027-03-04'),
		array('4-3-2027', 'j/n/Y', '2027-03-04'),
		array('4. 3. 2027', 'j. n. Y', '2027-03-04'),
		array('4.3.2027.', 'j.n.Y.', '2027-03-04'),
		array('2027. 3. 4.', 'Y. n. j.', '2027-03-04'),
		array('2027/3/4', 'Y/n/j', '2027-03-04'),
		array('2027/3/4', 'j/n/Y', '2027-03-04'),
		array('2027-3-4', 'Y-m-d', '2027-03-04'),
		array(' 4/3/2027 ', 'j/n/Y', '2027-03-04'),
		array('٤/٣/٢٠٢٧', 'j/n/Y', '2027-03-04'),
		array('29/2/2028', 'j/n/Y', '2028-02-29'),
	) as $case) {
		pg_assert_same($case[2], pg_sw_list_search_day($case[0], $case[1]), $case[0] . ' as ' . $case[1]);
	}
}

function test_list_search_day_refuses_what_is_no_day()
{
	foreach (array('', '4/3', '4/3/27', '29/2/2027', '31/4/2027', '13/13/2027', '4/3/20271', '4 March 2027', '+351 912 345 678', '1.284.5000', '2027-03-04 10:00', 'Inês', "4/3/2027' OR 1", "\xC3\x28") as $typed) {
		pg_assert_same('', pg_sw_list_search_day($typed, 'j/n/Y'), 'no day: ' . $typed);
	}
}

function test_list_search_found_adds_the_stored_day()
{
	pg_assert_same("(TYPED OR fd_q.data LIKE '2027-03-04%')", pg_sw_list_search_found('TYPED', 'fd_q.data', '4/3/2027', 'j/n/Y'));
	pg_assert_same('TYPED', pg_sw_list_search_found('TYPED', 'fd_q.data', 'Inês', 'j/n/Y'), 'a word asks what it asked before');
}

// The list asks it with the format its own dates are printed in.
function test_list_search_day_is_asked_by_the_list()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = strpos($widget, 'function _render_system_widget_form_list(');
	$widget = substr($widget, $start, strpos($widget, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("pg_sw_list_search_found(\$q_found, 'fd_q.data', \$search_query, pg_sw_default_date_format('date'))", $widget);
}
