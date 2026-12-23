<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A volunteer programme's coordinator whose account was disabled gets no
 * more of its mail: a volunteer who pauses or leaves, a document running
 * out, both of which name the volunteer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_a_disabled_coordinator_is_not_mailed()
{
	foreach (array('volunteer_signup.php', 'volunteer_messages.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);

		pg_assert_true(preg_match_all('/"SELECT user_email FROM user[^\n]*/', $source, $queries) > 0, $file . ' reads the coordinators\' addresses');

		foreach ($queries[0] as $query) {
			pg_assert_contains('pg_user_enabled_sql()', $query, $file . ' leaves a disabled account out');
		}
	}
}
