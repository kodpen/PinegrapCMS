<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import ZIP File (import_zip.php) and the helpers it shares in
 * update_imported_items.php: names and folders taken from the archive, the
 * page markup it keeps and the references it rewrites.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/update_imported_items.php');

function import_zip_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_zip.php');
}

// With a tag, images/logo.png and blog/images/logo.png both want
// logo-tag.png. The second must not take the first one's name as an "old
// file" and rename it to a backup: the first one's pages would then show the
// second one's picture.
function test_import_zip_never_backs_up_a_file_of_the_same_import()
{
	$source = import_zip_hunt_source();
	pg_assert_contains('$imported_file_ids = array();', $source, 'the ids this import wrote are kept');
	pg_assert_contains("isset(\$imported_file_ids[(int) \$old_file['id']])", $source, 'a file of this import is never backed up');
	pg_assert_contains('$imported_file_ids[(int) $file_id] = true;', $source, 'each written file is remembered');
}

// A page name is the entry's name before its first dot with the tag added,
// cut to the 100-character page column before the uniqueness check: a longer
// one was cut by the column after it, the check never matched the stored
// row, and two imports gave two pages the same name.
function test_import_zip_page_name()
{
	pg_assert_same('about-site', pg_zip_import_page_name('about.min.html', 'site'), 'stem before the first dot, tag after');
	pg_assert_same('about', pg_zip_import_page_name('.about.html', ''), 'leading dots skipped');
	pg_assert_same('my-page-a-b', pg_zip_import_page_name('my page.html', 'a&b'), 'spaces and ampersands become hyphens');
	$name = pg_zip_import_page_name(str_repeat('p', 120) . '.html', 'mytag');
	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'cut to the page column');
	$name = pg_zip_import_page_name(str_repeat('ğ', 98) . '.html', 'tag');
	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'counted in characters');
}

// The folder name is the archive's name, the time and the tag, cut to the
// folder column with the time and the tag kept whole.
function test_import_zip_folder_name_fits()
{
	$source = import_zip_hunt_source();
	pg_assert_contains('pg_site_import_folder_name($zip_file_name,', $source, 'folder name built to fit');
	pg_assert_contains('pg_zip_import_page_name($name, $import_name)', $source, 'page name built to fit');
	$name = pg_site_import_folder_name(str_repeat('z', 120) . '.zip', 'Tue 3 Nov 2026 03:05', 'mytag');
	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'a long archive name is cut');
	pg_assert_same('Tue 3 Nov 2026 03:05-mytag', substr($name, -26), 'time and tag stay');
}

// A page saved in windows-1254 or iso-8859-9 declares it in a meta tag. The
// import takes that tag out and adds utf-8, so the bytes must be turned into
// UTF-8 first: kept as they were, the Turkish letters came out broken and
// MySQL cut the stored style code at the first of them.
function test_imported_page_to_utf8()
{
	$html = "<html><head><meta charset=\"windows-1254\"><title>\xDDstanbul</title></head><body>\xFE\xF0\xFD</body></html>";
	$utf8 = pg_imported_page_to_utf8($html);
	pg_assert_contains('İstanbul', $utf8, 'windows-1254 title');
	pg_assert_contains('<body>şğı</body>', $utf8, 'windows-1254 body');

	$html = "<head><meta http-equiv=\"Content-Type\" content=\"text/html; charset=ISO-8859-9\"></head><p>\xE7</p>";
	pg_assert_contains('<p>ç</p>', pg_imported_page_to_utf8($html), 'http-equiv charset');

	$html = "<?xml version=\"1.0\" encoding=\"windows-1254\"?><p>\xFE</p>";
	pg_assert_contains('<p>ş</p>', pg_imported_page_to_utf8($html), 'XML declaration encoding');

	$html = "<p>caf\xE9</p>";
	pg_assert_same('<p>café</p>', pg_imported_page_to_utf8($html), 'no charset: windows-1252, as a browser reads it');

	$html = '<meta charset="windows-1254"><p>İstanbul</p>';
	pg_assert_same($html, pg_imported_page_to_utf8($html), 'valid UTF-8 is left alone, whatever it declares');

	$html = "<meta charset=\"x-unknown-9\"><p>a\xFEb</p>";
	pg_assert_true(mb_check_encoding(pg_imported_page_to_utf8($html), 'UTF-8'), 'an unknown charset still gives UTF-8');
}

