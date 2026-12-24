<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the order rhythm screens fit a phone: the stage buttons of the
 * Customers Report wrap inside the page and answer a finger on 44 px, the
 * contact card's stage pill wraps its words, and the other segment strips
 * that stand alone on a panel page wrap as well.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_pass.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_report.php';

function customer_rhythm_phone_test_classes($html, $tag)
{
    preg_match('/<' . $tag . '\b[^>]*\bclass="([^"]*)"/', (string) $html, $match);

    return explode(' ', $match[1] ?? '');
}

function test_customer_rhythm_phone_stage_strip_wraps_and_marks_the_chosen()
{
    $html = pg_customer_rhythm_stage_strip('slipping', pg_customer_rhythm_stage_labels());
    $classes = customer_rhythm_phone_test_classes($html, 'div');

    pg_assert_true(in_array('pg-seg', $classes, true) && in_array('pg-seg-wrap', $classes, true), 'the strip wraps inside the page');
    pg_assert_same(7, substr_count($html, '<a class="pg-seg-item'), 'All and the six stages');
    pg_assert_same(1, substr_count($html, 'aria-current="true"'), 'one chosen button');
    pg_assert_true(preg_match('/is-active" aria-current="true" href="[^"]*stage=slipping#pg_rhythm_list_title"/', $html) === 1, 'the asked stage is the chosen one');
    pg_assert_true(preg_match('/is-active" aria-current="true" href="view_customer_report\.php\?part=rhythm#/', pg_customer_rhythm_stage_strip('', pg_customer_rhythm_stage_labels())) === 1, 'All is chosen without a stage');
}

function test_customer_rhythm_phone_stage_strip_is_44px_under_a_finger()
{
    $html = pg_customer_rhythm_stage_strip('', pg_customer_rhythm_stage_labels());

    pg_assert_true(preg_match('/@media \(hover: none\), \(pointer: coarse\) \{\s*\.pg-rhythm-stages > \.pg-seg-item \{\s*min-height: 44px;/', $html) === 1, 'the touch height');
    pg_assert_true(in_array('pg-rhythm-stages', customer_rhythm_phone_test_classes($html, 'div'), true), 'the strip carries the class the height is given to');
}

function test_customer_rhythm_phone_stage_pill_wraps_its_words()
{
    $html = pg_customer_rhythm_stage_pill('due');
    $classes = customer_rhythm_phone_test_classes($html, 'span');

    foreach (array('pg-pill', 'h-auto', 'max-w-100', 'text-wrap', 'text-break') as $class) {
        pg_assert_true(in_array($class, $classes, true), $class . ' on the stage pill');
    }

    pg_assert_true(strpos($html, pg_customer_rhythm_stage_labels()['due']) !== false, 'the stage in words');
    pg_assert_false(strpos(pg_customer_rhythm_stage_pill(''), 'pg-pill'), 'no pill before a stage is known');
}

function test_customer_rhythm_phone_other_lone_strips_wrap()
{
    // file => the end of the strip's opening tag as the source writes it.
    $strips = array(
        'edit_application_program.php' => array('h(lang(\'Round\'))', 'h(lang(\'Show\'))'),
        'edit_feedback_survey.php' => array('h(lang(\'Language\'))', 'h($label)'),
        'includes/fn/volunteer_programme_setup.php' => array('h(lang(\'Message\'))'),
        'includes/fn/maintenance_scan_pane.php' => array('h(lang(\'Filter\'))'),
    );

    foreach ($strips as $file => $labels) {
        $source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

        foreach ($labels as $label) {
            $found = preg_match_all('/<span class="(pg-seg[^"]*)" role="(?:group|tablist)" aria-label="\' \. ' . preg_quote($label, '/') . '/', $source, $matches);
            pg_assert_true($found > 0, $file . ': the strip ' . $label . ' found');

            foreach ($matches[1] as $class) {
                pg_assert_true(strpos($class . ' ', 'pg-seg-wrap ') !== false, $file . ': the strip ' . $label . ' wraps');
            }
        }
    }
}
