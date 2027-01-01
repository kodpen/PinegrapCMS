<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what imported articles, pictures and products meet in the
 * months after a WordPress site moved in (includes/import/,
 * includes/fn/importers.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

// The helper's answers, run once; null when PHP cannot be started again.
function pg_test_after_move_in()
{
    static $answers = null;

    if (($answers === null) && function_exists('exec') && extension_loaded('pdo_sqlite')) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/after_move_in_run.php') . ' 2>&1', $lines);
        $answers = json_decode(implode("\n", $lines), true);
        pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
    }

    return is_array($answers) ? $answers : null;
}

function test_after_move_in_old_address_opens_the_article()
{
    if (($a = pg_test_after_move_in()) === null) {
        return;
    }

    pg_assert_same('/cms/blog/hello', $a['leads'][1], 'a classic record page: the name stands under its first public list');
    pg_assert_same('/cms/article/hello', $a['leads'][2], 'a designed page answers for the name itself');
    pg_assert_same('/cms/blog-post?r=CCC', $a['leads'][3], 'a form without named addresses');
    pg_assert_same('/cms/note?r=DDD', $a['leads'][4], 'no public list opens the page');
    pg_assert_same('/cms/blog-post?r=EEE', $a['leads'][5], 'a record without a name');
}

function test_after_move_in_one_picture_for_many_articles()
{
    if (($a = pg_test_after_move_in()) === null) {
        return;
    }

    $pictures = array_map('intval', array_column($a['pictures'], 'file_id', 'form_id'));

    pg_assert_same(array(1 => 44, 4 => 44, 5 => 3), $pictures, 'each article that waited has it; one that got another by hand keeps that');
    pg_assert_same(array(2), array_map('intval', $a['waiting']), 'the article of another picture waits on');
}

function test_after_move_in_plain_text_keeps_words_apart()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

    $table = "<table><thead><tr><th>Clay</th> <th>Heat</th></tr></thead><tbody><tr><td>Red</td><td>980</td></tr>\n<tr><td>White</td><td>1250</td></tr></tbody></table><p>End</p>";

    pg_assert_same("Clay\tHeat\nRed\t980\nWhite\t1250\n\nEnd", pg_import_record_plain_text($table), 'a table');
    pg_assert_same("One\nInner\n\nTwo", pg_import_record_plain_text('<ul><li>One<ul><li>Inner</li></ul></li><li>Two</li></ul>'), 'a list in a list');
    pg_assert_same("Caption\n\nText <b> & more", pg_import_record_plain_text('<figure><img src="a.jpg"><figcaption>Caption</figcaption></figure>Text &lt;b&gt; <em>&amp;</em> more'), 'a caption; inline tags leave no mark');
    pg_assert_same("A line\nand another\n\nNext", pg_import_record_plain_text("<p>A line<br>and another</p>\n\n<p>Next</p>"), 'paragraphs as before');
}

function test_after_move_in_plain_field_names_the_lost_pictures()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

    $built = function ($wysiwyg) {
        return pg_import_record_rows(
            array('title' => 'T', 'data' => array('body' => '<p>Text <img src="/a.jpg"> <IMG src="/b.jpg"></p>')),
            array('body' => 12),
            array(12 => array('id' => 12, 'name' => 'content', 'type' => 'text area', 'wysiwyg' => $wysiwyg)),
            array());
    };

    pg_assert_same(array('content takes plain text, so the pictures of the post (2) are not in it.'), $built(0)['notes'], 'a plain text area');
    pg_assert_same(array(), $built(1)['notes'], 'a rich text area keeps them');
}

function test_after_move_in_the_sites_own_addresses_are_kept_as_the_editor_keeps_them()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');

    if (!defined('PATH')) {
        define('PATH', '/');
    }

    $html = pg_import_record_html('<p><img src="' . PATH . 'bowl.jpg" alt="Bowl"> <a href="https://old.example.com/a">a</a></p>');

    pg_assert_contains('src="{path}bowl.jpg"', $html, 'a fetched picture');
    pg_assert_contains('href="https://old.example.com/a"', $html, 'another site');
}
