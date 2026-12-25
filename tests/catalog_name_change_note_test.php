<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line under Catalog Name on Edit Product (product_builder.php)
 * and Edit Product Group (includes/forms/product_group_form.php): a new name
 * breaks the old address, and the add screens, with no old address to break,
 * do not say it.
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

/**
 * The product group's help lines, drawn in a process of its own: the site
 * address constants they read would change what later tests see.
 *
 * @return array|null array('edit' => html, 'add' => html)
 */
function catalog_name_change_note_test_drawn()
{
	$file = tempnam(sys_get_temp_dir(), 'pgcatalogname');
	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('PATH', '/');\n"
		. "define('SOFTWARE_DIRECTORY', 'pinegrap');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME', 'example.test');\n"
		. "define('OUTPUT_PATH', '/');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php', true) . ";\n"
		. "echo json_encode(array('edit' => pg_product_group_form_address_help(false), 'add' => pg_product_group_form_address_help(true)));\n");

	$out = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$drawn = json_decode(implode("\n", $out), true);
	pg_assert_true(($code === 0) && is_array($drawn), 'drawn: ' . implode("\n", array_slice($out, 0, 8)));

	return is_array($drawn) ? $drawn : null;
}

function test_catalog_name_change_note_product_group()
{
	$drawn = catalog_name_change_note_test_drawn();

	if ($drawn === null) {
		return;
	}

	$edit = $drawn['edit'];
	$add = $drawn['add'];
	$warning = 'A new name breaks the old address of this product group';

	pg_assert_contains($warning, $edit, 'said on Edit Product Group');
	pg_assert_contains('id="address_name_change"', $edit, 'named for aria-describedby');
	pg_assert_false(strpos($add, $warning) !== false, 'not on Add Product Group');

	// The address shown is the one the site answers: under a catalog page.
	foreach (array($edit, $add) as $html) {
		pg_assert_contains('{Catalog Page}/{Catalog Name}', $html, 'the page comes before the name');
	}

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
	pg_assert_contains('pg_product_group_form_address_help($form[\'is_new\'])', $form, 'the card draws it');
	pg_assert_contains("'is_new' => true", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_product_group.php'), 'the add screen says it is new');
}

function test_catalog_name_change_note_product()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($screen, 'name="address_name" id="address_name"');
	$field = substr($screen, $start, strpos($screen, '<label for="title"', $start) - $start);

	pg_assert_true((bool) preg_match(
		'/\(\(\$pg_mode === \'edit\'\) \? \'\s*<div class="form-text" id="address_name_change">\' \. lang\(\'A new name breaks the old address of this product:/',
		$field), 'said on Edit Product only');
}
