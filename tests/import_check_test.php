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

    foreach (array('no_item_page', 'reasons', 'twice', 'page', 'earlier', 'earlier_alone', 'earlier_no_item_page', 'earlier_deleted', 'earlier_page_deleted', 'earlier_page_deleted_alone', 'file_earlier') as $case) {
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
    pg_assert_contains('src="{path}a.jpg"', $case['body'], 'one an earlier import fetched is used');
    pg_assert_contains('Pictures that stay at the old address', $case['notes'], 'the note of the post');
    pg_assert_contains('The featured image was not taken', $case['notes'], 'the featured image is named');
}

// PHP's upload limit is for what a visitor sends; the import has its own.
function test_import_picture_larger_than_an_upload_is_fetched()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(true, $a['large']['ok'], 'a picture of 5 MB where PHP takes 2 MB');
    pg_assert_same(array(false, true), array($a['large_no_room']['ok'], $a['large_no_room']['again']), 'a full disk takes none, and may later');
    pg_assert_same(array(false, false), array($a['large_no_memory']['ok'], $a['large_no_memory']['again']), 'one the memory does not hold is refused, not read');
}

function test_import_pictures_of_a_post_go_on_in_the_next_step()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    $case = $a['many'];
    pg_assert_same(array('done', 2, 2), array($case['status'], $case['position'], $case['records']), 'both posts, each once');
    pg_assert_true($case['steps'] > 1, 'in more steps than one');
    pg_assert_same(30, count($case['asked']), 'each picture asked once');
    pg_assert_same(array(), $case['lines'], 'nothing stays behind');

    $case = $a['some_dead'];
    pg_assert_same(array('done', 2, 1), array($case['status'], $case['records'], count($case['lines'])), 'one line for the post');
    pg_assert_contains('Pictures that stay at the old address', $case['lines'][0]);
    pg_assert_contains('https://dead.test/1.jpg', $case['lines'][0], 'the first address');
    pg_assert_contains('https://dead.test/2.jpg', $case['lines'][0], 'the second address');
    pg_assert_true(count(array_keys($case['asked'], 'https://dead.test/1.jpg')) <= 2, 'one that fails is not asked in every step');

    $case = $a['all_dead'];
    pg_assert_same(array('done', 1, 25, 1), array($case['status'], $case['steps'], count($case['asked']), count($case['lines'])), 'a dead site is left after 25');

    pg_assert_same(array(25, 30), array($a['product']['asked'], $a['product']['left']), 'a product is written in one step');
    pg_assert_contains('one text fetches', $a['product']['last']);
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

// One item twice, one without a key, and 25 comments left out for one reason.
function test_import_check_names_what_it_cannot_place()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(array(1, 1, 1), $a['twice']['check']['record'], 'the second of two alike is there by then');
    pg_assert_same('The file has this item twice; the first one is imported.', $a['twice_note']);

    list($key, $comments) = $a['unplaced'];
    pg_assert_same(array('record', 'The item has no source id.', 1, array('No key'), 0), array($key['kind'], $key['reason'], $key['count'], $key['names'], $key['more']));
    pg_assert_same(array('comment', 'The post of this comment was not imported.', 25, 15), array($comments['kind'], $comments['reason'], $comments['count'], $comments['more']), 'the names are cut, the count is not');
    pg_assert_same(PG_IMPORT_UNPLACED_NAMES, count($comments['names']));
    pg_assert_same('x:comment:200', $comments['names'][0], 'without a title its key');
    pg_assert_same(2, count($a['unplaced']), 'the item that is there already is not among them');
}

function test_import_unplaced_reasons_are_cut_with_the_count()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    $unplaced = array();

    for ($i = 0; $i < PG_IMPORT_UNPLACED_GROUPS + 3; $i++) {
        pg_import_unplaced_add($unplaced, array('kind' => 'product', 'source_key' => 'k' . $i), array('title' => 'P' . $i), 'Product ' . $i . ' holds it');
    }

    pg_assert_same(3, $unplaced['more']);
    pg_assert_same(PG_IMPORT_UNPLACED_GROUPS, count(pg_import_unplaced_rows($unplaced)));
    pg_assert_same(array(), pg_import_unplaced_rows(array()), 'a check made before the list was kept');
}

