<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list of watched tours on the user row (includes/fn/tour.php):
 * writing a key never loses one another tab wrote at the same moment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The body of one function of includes/fn/tour.php.
function tour_watched_list_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/tour.php');
	$from = strpos($source, "\nfunction " . $name . '(');
	$to = ($from === false) ? false : strpos($source, "\nfunction ", $from + 1);

	if ($from === false) {
		return '';
	}

	return ($to === false) ? substr($source, $from) : substr($source, $from, $to - $from);
}

// Two tabs ending two tours at once both read the list, each added its own key
// and wrote the whole list back: the second write dropped the first key, and
// that tour opened itself again on the next visit.  The write now only lands
// on the list it was made from, and is made again from a fresh read if
// another write came first.
function test_tour_watched_list_write_keeps_a_key_written_meanwhile()
{
	$mark = tour_watched_list_test_function('pg_tour_mark');

	pg_assert_true($mark !== '', 'pg_tour_mark() is there');
	pg_assert_contains("AND COALESCE(tours_seen, '') = '\" . e(\$raw) . \"'", $mark, 'the write lands only on the list it was made from');
	pg_assert_contains('mysqli_affected_rows(db::$con)', $mark, 'a write that found the list changed is noticed');
	pg_assert_true((bool) preg_match('/for \(\$try = 0; \$try < 3; \$try\+\+\)/', $mark), 'and made again from a fresh read, a few times at most');
	pg_assert_contains('$next === $raw', $mark, 'a key already last in the list writes nothing');
}

// The list the write is made from: the stored text in, the text to store out.
function test_tour_watched_list_next_text()
{
	pg_assert_same('shell.6', pg_tour_list_text('', 'shell.6'), 'first key');
	pg_assert_same('explorer_files.4,shell.6', pg_tour_list_text('shell.5,explorer_files.4', 'shell.6'), 'an older version is dropped');
	pg_assert_same('shell.6,explorer_files.4', pg_tour_list_text('shell.6,explorer_files.4', 'explorer_files.4'), 'a key already last is unchanged');
	pg_assert_same('shell.6', pg_tour_list_text(' shell.6 , ', 'shell.6'), 'blanks and empty entries go');
}
