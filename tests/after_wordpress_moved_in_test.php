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
