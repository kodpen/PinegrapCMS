<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Unsplash connection (includes/fn/unsplash.php): a typed
 * access key's form, its registry row and the cards of its Connections page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/unsplash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

function test_unsplash_key_clean()
{
	$key = 'Zx4mPq8Lw2Tn6Rb0Yc5Kd9Hf3Js7Vg1Na0-exa_ple';

	pg_assert_same($key, pg_unsplash_key_clean($key), 'an access key');
	pg_assert_same($key, pg_unsplash_key_clean("  " . $key . "\n"), 'spaces around it are dropped');
	pg_assert_same('', pg_unsplash_key_clean(''), 'empty');
	pg_assert_same('', pg_unsplash_key_clean('short-key'), 'too short');
	pg_assert_same('', pg_unsplash_key_clean(str_repeat('a', 129)), 'too long');
	pg_assert_same('', pg_unsplash_key_clean('Zx4mPq8Lw2Tn 6Rb0Yc5Kd9Hf3Js7'), 'no space inside');
	pg_assert_same('', pg_unsplash_key_clean('Zx4mPq8Lw2Tn6Rb0Yc5Kd9"><script>'), 'no markup');
	pg_assert_same('', pg_unsplash_key_clean(array($key)), 'not a string');
	pg_assert_same('', pg_unsplash_key_clean(null), 'nothing');
}

function test_unsplash_registry_row()
{
	$rows = pg_connections_registry();

	pg_assert_true(isset($rows['unsplash']), 'Unsplash is a row of the registry');
	pg_assert_same('other', $rows['unsplash']['group'], 'in the group Other');
	pg_assert_same('connections.php', $rows['unsplash']['place'], 'set on its own page of Connections');
	pg_assert_same(array('kind' => 'app', 'key' => pg_unsplash_provider()), $rows['unsplash']['state'], 'connected while its connect_apps row is on');

	pg_assert_same('connected', pg_connections_screen_state($rows['unsplash'], array('apps' => array('unsplash' => true))), 'a stored key');
	pg_assert_same('not_connected', pg_connections_screen_state($rows['unsplash'], array('apps' => array())), 'no key');
}

function test_unsplash_page_cards()
{
	pg_assert_same(array('status', 'details', 'uses'), pg_connections_screen_page_cards('unsplash', array('manager' => true, 'unsplash' => true)), 'a manager types the key');
	pg_assert_same(array('status', 'uses'), pg_connections_screen_page_cards('unsplash', array('manager' => false, 'unsplash' => false)), 'others see its state');
	pg_assert_true(pg_connections_screen_page_here('unsplash', array()), 'the page holds a setting of its own');
}
