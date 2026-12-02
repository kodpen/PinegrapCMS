<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the size a share picture goes out at: pg_og_image_share_copy()
 * in includes/fn/seo.php names a site file wider than 1,440 px at its
 * 1,440 px copy (?w=1440, made by get_file.php) with that copy's width and
 * height, for og:image, the Twitter card and the record's JSON-LD image.
 * Chat apps drop a share picture of several megabytes, and a running site
 * has no upload size cap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A wide site file goes out at its copy, with the copy's size.
function test_seo_share_image_size_wide_file_gets_copy()
{
	$image = pg_og_image_share_copy(array(
		'url' => 'https://example.com/photo.jpg', 'width' => 4000, 'height' => 3000, 'alt' => 'Lake', 'derivatives' => true,
	));
	pg_assert_same('https://example.com/photo.jpg?w=1440', $image['url']);
	pg_assert_same(1440, $image['width']);
	pg_assert_same(1080, $image['height']);
	pg_assert_same('Lake', $image['alt']);

	// A portrait picture: the copy's width is 1,440 too, its height follows.
	$image = pg_og_image_share_copy(array(
		'url' => 'https://example.com/tall.png', 'width' => 2000, 'height' => 3001, 'alt' => '', 'derivatives' => true,
	));
	pg_assert_same('https://example.com/tall.png?w=1440', $image['url']);
	pg_assert_same(1440, $image['width']);
	pg_assert_same(2161, $image['height']);
}

// Anything else goes out as it came.
function test_seo_share_image_size_others_unchanged()
{
	$cases = array(
		'1,440 px exactly' => array('url' => 'https://example.com/a.jpg', 'width' => 1440, 'height' => 900, 'alt' => '', 'derivatives' => true),
		'unmeasured'       => array('url' => 'https://example.com/a.jpg', 'width' => 0, 'height' => 0, 'alt' => '', 'derivatives' => true),
		'no height'        => array('url' => 'https://example.com/a.jpg', 'width' => 3000, 'height' => 0, 'alt' => '', 'derivatives' => true),
		'no copies'        => array('url' => 'https://example.com/a.jpg', 'width' => 3000, 'height' => 2000, 'alt' => '', 'derivatives' => false),
		'typed address'    => array('url' => 'https://cdn.example.org/a.jpg', 'width' => 3000, 'height' => 2000, 'alt' => ''),
		'has a query'      => array('url' => 'https://example.com/a.jpg?v=2', 'width' => 3000, 'height' => 2000, 'alt' => '', 'derivatives' => true),
	);

	foreach ($cases as $label => $case) {
		pg_assert_same($case, pg_og_image_share_copy($case), $label);
	}

	pg_assert_same(null, pg_og_image_share_copy(null));
}

// The row's marks, read in a child process: pg_og_image_from_file_row()
// builds the address on URL_SCHEME and HOSTNAME_SETTING, which the runner
// leaves undefined for every other test.
function pg_test_share_image_row_marks()
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgshare');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('PATH', '/');\n"
		. "define('URL_SCHEME', 'https://');\n"
		. "define('HOSTNAME_SETTING', 'example.com');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. "\$row = array('name' => 'photo.jpg', 'image_width' => '3000', 'image_height' => '2000', 'description' => '', 'attachment' => '0');\n"
		. "\$plain = \$row; unset(\$plain['attachment']);\n"
		. "\$marks = array();\n"
		. "foreach (array('file' => \$row, 'attachment' => array_merge(\$row, array('attachment' => '1')), 'svg' => array_merge(\$row, array('name' => 'drawing.svg')), 'avif' => array_merge(\$row, array('name' => 'photo.avif')), 'old row' => \$plain) as \$key => \$one) {\n"
		. "    \$marks[\$key] = pg_og_image_from_file_row(\$one)['derivatives'];\n"
		. "}\n"
		. "\$marks['shared'] = pg_og_image_share_copy(pg_og_image_from_file_row(\$row));\n"
		. "echo json_encode(\$marks);\n");

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

// Only a site file's row can say it has copies: a raster type that is not a
// form or comment attachment (get_file.php makes none for those).
function test_seo_share_image_size_file_row_marks_copies()
{
	$marks = pg_test_share_image_row_marks();
	pg_assert_true(is_array($marks), 'the child process answered');

	pg_assert_true($marks['file']);
	pg_assert_false($marks['attachment'], 'attachment');
	pg_assert_false($marks['svg'], 'svg');
	pg_assert_false($marks['avif'], 'avif source');
	pg_assert_true($marks['old row'], 'a row read before the attachment column existed');
	pg_assert_same('https://example.com/photo.jpg?w=1440', $marks['shared']['url']);
	pg_assert_same(960, $marks['shared']['height']);
}

// og:image (and with it the Twitter card) and the record's JSON-LD image
// pass the function; the feeds in get_page.php do not.
function test_seo_share_image_size_callers()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$og_image = pg_og_image_share_copy($og_image);', $page);
	pg_assert_contains("'image'       => pg_og_image_share_copy((!empty(\$pg_og_image_candidate)) ? \$pg_og_image_candidate : pg_og_default_image()),", $page);

	$default = strpos($page, '$og_image = pg_og_default_image();');
	$copy    = strpos($page, '$og_image = pg_og_image_share_copy($og_image);');
	$meta    = strpos($page, '<meta property="og:image" content="');
	pg_assert_true($default < $copy && $copy < $meta, 'after the last source, before the tags');

	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php'), 'pg_og_image_share_copy('), 'feeds keep the original');
}
