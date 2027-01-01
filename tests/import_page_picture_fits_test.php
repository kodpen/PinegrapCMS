<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures of an imported page (includes/import/write_page.php):
 * a wide one gets the page editor's responsive class, and is neither squashed nor made larger by it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');

// The tree a page's body becomes, its pictures fitted.
function import_page_picture_fits_test_tree($html)
{
    $body = pg_designer_import_fragment($html, array('id' => 1));

    return pg_import_page_pictures_fit(array('type' => 'root', 'props' => array(), 'children' => $body['children']));
}

// The props of every image element of a tree, in order.
function import_page_picture_fits_test_images($node)
{
    $images = (($node['props']['contentType'] ?? '') === 'image') ? array($node['props']) : array();

    foreach ($node['children'] as $child) {
        $images = array_merge($images, import_page_picture_fits_test_images($child));
    }

    return $images;
}

// The one image element of a body, and its style.
function import_page_picture_fits_test_image($html)
{
    $images = import_page_picture_fits_test_images(import_page_picture_fits_test_tree($html));
    pg_assert_same(1, count($images), 'one image element: ' . $html);
    $style = '';

    foreach ($images[0]['_attrs'] ?? array() as $attr) {
        $style = ($attr['name'] === 'style') ? $attr['value'] : $style;
    }

    return $images[0] + array('written' => $style);
}

function test_import_page_picture_fits_wherever_it_stands()
{
    $img = '<img src="https://old.example.com/a.jpg" alt="A" width="1200" height="800">';

    foreach (array(
        'alone'             => $img,
        'in a link'         => '<a href="https://old.example.com/a">' . $img . '</a>',
        'in a figure'       => '<figure class="wp-block-image size-full">' . $img . '<figcaption>A</figcaption></figure>',
        'in a linked figure' => '<figure><a href="https://old.example.com/a">' . $img . '</a></figure>',
        'in a table cell'   => '<table><tbody><tr><td>' . $img . '</td><td>Text</td></tr></tbody></table>',
        'in a list'         => '<ul><li>Text ' . $img . '</li></ul>',
    ) as $place => $html) {
        $image = import_page_picture_fits_test_image($html);
        pg_assert_same(array('img-fluid', '1200', '800', ''), array($image['cssClass'], $image['width'], $image['height'], $image['written']), $place);
    }

    $images = import_page_picture_fits_test_images(import_page_picture_fits_test_tree('<figure class="wp-block-gallery"><figure>' . $img . '</figure><figure>' . $img . '</figure></figure>'));
    pg_assert_same(array('img-fluid', 'img-fluid'), array_column($images, 'cssClass'), 'in a gallery');
}

function test_import_page_picture_fits_inside_a_text()
{
    $children = import_page_picture_fits_test_tree('<p>A <img src="https://old.example.com/a.jpg" alt="a &lt; b" class="alignright" width="1200" height="800"> b</p><h2><img src="https://old.example.com/b.jpg" alt="" style="width:1200px;height:800px"></h2><p>&lt;img&gt;</p>')['children'];
    pg_assert_contains('class="alignright img-fluid"', $children[0]['props']['text'], 'the class beside its own');
    pg_assert_contains('width="1200" height="800"', $children[0]['props']['text'], 'the size as written');
    pg_assert_contains('alt="a &lt; b"', $children[0]['props']['text'], 'the rest of the tag');
    pg_assert_contains('class="img-fluid"', $children[1]['props']['text'], 'in a heading');
    pg_assert_contains('style="width:1200px;height:auto;aspect-ratio:1200/800"', $children[1]['props']['text'], 'its height follows');
    pg_assert_same('&lt;img&gt;', $children[2]['props']['text'], 'a tag shown as text');

    $text = import_page_picture_fits_test_tree('<p><img src="https://old.example.com/a.jpg" height="400" style="font-family:&quot;A&quot;"></p>')['children'][0]['props']['text'];
    pg_assert_contains('font-family:&quot;A&quot;;object-fit:contain;height:400px', $text, 'a height alone goes into the style');
}

function test_import_page_picture_fits_keeps_small_and_placed_ones()
{
    $image = import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg" width="320" height="90">');
    pg_assert_same(array('', '320', '90'), array($image['cssClass'], $image['width'], $image['height']), 'one that fits any phone');
    pg_assert_same('', import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg" width="1200" style="width:150px">')['cssClass'], 'the style is the size drawn');
    $text = '<img src="https://old.example.com/a.jpg" width="150" height="150">';
    pg_assert_contains($text, import_page_picture_fits_test_tree('<p>A ' . $text . '</p>')['children'][0]['props']['text'], 'in a text');

    $image = import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg" class="alignleft" style="float:left;width:50%">');
    pg_assert_same(array('alignleft img-fluid', 'float:left;width:50%'), array($image['cssClass'], $image['written']), 'a float and a width in per cent');
    pg_assert_same('img-fluid', import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg">')['cssClass'], 'a size not written may be any');
    pg_assert_same('img-fluid rounded', import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg" class="img-fluid rounded">')['cssClass'], 'the class once');
}

function test_import_page_picture_fits_without_squashing()
{
    foreach (array(
        'both in the style'        => array('style="width:1200px;height:800px"', '', 'width:1200px;height:auto;aspect-ratio:1200/800'),
        'the height in the style'  => array('width="1200" style="height:800px;"', '', 'height:auto;aspect-ratio:1200/800'),
        'a height alone'           => array('height="400"', '400px', 'object-fit:contain'),
        'a height with its unit'   => array('width="1200px" height="800px"', '800', ''),
        'the same in the style'    => array('width="1600" height="900" style="width:auto;height:400px"', '900', 'width:auto;height:400px;object-fit:contain'),
        'its own way to fill'      => array('style="object-fit:cover;height:400px"', '', 'object-fit:cover;height:400px'),
        'a limit in pixels'        => array('style="max-width:900px"', '', 'max-width:min(100%,900px)'),
        'a height of its own'      => array('style="width:900px;height:auto;line-height:2"', '', 'width:900px;height:auto;line-height:2'),
    ) as $case => $expected) {
        $image = import_page_picture_fits_test_image('<img src="https://old.example.com/a.jpg" ' . $expected[0] . '>');
        pg_assert_same(array('img-fluid', $expected[1], $expected[2]), array($image['cssClass'], $image['height'], $image['written']), $case);
    }
}

function test_import_page_writer_fits_the_body_alone()
{
    $source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');
    pg_assert_true(preg_match('/pg_import_page_pictures_fit\(.*pg_design_frame_around\(/s', substr($source, strpos($source, 'function pg_import_write_page('))) === 1, 'before the design\'s header and footer go round it');
}
