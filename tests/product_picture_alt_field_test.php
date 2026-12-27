<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the field "Alt text" of a picture's menu on the Pictures card
 * (pg_pics_menu.js, product_builder.js): on a product's card alone, what the
 * tile carries, what a save reads of the post, and that every writer of the
 * screens hands it on.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_product_picture_alt_is_on_the_tile_of_a_product()
{
	$tile = pg_pb_render_picture_tile('lamp.jpg', false, '/', array('state' => 'file', 'alt' => 'A "brass" lamp'));

	pg_assert_contains(' data-pg-alt="A &quot;brass&quot; lamp"', $tile);
	pg_assert_contains(' data-pg-alt=""', pg_pb_render_picture_tile('lamp.jpg', false, '/', array('state' => 'file', 'alt' => '')), 'none yet');
	pg_assert_false(strpos(pg_pb_render_picture_tile('lamp.jpg', false, '/', array('state' => 'file')), 'data-pg-alt'), 'a product group\'s picture has none');
}

// A form names only the pictures whose text was changed on it, so another
// person's change of the others stays.
function test_product_picture_alt_posted()
{
	$row = function ($name, $alt) {
		return json_encode(array('name' => $name, 'alt' => $alt));
	};

	pg_assert_same(array('lamp.jpg' => 'A lamp', 'https://cdn.example.com/a[1].jpg' => ''), pg_pb_picture_alts_posted(array('picture_alts' => array($row('lamp.jpg', 'A lamp'), $row('https://cdn.example.com/a[1].jpg', '')))));
	pg_assert_same(array(), pg_pb_picture_alts_posted(array()), 'nothing changed');
	pg_assert_same(array(), pg_pb_picture_alts_posted(array('picture_alts' => array('x', '[]', '{"name":["a"],"alt":"b"}', '{"name":"","alt":"b"}', '{"name":"a.jpg"}', array('a')))), 'a crafted post');
	pg_assert_same(array(), pg_pb_picture_alts_posted(array('picture_alts' => 'x')));
	pg_assert_same(1, pg_pb_list_fields()['picture_alts'] ?? 0, 'the screens take the list');
}

function test_product_picture_alt_reaches_every_product_written()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("pg_product_images_write(\$product_id, \$images, 'db', array(), pg_pb_picture_alts_posted(\$_POST));", pg_test_function_source('pg_pb_update_product'), 'Edit Product');
	pg_assert_contains("pg_product_images_write(\$product_id, \$images, 'db', array(), \$relations['image_alts'] ?? array());", pg_test_function_source('pg_pb_create_product'));
	pg_assert_same(2, substr_count(pg_test_function_source('pg_pb_save_new_product'), "=> pg_pb_picture_alts_posted(\$_POST)"), 'one product, and a set\'s');

	$built = pg_catalog_variant_set_product(array('common' => array(), 'images' => array('lamp.jpg'), 'image_alts' => array('lamp.jpg' => 'A lamp')), array('name' => 'L-1', 'short_description' => '', 'price' => 100, 'inventory' => '', 'inventory_quantity' => '', 'gtin' => '', 'barcode' => '', 'attributes' => array(), 'images' => array('lamp.jpg', 'side.jpg')), 3, null);
	pg_assert_same(array('lamp.jpg' => 'A lamp'), $built['relations']['image_alts'] ?? null, 'each variant by the picture\'s name');
}

// The menu's pure part in node.
function test_product_picture_alt_entry()
{
	$file = tempnam(sys_get_temp_dir(), 'pgalt') . '.js';
	file_put_contents($file, "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js') . "\nvar P = window.pgPicsMenu.pure;
		process.stdout.write(JSON.stringify([
			P.entries({ state: 'file', alts: true }, { index: 1, total: 3 }, false, 0),
			P.entries({ state: 'gone', alts: true }, { index: 0, total: 1 }, false, 0),
			P.entries({ state: 'file' }, { index: 0, total: 1 }, false, 0),
			P.altPosted('lamp.jpg', 'Lamp', 'Lamp'),
			P.altPosted('lamp.jpg', '', 'Lamp')
		]));");
	$out = array();
	$code = 1;
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	if ($code === 127) {
		return;
	}

	$out = json_decode(implode("\n", $out), true);

	pg_assert_same(array('cover', 'view', 'alt', '-', 'replace', 'files', '-', 'remove'), $out[0] ?? null);
	pg_assert_same(array('alt', '-', 'replace', '-', 'remove'), $out[1] ?? null, 'a deleted file\'s text can still be read and changed');
	pg_assert_same(array('view', '-', 'replace', 'files', '-', 'remove'), $out[2] ?? null, 'a group\'s picture and a contact\'s photo have none');
	pg_assert_same('', $out[3] ?? null, 'not changed, not posted');
	pg_assert_same('{"name":"lamp.jpg","alt":""}', $out[4] ?? null);
}
