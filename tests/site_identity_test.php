<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's identity pictures and names beyond the site icon's
 * own drawing (site_icon_test.php): the manifest's validator, the visitor
 * notification icon, the installed panel's name and icon addresses, and the
 * settings that follow a picture renamed in the File Manager.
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

// The manifest carries the site's name: a renamed site is a new validator,
// or a browser's revalidation gets 304 and keeps the old name.
function test_site_icon_etag_follows_the_name()
{
	$stamp = str_repeat('ab', 20);
	$before = pg_site_icon_etag($stamp, 0, 'browser', 'Old name');

	pg_assert_true($before !== pg_site_icon_etag($stamp, 0, 'browser', 'New name'), 'a renamed site changes the manifest validator');
	pg_assert_true($before !== pg_site_icon_etag($stamp, 0, 'standalone', 'Old name'), 'app mode changes it');
	pg_assert_contains('-app"', pg_site_icon_etag($stamp, 0, 'standalone', 'Old name'));
	pg_assert_same('"' . substr($stamp, 0, 16) . '-48"', pg_site_icon_etag($stamp, 48, 'browser', 'Any'), 'a picture does not carry the name');
	pg_assert_same(pg_site_icon_etag($stamp, 192, 'browser', 'A'), pg_site_icon_etag($stamp, 192, 'browser', 'B'));

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_site_icon.php');
	pg_assert_contains('pg_site_icon_etag($site_icon_stamp, $site_icon_size, $site_icon_display, $site_icon_title)', $php);
}

// An SVG site icon has no apple-touch-icon.png (get_site_icon.php answers
// 404): the visitor notification gets no icon address then.
function test_site_icon_notification_icon()
{
	pg_assert_same('/apple-touch-icon.png', pg_site_icon_notification_icon('png', '/'));
	pg_assert_same('/site/apple-touch-icon.png', pg_site_icon_notification_icon('png', '/site/'));
	pg_assert_same('', pg_site_icon_notification_icon('svg', '/'), 'no PNG for an SVG');
	pg_assert_same('', pg_site_icon_notification_icon('', '/'));

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/site_push_sw.php');
	pg_assert_contains('pg_site_icon_notification_icon(', $php);
	pg_assert_false(strpos($php, "PATH . 'apple-touch-icon.png'") !== false, 'no fixed address for any kind');
}

// The installed panel's name spells the product as it is written.
function test_app_manifest_name()
{
	pg_assert_same('Pinegrap Kodpen', pg_app_manifest_name(' Kodpen '));
	pg_assert_same('Pinegrap', pg_app_manifest_name(''));

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest.php');
	pg_assert_false(strpos($php, "'PineGrap '") !== false);
	pg_assert_contains('pg_app_manifest_name(TITLE)', $php);
}

// The chosen Application Icon's addresses carry the picture's version: the
// icons are cached for a week, so a replaced picture needs a new address.
function test_app_manifest_icons()
{
	$chosen = pg_app_manifest_icons('logo.png', 'abcdef0123456789', false);
	pg_assert_same(3, count($chosen));
	pg_assert_same('manifest_icon.php?size=192&v=abcdef01', $chosen[0]['src']);
	pg_assert_same('manifest_icon.php?size=512&v=abcdef01', $chosen[1]['src']);
	pg_assert_same('manifest_icon.php?size=512&purpose=maskable&v=abcdef01', $chosen[2]['src']);
	pg_assert_same('maskable', $chosen[2]['purpose']);
	pg_assert_same('manifest_icon.php?size=192', pg_app_manifest_icons('logo.png', '', false)[0]['src'], 'no version, no parameter');

	$shipped = pg_app_manifest_icons('', 'abc', false);
	pg_assert_same(array('assets/images/icon-192.png', 'assets/images/icon-512.png'), array_column($shipped, 'src'));
	pg_assert_same('assets/images/icon-maskable-512.png', pg_app_manifest_icons('', '', true)[2]['src']);

	pg_assert_same('', pg_app_icon_version('', ''));
	pg_assert_same('', pg_app_icon_version('logo.png', ''), 'no file, no version');

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest.php');
	pg_assert_contains('pg_app_manifest_icons(', $php);
	pg_assert_false(strpos($php, 'function pg_app_manifest_icons') !== false, 'one definition, in the module');
}

