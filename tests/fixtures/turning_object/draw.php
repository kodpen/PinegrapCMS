<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws a stand-in set of views for the "Turning object": a box seen from
 * all sides with the view's number on it, the views in rows as a real set
 * has them. For a sandbox; no picture of it is kept in the repository.
 *
 * Usage: php tests/fixtures/turning_object/draw.php <folder> [views] [side] [webp|png]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', __DIR__ . '/../../../pinegrap');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');

$folder = isset($argv[1]) ? $argv[1] : sys_get_temp_dir();
$views = isset($argv[2]) ? (int) $argv[2] : 36;
$side = isset($argv[3]) ? (int) $argv[3] : 300;
$type = isset($argv[4]) ? $argv[4] : 'webp';

$grid = pg_turning_object_grid($views);
$image = imagecreatetruecolor($grid['columns'] * $side, $grid['rows'] * $side);
imagealphablending($image, false);
imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
imagesavealpha($image, true);
imagealphablending($image, true);

$faces = array(array(220, 70, 60), array(60, 130, 210), array(240, 180, 50), array(70, 170, 100));

for ($i = 0; $i < $views; $i++) {
	$x = ($i % $grid['columns']) * $side + $side / 2;
	$y = (int) floor($i / $grid['columns']) * $side;
	$corners = array();

	for ($k = 0; $k < 4; $k++) {
		$a = 2 * M_PI * $i / $views + M_PI / 4 + $k * M_PI / 2;
		$corners[] = array($x + sin($a) * $side * 0.4, cos($a));
	}

	// The faces turned to the viewer, left to right.
	for ($k = 0; $k < 4; $k++) {
		$p = $corners[$k];
		$q = $corners[($k + 1) % 4];

		if ($q[0] < $p[0]) {
			$color = imagecolorallocate($image, $faces[$k][0], $faces[$k][1], $faces[$k][2]);
			imagefilledpolygon($image, array_map('intval', array(
				$p[0], $y + $side * (0.24 - 0.04 * $p[1]), $q[0], $y + $side * (0.24 - 0.04 * $q[1]),
				$q[0], $y + $side * (0.76 + 0.06 * $q[1]), $p[0], $y + $side * (0.76 + 0.06 * $p[1]))), 4, $color);
		}
	}

	imagestring($image, 5, (int) ($x - 9), (int) ($y + $side * 0.88), (string) $i, imagecolorallocate($image, 128, 128, 128));
}

$file = rtrim($folder, '/') . '/' . pg_turning_object_file_name('box', $views, $type);
$type === 'png' ? imagepng($image, $file) : imagewebp($image, $file, 80);
echo $file . ' ' . filesize($file) . "\n";
