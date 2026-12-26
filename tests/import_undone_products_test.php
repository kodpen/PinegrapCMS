<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products of an undone import (includes/import/write_product.php,
 * pg_import_undo()): they lie in the Recycle Bin and give way to the same item
 * of the next import; a product a person deleted does not.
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
function pg_test_import_undone()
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

function test_import_undone_products_are_made_again()
{
    if (($a = pg_test_import_undone()) === null) {
        return;
    }

    pg_assert_same(3, $a['undone_report']['binned'], 'the undo counts what it put into the Recycle Bin');
    pg_assert_same(array('', ''), $a['check_again'], 'the check says the product and the set will be made');
    pg_assert_same(array('made', 'made'), array_slice($a['again'], 0, 2), 'and the run makes them');
    pg_assert_same('undone_gave_way undone_gave_way', $a['again'][5], 'each variation that gave way is counted');
    pg_assert_same(array('name' => 'MUG', 'address_name' => 'Blue_Mug', 'recycled' => 0), $a['new_mug'], 'under the SKU and the address of the file');
    pg_assert_same(array('TEE-S', 'TEE-M'), $a['set_names'], 'the variations as well');
    pg_assert_same(array('name' => 'TEE', 'address_name' => 'Tee'), $a['set_group'], 'and their group');
    pg_assert_true($a['barcode_of_new'], 'the barcode goes to the new product');
    pg_assert_same(array('made', 'MUG'), $a['third'], 'and again after another undo');
}

function test_import_undone_product_stays_with_its_history()
{
    if (($a = pg_test_import_undone()) === null) {
        return;
    }

    pg_assert_true($a['old_mug_is_first'], 'the new product is a row of its own');
    pg_assert_same(array('name' => 'MUG-undone-1', 'address_name' => 'Blue_Mug-undone-1', 'recycled' => 1), $a['old_mug'], 'the old row is still in the Recycle Bin, its id kept for its orders');
}

function test_import_undone_products_a_person_deleted()
{
    if (($a = pg_test_import_undone()) === null) {
        return;
    }

    pg_assert_same('Imported already; it is in the Recycle Bin.', $a['person_seen'], 'an item imported before says where it lies');
    pg_assert_same('skipped', $a['person'][0], 'a product a person deleted keeps its SKU');
    pg_assert_same('CUP', $a['person'][2], 'and its name');
    pg_assert_contains('It is in the Recycle Bin', $a['person'][1], 'the skipped line says where it lies');
    pg_assert_same($a['person'][1], $a['person_check'], 'the check says the same');
    pg_assert_contains('That product is in the Recycle Bin.', $a['person_left_out'], 'so does a variation left out');
    pg_assert_contains('in the Recycle Bin: 8.', $a['person_whole_set'][1], 'and a set with nothing left to make');
    pg_assert_same('skipped', $a['person_then_undo'], 'an undo after it does not make it the undo\'s');
    pg_assert_same('Product 10 holds this SKU already.', $a['restored'], 'one restored after the undo is live again');
    pg_assert_contains('It is in the Recycle Bin', $a['restored_deleted'], 'and deleted by hand it is the person\'s');
}

function test_import_undone_bundle_part_is_kept()
{
    if (($a = pg_test_import_undone()) === null) {
        return;
    }

    pg_assert_same(0, $a['bundle'][0], 'a part of a bundle stays on sale');
    pg_assert_same('kept', $a['bundle'][1][0]['result'], 'and the report names it');
    pg_assert_same('It is part of a bundle, so it stays.', $a['bundle'][1][0]['reason'], 'with the reason');
}

function test_import_undone_name_fits_its_column()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

    pg_assert_same('MUG-undone-76', pg_import_undone_name('MUG', 76), 'the SKU with the suffix');
    pg_assert_same(100, mb_strlen(pg_import_undone_name(str_repeat('ş', 100), 76)), 'a long one is cut before the suffix');
    pg_assert_same('-undone-76', mb_substr(pg_import_undone_name(str_repeat('ş', 100), 76), -10), 'which stays whole');
}

// Pages the site cannot take: the check and the run give one reason, and the
// run skips them instead of counting them as failed.
function test_import_pages_the_site_cannot_take()
{
    if (($a = pg_test_import_undone()) === null) {
        return;
    }

    $role = 'Only a designer or an administrator can import pages.';
    $design = 'The site has no design to place the page in.';

    pg_assert_same(array($role, 'skipped', $role), $a['page_manager'], 'a manager uploaded the file');
    pg_assert_same(array($design, 'skipped', $design), $a['page_no_design'], 'no design made in the designer');
    pg_assert_same('', $a['page_ready'], 'a designer on a site with one');
    pg_assert_same($role, $a['page_nobody'], 'the uploader is gone');
}