// A picture renamed in the File Manager keeps the settings that name it.
function test_file_rename_setting_changes()
{
	$values = array('og_default_image' => 'logo.png', 'organization_logo' => 'logo.png', 'app_icon' => 'app.png', 'site_icon' => 'logo.png');

	pg_assert_same(array('og_default_image' => 'brand.png', 'organization_logo' => 'brand.png', 'site_icon' => 'brand.png'),
		pg_file_rename_setting_changes($values, 'logo.png', 'brand.png'));
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'other.png', 'brand.png'), 'a name no setting holds');
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'logo.png', 'logo.png'), 'no change');
	pg_assert_same(array(), pg_file_rename_setting_changes($values, '', 'brand.png'));
	pg_assert_same(array(), pg_file_rename_setting_changes($values, 'logo.png', ''));
	pg_assert_same(array('og_default_image', 'organization_logo', 'app_icon'), pg_file_rename_setting_columns());

	foreach (array('includes/explorer/handle_items.php', 'includes/explorer/handle_file_window.php', 'includes/forms/design_file_form.php') as $door) {
		pg_assert_contains('pg_file_rename_follow_settings(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door), $door . ' keeps the settings');
	}
}

// The same rename keeps the cover and the gallery photos of products and
// product groups, which hold the file's name too.
function test_file_rename_catalog_statements()
{
	$statements = pg_file_rename_catalog_statements('kahve.jpg', "kahve-'50.jpg");

	pg_assert_same(array('products', 'product_groups', 'products_images_xref', 'product_groups_images_xref', 'product_attribute_options', 'products_attributes_xref'), array_keys($statements));
	pg_assert_same("UPDATE products SET image_name = ? WHERE image_name = BINARY ?", $statements['products'][0], 'one name exactly, not one that reads alike');
	pg_assert_same("UPDATE product_groups_images_xref SET file_name = ? WHERE file_name = BINARY ?", $statements['product_groups_images_xref'][0]);
	pg_assert_same(array("kahve-'50.jpg", 'kahve.jpg'), $statements['products'][1], 'bound, never written into the statement');
	pg_assert_same(array(), pg_file_rename_catalog_statements('', 'a.jpg'), 'no old name');
	pg_assert_same(array(), pg_file_rename_catalog_statements('a.jpg', ''), 'no new name');
	pg_assert_same(array(), pg_file_rename_catalog_statements('a.jpg', 'a.jpg'), 'no change');
}

// An Application Icon may be any public picture the picker offers, AVIF
// included: GD's AVIF reader is asked where PHP has it, or the installed
// panel silently wore the shipped icon.
function test_app_icon_gd_loader()
{
	pg_assert_same('imagecreatefrompng', pg_app_icon_gd_loader(IMAGETYPE_PNG));
	pg_assert_same('imagecreatefromjpeg', pg_app_icon_gd_loader(IMAGETYPE_JPEG));
	pg_assert_same('imagecreatefromwebp', pg_app_icon_gd_loader(IMAGETYPE_WEBP));
	pg_assert_same('', pg_app_icon_gd_loader(IMAGETYPE_TIFF_II), 'a type GD cannot read');

	if (defined('IMAGETYPE_AVIF')) {
		pg_assert_same('imagecreatefromavif', pg_app_icon_gd_loader(constant('IMAGETYPE_AVIF')));
	}

	pg_assert_true(in_array('avif', pg_public_image_file_types(), true), 'the picker offers AVIF');

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest_icon.php');
	pg_assert_contains('pg_app_icon_gd_loader($type)', $php);
}

