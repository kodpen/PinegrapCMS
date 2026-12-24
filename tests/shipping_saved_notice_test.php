<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * All Shipping Methods and All Shipping Arrival Dates say what was done after
 * Create, Save and Delete: the create and edit screens leave the sentence on
 * the list's form, the list prints it and clears it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The one place of a text in a source, asserted to be there once.
function shipping_saved_notice_at($source, $text)
{
	pg_assert_same(1, substr_count($source, $text), 'once: ' . $text);

	return (int) strpos($source, $text);
}

function test_shipping_saved_notice_after_each_action()
{
	foreach (array('shipping_method' => 'shipping method', 'arrival_date' => 'arrival date') as $file => $noun) {
		$list = "(new liveform('view_" . $file . "s'))->add_notice(lang('The " . $noun . " has been ";
		$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_' . $file . '.php');
		$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_' . $file . '.php');
		$redirect = "/view_" . $file . "s.php');";

		pg_assert_true(shipping_saved_notice_at($add, $list . "created.'));") < strrpos($add, $redirect), $noun . ': created, before the list opens');

		// The delete's sentence stands in the delete branch, the save's after it.
		$delete = shipping_saved_notice_at($edit, $list . "deleted.'));");
		$save = shipping_saved_notice_at($edit, $list . "saved.'));");

		pg_assert_true($delete > strpos($edit, "was deleted'"), $noun . ': deleted, after the delete');
		pg_assert_true($delete < strpos($edit, "was modified'"), $noun . ': deleted, in the delete branch');
		pg_assert_true($save > strpos($edit, "was modified'"), $noun . ': saved, after the save');
		pg_assert_true($save < strrpos($edit, $redirect), $noun . ': saved, before the list opens');
	}
}

function test_shipping_saved_notice_lists_print_and_clear()
{
	foreach (array('view_shipping_methods', 'view_arrival_dates') as $list) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $list . '.php');

		pg_assert_contains("\$liveform = new liveform('" . $list . "');", $source, $list . ': its form');
		$drawn = shipping_saved_notice_at($source, '$liveform->output_notices()');
		$cleared = shipping_saved_notice_at($source, '$liveform->remove_form();');

		pg_assert_true($cleared > $drawn, $list . ': cleared once drawn');
	}
}
