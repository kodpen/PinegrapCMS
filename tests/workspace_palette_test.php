<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace search box (includes/workspace/palette.php): where
 * a found message says it was written, the order of the people an @ search
 * lists, and the task search the Tasks group reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A direct message's channel row has no name: its lines name the other
// person, never a bare "#".
function test_workspace_palette_where_names_a_direct_message()
{
	pg_assert_same('#sales', ws_palette_where(array('kind' => 'public', 'name' => 'sales'), ''), 'a channel by its name');
	pg_assert_same('#plans', ws_palette_where(array('kind' => 'private', 'name' => 'plans'), ''), 'a private channel too');
	pg_assert_same('Ayşe Yılmaz', ws_palette_where(array('kind' => 'direct', 'name' => ''), 'Ayşe Yılmaz'), 'a direct message by the other person');
	pg_assert_same(lang('Direct message'), ws_palette_where(array('kind' => 'direct', 'name' => ''), ''), 'nobody else in it');

	$source = pg_test_function_source('ws_palette_message_items');

	pg_assert_contains('ws_palette_where(', $source, 'the message lines name their place through it');
	pg_assert_contains('ws_direct_other_id(', $source, 'the other person of a direct message');
}
