<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Fills a sandbox (tools/setup_sandbox.sh) with the designs the Page
 * Design Studio's Prototype view is measured on: "Prototype speed 20",
 * "Prototype speed 50" and "Prototype speed 100", each a visual design of
 * that many pages linking to each other (tools/prototype_speed/pages.php),
 * pictures from the starter site's files. Saved through
 * pg_designer_save_page(), as the editor's Save writes a page.
 *
 * Running it again changes nothing: a design is found by its name first.
 * Any database but the sandbox's is refused. Prints one JSON line last:
 * size => design id.
 *
 * Usage:  php tools/prototype_speed/fill.php [size ...]   (20 50 100)
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

require __DIR__ . '/pages.php';

$sizes = array();
foreach (array_slice($argv, 1) as $arg) {
	if ((int) $arg > 1) {
		$sizes[] = (int) $arg;
	}
}
if (!$sizes) {
	$sizes = pg_proto_speed_sizes();
}

$root = dirname(__DIR__, 2) . '/pinegrap';
if (!is_file($root . '/data/config.php')) {
	fwrite(STDERR, "No pinegrap/data/config.php: set up the instance with tools/setup_sandbox.sh first.\n");
	exit(1);
}

chdir($root);
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require './init.php';

if (DB_DATABASE !== 'pinegrap_sandbox') {
	fwrite(STDERR, 'Refusing to fill ' . DB_DATABASE . ": not the sandbox database.\n");
	exit(1);
}

$admin = db_item("SELECT user_id, user_username, user_role FROM user WHERE user_role = '0' ORDER BY user_id LIMIT 1");
if (!$admin) {
	fwrite(STDERR, "No administrator to save the pages as.\n");
	exit(1);
}
$user = array('id' => (int) $admin['user_id'], 'role' => 0, 'username' => (string) $admin['user_username']);
$_SESSION['sessionusername'] = $user['username'];
$_SESSION['sessionuserid'] = $user['id'];

// Public pictures of the starter site, in a fixed order.
$images = array();
$rows = db_items("SELECT files.name FROM files INNER JOIN folder ON files.folder = folder.folder_id
	WHERE files.type IN ('jpg', 'jpeg', 'png', 'webp') AND folder.folder_access_control_type = 'public'
	ORDER BY files.id LIMIT 24");
foreach (is_array($rows) ? $rows : array() as $row) {
	if (is_file($root . '/data/files/' . $row['name'])) {
		$images[] = OUTPUT_PATH . encode_url_path($row['name']);
	}
}

$folder = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
$made = array();

foreach ($sizes as $size) {
	$design = pg_proto_speed_design_name($size);
	$names = pg_proto_speed_page_names($size);
	$style_id = (int) db_value("SELECT style_id FROM style WHERE style_name = '" . e($design) . "' LIMIT 1");

	if ($style_id > 0) {
		$count = (int) db_value("SELECT COUNT(*) FROM page WHERE page_style = '$style_id'");
		if ($count !== $size) {
			fwrite(STDERR, "$design exists with $count pages, not $size: delete it in the panel and run again.\n");
			exit(1);
		}
		echo "$design: there already (design $style_id)\n";
		$made[$size] = $style_id;
		continue;
	}

	$style_id = (int) save_system_style(array('name' => $design, 'user_id' => $user['id']));
	if ($style_id <= 0) {
		fwrite(STDERR, "$design: the design could not be made.\n");
		exit(1);
	}

	foreach ($names as $i => $name) {
		$tree = pg_proto_speed_page_tree($i, $names, $images);
		$saved = pg_designer_save_page($style_id, array(
			'page_id'     => 0,
			'page_name'   => $name,
			'page_title'  => 'Page ' . ($i + 1),
			'page_folder' => $folder,
			'page_draft'  => 0,
			'tree_json'   => json_encode($tree),
		), $user);
		if (empty($saved['ok'])) {
			fwrite(STDERR, "$name: " . implode(' ', isset($saved['errors']) ? $saved['errors'] : array()) . "\n");
			exit(1);
		}
	}
	echo "$design: $size pages (design $style_id)\n";
	$made[$size] = $style_id;
}

// An editor left open by an earlier run (a stopped browser says no
// goodbye) would open the next one in view mode for a minute.
if ($made) {
	$in = implode(',', array_map('intval', $made));
	db("DELETE FROM designer_presence WHERE style_id IN ($in)");
	db("DELETE FROM designer_page_lock WHERE style_id IN ($in)");
}

echo json_encode($made) . "\n";
