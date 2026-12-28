<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Data tables an erased account kept for itself go with it; one of a
 * channel, one somebody else opens and one the site uses stay.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_tables.php');

function test_privacy_own_tables_where_takes_only_what_nobody_else_opens()
{
	pg_assert_same('', pg_privacy_own_tables_where(array(0, 'x', -3), array('public'), array()), 'no account, no table');

	$where = pg_privacy_own_tables_where(array('7', 7, '9 OR 1=1'), array('public', 'private'), array('site_view', 'site_add'));

	pg_assert_contains('ws_wtables.user_id IN (7,9)', $where, 'the accounts, as numbers');
	pg_assert_true(strpos($where, 'OR 1=1') === false, 'numbers only');
	pg_assert_contains("h.id = ws_wtables.channel_id AND h.kind IN ('public', 'private')", $where, 'a channel\'s table stays');
	pg_assert_contains('ws_wtables.site_view = 0 AND ws_wtables.site_add = 0', $where, 'a table the site uses stays');
	pg_assert_contains('s.target_id NOT IN (7,9)', $where, 'the person\'s two accounts are one reader');
	pg_assert_contains('FROM user u WHERE u.user_id = s.target_id', $where, 'a reader who is gone is no reader');
	pg_assert_contains('FROM ws_channels c WHERE c.id = s.target_id', $where, 'a channel that is gone is no reader');
	pg_assert_true(strpos($where, 'deleted_at') === false, 'one in the bin goes too');

	pg_assert_true(strpos(pg_privacy_own_tables_where(array(7), array(), array()), 'channel_id') === false, 'a site without the column');
}

// Every site access column holds the table back.
function test_privacy_own_tables_every_site_column_is_asked()
{
	$schema = file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`ws_wtables` \((.*?)\n\)/s', $schema, $table);
	preg_match_all('/`(site_\w+)` tinyint/', $table[1], $columns);

	$asked = array_map(function ($action) {
		return 'site_' . $action;
	}, array_keys(pg_data_site_actions()));

	pg_assert_same($asked, $columns[1]);
}

// The erasure takes them, a deletion does not.
function test_privacy_own_tables_go_with_an_erasure_only()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_same('pg_privacy_own_tables_erase', $tables['ws_wtables']['files'] ?? '');
	pg_assert_true(array_search('ws_wtables', array_keys($tables), true) < array_search('user', array_keys($tables), true), 'before the account');
	pg_assert_true(strpos(pg_test_function_source('pg_user_delete'), 'own_tables') === false, 'an account\'s deletion leaves them');
}