// manifest_icon.php draws into a copy of its own and moves it into the
// cache when complete: a request arriving while another drew the same size
// found the file half written and sent it, cached for a week.
function test_app_icon_cache_written_whole()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest_icon.php');
	pg_assert_contains('pg_app_icon_render($source, $cache_temporary, $size, $maskable)', $php);
	pg_assert_contains('@rename($cache_temporary, $cache_file)', $php);
}

// The functions of manifest_icon.php that draw, taken out of the file: it
// answers a request as soon as it is loaded.
function site_identity_test_load_icon_drawing()
{
	if (function_exists('pg_app_icon_render')) {
		return;
	}

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest_icon.php');

	foreach (array('pg_app_icon_render', 'pg_app_icon_background', 'pg_app_icon_gd_colour') as $name) {
		$start = strpos($php, "\nfunction " . $name . '(');
		eval(substr($php, $start, strpos($php, "\n}\n", $start) + 3 - $start));
	}
}

// A phone photo chosen as the Application Icon: stored on its side with an
// EXIF orientation, which the PNG drawn from it does not carry.
function test_app_icon_of_a_phone_photo_is_drawn_upright()
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		pg_assert_true(true, 'no GD here');
		return;
	}

	site_identity_test_load_icon_drawing();

	$image = imagecreatetruecolor(120, 60);
	imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
	imagefilledrectangle($image, 0, 0, 59, 59, imagecolorallocate($image, 255, 0, 0));
	ob_start();
	imagejpeg($image, null, 95);
	$jpeg = (string) ob_get_clean();
	pg_image_destroy($image);

	$exif = "Exif\x00\x00" . 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1)
		. pack('v', 0x0112) . pack('v', 3) . pack('V', 1) . pack('v', 6) . pack('v', 0) . pack('V', 0);
	$tagged = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);

	// The points looked at: left, top, right and bottom, near the edge.
	$points = array(array(4, 48), array(48, 4), array(91, 48), array(48, 91));
	$cases = array(
		array($jpeg, array('red', 'white', 'blue', 'white'), 'no tag: wide, as stored'),
		array($tagged, array('white', 'red', 'white', 'blue'), 'orientation 6: tall, its left side on top'),
	);

	foreach ($cases as $case) {
		$source = tempnam(sys_get_temp_dir(), 'pgicon');
		$target = $source . '.png';
		file_put_contents($source, $case[0]);

		try {
			pg_assert_true(pg_app_icon_render($source, $target, 96, false), $case[2] . ': drawn');
			$icon = imagecreatefrompng($target);
			$seen = array();

			foreach ($points as $at) {
				$color = imagecolorsforindex($icon, imagecolorat($icon, $at[0], $at[1]));
				$seen[] = ($color['green'] > 200) ? 'white' : (($color['red'] > $color['blue']) ? 'red' : 'blue');
			}

			pg_image_destroy($icon);
			pg_assert_same($case[1], $seen, $case[2]);
		} finally {
			@unlink($source);
			@unlink($target);
		}
	}
}

// Both libraries turn the picture before its size is asked, the memory of
// the turned copy is asked for first, and an icon drawn on its side before
// is not found in the cache again.
function test_app_icon_orientation_in_both_libraries()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/manifest_icon.php');
	$order = array(
		'pg_image_apply_imagick_orientation($image);',
		'$image->thumbnailImage(',
		'pg_image_ensure_memory((int) $details[0], (int) $details[1])',
		'$image = @$loader($source);',
		'pg_image_apply_gd_orientation($image, $source);',
		'$width = imagesx($image);',
	);
	$at = 0;

	foreach ($order as $line) {
		$found = strpos($php, $line, $at);
		pg_assert_true($found !== false, 'in this order: ' . $line);
		$at = (int) $found;
	}

	pg_assert_contains(". '|upright')", $php, 'the cache name');
}
