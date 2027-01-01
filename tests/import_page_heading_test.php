<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the heading of an imported page (includes/import/write_page.php):
 * the page's name is its h1 when its text has none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');

// The first child of a tree headed with a name, and how many there are.
function import_page_heading_test_put($children, $title)
{
    return pg_import_page_headed(array('type' => 'root', 'props' => array(), 'children' => $children), $title)['children'];
}

function test_import_page_heading_what_is_one()
{
    pg_assert_true(pg_import_page_has_heading('<p>A</p><div><h1 class="x">Hakkımızda</h1></div>'), 'an h1 anywhere in the text');
    pg_assert_true(pg_import_page_has_heading('<H1><em>About</em></H1>'), 'words in an element of it');
    pg_assert_true(pg_import_page_has_heading('<h1><img src="a.png" alt="Acme"></h1>'), 'a picture with a text of its own');
    pg_assert_same(false, pg_import_page_has_heading('<h1><img src="a.png" alt=" "></h1>'), 'a picture that says nothing');
    pg_assert_same(false, pg_import_page_has_heading('<h1> &nbsp; <br></h1><p>A</p>'), 'an empty one');
    pg_assert_same(false, pg_import_page_has_heading('<!-- <h1>Old</h1> --><h2>A</h2><pre>&lt;h1&gt;B&lt;/h1&gt;</pre>'), 'a comment, an h2, code shown as text');
    pg_assert_same(false, pg_import_page_has_heading(''), 'no text');
}

function test_import_page_heading_goes_first()
{
    $text = array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'A'), 'children' => array());

    $children = import_page_heading_test_put(array($text), 'Salt & <b>');
    pg_assert_same(array('h1', 'Salt &amp; &lt;b&gt;'), array($children[0]['props']['tag'], $children[0]['props']['text']), 'the name, as text');
    pg_assert_same($text, $children[1], 'the text behind it');
    pg_assert_same(1, count(import_page_heading_test_put(array(), 'About')), 'a page without a text has its name');
    pg_assert_same(array($text), import_page_heading_test_put(array($text), ''), 'a page without a name has none');

    $main = array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => array($text));
    $children = import_page_heading_test_put(array($main), 'About');
    pg_assert_same(1, count($children), 'nothing stands outside the main element');
    pg_assert_same(array('h1', 'paragraph'), array($children[0]['children'][0]['props']['tag'], $children[0]['children'][1]['props']['contentType']), 'inside it, first');
}

// WordPress keeps "Tips &amp; Tricks" and "Don&#8217;t" in a name.
function test_import_page_title_is_plain_text()
{
    pg_assert_same('Tips & Tricks', pg_import_page_title('Tips &amp; Tricks'), 'entities');
    pg_assert_same('Don’t stop', pg_import_page_title(" Don&#8217;t\n <em>stop</em> "), 'numbers, markup, spaces');
    pg_assert_same('Cable <5 m', pg_import_page_title('Cable &lt;5 m'), 'a sign of the name');
    pg_assert_same('', pg_import_page_title('&nbsp;'), 'nothing to read');
}

function test_import_page_writer_heads_the_page_once()
{
    $source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');
    pg_assert_true(preg_match('/pg_import_page_headed\(.*pg_design_frame_around\(/s', substr($source, strpos($source, 'function pg_import_write_page('))) === 1, 'before the design goes round it');
}
