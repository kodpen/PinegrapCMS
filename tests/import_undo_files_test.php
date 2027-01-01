<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the files of a content import once it has run: what its undo
 * deletes and what stays because something else shows it
 * (includes/import/write_file.php, includes/explorer/file_in_use.php), and the
 * links of imported texts turned to the files brought in
 * (includes/import/file_links.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/file_links.php');

// The answers of helpers/import_undo_files_run.php, null without SQLite.
function pg_test_import_undo_files()
{
    static $answer = false;

    if ($answer === false) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_undo_files_run.php') . ' 2>&1', $lines);
        $answer = extension_loaded('pdo_sqlite') ? json_decode(implode("\n", $lines), true) : null;

        if (extension_loaded('pdo_sqlite')) {
            pg_assert_true(is_array($answer) && !isset($answer['error']), 'the run answers: ' . implode("\n", $lines));
        }
    }

    return $answer;
}

function test_import_undo_keeps_files_something_shows()
{
    if (($a = pg_test_import_undo_files()) === null) {
        return;
    }

    $stays = $a['stays'];
    pg_assert_same(array(10, 1), $stays['deleted'], 'only what nothing shows is deleted, the import\'s own redirect gone before');
    pg_assert_same(5, $stays['removed'], 'two rows a file, and the redirect');
    pg_assert_same('undone', $stays['status'], 'the undo is done');
    pg_assert_same(0, $a['stays_rows'], 'a file that stays leaves the import\'s rows');
    pg_assert_same(10, $stays['lines'], 'one line a file, though it stands in two rows');

    foreach (array(
        'in-text.jpg' => 'Submitted Forms (Blog REF1)', 'by-id.pdf' => 'Submitted Forms (Blog REF1)', 'in-page.jpg' => 'Pages (about)', 'cover.jpg' => 'Products (MUG)',
        'gallery.jpg' => 'Product Gallery Photos (MUG)', 'logo.png' => 'Settings', 'linked.pdf' => 'Short Links (/prices)', 'album.jpg' => 'Photo Gallery (album)', 'listed.pdf' => 'Folder View (downloads)',
    ) as $name => $place) {
        pg_assert_same('Still shown on the site, so it stays: ' . $place, $stays['kept'][$name] ?? '', $name);
    }

    pg_assert_same('Something else on the site shows it, so it stays.', $stays['kept']['face.jpg'] ?? '', 'a contact is not named');
    pg_assert_same(array('Files of this import that stay, because something else on the site shows them: 10'), $stays['said'], 'the count');
}

function test_import_undo_files_of_binned_products()
{
    if (($a = pg_test_import_undo_files()) === null) {
        return;
    }

    pg_assert_same(array(20), $a['binned']['deleted'], 'a product an undo binned does not hold its picture');
    pg_assert_same(array('chair.jpg'), array_keys($a['binned']['kept']), 'one a person binned does');
}

function test_import_undo_keeps_a_file_it_cannot_ask_for()
{
    if (($a = pg_test_import_undo_files()) === null) {
        return;
    }

    pg_assert_same(array(), $a['refused']['deleted'], 'nothing is deleted');
    pg_assert_same(array('unsure.pdf' => 'It could not be checked whether something on the site shows it, so it stays.'), $a['refused']['kept'], 'the line says why');
    pg_assert_same('undone', $a['refused']['status'], 'the undo does not hang on it');
}

function test_import_undo_files_ahead()
{
    pg_assert_same(10, pg_import_undo_files_ahead(5, 0.2), 'more while it is quick');
    pg_assert_same(100, pg_import_undo_files_ahead(80, 0.2), 'a hundred at most');
    pg_assert_same(40, pg_import_undo_files_ahead(40, 2.0), 'the same');
    pg_assert_same(20, pg_import_undo_files_ahead(40, 5.0), 'half when it is slow');
    pg_assert_same(1, pg_import_undo_files_ahead(1, 30.0), 'one at least');
}

function test_import_links_lead_to_the_files()
{
    if (($a = pg_test_import_undo_files()) === null) {
        return;
    }

    pg_assert_same(3, $a['links']['turned'], 'an earlier import\'s text, this one\'s and a product\'s');
    pg_assert_true($a['links']['done'], 'done');
    pg_assert_same('<a href="{path}price-list.pdf">x</a><a href="https://old.example/wp-content/uploads/gone.pdf">x</a>', $a['texts'][400], 'a file in the Recycle Bin is not linked to');
    pg_assert_same('<a href="{path}beach.jpg">x</a>', $a['texts'][401], 'a size variant from the root of the old site');
    pg_assert_true(strpos($a['texts'][402], 'https://old.example/') !== false, 'a text written here is not touched');
    pg_assert_same('<a href="{path}beach.jpg">x</a>', $a['description'], 'a product\'s description');
    pg_assert_same(0, $a['links_again'], 'nothing is left for a second time');
    pg_assert_same(array('after' => 0, 'turned' => 0, 'done' => false), $a['links_cut'], 'out of time: the next request goes on');
}

