<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what lies between the parts of the content import
 * (includes/fn/importers.php, includes/import/): what a skipped row still
 * says, two shops with the same product handle, an address the site answers
 * itself, a contact taken into use before the import is undone, and the rows
 * a later upload needs.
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
function pg_test_import_between()
{
    static $answers = null;

    if (($answers === null) && function_exists('exec') && extension_loaded('pdo_sqlite')) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_between_run.php') . ' 2>&1', $lines);
        $answers = json_decode(implode("\n", $lines), true);
        pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
    }

    return is_array($answers) ? $answers : null;
}

function test_import_between_skipped_no_is_kept()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    pg_assert_same('skipped', $a['no']['result'], 'the contact on file is not written again');
    pg_assert_same(0, $a['no_opt_in'], 'the no of the file opts the contact out');
    pg_assert_contains('The file says no to marketing e-mail', $a['no']['reason'], 'and the report says so');
    pg_assert_same(1, $a['same_no_after_a_new_yes'], 'the same no uploaded again undoes no later yes');
    pg_assert_same(1, $a['yes_opt_in'], 'a yes or an empty cell changes nothing');
    pg_assert_same($a['yes']['reason'], $a['empty']['reason'], 'nor says anything');
    pg_assert_same(0, $a['seen_no_opt_in'], 'a contact imported before is opted out as well');
    pg_assert_contains('Imported already.', $a['seen_no']['reason'], 'under its own reason');
}

function test_import_between_opt_out_words()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');

    foreach (array('Unsubscribed', 'no', 'FALSE', '0') as $word) {
        pg_assert_true(pg_import_contact_unsubscribed($word), $word);
    }

    foreach (array('', 'Never subscribed', 'Not set', 'Pending', 'Subscribed', 'yes') as $word) {
        pg_assert_false(pg_import_contact_unsubscribed($word), $word);
    }
}

function test_import_between_undo_keeps_a_contact_in_use()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    foreach (array(11 => 'a submitted form', 12 => 'another contact merged into it', 13 => 'a Workspace reference') as $id => $why) {
        pg_assert_true($a['unwrite_' . $id], 'kept: ' . $why);
        pg_assert_same(1, $a['there_' . $id], 'still there: ' . $why);
    }

    foreach (array(10 => 'unused', 14 => 'only mailed', 15 => 'a reference to another kind') as $id => $why) {
        pg_assert_same(0, $a['there_' . $id], 'removed: ' . $why);
    }
}

function test_import_between_two_shops_one_handle()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    foreach (array('same_sku', 'same_title', 'same_variant') as $case) {
        pg_assert_same(array('id' => 76, 'gone' => false, 'binned' => false), $a[$case], $case);
    }

    pg_assert_same(null, $a['other_product'], 'another shop\'s product under the handle');
    pg_assert_same(null, $a['new'], 'a new handle');
    pg_assert_true($a['gone']['gone'], 'a product deleted since');
    pg_assert_contains('deleted on this site since', $a['write_gone']['reason'], 'the report does not claim it is there');
}

function test_import_between_old_address_left_open()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    pg_assert_contains('/products/mug', $a['note'], 'a skipped product names the address nothing answers');
    pg_assert_same('', $a['note_link'], 'one a short link answers is not named');
}

function test_import_between_live_address_is_not_taken()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    foreach (array('shop/Classic_Tee', 'shop/Shirts', 'news/hello', 'store/Classic_Tee', 'blog/hello') as $name) {
        pg_assert_true($a['live'][$name], $name);
    }

    foreach (array('shop/Off', 'shop/none', 'news/none', 'store/none', 'about/Classic_Tee', 'nopage/x', 'shop', 'blog/none') as $name) {
        pg_assert_false($a['live'][$name], $name);
    }

    pg_assert_contains('|| pg_import_redirect_address_live($name)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php'), 'asked before a redirect is added');
}

function test_import_between_later_upload_finds_the_records()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    pg_assert_same(array('record', 'page', 'file', 'comment'), $a['kept_kinds'], 'known by their key alone, so it stays');
}

// 30 days on, an author's row stays while the account stands, so a later
// upload's articles are that account's; without one they have no owner.
function test_import_between_later_upload_finds_the_author()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    pg_assert_same(array('old.test:author:ada'), $a['kept_authors'], 'a deleted account, an erased one and a contact leave no row');
    pg_assert_same(' LIMIT 5000', $a['sweep_limit'], 'so many a tick');
    pg_assert_same(array(601, false), $a['author_of']['ada'], 'the account made before');
    pg_assert_same(array(0, true), $a['author_of']['gone'], 'no account, no owner');
    pg_assert_same(array(0, true), $a['author_of']['eve'], 'nor the account of another site\'s author');
}

// An account that is deleted takes its rows along: MySQL 5.7 may give its
// number to a new account.
function test_import_between_deleted_account_takes_its_row()
{
    if (($a = pg_test_import_between()) === null) {
        return;
    }

    pg_assert_same(array(605), $a['after_delete'], 'its own rows alone');
}
