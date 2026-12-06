<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Performance Log screen (view_performance_log.php): the clear
 * notice, the page names of the status buckets, the filter form keeping the
 * sort of both tables, a sort's tie-breaker and the rounding of averages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function performance_log_screen_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_performance_log.php');
}

// The clear action queues "Performance log data has been cleared." in the
// liveform session. output_notices() only reads it: without remove_form()
// the notice came back on every later visit to the screen.
function test_performance_log_clear_notice_is_shown_once()
{
	$source = performance_log_screen_test_source();

	pg_assert_contains("\$liveform->add_notice(lang('Performance log data has been cleared.'));", $source, 'the clear action queues its notice');
	pg_assert_contains("\$liveform->output_notices()", $source, 'the screen prints the notice');
	$printed = strpos($source, "\$liveform->output_notices()");
	$removed = strpos($source, "\$liveform->remove_form();");
	pg_assert_true($removed !== false && $removed > $printed, 'the form is removed after the notice is printed');
}