// The run finds on the site what it wrote a moment before; the check asks
// its own memory of the file. No table is read for what is found there.
function test_import_check_remembers_the_people_of_the_file()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    pg_import_writer_load('user');
    $import = array('check' => pg_import_check_new());

    foreach (array('contact' => 'email_address', 'user' => 'email') as $kind => $column) {
        pg_assert_false(pg_import_check_address_held($import, $kind, 'ada@example.com'), $kind . ': not named yet');
        $import['check']->addresses->$kind += array_flip(pg_email_spellings(array('Ada@Example.com')));
        pg_assert_true(pg_import_check_address_held($import, $kind, 'ADA@example.com'), $kind . ': in another case');
        pg_assert_false(pg_import_check_address_held($import, $kind, 'bob@example.com'), $kind . ': another address');
        pg_assert_false(pg_import_check_address_held($import, $kind, ''), $kind . ': none');
        pg_assert_false(pg_import_check_address_held(array(), $kind, 'ada@example.com'), $kind . ': the run asks the site');
    }

    pg_assert_same('An author before it in the file has the same e-mail address.', pg_import_precheck_user(array('data' => array('email' => 'ada@example.com')), $import));
}

function test_import_check_remembers_the_products_of_the_file()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    $import = array('check' => pg_import_check_new());
    pg_import_check_keep($import['check'], array('kind' => 'product', 'source_key' => 'a', 'data' => array('type' => 'simple', 'sku' => 'MUG-1')));
    pg_import_check_keep($import['check'], array('kind' => 'product', 'source_key' => 'b', 'data' => array('type' => 'variable', 'sku' => 'TEE', 'variants' => array(array('sku' => 'TEE-S'), array('sku' => 'TEE-M')))));

    pg_assert_true(pg_import_check_code_held($import, 'mug-1 '), 'case and spaces do not count');
    pg_assert_true(pg_import_check_code_held($import, 'TEE-M'), 'a variation');
    pg_assert_false(pg_import_check_code_held($import, 'TEE'), 'the set is a group, no product');
    pg_assert_false(pg_import_check_code_held($import, ''), 'no SKU');
    pg_assert_false(pg_import_check_code_held(array(), 'MUG-1'), 'the run asks the site');
    pg_assert_true(pg_import_check_made($import, 'product', 'A'), 'the key');
    pg_assert_false(pg_import_check_made($import, 'record', 'a'), 'another kind');

    // From the first text the database compares otherwise, all are compared so.
    pg_assert_false(pg_import_check_code_held($import, 'ÇAY'));
    pg_assert_true($import['check']->codes->weighed);
    pg_assert_true(pg_import_check_code_held($import, 'mug-1') && pg_import_check_code_held($import, 'TEE-S'), 'those kept before are still found');
    pg_import_check_add($import['check']->codes, 'ÇAY');
    pg_assert_true(pg_import_check_code_held($import, 'çay'));
}

