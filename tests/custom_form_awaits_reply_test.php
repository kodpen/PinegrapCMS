<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for custom_form_pages.awaits_reply (2026.11.0, 11.0.312): the stored
 * value of the "waits for a reply" choice, a copied form carrying it, a
 * template's form writing it, and the migration step that adds the column
 * with no row rewritten.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 1 and 0 are the two choices; anything else is not chosen (2).
function test_cf_awaits_reply_value()
{
	pg_assert_same(1, pg_cf_awaits_reply_value(1));
	pg_assert_same(0, pg_cf_awaits_reply_value(0));
	pg_assert_same(1, pg_cf_awaits_reply_value('1'), 'as a row holds it');
	pg_assert_same(0, pg_cf_awaits_reply_value('0'));
	pg_assert_same(1, pg_cf_awaits_reply_value(true), 'a switch on');
	pg_assert_same(0, pg_cf_awaits_reply_value(false), 'a switch off');
	pg_assert_same(2, pg_cf_awaits_reply_value(2));
	pg_assert_same(2, pg_cf_awaits_reply_value('2'));
	pg_assert_same(2, pg_cf_awaits_reply_value(null), 'nothing said');
	pg_assert_same(2, pg_cf_awaits_reply_value(''));
	pg_assert_same(2, pg_cf_awaits_reply_value('yes'));
	pg_assert_same(2, pg_cf_awaits_reply_value(-1));
	pg_assert_same(2, pg_cf_awaits_reply_value(7));
}

// A copied form keeps the original's choice: the row is copied whole.
function test_cf_copy_carries_awaits_reply()
{
	foreach (array('0', '1', '2') as $stored) {
		$copy = pg_cf_copy_row(array('page_id' => '3', 'form_name' => 'Contact', 'awaits_reply' => $stored),
			array('page_id' => 9, 'form_name' => 'Contact 2'));
		pg_assert_same($stored, $copy['awaits_reply'], 'awaits_reply ' . $stored . ' goes with the copy');
	}

	$cf = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($cf, 'function pg_cf_copy_form_settings(');
	$body = substr($cf, $start, strpos($cf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'SELECT * FROM custom_form_pages') !== false, 'the original row is read with every column');
	pg_assert_true(strpos($body, 'pg_cf_insert_copied_row(\'custom_form_pages\', pg_cf_copy_row(') !== false, 'and written with every column');
}

// A template's form writes the value it carries, once the column is there.
function test_cf_write_form_settings_writes_awaits_reply()
{
	$cf = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($cf, 'function pg_cf_write_form_settings(');
	$body = substr($cf, $start, strpos($cf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, "array_key_exists('awaits_reply', \$settings) && pg_cf_awaits_reply_ready()") !== false, 'written only when given and the column is there');
	pg_assert_true(strpos($body, "pg_cf_awaits_reply_value(\$settings['awaits_reply'])") !== false, 'stored as 0, 1 or 2');
}

// The step adds the column with default 2 and rewrites no row.
function test_cf_awaits_reply_migration_step()
{
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_true(preg_match('/upgrade_2026_11_0_form_awaits_reply\(\);\s*\/\/ 11\.0\.312/', $file) === 1, 'called from the open version with its label');

	$start = strpos($file, 'function upgrade_2026_11_0_form_awaits_reply(');
	pg_assert_true($start !== false, 'the step exists');
	$body = substr($file, $start, strpos($file, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, "install_add_column('custom_form_pages', 'awaits_reply', \"TINYINT NOT NULL DEFAULT 2\")") !== false, 'the column and its default');
	pg_assert_true(stripos($body, 'UPDATE') === false && strpos($body, 'db(') === false, 'no row is rewritten');
}
