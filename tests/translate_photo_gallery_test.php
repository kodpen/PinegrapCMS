<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the photo galleries in the site translation: which folders and
 * files enter the scan (a gallery on a page shows them and a visitor can be
 * let in), how many reads a large site takes, the group and the scope of a
 * save, the one read of the translations when a gallery is drawn, a file
 * name that is never translated, and which saves open a job.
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
require_once(__DIR__ . '/helpers/php_run.php');

// id => parent and access type, as pg_folder_access_tree() keeps them.
function translate_photo_gallery_tree($folders)
{
	$rows = array();

	foreach ($folders as $id => $folder) {
		$rows[$id] = array('folder_id' => (string) $id, 'folder_parent' => (string) $folder[0], 'folder_access_control_type' => $folder[1]);
	}

	return $rows;
}

function test_translate_photo_gallery_group()
{
	pg_tr_load();

	$groups = pg_tr_owner_groups();
	$types = array('gallery_album', 'gallery_photo');

	pg_assert_same($types, $groups['gallery']['types'] ?? null, 'the group is listed');
	pg_assert_same(lang('Photo Gallery'), $groups['gallery']['label']);

	foreach ($types as $type) {
		pg_assert_true(strlen($type) <= 32, 'fits the owner type column');
		pg_assert_true(in_array($type, pg_tr_saved_owner_types(), true), $type);
		pg_assert_same(array(array($type, 7)), pg_tr_scope_owners($type . ':7'));
		pg_assert_same($groups['gallery']['label'], pg_tr_activity_scope_label($type . ':7', $groups, array()));

		$lines = pg_tr_screen_use_lines(array(array('owner_type' => $type, 'owner_id' => 7)), array($type . ':7' => 'Kids <12'));
		pg_assert_same(array('group' => 'gallery'), $lines[0]['scope']);
		pg_assert_same('Kids <12', $lines[0]['label']);
		pg_assert_same('Kids <12', pg_tr_owner_name($type, 'Kids <12'));
		pg_assert_same(5, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/context.php'), "'" . $type . "'"), 'the order, the owners, the names, their query and the owners after the records');
	}

	pg_assert_contains('pg_tr_gallery_prune($page_ids)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php'), 'an album no gallery shows leaves with the deleted pages');
}

// Only what lies below a gallery's top, and never a folder no visitor can be
// let into: the Recycle Bin, a private folder nobody outside the staff has a
// right on, the Workspace's own, which give such rights to its people.
function test_translate_photo_gallery_folders()
{
	pg_tr_load();

	$rows = translate_photo_gallery_tree(array(
		1 => array(0, 'public'), 2 => array(1, ''), 3 => array(2, ''), 4 => array(2, 'private'), 5 => array(4, 'public'), 6 => array(4, ''),
		7 => array(1, 'private'), 8 => array(7, ''), 9 => array(1, ''), 10 => array(9, ''), 11 => array(1, 'private'), 12 => array(11, ''),
		13 => array(2, 'membership'), 14 => array(1, ''),
	));
	$granted = array(7 => true, 12 => true);
	$folders = function ($tops) use ($rows, $granted) {
		return pg_tr_gallery_folders_below($tops, $rows, 9, $granted, array(11));
	};

	pg_assert_same(array(2, 3, 5, 13), $folders(array(2)), 'the album of a closed folder opens by its own address');
	pg_assert_same(array(7, 8), $folders(array(7)), 'a right on the folder opens those below it');
	pg_assert_same(array(), $folders(array(4)), 'a closed top shows nothing');
	pg_assert_same(array(), $folders(array(10)), 'nor does one in the Recycle Bin');
	pg_assert_same(array(1, 2, 3, 5, 7, 8, 13, 14), $folders(array(1, 2)), 'the whole site: no bin, no closed folder, none of the Workspace');
	pg_assert_same(array(), $folders(array()));
	pg_assert_same(array(), $folders(array(99)), 'a folder that is gone');

	$loop = translate_photo_gallery_tree(array(1 => array(2, ''), 2 => array(1, '')));
	pg_assert_same(array(1, 2), pg_tr_gallery_folders_below(array(1), $loop, 0, array(), array()), 'a loop in the parents ends');
}