function test_import_link_addresses()
{
    $has = function ($address, $href, $message) {
        pg_assert_true(in_array($address, pg_import_link_addresses($href, 'old.example'), true), $message);
    };
    $file = 'https://old.example/wp-content/uploads/2025/06/a.pdf';

    $has($file, $file, 'as written');
    $has($file, 'http://www.old.example/wp-content/uploads/2025/06/a.pdf', 'http and www.');
    $has('https://www.old.example/wp-content/uploads/2025/06/a.pdf', $file, 'a file fetched with www.');
    $has($file, '/wp-content/uploads/2025/06/a.pdf', 'from the root');
    $has($file, '{path}wp-content/uploads/2025/06/a.pdf', 'from the root, as the editor stores it');
    $has($file, '//old.example/wp-content/uploads/2025/06/a.pdf', 'without a scheme');
    $has($file, $file . '?ver=3#page=2', 'with a query and a place');
    $has($file . '?ver=3', $file . '?ver=3', 'a file fetched with its query');
    $has('https://old.example/f/%C3%BCr%C3%BCn.pdf', 'https://old.example/f/ürün.pdf', 'letters as typed');
    $has('https://old.example/f/ürün.pdf', 'https://old.example/f/%C3%BCr%C3%BCn.pdf', 'percent-encoded');

    $full = 'https://old.example/b.jpg';
    $has($full, 'https://old.example/b-1024x768.jpg', 'a size variant');
    $has($full, 'https://old.example/b-scaled.jpg', 'the scaled one');
    $has('https://old.example/b-scaled.jpg', $full, 'the full-size link where only the scaled one came');

    pg_assert_same(array(), pg_import_link_addresses('/a.pdf', ''), 'a shop\'s export names no site');
    pg_assert_same(array(), pg_import_link_addresses('mailto:a@old.example', 'old.example'), 'no web address');
    pg_assert_same(array(), pg_import_link_addresses('#top', 'old.example'), 'a place on the page');
    pg_assert_false(in_array('https://old.example/get.php', pg_import_link_addresses('https://old.example/get.php?id=5', 'old.example'), true), 'a script\'s query is part of its address');
}

function test_import_link_host()
{
    pg_assert_same('old.example', pg_import_link_host('old.example:post:7'), 'a post');
    pg_assert_same('net.example', pg_import_link_host('net.example/shop:post:7'), 'a subsite');
    pg_assert_same('', pg_import_link_host('woo:product:7'), 'a shop');
    pg_assert_same('', pg_import_link_host('picture-wait:old.example:post:7'), 'a wait, which the record\'s own row stands beside');
}

function test_import_links_in_html()
{
    $turn = function ($href) {
        return ($href === 'https://o.example/a.pdf?x=1&y=2') ? '/a&b.pdf' : null;
    };
    $html = '<p>https://o.example/a.pdf <a class="b" href="https://o.example/a.pdf?x=1&amp;y=2" target=_blank>A</a> <a href=\'https://o.example/a.pdf?x=1&y=2\'>B</a> <a href="/c">C</a>'
        . ' <a title="href=https://o.example/a.pdf" data-href="https://o.example/a.pdf?x=1&amp;y=2">D</a> <abbr href="https://o.example/a.pdf?x=1&amp;y=2">E</abbr></p>';
    pg_assert_same(
        '<p>https://o.example/a.pdf <a class="b" href="/a&amp;b.pdf" target=_blank>A</a> <a href="/a&amp;b.pdf">B</a> <a href="/c">C</a>'
        . ' <a title="href=https://o.example/a.pdf" data-href="https://o.example/a.pdf?x=1&amp;y=2">D</a> <abbr href="https://o.example/a.pdf?x=1&amp;y=2">E</abbr></p>',
        pg_import_links_in_html($html, $turn),
        'only the href of a link changes'
    );

    $tree = array('type' => 'root', 'children' => array(
        array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => 'https://o.example/a.pdf?x=1&y=2', 'title' => 'https://o.example/a.pdf?x=1&y=2')),
        array('type' => 'content', 'props' => array('text' => 'See <a href="https://o.example/a.pdf?x=1&amp;y=2">it</a>', 'lead' => false)),
    ));
    $new = pg_import_links_in_tree($tree, $turn);
    pg_assert_same('/a&b.pdf', $new['children'][0]['props']['href'], 'a link element');
    pg_assert_same('https://o.example/a.pdf?x=1&y=2', $new['children'][0]['props']['title'], 'its words stay');
    pg_assert_same('See <a href="/a&amp;b.pdf">it</a>', $new['children'][1]['props']['text'], 'a link inside a text');
    pg_assert_same(false, $new['children'][1]['props']['lead'], 'the rest as it was');
}

function test_import_report_says_what_was_made()
{
    $report = array();

    foreach (array('no_owner', 'no_owner', 'links_turned', 'file_redirects', 'files_in_use') as $what) {
        $report = pg_import_report_count($report, $what);
    }

    $said = pg_import_report_counted($report);
    pg_assert_same(4, count($said), 'one sentence each, with its count');
    pg_assert_same(1, count(pg_import_report_counted($report, true)), 'after Undo only what stayed');
    pg_assert_same(array(), pg_import_report_counted(array('counted' => array('links_turned' => 0))), 'nothing for none');
}
