<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who reads a bell line meant for an account that can no longer
 * sign in (includes/fn/bell_readers.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bell_readers.php');

function test_bell_readers()
{
	$rows = array(
		array('user_id' => 1, 'user_role' => 0, 'user_disabled_at' => 0),
		array('user_id' => 2, 'user_role' => 1, 'user_disabled_at' => 0),
		array('user_id' => 3, 'user_role' => 0, 'user_disabled_at' => 1798000000),
	);

	pg_assert_same(array(2), pg_bell_readers_pick(array(2, 9), $rows, 1), 'the person it is meant for');
	pg_assert_same(array(1, 2), pg_bell_readers_pick(array(9), $rows, 1), 'a deleted account: everybody who opens the screen');
	pg_assert_same(array(1, 2), pg_bell_readers_pick(array(3), $rows, 1), 'a switched off account is nobody');
	pg_assert_same(array(1), pg_bell_readers_pick(array(2), $rows, 0), 'a person whose role no longer opens the screen');
	pg_assert_same(array(1), pg_bell_readers_pick(array(1, 1), $rows, 0), 'each once');
}

function test_bell_lines_ask_for_their_readers()
{
	foreach (array('pg_page_bundle_bell', 'pg_launch_summary_bell', 'pg_proto_comment_bell', 'pg_proto_verdict_bell') as $function) {
		pg_assert_contains('pg_bell_readers(', pg_test_function_source($function), $function);
	}
}