// The scan over a database: 2,500 photos with a description among as many
// without one take three reads of the files, whatever the site holds beside.
function test_translate_photo_gallery_scan()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$ran = array();
$stored = array();
function db_items($sql) { global $pdo, $ran; $ran[] = $sql; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_widget_load($family) { require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_photo_gallery.php'; }
function pg_public_image_file_types() { return array('jpg', 'png'); }
function pg_file_open_roots() { return array('workspace' => 6); }
function pg_sw_widget_page_index() { return array('pages' => array(array('page_id' => '1', 'page_folder' => '1')), 'by_sid' => array(41 => array(0))); }
function pg_tr_translatable_pages() { return array(array('page_id' => '1'), array('page_id' => '2'), array('page_id' => '3')); }
function pg_tr_plain_segments($field, $text, &$position) { return ($text === '2026') ? array() : array(array('field' => $field, 'text' => $text, 'position' => $position++)); }
function pg_tr_store_owner_type($type, $by_owner, $kind, $kinds, $only) { global $stored; $stored[] = array($type, $by_owner, $only); return count($by_owner); }
function pg_folder_access_tree() {
	global $pdo;
	$rows = array();
	foreach ($pdo->query('SELECT folder_id, folder_parent, folder_access_control_type FROM folder')->fetchAll(PDO::FETCH_ASSOC) as $row) { $rows[$row['folder_id']] = $row; }
	return array('rows' => $rows, 'bin' => 0);
}
// The two rules of the folders, from the file that holds them.
$source = file_get_contents($pg_dir . '/includes/authentication.php');
foreach (array('pg_folder_in_bin_chain', 'pg_folder_access_resolve') as $name) {
	$start = strpos($source, 'function ' . $name . '(');
	eval(substr($source, $start, strpos($source, "\n}\n", $start) + 2 - $start));
}
require $pg_dir . '/includes/translate/photo_gallery.php';

$pdo->exec('CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_name TEXT, folder_access_control_type TEXT)');
$pdo->exec('CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, description TEXT, folder INTEGER, type TEXT, design INTEGER, attachment INTEGER)');
$pdo->exec('CREATE TABLE page (page_id INTEGER, page_folder INTEGER, page_type TEXT)');
$pdo->exec('CREATE TABLE shared_components (id INTEGER, system_region_config TEXT)');
$pdo->exec('CREATE TABLE translation_uses (owner_type TEXT, owner_id INTEGER, node_id TEXT, field TEXT)');
$pdo->exec('CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)');
$pdo->exec('CREATE TABLE user (user_id INTEGER, user_role INTEGER)');
$pdo->exec("INSERT INTO folder VALUES (1, 0, 'Site', 'public'), (2, 1, 'Summer', ''), (3, 2, 'Beach', ''), (4, 1, 'Winter', ''), (5, 1, '2026', ''),
	(6, 1, 'Workspace', 'private'), (7, 1, 'Contracts', 'private'), (8, 4, 'Client', 'private'), (9, 4, 'Former client', 'private'), (10, 4, 'Staff', 'private')");
$pdo->exec("INSERT INTO page VALUES (1, 1, 'standard'), (2, 4, 'photo gallery'), (3, 7, 'standard'), (4, 7, 'photo gallery')");
$pdo->exec("INSERT INTO shared_components VALUES (41, '{\"regionType\":\"photo_gallery\",\"folder_id\":2}'), (42, '{\"regionType\":\"photo_gallery\",\"folder_id\":5}'), (43, '{\"regionType\":\"photo_gallery\",\"folder_id\":0}')");
$pdo->exec("INSERT INTO translation_uses VALUES ('page_ref', 3, 'shared', '42')");
$pdo->exec("INSERT INTO user VALUES (1, 3), (2, 3), (3, 1)");
$pdo->exec("INSERT INTO aclfolder VALUES (1, 8, 1, '0000-00-00'), (2, 9, 1, '2020-01-01'), (3, 10, 1, '0000-00-00')");
$pdo->beginTransaction();
$add = $pdo->prepare('INSERT INTO files (name, description, folder, type, design, attachment) VALUES (?, ?, ?, ?, ?, ?)');
for ($i = 1; $i <= 2500; $i++) {
	$add->execute(array("a$i.jpg", "Photo number $i", 3, 'jpg', 0, 0));
	$add->execute(array("b$i.jpg", '', 3, 'jpg', 0, 0));
}
foreach (array(array('Not in a gallery', 1, 'jpg', 0, 0), array('A contract', 7, 'jpg', 0, 0), array('A design file', 2, 'jpg', 1, 0), array('An attachment', 2, 'jpg', 0, 1), array('A document', 2, 'pdf', 0, 0), array('For the client', 8, 'png', 0, 0)) as $file) {
	$add->execute(array_merge(array('x'), $file));
}
$pdo->commit();

$whole = pg_tr_extract_gallery();
$queries = count($ran);
$files = count(preg_grep('/FROM files/', $ran));
$albums = array();
foreach ($stored[0][1] as $id => $segments) { $albums[$id] = $segments[0]['text']; }
$photos = array_column(array_map('current', $stored[1][1]), 'text');
$out = array('whole' => $whole, 'queries' => $queries, 'files' => $files, 'albums' => $albums, 'photos' => count($photos), 'last' => end($photos),
	'types' => array($stored[0][0], $stored[1][0]), 'only' => array($stored[0][2], $stored[1][2]));
$stored = array();
$ran = array();
pg_tr_extract_gallery('gallery_photo', 5);
pg_tr_extract_gallery('gallery_album', 7);
pg_tr_extract_gallery('gallery_album', 3);
$out['one'] = $stored;
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['error'] ?? null);
	pg_assert_same(array('2' => 'Summer', '3' => 'Beach', '4' => 'Winter', '8' => 'Client'), $run['albums'], 'the galleries\' folders alone: not the site\'s, not a number, not one only staff opens');
	pg_assert_same(2501, $run['photos'], 'the described photos the galleries show');
	pg_assert_same('For the client', $run['last']);
	pg_assert_same(3, $run['files'], 'a batch a thousand photos');
	pg_assert_true($run['queries'] <= 8, 'the reads do not grow with the files: ' . $run['queries']);
	pg_assert_same(array('gallery_album', 'gallery_photo'), $run['types']);
	pg_assert_same(array(null, null), $run['only'], 'every use of the two types is replaced');
	pg_assert_same(array('owners' => 2505, 'segments' => 2505), $run['whole']);
	pg_assert_same('gallery_photo', $run['one'][0][0], 'one photo, on its save');
	pg_assert_same(array(5), array_keys($run['one'][0][1]));
	pg_assert_same(array(5), $run['one'][0][2]);
	pg_assert_same(array('gallery_album', array(), array(7)), $run['one'][1], 'a folder no gallery shows keeps nothing');
	pg_assert_same(array(3), array_keys($run['one'][2][1]));
}

// Drawing 200 photos reads the language's translations once.
function test_translate_photo_gallery_drawn_in_one_read()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$reads = 0;
$loaded = array();
$map = array('Summer' => 'Sommer', 'On the beach' => 'Am Strand');
function pg_tr_load() {}
function pg_tr_language() { return $GLOBALS['language']; }
function pg_tr_active() { return $GLOBALS['language'] !== ''; }
function pg_tr_map_load($language) { global $loaded, $reads; if (!isset($loaded[$language])) { $loaded[$language] = true; $reads++; } }
function pg_tr_data_text($text) { global $loaded, $reads, $map; if (!$loaded) { $reads++; } return $map[$text] ?? $text; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_file_name_stem($name) { return pathinfo($name, PATHINFO_FILENAME); }
function encode_url_path($path) { return $path; }
function _render_tree_node($node) { return $node['html']; }
function _eo_apply_visibility_bindings(&$tree, $flags) {}
function _pg_sw_fill_tokens($html, $values) { foreach ($values as $k => $v) { $html = str_replace('^^' . $k . '^^', $v, $html); } return $html; }
function pg_sw_escape_token_values($values) { return array_map('htmlspecialchars', $values); }
function pg_sw_sweep_tokens($html) { return $html; }
require $pg_dir . '/includes/fn/widgets_photo_gallery.php';
$photos = array(array('id' => 1, 'name' => 'Summer.jpg', 'description' => ''), array('id' => 2, 'name' => 'b.jpg', 'description' => 'On the beach'));
for ($i = 3; $i <= 200; $i++) { $photos[] = array('id' => $i, 'name' => "c$i.jpg", 'description' => "Untranslated $i"); }
$albums = array(array('id' => 7, 'name' => 'Summer', 'photo' => 'Summer.jpg', 'photos' => 3));
$nodes = array(array('html' => '<figure><img class="x" alt="^^__gallery_item_alt^^"><img src="logo.png" alt="Logo"></figure>'));
$out = array();
foreach (array('', 'de') as $language) {
	$rows = pg_gal_rows(pg_gal_rows_in_language($albums, 'name'), pg_gal_rows_in_language($photos, 'description'), '/g', '/');
	$out[] = array('reads' => $reads, 'album' => $rows[0]['__gallery_item_name'], 'image' => $rows[0]['__gallery_item_image_url'],
		'stem' => array($rows[1]['__gallery_item_name'], $rows[1]['__gallery_item_alt']), 'photo' => array($rows[2]['__gallery_item_description'], $rows[2]['__gallery_item_alt']),
		'html' => array(pg_gal_row_html($nodes, $rows[1]), pg_gal_row_html($nodes, $rows[2]), pg_gal_row_html($nodes, $rows[0])));
	if ($language === '') { $GLOBALS['language'] = 'de'; }
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['error'] ?? null);

	$img = function ($alt, $mark = '') {
		return '<figure><img' . $mark . ' class="x" alt="' . $alt . '"><img src="logo.png" alt="Logo"></figure>';
	};

	pg_assert_same(0, $run[0]['reads'], 'the site\'s own language reads none');
	pg_assert_same('Summer', $run[0]['album']);
	pg_assert_same($img('Summer'), $run[0]['html'][0]);
	pg_assert_same(1, $run[1]['reads'], 'one read for 200 photos and the albums');
	pg_assert_same('Sommer', $run[1]['album']);
	pg_assert_same('/Summer.jpg', $run[1]['image'], 'an address keeps the file\'s name');
	pg_assert_same(array('Summer.jpg', 'Summer'), $run[1]['stem'], 'a file name is never translated, an album of the same name or not');
	pg_assert_same(array('Am Strand', 'Am Strand'), $run[1]['photo']);
	pg_assert_same($img('Summer', ' translate="no"'), $run[1]['html'][0], 'nor by the pass over the finished page');
	pg_assert_same($img('Am Strand'), $run[1]['html'][1]);
	pg_assert_same($img('Sommer'), $run[1]['html'][2]);
}

// The pass over the finished page leaves a marked picture's alt.
function test_translate_photo_gallery_marked_alt_stays()
{
	pg_tr_load();

	$html = pg_tr_render_db_html('<a href="/x"><img translate="no" alt="Summer"></a><a href="/y"><img alt="Summer"></a><h4>Summer</h4>', function ($text) {
		return ($text === 'Summer') ? array('Sommer', 'text') : null;
	});

	pg_assert_same('<a href="/x"><img translate="no" alt="Summer"></a><a href="/y"><img alt="Sommer"></a><h4>Sommer</h4>', $html);
}

// The classic page: a layout file is given the texts in the page's language,
// the system layout prints each alone and marks a nameless photo.
function test_translate_photo_gallery_classic_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');

	pg_assert_contains("'album_name' => pg_tr_data_text((string) \$folder_name),", $source);
	pg_assert_contains("'albums' => pg_gal_rows_in_language(\$albums, 'name'),", $source);
	pg_assert_contains("'photos' => pg_gal_rows_in_language(\$photos, 'description'),", $source);
	pg_assert_contains("pg_gal_photo_alt_mark(\$photo['description']) . ' alt=\"'", $source);
	pg_assert_same(2, substr_count($source, "<h4>' . h(\$folder_name) . '</h4>"), 'the heading stands alone');
	pg_assert_contains("'__album_name' => \$folder_id > 0 ? (string)pg_tr_data_text(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_photo_gallery.php'));
}

// Every save of a folder's name or a file's description opens a job.
function test_translate_photo_gallery_saves_open_a_job()
{
	$saves = array(
		'gallery_album' => array('includes/explorer/handle_items.php' => 2, 'includes/api/resources/folders.php' => 2, 'includes/workspace/ai_content_kinds.php' => 2),
		'gallery_photo' => array('includes/explorer/handle_file_window.php' => 1, 'includes/explorer/handle_upload.php' => 1, 'includes/api/resources/files.php' => 1,
			'includes/workspace/canvas_save.php' => 1, 'includes/fn/picture_drawing.php' => 1),
	);

	foreach ($saves as $type => $files) {
		foreach ($files as $file => $count) {
			pg_assert_same($count, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), "pg_tr_owner_auto_saved('" . $type . "', "), $file);
		}
	}
}
