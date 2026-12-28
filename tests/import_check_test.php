<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the check of a content import (pg_import_dry_run(),
 * includes/fn/importers.php): what it counts of the comments, records and
 * files of an export is what the run then does, reason by reason.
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
function pg_test_import_check()
{
    static $answers = null;

    if (($answers === null) && function_exists('exec') && extension_loaded('pdo_sqlite')) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_check_run.php') . ' 2>&1', $lines);
        $answers = json_decode(implode("\n", $lines), true);
        pg_assert_true(is_array($answers) && !isset($answers['error']), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
    }

    return is_array($answers) ? $answers : null;
}

function test_import_check_counts_what_the_run_does()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    foreach (array('no_item_page', 'reasons', 'page', 'earlier', 'earlier_alone', 'earlier_no_item_page', 'earlier_deleted', 'earlier_page_deleted', 'earlier_page_deleted_alone', 'file_earlier') as $case) {
        pg_assert_same($a[$case]['run'], $a[$case]['check'], $case . ': written, imported before, left out');
    }

    foreach (array('no_item_page', 'reasons', 'earlier_alone', 'earlier_no_item_page', 'earlier_page_deleted_alone', 'file_earlier') as $case) {
        pg_assert_same($a[$case]['run_reasons'], $a[$case]['check_reasons'], $case . ': the same reasons in the same order');
    }
}

// Each reason, a comment that stands before its post among them.
function test_import_check_names_each_reason()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(array('comment' => array(1, 0, 7), 'record' => array(1, 0, 2), 'page' => array(0, 0, 1), 'file' => array(0, 0, 1)), $a['reasons']['check'], 'one comment of eight is written');
    pg_assert_same(array(
        'The post of this comment was not imported.',
        'The comment is empty.',
        'The post is private on the old site, so it is not imported.',
        'The post of this comment was not imported.',
        'The post is protected by a password on the old site, so it is not imported.',
        'The post of this comment was not imported.',
        'The post of this comment was not imported.',
        'Only comments on posts and pages are imported.',
        'The site has no design to place the page in.',
        'The post of this comment was not imported.',
        'The address is not a web address.',
    ), $a['reasons']['check_reasons'], 'reasons');
    pg_assert_same(array('comment' => 0, 'record' => 0, 'page' => 0, 'file' => 1), $a['reasons']['failed'], 'the run still counts an address that is none as failed');
}

function test_import_check_knows_the_posts_of_an_earlier_import()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(array(2, 1, 0), $a['earlier']['check']['comment'], 'a new comment on an earlier record and on an earlier page');
    pg_assert_same(array(1, 0, 1), $a['earlier_alone']['check']['comment'], 'the post is not in the file');
    pg_assert_same(array(0, 0, 1), $a['earlier_deleted']['check']['comment'], 'the record was deleted since');
}

function test_import_skips_a_comment_whose_post_was_deleted_since()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    $reason = 'The post of this comment was deleted on this site since.';

    foreach (array('earlier_deleted', 'earlier_page_deleted', 'earlier_page_deleted_alone') as $case) {
        pg_assert_same(array(0, 0, 1), $a[$case]['check']['comment'], $case . ': the check');
        pg_assert_same(array(0, 0, 1), $a[$case]['run']['comment'], $case . ': the run');
        pg_assert_same(array($reason), $a[$case]['check_reasons'], $case . ': the check names it');
        pg_assert_true(in_array($reason, $a[$case]['run_reasons'], true), $case . ': the report names it');
    }

    pg_assert_same(0, $a['comments_on_no_page'], 'no comment is written on a page that is not there');
}

