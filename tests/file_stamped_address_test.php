<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_file_stamped_address() (includes/fn/contacts.php): a panel
 * picture drawn by a file's own address carries the file's change stamp, so
 * a picture saved again under its name is not shown from a browser's copy;
 * and the places that draw a person's face use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_file_stamped_address_carries_the_change_time()
{
	pg_assert_same('/face.gif?v=1762950000', pg_file_stamped_address('/', 'face.gif', 1762950000));
	pg_assert_same('/site/face.gif?v=12', pg_file_stamped_address('/site/', 'face.gif', '12'), 'a stamp read as text');
}

function test_file_stamped_address_without_a_stamp_stays_bare()
{
	pg_assert_same('/face.gif', pg_file_stamped_address('/', 'face.gif', 0));
	pg_assert_same('/face.gif', pg_file_stamped_address('/', 'face.gif', null), 'no files row');
	pg_assert_same('/face.gif', pg_file_stamped_address('/', 'face.gif', -5));
	pg_assert_same('/face.gif', pg_file_stamped_address('/', 'face.gif', 'x'));
}

// Each place that draws a person's face by its file reads the stamp with
// the name.
function test_file_stamped_address_used_by_the_faces()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$places = array(
		'includes/fn/output.php' => array('files.timestamp AS file_timestamp', "pg_file_stamped_address(PATH, \$person['file_name']"),
		'includes/workspace/people.php' => array('f.timestamp AS image_file_timestamp', "pg_file_stamped_address(PATH, \$row['image_file_name']"),
		'chat.php' => array('files.timestamp AS image_file_timestamp', 'pg_file_stamped_address(PATH, $image_file_name, $image_file_timestamp)'),
		'includes/dashboard/widgets/widget_4.php' => array('files.timestamp AS image_file_timestamp', "\$eg_person['image_file_timestamp'] ?? 0"),
		'includes/fn/widgets_account.php' => array('files.timestamp AS image_file_timestamp', "pg_file_stamped_address(\$output, \$row['image_file_name']"),
		'includes/fn/contact_list.php' => array('SELECT id, name, timestamp FROM files', 'pg_file_stamped_address(PATH, $file_name'),
		'includes/fn/person_records.php' => array('pg_contact_picture_address($file_id)'),
		'includes/forms/contact_form.php' => array('SELECT id, name, folder, type, size, design, image_width, image_height, optimized, timestamp FROM files', "pg_file_stamped_address(\$base, encode_url_path(\$name), \$row['timestamp'] ?? 0)"),
		'view_order.php' => array('pg_contact_picture_address($contact_file_id)'),
	);

	foreach ($places as $file => $needles) {
		$source = (string) file_get_contents($root . $file);

		foreach ($needles as $needle) {
			pg_assert_contains($needle, $source, $file);
		}
	}

	$chat = (string) file_get_contents($root . 'chat.php');
	pg_assert_same(3, substr_count($chat, 'files.timestamp AS image_file_timestamp'), 'every chat query that reads the picture reads its stamp');
}

/**
 * The UPDATEs of files under pinegrap/ that store a new size with a change
 * time: the bytes were written over.
 *
 * @return array[] file, sql
 */
function file_stamped_address_test_writers()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $path => $info) {
		if (substr((string) $path, -4) !== '.php') {
			continue;
		}

		$source = (string) file_get_contents($path);

		if (strpos($source, 'UPDATE files') === false) {
			continue;
		}

		preg_match_all('/UPDATE files\s+SET\b.*?\bWHERE\b/s', $source, $found);

		foreach ($found[0] as $sql) {
			if (preg_match('/\bsize = |\$size_sql/', $sql) && (strpos($sql, 'timestamp = ') !== false)) {
				$writers[] = array('file' => str_replace('\\', '/', substr((string) $path, strlen($root))), 'sql' => $sql);
			}
		}
	}

	return $writers;
}

// files.timestamp counts whole seconds: a canvas attached blank and drawn
// within the same second kept its address, and the browser its blank copy.
function test_file_stamped_address_moves_with_every_save_of_a_picture()
{
	// Scripts, stylesheets, pages and data files: no picture among them.
	$texts = array('edit_theme_css.php', 'edit_javascript.php', 'update_imported_items.php',
		'includes/workspace/page.php', 'includes/panel/designer.php', 'includes/fn/designer.php',
		'includes/fn/design_themes.php', 'includes/fn/designer_library.php', 'includes/fn/seo.php');
	$checked = array();

	foreach (file_stamped_address_test_writers() as $writer) {
		if (!in_array($writer['file'], $texts, true)) {
			$checked[$writer['file']] = true;
			pg_assert_contains('timestamp = " . pg_file_next_stamp_sql()', $writer['sql'], $writer['file']);
		}
	}

	foreach (array('canvas.php', 'canvas_draw.php', 'canvas_card.php', 'assist_picture_file.php') as $file) {
		pg_assert_true(isset($checked['includes/workspace/' . $file]), $file . ' was read');
	}
}

function test_file_next_stamp_is_past_the_stored_one()
{
	$sql = pg_file_next_stamp_sql();

	pg_assert_same('GREATEST(UNIX_TIMESTAMP(), COALESCE(timestamp, 0) + 1)', $sql, 'now, or one past the stored value; a row without one gets now');
}
