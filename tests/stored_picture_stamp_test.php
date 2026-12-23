<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A saved region can hold the version the output once added to a picture's
 * address (?v= and the file's change time). pg_version_assets() in
 * includes/fn/output.php writes such a stamp afresh, so a picture replaced
 * by any door shows at once; an address with a query of its own stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_asset_path() looks in the files folder first.
if (!defined('FILE_DIRECTORY_PATH')) {
	define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');
}

// A picture of the software itself, which every checkout has.
function stored_picture_stamp_file()
{
	$found = glob(PG_FUNCTIONS_DIR . '/assets/images/*.png');

	return $found ? $found[0] : '';
}

function test_stored_picture_stamp_is_written_afresh()
{
	$file = stored_picture_stamp_file();
	pg_assert_true($file !== '', 'a picture to ask about');

	$url = '/' . basename(PG_FUNCTIONS_DIR) . '/assets/images/' . basename($file);
	$now = $url . '?v=' . filemtime($file);

	foreach (array(
		'<img src="' . $url . '?v=1000000000">'  => '<img src="' . $now . '">',
		"<a href='" . $url . "?v=1000000000'>"   => "<a href='" . $now . "'>",
		'<img src="' . $url . '">'               => '<img src="' . $now . '">',
		'<img src="' . $now . '">'               => '<img src="' . $now . '">',
	) as $stored => $expected) {
		pg_assert_same($expected, pg_version_assets($stored), $stored);
	}
}

function test_stored_picture_stamp_other_addresses_stay()
{
	$url = '/' . basename(PG_FUNCTIONS_DIR) . '/assets/images/' . basename(stored_picture_stamp_file());

	foreach (array(
		'<img src="' . $url . '?v=2">',
		'<img src="' . $url . '?w=300&amp;v=1000000000">',
		'<img src="' . $url . '?v=1000000000&amp;x=1">',
		'<img src="https://images.example.org/a.png?v=1000000000">',
		'<img src="/no-such-file.png?v=1000000000">',
		'<a href="/some-page?v=1000000000">',
	) as $stored) {
		pg_assert_same($stored, pg_version_assets($stored), $stored);
	}
}

function test_stored_picture_stamp_in_a_srcset()
{
	$version = function ($url) {
		return ($url === '/a.jpg') ? 1766390400 : false;
	};

	foreach (array(
		'/a.jpg?v=1000000000 1x'                    => '/a.jpg?v=1766390400 1x',
		'/a.jpg?w=480&amp;v=1000000000 480w'        => '/a.jpg?w=480&amp;v=1766390400 480w',
		'/a.jpg?w=480&amp;f=webp&amp;v=1000000000 480w, /a.jpg?v=1000000000 960w' => '/a.jpg?w=480&amp;f=webp&amp;v=1766390400 480w, /a.jpg?v=1766390400 960w',
		'/a.jpg?v=2 1x'                             => '/a.jpg?v=2 1x',
		'/a.jpg?w=480&amp;v=2 480w'                 => '/a.jpg?w=480&amp;v=2 480w',
		'/b.jpg?v=1000000000 1x'                    => '/b.jpg?v=1000000000 1x',
	) as $stored => $expected) {
		pg_assert_same($expected, pg_version_srcset($stored, $version), $stored);
	}
}