// The Authors row starts on "Leave out" and is chosen after the check: the
// screen shows the counts that go with it.
function test_import_authors_left_out_count_as_skipped()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');

    $rows = pg_import_wordpress_mapping();
    $makes = array_filter(array_map(function ($row) { return $row['makes'] ?? ''; }, $rows));

    pg_assert_same(array('authors' => 'user', 'page_folder' => 'page', 'file_folder' => 'file'), $makes, 'the row whose leaving out skips a kind');
    pg_assert_true(empty($rows['authors']['default']) && ($rows['authors']['left_out'] !== ''), 'it starts left out and has its reason');

    $counts = array('user' => array('made' => 2, 'skipped' => 3, 'failed' => 1, 'seen' => 0), 'page' => array('made' => 4, 'skipped' => 0, 'failed' => 0, 'seen' => 0));
    $left_out = pg_import_counts_left_out($counts, 'user');

    pg_assert_same(array('made' => 0, 'skipped' => 3, 'failed' => 3, 'seen' => 0), $left_out['user'], 'the new ones are skipped');
    pg_assert_same($counts['page'], $left_out['page'], 'another kind stays');
    pg_assert_same($left_out, pg_import_counts_left_out($left_out, 'comment'), 'a kind the file does not hold');
}

function test_import_pages_left_out_are_skipped_with_their_comments()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    $case = $a['pages_out'];

    pg_assert_same(array(1, 0, 0), $case['check']['page'], 'the check runs before the choice');
    pg_assert_same(1, $case['page_comments'], 'the comments that go with the pages, without the empty one');
    pg_assert_same(array(0, 0, 1), $case['run']['page'], 'no page is made');
    pg_assert_same(array(0, 0, 2), $case['run']['comment'], 'nor a comment of one');
    pg_assert_same(0, $case['failed']['page'], 'skipped, not failed');
    pg_assert_same(0, $case['pages'], 'no row is written');
    pg_assert_same(array('Pages are left out of this import.', 'The post of this comment was not imported.', 'The post of this comment was not imported.'), $case['run_reasons']);
}

function test_import_files_left_out_ask_no_address()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    $case = $a['files_out'];

    pg_assert_same(array(), $case['asked'], 'no address is asked');
    pg_assert_same(array(1, 0, 0), $case['run']['record'], 'the post is made');
    pg_assert_same(array(1, 0, 0), $case['run']['comment'], 'with its comment');
    pg_assert_same(0, $case['run']['file'][0], 'no file is made');
    pg_assert_same(0, $case['failed']['file'], 'skipped, not failed');
    pg_assert_contains('Files are left out of this import.', implode(' ', $case['run_reasons']));
    pg_assert_contains('src="https://old.test/b.jpg"', $case['body'], 'a picture in the text keeps its old address');
    pg_assert_contains('src="/a.jpg"', $case['body'], 'one an earlier import fetched is used');
    pg_assert_contains('Kept at the old address', $case['notes'], 'the note of the post');
    pg_assert_contains('The featured image was not taken', $case['notes'], 'the featured image is named');
}

