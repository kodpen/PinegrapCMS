<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture that ends before its format says it does (includes/fn/image.php),
 * refused where an application sends one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');

/** One small picture of each format this PHP can write: extension => bytes. */
function image_bytes_cut_samples()
{
	$image = imagecreatetruecolor(60, 40);

	for ($i = 0; $i < 60; $i++) {
		imageline($image, $i, 0, 59 - $i, 39, imagecolorallocate($image, $i * 4, 255 - $i * 3, ($i * 37) % 255));
	}

	$samples = array();

	foreach (array('png' => 'imagepng', 'jpg' => 'imagejpeg', 'gif' => 'imagegif', 'webp' => 'imagewebp') as $extension => $write) {
		if (function_exists($write)) {
			ob_start();
			$write($image);
			$samples[$extension] = (string) ob_get_clean();
		}
	}

	return $samples;
}

function test_image_bytes_cut_short()
{
	foreach (image_bytes_cut_samples() as $extension => $bytes) {
		pg_assert_false(pg_image_bytes_cut($bytes), $extension . ' whole');
		pg_assert_false(pg_image_bytes_cut($bytes . str_repeat("\0", 9) . 'after'), $extension . ' with more after its end');
		pg_assert_true(pg_image_bytes_cut(substr($bytes, 0, (int) (strlen($bytes) / 2))), $extension . ' half');
		pg_assert_true(pg_image_bytes_cut(substr($bytes, 0, -12)), $extension . ' without its last bytes');
	}

	foreach (array('', 'hello', '%PDF-1.4', "GIF89a") as $bytes) {
		pg_assert_false(pg_image_bytes_cut($bytes), 'not a picture whose end can be told: ' . $bytes);
	}
}

// The thumbnail a camera keeps in a JPEG's first segments has an end of its
// own, which is not the picture's.
function test_image_bytes_cut_jpeg_with_a_thumbnail()
{
	$samples = image_bytes_cut_samples();
	$jpeg = $samples['jpg'];
	$with = "\xFF\xD8\xFF\xE1" . pack('n', 2 + strlen($jpeg)) . $jpeg . substr($jpeg, 2);

	pg_assert_false(pg_image_bytes_cut($with), 'whole');
	pg_assert_true(pg_image_bytes_cut(substr($with, 0, -20)), 'cut in the picture');
	pg_assert_true(pg_image_bytes_cut(substr($with, 0, strlen($jpeg) - 20)), 'cut in the thumbnail');
}

function test_image_bytes_cut_refused_for_an_application()
{
	foreach (image_bytes_cut_samples() as $extension => $bytes) {
		$path = tempnam(sys_get_temp_dir(), 'pgcut');
		file_put_contents($path, $bytes);
		pg_assert_true(api_files_content_matches($extension, $path, $why), $extension . ' whole');
		pg_assert_same('', $why);
		file_put_contents($path, substr($bytes, 0, -12));
		pg_assert_false(api_files_content_matches($extension, $path, $why), $extension . ' cut');
		pg_assert_contains('cut off', $why, $extension . ' says why');
		unlink($path);
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	$input = (string) strstr((string) strstr($source, 'function ws_api_upload_input('), "\n}\n", true);
	pg_assert_same(2, substr_count($input, 'ws_api_upload_whole('), 'a form part and a base64 file are both held to it');
}
