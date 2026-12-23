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

require_once(__DIR__ . '/helpers/source_reader.php');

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

	$cf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($cf, 'function pg_cf_copy_form_settings(');
	$body = substr($cf, $start, strpos($cf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'SELECT * FROM custom_form_pages') !== false, 'the original row is read with every column');
	pg_assert_true(strpos($body, 'pg_cf_insert_copied_row(\'custom_form_pages\', pg_cf_copy_row(') !== false, 'and written with every column');
}

// A template's form writes the value it carries, once the column is there.
function test_cf_write_form_settings_writes_awaits_reply()
{
	$cf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($cf, 'function pg_cf_write_form_settings(');
	$body = substr($cf, $start, strpos($cf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, "array_key_exists('awaits_reply', \$settings) && pg_cf_awaits_reply_ready()") !== false, 'written only when given and the column is there');
	pg_assert_true(strpos($body, "pg_cf_awaits_reply_value(\$settings['awaits_reply'])") !== false, 'stored as 0, 1 or 2');
}

// The step adds the column with default 2 and rewrites no row.
function test_cf_awaits_reply_migration_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_true(preg_match('/upgrade_2026_11_0_form_awaits_reply\(\);\s*\/\/ 11\.0\.312/', $file) === 1, 'called from the open version with its label');

	$start = strpos($file, 'function upgrade_2026_11_0_form_awaits_reply(');
	pg_assert_true($start !== false, 'the step exists');
	$body = substr($file, $start, strpos($file, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, "install_add_column('custom_form_pages', 'awaits_reply', \"TINYINT NOT NULL DEFAULT 2\")") !== false, 'the column and its default');
	pg_assert_true(stripos($body, 'UPDATE') === false && strpos($body, 'db(') === false, 'no row is rewritten');
}

// A shared form widget's switch follows the form name: a changed choice on
// one page goes to the widget's other pages; an unchanged one, a single page
// or settings without the key spread nothing.
function test_cf_awaits_reply_spread()
{
	pg_assert_same(array('value' => 0, 'pages' => array(5, 7)),
		pg_cf_awaits_reply_spread(array('awaits_reply' => 0), 1, 3, array(3, 5, 7)), 'switched off on one of three pages');
	pg_assert_same(array('value' => 1, 'pages' => array(5)),
		pg_cf_awaits_reply_spread(array('awaits_reply' => '1'), '2', 3, array('3', '5')), 'a first choice');
	pg_assert_same(array('value' => 2, 'pages' => array(5)),
		pg_cf_awaits_reply_spread(array('awaits_reply' => 2), 0, 3, array(3, 5)), 'back to not chosen');
	pg_assert_same(null, pg_cf_awaits_reply_spread(array('awaits_reply' => 1), 1, 3, array(3, 5)), 'unchanged: the other pages keep theirs');
	pg_assert_same(null, pg_cf_awaits_reply_spread(array('awaits_reply' => 1), '1', 3, array(3, 5)), 'unchanged, as a row holds it');
	pg_assert_same(null, pg_cf_awaits_reply_spread(array('form_name' => 'Contact'), 1, 3, array(3, 5)), 'the switch not sent');
	pg_assert_same(null, pg_cf_awaits_reply_spread(array('awaits_reply' => 0), 1, 3, array(3)), 'a form on a single page');
	pg_assert_same(null, pg_cf_awaits_reply_spread(array('awaits_reply' => 0), 1, 3, array()), 'no shared name');
	pg_assert_same(null, pg_cf_awaits_reply_spread('x', 1, 3, array(3, 5)), 'no settings');
}

// The designer save spreads it over the name's pages, and a page another page
// of the same save already wrote keeps that value; the panel save spreads too.
function test_cf_awaits_reply_spread_wired()
{
	$cf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($cf, 'function pg_cf_reconcile_page_form(');
	$body = substr($cf, $start, strpos($cf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'pg_cf_awaits_reply_spread($settings, $awaits_before, $page_id, $shared[\'pages\'])') !== false, 'the reconcile spreads over the shared pages');
	pg_assert_true(strpos($body, 'pg_cf_awaits_reply_spread_write(') !== false, 'and writes them');

	$pf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	$start = strpos($pf, 'function pg_page_form_save_type_links(');
	$body = substr($pf, $start, strpos($pf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'pg_cf_page_form_share_pages(') !== false && strpos($body, 'pg_cf_awaits_reply_spread_write(') !== false, 'the panel save spreads too');
}

// The panel save hands on the value it is about to write: the row still holds
// the one before the save when the other pages are written.
function test_cf_awaits_reply_panel_hands_on_the_new_value()
{
	$pf = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	$start = strpos($pf, 'function pg_page_form_save_type_links(');
	$body = substr($pf, $start, strpos($pf, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'SELECT awaits_reply') === false, 'not the stored value');
	pg_assert_true(strpos($body, "pg_cf_awaits_reply_spread_write(\$properties['awaits_reply'], \$share)") !== false, 'the value of this save');

	foreach (array('/edit_page.php', '/add_page.php', '/includes/fn/page_type_pane.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		pg_assert_true(preg_match('/pg_page_form_save_type_links\([^;]+, \$user, \$properties\);/', $source) === 1, $file . ' passes what it writes');
	}
}