// What the screen shows for a folder row: its first choice imports, and only
// the last one leaves the kind out.
function test_import_folder_rows_say_what_they_do()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    foreach (array('wordpress', 'woocommerce', 'shopify', 'squarespace', 'webflow', 'wix') as $reader) {
        require_once(PG_FUNCTIONS_DIR . '/includes/import/' . $reader . '.php');
    }

    $all = array(pg_import_wordpress_mapping(), pg_import_woocommerce_mapping(''), pg_import_shopify_mapping(''), pg_import_squarespace_mapping(''),
        pg_import_webflow_mapping(''), pg_import_wix_mapping(''), pg_import_collection_mapping('wix', ''));
    $seen = 0;

    foreach ($all as $rows) {
        foreach ($rows as $name => $row) {
            if ($row['type'] === 'folder') {
                $seen++;
                pg_assert_true(($row['first'] ?? '') !== '' && ($row['leave_out'] ?? '') !== '' && ($row['help'] ?? '') !== '', $name . ' says what its choices do');
                pg_assert_same(PG_IMPORT_LEAVE_OUT, pg_import_row_out_value($row), $name);
            }
        }
    }

    pg_assert_true($seen >= 7, 'every folder row was seen: ' . $seen);

    $rows = pg_import_wordpress_mapping();
    $by = pg_import_rows_by_kind($rows, 3);

    pg_assert_same(array('user', 'page', 'comment', 'file'), array_keys($by));
    pg_assert_same(array(false, true, true, true), array_column($by, 'chosen'), 'authors start left out, the folders do not');
    pg_assert_same(array('', PG_IMPORT_LEAVE_OUT, PG_IMPORT_LEAVE_OUT, PG_IMPORT_LEAVE_OUT), array_column($by, 'out'));
    pg_assert_same('page_folder', $by['comment']['name'], 'comments of pages follow the pages');

    $counts = array('comment' => array('made' => 5, 'skipped' => 1, 'failed' => 0, 'seen' => 0));
    pg_assert_same(array('made' => 2, 'skipped' => 1, 'failed' => 3, 'seen' => 0), pg_import_counts_left_out($counts, 'comment', $by['comment']['moves'])['comment']);
    pg_assert_true(!isset(pg_import_rows_by_kind($rows, 0)['comment']), 'no comment on a page');

    $rows = array('page_folder' => $rows['page_folder'] + array('choices' => array('4' => 'Blog', PG_IMPORT_LEAVE_OUT => 'x')));
    pg_assert_same(array('page_folder' => PG_IMPORT_LEAVE_OUT), pg_import_mapping_clean($rows, array('page_folder' => PG_IMPORT_LEAVE_OUT))['mapping']);
    pg_assert_same(array(), pg_import_mapping_clean($rows, array('page_folder' => ''))['mapping'], 'nothing chosen imports as before');
}

// The form is chosen after the check, so what hangs on that choice is the
// run's to say, and it says it as before.
function test_import_check_leaves_the_chosen_form_to_the_run()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(array('record' => array(1, 0, 1), 'comment' => array(1, 0, 0)), $a['form_gone']['check'], 'no form is chosen yet');
    pg_assert_same(array('record' => array(0, 0, 2), 'comment' => array(0, 0, 1)), $a['form_gone']['run'], 'the form is gone');
    pg_assert_same(array('record' => 2, 'comment' => 0), $a['form_gone']['failed'], 'the posts count as failed, not skipped');
    pg_assert_same(array(1, 0, 0), $a['form_chosen_later']['check']['comment'], 'another form has a page for its records');
    pg_assert_same(array(0, 0, 1), $a['form_chosen_later']['run']['comment'], 'the chosen one has none');
}

// An import whose row holds no mapping, as an old one or a file kind that
// asks for no form.
function test_import_record_refusal_without_a_mapping()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

    pg_assert_same('failed', pg_import_precheck_record(array('data' => array()), array('id' => 1))['result'], 'the run without a form');
    pg_assert_same('', pg_import_precheck_record(array('data' => array()), array('id' => 1, 'check' => array('posts' => array())))['reason'], 'the check without a form');
}

// A record page made in the Page Design Studio has no row of the classic type.
function test_import_comments_go_to_a_designed_record_page()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    foreach (array('designed', 'designed_later') as $case) {
        pg_assert_same($a[$case]['run'], $a[$case]['check'], $case . ': the check says what the run does');
    }

    pg_assert_same(array(1, 0, 0), $a['designed']['check']['comment'], 'the check counts it as new');
    pg_assert_same(array(1, 0, 0), $a['designed']['run']['comment'], 'the run writes it');
    pg_assert_same(array(900, 'submitted_form', 7), array((int) $a['designed_comment']['page_id'], $a['designed_comment']['item_type'], (int) $a['designed_comment']['form']), 'on the page, for the record');
    pg_assert_same(array(1, 0, 0), $a['designed_later']['run']['comment'], 'a later file finds the page too');
}