function test_import_check_asks_the_short_link_rules_of_a_redirect()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    pg_import_writer_load('redirect');
    $check = pg_import_check_new();
    $check->links = pg_short_link_prepare(array());
    $check->asked = array_fill_keys(array('old', 'loop', 'shop/mug', 'taken', 'sitemap.xml'), true);
    $check->taken = array(pg_short_link_key('taken') => true);
    $ask = function ($from, $to) use ($check) {
        return pg_import_redirect_problem($from, array('destination_type' => 'url', 'url' => $to), $check);
    };

    pg_assert_same('', $ask('old', '/new'));
    pg_assert_same('', $ask('shop/mug', '/new'), 'its first part is no page');
    pg_assert_true($ask('taken', '/new') !== '', 'a page, file or link has the name');
    pg_assert_true($ask('sitemap.xml', '/new') !== '', 'the site answers it itself');
    pg_assert_true($ask('old', '') !== '', 'no address to go to');

    pg_import_redirect_check_keep($check, array('from' => '/old', 'to' => '/loop'));
    pg_assert_true($ask('OLD', '/other') !== '', 'the file listed it before');

    // The loop rule itself stays silent without a database, whose columns it
    // asks first: here it is given the links the check hands it.
    $loop = function ($from, $to) use ($check) {
        return pg_short_link_redirect_problem(array('id' => 0, 'name' => $from, 'destination_type' => 'url', 'url' => $to), pg_import_redirect_check_links($check), '', '/');
    };
    pg_assert_true($loop('loop', '/loop') !== null, 'to itself');
    pg_assert_true($loop('loop', '/old') !== null, 'the two lead to each other');
    pg_assert_same(null, $loop('loop', '/new'), 'to neither');
}

// The names on the screen are an outside file's.
function test_import_check_screen_escapes_the_names()
{
    $screen = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/import.php'));
    $list = substr($screen, strpos($screen, '$unplaced ='), 1500);

    pg_assert_contains("'<li>' . h(\$name) . '</li>'", $list);
    pg_assert_contains("h(\$row['reason'])", $list);
}

// The screen says beside the choice for how many pages there is no design, so
// the check keeps the number apart from the reasons.
function test_import_check_counts_pages_without_a_design()
{
    if (($a = pg_test_import_check()) === null) {
        return;
    }

    pg_assert_same(array('count' => 1, 'reason' => 'The site has no design to place the page in.'), $a['no_design'], 'one page of the file');
    pg_assert_same(array('count' => 0, 'reason' => ''), $a['with_design'], 'the site has a design');
    pg_assert_same(array('Pages are left out of this import.'), $a['no_design_out']['run_reasons'], 'the choice is the reason, not the design');
}

// A design made, or the last one deleted, since the file was checked.
function test_import_check_is_old_once_a_design_comes_or_goes()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_check.php');

    $without = array('counts' => array('page' => array('made' => 0, 'failed' => 3)), 'no_design' => array('count' => 3, 'reason' => 'x'));
    $with = array('counts' => array('page' => array('made' => 3, 'failed' => 0)), 'no_design' => array('count' => 0, 'reason' => ''));

    pg_assert_same(false, pg_import_check_design_changed($without, false), 'none then, none now');
    pg_assert_same(true, pg_import_check_design_changed($without, true), 'made since');
    pg_assert_same(false, pg_import_check_design_changed($with, true), 'one then, one now');
    pg_assert_same(true, pg_import_check_design_changed($with, false), 'deleted since');
    pg_assert_same(false, pg_import_check_design_changed(array('counts' => array('product' => array('made' => 4))) + $with, false), 'a file without pages');
    pg_assert_same(false, pg_import_check_design_changed(array('counts' => $without['counts']), true), 'a check that kept no number');
}

// The number stands once: a row of the card names every other reason.
function test_import_check_screen_says_it_once()
{
    $dry = array('no_design' => array('count' => 2, 'reason' => 'No design'), 'unplaced' => array(
        'groups' => array(array('kind' => 'page', 'reason' => 'No design', 'count' => 2), array('kind' => 'file', 'reason' => 'No design', 'count' => 1)),
        'lines'  => array(array('group' => 1, 'title' => 'a.jpg')),
    ));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_check.php');
    $rows = pg_import_unplaced_rows($dry['unplaced'], $dry['no_design']);
    pg_assert_same(array('file'), array_column($rows, 'kind'), 'the pages are told elsewhere');
    pg_assert_same(array('a.jpg'), $rows[0]['names'], 'the names stay with their row');
    pg_assert_same(2, count(pg_import_unplaced_rows($dry['unplaced'])), 'all rows of an older check');
}
