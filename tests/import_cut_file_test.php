<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an export that breaks off (includes/import/wordpress.php, the
 * Squarespace site content that goes through it, pg_import_cut()): told by the
 * check, kept in the report, no half item given.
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
function pg_test_import_cut_file()
{
    static $answers = null;

    if (($answers === null) && function_exists('exec') && extension_loaded('pdo_sqlite')) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_undone_products_run.php') . ' 2>&1', $lines);
        $answers = json_decode(implode("\n", $lines), true);
        pg_assert_true(is_array($answers) && !isset($answers['error']), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
    }

    return is_array($answers) ? $answers : null;
}

// What the reader gives of $text: the items, where it breaks off, the <item>
// elements read. Any PHP warning fails the test.
function pg_test_import_cut_read($text, $kind = 'wordpress')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/import/squarespace.php');

    $file = tempnam(sys_get_temp_dir(), 'pgcut');
    file_put_contents($file, $text);
    set_error_handler(function ($severity, $message) {
        throw new ErrorException($message, 0, $severity);
    });

    try {
        $cursor = call_user_func('pg_import_' . $kind . '_open', $file);
        $items = array();

        // The cursor goes through JSON, as the cursor file takes it.
        while (($item = call_user_func_array('pg_import_' . $kind . '_next', array(&$cursor))) !== null) {
            $items[] = $item;
            $cursor = json_decode(json_encode($cursor), true);
        }

        $cut = pg_import_cut($kind, json_decode(json_encode($cursor), true));
    } finally {
        restore_error_handler();
        unlink($file);
    }

    return array('items' => $items, 'cut' => $cut, 'read' => (int) (isset($cursor['wxr']) ? $cursor['wxr']['index'] : $cursor['index']));
}

function pg_test_import_cut_fixture($name)
{
    return rtrim(file_get_contents(__DIR__ . '/fixtures/import/' . $name . '.xml'));
}

function test_import_cut_file_every_place()
{
    foreach (array('wordpress' => 'wordpress', 'squarespace' => 'squarespace_site') as $kind => $fixture) {

        $text = pg_test_import_cut_fixture($fixture);
        $whole = pg_test_import_cut_read($text, $kind);
        $missed = array();
        $half = array();
        $lost = array();

        for ($at = strpos($text, '<item>'); $at < strlen($text); $at += 7) {
            $part = pg_test_import_cut_read(substr($text, 0, $at), $kind);

            if ($part['cut'] === null) {
                $missed[] = $at;
            }

            if ($part['items'] != array_slice($whole['items'], 0, count($part['items']))) {
                $half[] = $at;
            }

            if (substr_count(substr($text, 0, $at), '</item>') !== $part['read']) {
                $lost[] = $at;
            }
        }

        pg_assert_same(null, $whole['cut'], $kind . ': a whole file is whole');
        pg_assert_same(array(), $missed, $kind . ': every cut is told');
        pg_assert_same(array(), $half, $kind . ': no half item is given');
        pg_assert_same(array(), $lost, $kind . ': every whole item is read, the one right before the cut too');
    }
}

function test_import_cut_file_names_the_last_item()
{
    $text = pg_test_import_cut_fixture('wordpress');
    $third = strpos($text, '</item>', strpos($text, 'About us')) + 7;
    $long = str_repeat('Text of the post that never came whole. ', 60);

    $between = pg_test_import_cut_read(substr($text, 0, $third) . str_repeat("\n", 1000));
    pg_assert_same(array('last' => 'About us'), $between['cut'], 'between two items');

    $inside = pg_test_import_cut_read(substr($text, 0, $third) . '<item><title>Half</title><description>' . $long);
    pg_assert_same(array('last' => 'About us'), $inside['cut'], 'inside an item');

    $cdata = pg_test_import_cut_read(substr($text, 0, $third) . '<item><title>Half</title><content:encoded><![CDATA[' . $long . 'a feed ends with </channel></rss>');
    pg_assert_same(array('last' => 'About us'), $cdata['cut'], 'inside a CDATA block that speaks of </rss>');
    pg_assert_same($between['items'], $cdata['items'], 'with the same items');
}

function test_import_cut_file_whole_but_unusual()
{
    $text = pg_test_import_cut_fixture('wordpress');
    $count = count(pg_test_import_cut_read($text)['items']);
    $spaced = preg_replace('~</item>\s*<item>~', "</item>\r\n\t\t \n\n<item>", str_replace('</channel>', "\r\n\t\n </channel>\n\n", $text));

    foreach (array('white space' => $spaced . "\n\n \t\r\n", 'a comment' => $text . "\n<!-- cached </item> -->\n", 'no line end' => $text, 'other text' => $text . "\n<b>Warning</b>: x", 'far text' => $text . str_repeat(' ', 3000) . 'Warning: x') as $what => $file) {
        $read = pg_test_import_cut_read($file);
        pg_assert_same(null, $read['cut'], $what);
        pg_assert_same($count, count($read['items']), $what . ': every item');
    }
}

function test_import_cut_file_damaged_in_the_middle()
{
    $text = pg_test_import_cut_fixture('wordpress');
    $at = strrpos($text, 'Lighthouse project');
    $read = pg_test_import_cut_read(substr($text, 0, $at) . "\x0b" . substr($text, $at));

    pg_assert_true($read['cut'] !== null, 'a character XML does not allow stops the reading, which is told');
}

function test_import_cut_file_without_reading_it_through()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');

    $text = pg_test_import_cut_fixture('wordpress');
    $file = tempnam(sys_get_temp_dir(), 'pgcut');

    foreach (array('' => null, '</rss>' => array('last' => '')) as $without => $expected) {
        file_put_contents($file, ($without === '') ? $text : substr($text, 0, -strlen($without)));
        $cursor = pg_import_wordpress_open($file);
        pg_import_wordpress_next($cursor);
        pg_assert_same($expected, pg_import_cut('wordpress', $cursor), 'the tail tells it where the time ran out: ' . $without);
    }

    unlink($file);
    pg_assert_same(null, pg_import_cut('woocommerce', array()), 'a CSV has no end to look for');
}

function test_import_cut_file_check_and_report()
{
    if (($a = pg_test_import_cut_file()) === null) {
        return;
    }

    pg_assert_same(array('check' => null, 'status' => 'done', 'report' => null, 'found' => 0), $a['file']['whole'], 'a whole file leaves no mark');
    pg_assert_same('About us', $a['file']['cut']['check']['last'], 'the check names the last whole item');
    pg_assert_same($a['file']['cut']['check'], $a['file']['cut']['report'], 'and the finished import too');
    pg_assert_same(1, $a['file']['cut']['found'], 'the list finds the mark in the report');
}

function test_import_cut_file_sentences()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    pg_assert_contains('"About us"', pg_import_cut_sentence(array('last' => 'About us'), false), 'the item is named');
    pg_assert_contains('start the import with what is there', pg_import_cut_sentence(array('last' => ''), false), 'the check offers both ways');
    pg_assert_contains('was not imported', pg_import_cut_sentence(array('last' => ''), true), 'the finished import says what is missing');
}
