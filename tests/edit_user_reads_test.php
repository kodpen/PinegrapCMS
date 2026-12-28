<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Edit User reads the ticks of the calendars and of the contact
 * groups once each, whatever their number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_edit_user_reads_the_ticks_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');

	foreach (array('calendars' => 'calendar', 'contact_groups' => 'contact_group') as $type => $item) {
		$read = strpos($source, "array_flip(get_items_user_can_edit('" . $type . "', \$_GET['id']))");
		$loop = strpos($source, 'while ($' . $item . ' = mysqli_fetch_assoc($result))');

		pg_assert_true(($read !== false) && ($loop !== false) && ($read < $loop), $type . ' are read before the loop');
		pg_assert_contains('isset($' . $type . '_user_can_edit[$' . $item . "['id']])", $source, $type . ' are asked from what was read');
		pg_assert_same(0, preg_match('/SELECT[^;]*users_' . $type . '_xref/', $source), $type . ' have no query of their own on the screen');
	}
}

function test_items_user_can_edit_knows_the_calendars()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');

	pg_assert_same(1, preg_match("/case 'calendars':\s+\\\$sql_table = 'users_calendars_xref';\s+\\\$sql_columns = 'calendar_id';/", $source));
}