function test_import_zip_converts_the_page_to_utf8()
{
	$source = import_zip_hunt_source();
	$convert = strpos($source, '$content = pg_imported_page_to_utf8($content);');
	pg_assert_true($convert !== false, 'the page is converted');
	pg_assert_true($convert < strpos($source, "preg_replace('/<meta\\s+[^>]*charset.*?>/i'"), 'before its charset tag is taken out');
}

// The value of a meta description or keywords tag runs to its own closing
// quote: "Türkiye'nin" in double quotes was read as "Türkiye".
function test_imported_page_take_meta()
{
	list($value, $html) = pg_imported_page_take_meta("<head><meta name=\"description\" content=\"Türkiye'nin en iyi &amp; ucuz\"><meta name=\"keywords\" content='a, \"b\"'></head>", 'description');
	pg_assert_same("Türkiye'nin en iyi & ucuz", $value, 'apostrophe inside double quotes');
	pg_assert_same("<head><meta name=\"keywords\" content='a, \"b\"'></head>", $html, 'the description tag taken out');

	list($value, $html) = pg_imported_page_take_meta($html, 'keywords');
	pg_assert_same('a, "b"', $value, 'double quotes inside single quotes');
	pg_assert_same('<head></head>', $html, 'the keywords tag taken out');

	list($value, $html) = pg_imported_page_take_meta('<META CONTENT="x" NAME="Description" />', 'description');
	pg_assert_same('x', $value, 'content before name, any case');
	pg_assert_same('', $html, 'tag taken out');

	list($value, $html) = pg_imported_page_take_meta('<meta name="twitter:description" content="t">', 'description');
	pg_assert_same('', $value, 'another name is not read');
	pg_assert_same('<meta name="twitter:description" content="t">', $html, 'and stays');
}

function test_import_zip_reads_meta_with_helper()
{
	$source = import_zip_hunt_source();
	pg_assert_contains("pg_imported_page_take_meta(\$content, 'description')", $source, 'description');
	pg_assert_contains("pg_imported_page_take_meta(\$content, 'keywords')", $source, 'keywords');
}

// An XHTML page starts with an XML declaration. Kept in the style code, its
// "<?" reaches get_page_content.php's eval: with short_open_tag on, the page
// stops with a parse error on every view.
function test_imported_page_drop_xml_declaration()
{
	pg_assert_same('<!DOCTYPE html><html></html>', pg_imported_page_drop_xml_declaration("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE html><html></html>"), 'declaration taken out');
	pg_assert_same('<!DOCTYPE html>', pg_imported_page_drop_xml_declaration("\xEF\xBB\xBF  <?XML version='1.0'?><!DOCTYPE html>"), 'after a byte order mark and spaces');
	pg_assert_same('<p><?xml x?></p>', pg_imported_page_drop_xml_declaration('<p><?xml x?></p>'), 'only at the start of the file');
	pg_assert_same('<html></html>', pg_imported_page_drop_xml_declaration('<html></html>'), 'a page without one is unchanged');
}

function test_import_zip_drops_the_xml_declaration()
{
	pg_assert_contains('$content = pg_imported_page_drop_xml_declaration($content);', import_zip_hunt_source(), 'called on each page');
}

// A quoted file in a script ("img/a.png?v=2") is matched with its query
// string, but was looked up with it, so it was never found and kept its old
// address.
function test_imported_item_name_lookup()
{
	$items = array('http://example.com/img/a.png' => array('name' => 'a-tag.png'));
	pg_assert_same('a-tag.png', pg_imported_item_name($items, 'http://example.com/img/a.png'), 'the address itself');
	pg_assert_same('a-tag.png', pg_imported_item_name($items, 'http://example.com/img/a.png?v=2'), 'without the query string');
	pg_assert_same('a-tag.png', pg_imported_item_name($items, 'http://example.com/img/a.png#x'), 'without the bookmark');
	pg_assert_same('', pg_imported_item_name($items, 'http://example.com/img/b.png?v=2'), 'not imported');
	pg_assert_same('', pg_imported_item_name($items, false), 'an address that did not resolve');
}

function test_script_references_use_the_lookup()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_imported_items.php');
	pg_assert_contains('$item_name = pg_imported_item_name($imported_items, $item_url);', $source, 'the script crawl drops the query string');
}

// An archive whose every entry was left out (blocked types, unreadable,
// not written) imported nothing: the screen said it had.
function test_import_zip_says_when_nothing_was_imported()
{
	$source = import_zip_hunt_source();
	pg_assert_contains('if (empty($imported_items)) {', $source, 'nothing imported is told apart');
	pg_assert_contains("lang('Nothing in the ZIP file was imported.')", $source, 'and said');
}
