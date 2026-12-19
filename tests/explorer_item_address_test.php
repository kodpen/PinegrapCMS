<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_explorer_item_address() (view_folder_and_files_f.php): the
 * address Files sends with a file or page is the stored name encoded with
 * encode_url_path(), so a name with a space, brackets, #, %, + or Turkish
 * letters shows and opens from its thumbnail, Quick Look, Open in a new tab
 * and Copy address; and every place of the file list that builds it uses it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function test_explorer_item_address_encodes_the_stored_name()
{
	pg_assert_same('/clip%20test%20%232%20100%25.png', pg_explorer_item_address('/', 'clip test #2 100%.png'), '# and %');
	pg_assert_same('/clip-test%5B1%5D.png', pg_explorer_item_address('/', 'clip-test[1].png'), 'brackets');
	pg_assert_same('/a%2Bb.png', pg_explorer_item_address('/', 'a+b.png'), 'plus');
	pg_assert_same('/%C3%A7i%C3%A7ek%20%C4%9F.png', pg_explorer_item_address('/', 'çiçek ğ.png'), 'Turkish letters');
	pg_assert_same('/site/about-us', pg_explorer_item_address('/site/', 'about-us'), 'a plain page name stays as it is');
	pg_assert_same('/', pg_explorer_item_address('/', null), 'no name');
}

// The address decodes back to the stored name once, and only once.
function test_explorer_item_address_decodes_to_the_name()
{
	foreach (array('clip test #2 100%.png', 'clip-test[1].png', 'a+b.png', 'çiçek ğ.png') as $name) {
		pg_assert_same('/' . $name, rawurldecode(pg_explorer_item_address('/', $name)), $name);
	}
}

// The file list, the page list and the Artifact Canvas door of a
// presentation build their url with it; none adds the raw name to PATH.
function test_explorer_item_address_used_by_the_list()
{
	$explorer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$media = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php');

	pg_assert_contains("'url' => pg_explorer_item_address(PATH, \$file['name']),", $explorer, 'file payload');
	pg_assert_contains("\$url = pg_explorer_item_address(PATH, \$page['page_name']);", $explorer, 'page payload');
	pg_assert_contains("'url'       => pg_explorer_item_address(PATH, \$office_file['name']),", $media, 'canvas door');

	foreach (array('view_folder_and_files_f.php' => $explorer, 'handle_files_media.php' => $media) as $file => $source) {
		pg_assert_same(0, preg_match("/PATH \\. \\\$[a-z_]+\\['(name|page_name)'\\]/", $source), $file . ' builds no raw address');
	}
}
