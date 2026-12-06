<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_imported_page_take_title() (update_imported_items.php): the
 * title Import ZIP File reads from an imported HTML file for its page, and
 * the title elements it takes out of the markup.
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

function test_imported_page_title_on_one_line()
{
	list($title, $html) = pg_imported_page_take_title("<head><title>About &amp; Us</title></head>");
	pg_assert_same('About & Us', $title, 'entities decoded');
	pg_assert_same('<head></head>', $html, 'title element taken out');
}

// An editor that formats the head puts the title on lines of its own.
function test_imported_page_title_over_several_lines()
{
	list($title, $html) = pg_imported_page_take_title("<head>\n<title>\n  Hakkımızda |\n  Örnek Site\n</title>\n</head>");
	pg_assert_same('Hakkımızda | Örnek Site', $title, 'title read across lines, white space collapsed');
	pg_assert_same(false, stripos($html, '<title'), 'no title element left beside the page\'s own');
}

function test_imported_page_title_with_attributes()
{
	list($title, $html) = pg_imported_page_take_title('<head><TITLE lang="tr">Ana Sayfa</TITLE ></head>');
	pg_assert_same('Ana Sayfa', $title, 'attributes and case');
	pg_assert_same('<head></head>', $html, 'title element taken out');
}

function test_imported_page_title_missing()
{
	list($title, $html) = pg_imported_page_take_title('<head><titles>x</titles></head>');
	pg_assert_same('', $title, 'no title');
	pg_assert_same('<head><titles>x</titles></head>', $html, 'markup untouched');
}

// Import Design reads the page title with the same helper as Import ZIP
// File, so a title with attributes or over several lines reaches the page.
function test_import_design_reads_title_with_helper()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_design.php');
	pg_assert_contains('pg_imported_page_take_title($content)', $source, 'import design uses the shared title reader');
	pg_assert_same(false, strpos($source, "preg_match('/<title\\s*>"), 'old one-line title pattern gone');
}

// An inline SVG icon carries its own <title> for screen readers: it is not
// the page's title and stays in the markup.
function test_imported_page_title_leaves_svg_titles()
{
	$html = '<head><title>Ana Sayfa</title></head><body><svg><title>Menü</title></svg><svg><title>Ara</title></svg></body>';
	list($title, $out) = pg_imported_page_take_title($html);
	pg_assert_same('Ana Sayfa', $title, 'the head title');
	pg_assert_same('<head></head><body><svg><title>Menü</title></svg><svg><title>Ara</title></svg></body>', $out, 'svg titles kept');

	$html = '<html><body><svg><title>Menü</title></svg></body></html>';
	list($title, $out) = pg_imported_page_take_title($html);
	pg_assert_same('', $title, 'an svg title is never the page title');
	pg_assert_same($html, $out, 'and stays');
}
