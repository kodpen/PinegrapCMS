<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every segmented strip of the panel answers a finger on 44 px:
 * the one rule beside .pg-seg-item stands in the built stylesheet, and no
 * PHP file brings a touch height of its own for a segment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once dirname(__DIR__) . '/tools/css_minify.php';

// The touch block of the stylesheet as the landing builds it, with the
// minimum height of .pg-seg-item in it.
function segment_touch_height_test_block()
{
    static $block = null;

    if ($block === null) {
        $css = pg_css_minify((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'));
        // Braces are matched to any depth: the block holds queries of its own.
        $found = preg_match('/@media \(hover: ?none\), ?\(pointer: ?coarse\) ?(\{(?=(?:\.pg-seg-item)+\{)(?:[^{}]++|(\{(?:[^{}]++|(?2))*\}))*\})/', $css, $match);
        $block = $found ? substr($match[1], 1, -1) : '';
    }

    return $block;
}

function test_segment_touch_height_is_44px_for_every_segment()
{
    $block = segment_touch_height_test_block();

    pg_assert_true($block !== '', 'the touch block that opens with .pg-seg-item');
    pg_assert_true(preg_match('/^\s*((?:\.pg-seg-item)+)\s*\{\s*min-height:\s*44px;?\s*\}/', $block, $match) === 1, 'at least 44 px high');
    pg_assert_true(substr_count((string) ($match[1] ?? ''), '.pg-seg-item') >= 4, 'past the lower heights a screen gives its own strip');
}

function test_segment_touch_height_icon_segment_is_44px_wide()
{
    pg_assert_true(preg_match('/\.pg-seg-item:has\(\s*>\s*\.bi\)\s*\{[^}]*min-width:\s*44px/', segment_touch_height_test_block()) === 1, 'a segment with an icon at least 44 px wide');
}

function test_segment_touch_height_flow_strip_holds_its_segments()
{
    $block = segment_touch_height_test_block();

    pg_assert_true(preg_match('/\.wsf-strip:has\(\.wsf-layout\)\s*\{\s*height:\s*52px/', $block) === 1, 'the flow canvas strip is higher where the layout stands in it');
    pg_assert_true(preg_match('/\.wsf-strip-lift:has\(\.wsf-layout\)\s*~\s*\.wsf-map\s*\{\s*bottom:\s*76px/', $block) === 1, 'the map stands above it: 16 + 52 + 8 px');
    pg_assert_true(preg_match('/\.wsf-side-open \.wsf-strip:has\(\.wsf-layout\) ?\{\s*max-width: ?calc\(100% - 350px\)/', $block) === 1, 'it ends before the open side card: 8 px and the 342 px kept for the card');
}

function test_segment_touch_height_my_calendar_keeps_one_row()
{
    $block = segment_touch_height_test_block();

    pg_assert_true(preg_match('/@container ws-bar \(max-width: ?400px\) ?\{\s*\.ws-mycal-screen \.ws-bar \.pg-seg-icons \.pg-seg-label ?\{[^}]*clip-path: ?inset\(50%\)/', $block) === 1, 'the chosen view shows its icon alone in a bar of 400 px and less');
    pg_assert_true(preg_match('/@media \(forced-colors: ?active\) ?\{[^{}]*\[aria-pressed="?true"?\] ?\{[^}]*background: ?Highlight/i', $block) === 1, 'the chosen view is marked in forced colours too');
}

function test_segment_touch_height_no_php_file_brings_its_own()
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));
    $own = array();

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (strpos($source, 'pg-seg-item') === false) {
            continue;
        }

        if (preg_match('/\.pg-seg-item[^{}"\'<>]*\{[^}]*\b(?:min-)?height\s*:/', $source)) {
            $own[] = substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1);
        }
    }

    pg_assert_same(array(), $own, 'the height of a segment is given in backend.src.css alone');
}
