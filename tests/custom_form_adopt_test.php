<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an orphaned form moved to another page (pg_cf_adopt_form()):
 * every table that keys a form's rows by page moves with them, the old
 * address names of renamed records included once their table exists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The form's own tables always move.
function test_cf_adopt_tables_move_form_rows()
{
	$tables = pg_cf_adopt_tables(false);
	foreach (array('custom_form_pages', 'form_fields', 'form_field_options', 'target_options', 'forms') as $table) {
		pg_assert_true(in_array($table, $tables, true), "$table moves with the form");
	}
	pg_assert_true(!in_array('form_old_address', $tables, true), 'no old address table before its upgrade step');
}

// A renamed record's old names move too, or /<page>/<old name> and
// ?category=<old name> stop answering after the move.
function test_cf_adopt_tables_move_old_addresses()
{
	$tables = pg_cf_adopt_tables(true);
	pg_assert_true(in_array('form_old_address', $tables, true), 'the old address names move with their records');
	pg_assert_same(6, count($tables));
}
