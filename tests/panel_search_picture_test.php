<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the pictures of the panel search box's results: the server sends a
 * whole address (pg_panel_search_picture()), so a contact's picture kept as
 * an address (an Unsplash pick in contacts.image) is drawn as it is instead
 * of after the site's path, and the box sets it with .attr(), never into an
 * HTML string.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

// The picture's change time is looked up in the files folder.
if (!defined('FILE_DIRECTORY_PATH')) {
	define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');
}

function test_panel_search_picture_addresses()
{
	pg_assert_same(PATH . 'my%20photo.jpg', pg_panel_search_picture('my photo.jpg'), 'a file name after the path, encoded');
	pg_assert_same('https://images.unsplash.com/photo-1?w=400', pg_panel_search_picture('', 'https://images.unsplash.com/photo-1?w=400'), 'an address as it is');
	pg_assert_same(PATH . 'old.png', pg_panel_search_picture(null, 'old.png'), 'an older bare name in contacts.image');
	pg_assert_same(PATH . 'file.jpg', pg_panel_search_picture('file.jpg', 'https://x.test/a.jpg'), 'the file comes first');
	pg_assert_same(null, pg_panel_search_picture('', ''), 'none');
	pg_assert_same(null, pg_panel_search_picture(null, null), 'none (null)');
}

function test_panel_search_picture_used_and_set_safely()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
	pg_assert_contains("pg_panel_search_picture(\$r['image_name'])", $php, 'product picture');
	pg_assert_contains("pg_panel_search_picture(\$r['file_name'], \$r['image'])", $php, 'contact picture');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js');
	pg_assert_contains('picture.src = item.image;', $js, 'the whole address, no path before it and no markup');
}
