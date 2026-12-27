<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Plans a language's picture of a canvas with a picture layer
 * (pg_picture_tr_server_plan(), pg_picture_tr_server_picture()) in a process
 * of its own, on a site at example.com whose files are banner.png (open to
 * everybody), secret.png (closed) and drawn.png (open, an SVG's bytes).
 * Prints as JSON the plan's error and layers for each address, and the names
 * looked for, for tests/picture_translation_server_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('HOSTNAME_SETTING', 'example.com');

$layer_asked = array();
$layer_open = array(1, 3);
$layer_names = array('banner.png' => 1, 'secret.png' => 2, 'drawn.png' => 3);
$layer_paths = array(1 => tempnam(sys_get_temp_dir(), 'pglayer'), 3 => tempnam(sys_get_temp_dir(), 'pglayer'));
$layer_paths[2] = $layer_paths[1];
file_put_contents($layer_paths[1], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
file_put_contents($layer_paths[3], '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><rect width="9" height="9"/></svg>');

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function pg_picture_load() { require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php'); }
function pg_file_open_to_everyone($id) { return in_array((int) $id, $GLOBALS['layer_open'], true); }
function pg_file_local_copy($id) { return $GLOBALS['layer_paths'][(int) $id]; }
function db_value($sql)
{
	preg_match("/name = '([^']*)'/", $sql, $match);
	$GLOBALS['layer_asked'][] = $match[1];

	return $GLOBALS['layer_names'][$match[1]] ?? null;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');

pg_picture_load();

$layer_plan = function ($src) {
	$doc = array('v' => 1, 'artboard' => array('width' => 400, 'height' => 200, 'background' => '#ffffff'), 'layers' => array(
		array('id' => 'r1', 'type' => 'rect', 'fill' => 'solid', 'stroke' => 0, 'color' => '#336699', 'x' => 0, 'y' => 0, 'w' => 400, 'h' => 200),
		array('id' => 't1', 'type' => 'text', 'text' => 'Sale', 'font' => 'g:Roboto', 'size' => 60, 'weight' => 400, 'color' => '#111111', 'x' => 40, 'y' => 60, 'w' => 160, 'h' => 75),
		array('id' => 'i1', 'type' => 'image', 'x' => 200, 'y' => 0, 'w' => 100, 'h' => 100) + (($src === null) ? array() : array('src' => $src)),
	));
	$plan = pg_picture_tr_server_plan($doc, array(array('id' => 't1', 'field' => 'text', 'text' => 'Saldo')),
		array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png', 'jpeg', 'webp')), 0.0, null, false, null, 'pg_picture_tr_server_picture');

	return array($plan['error'], ($plan['error'] === '') ? array_column($plan['plan']['items'], 'kind') : array());
};

$layer_out = array();

foreach (array(
	'open' => '/banner.png?w=640', 'closed' => '/secret.png', 'missing' => '/gone.png', 'svg' => '/logo.svg', 'svg_named_png' => '/drawn.png',
	'outside' => 'https://images.example.net/photo.jpg', 'outside_same_name' => '//example.net/banner.png', 'folder' => '/data/banner.png',
	'data' => 'data:image/png;base64,AAAA', 'none' => null,
) as $layer_name => $layer_src) {
	$layer_out[$layer_name] = $layer_plan($layer_src);
}

$layer_out['asked'] = $layer_asked;
$layer_out['own_host'] = $layer_plan('https://example.com/banner.png');
$layer_open = array();
$layer_out['closed_since'] = $layer_plan('/banner.png');

foreach (array_unique($layer_paths) as $layer_path) {
	@unlink($layer_path);
}

echo json_encode($layer_out);
