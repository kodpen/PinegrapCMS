<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a list says after one action on many selected rows: every refusal is
 * shown, not only the last one, and a long list of them is cut.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

function test_bulk_result_every_refusal_is_shown()
{
	$liveform = new liveform('bulk_result_test');
	pg_bulk_result_errors($liveform, array('Return #1: <b>busy</b>', 'Return #2: closed', 'Return #2: closed'));
	$output = $liveform->output_errors();

	pg_assert_contains('Return #1: &lt;b&gt;busy', $output);
	pg_assert_contains('Return #2: closed', $output);
	pg_assert_same(substr_count($output, 'Return #1'), substr_count($output, 'Return #2'), 'the same sentence once');
	$liveform->remove_form();

	pg_bulk_result_errors($liveform, range(101, 115), 3);
	$output = $liveform->output_errors();
	pg_assert_contains('103', $output);
	pg_assert_false(strpos($output, '104'));
	pg_assert_contains('12', $output, 'how many more');
	$liveform->remove_form();
}

function test_bulk_result_names_are_cut()
{
	pg_assert_same('a, b', pg_bulk_result_names(array('a', 'b')));
	pg_assert_contains('a, b ', pg_bulk_result_names(array('a', 'b', 'c'), 2));
}

function test_bulk_result_screens_keep_each_refusal()
{
	foreach (array('view_returns.php' => 1, 'shipment_label.php' => 2) as $file => $calls) {
		pg_assert_same($calls, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_bulk_result_errors('), $file);
	}

	$review = (string) file_get_contents(PG_FUNCTIONS_DIR . '/content_review_action.php');
	pg_assert_contains("\$review_counts['person'] > 0) {\n    \$liveform->add_error(", $review);
	pg_assert_contains("\$review_counts['refused'] > 0) {\n    \$liveform->add_error(", $review);
}

function test_bulk_result_label_run_keeps_the_addresses_of_a_refusal()
{
	$run = pg_shipment_label_bulk_run(array(1, 2, 3), 5, function ($id) {
		return ($id < 3) ? 'not paid' : '';
	}, function () {
		return array('ok' => false, 'error' => 'service said no');
	});

	pg_assert_same(array('not paid' => array(1, 2), 'service said no' => array(3)), $run['refused']);
}

function test_bulk_result_rows_gone_since_the_list_was_drawn()
{
	pg_assert_same(2, pg_bulk_result_gone_count('{"ids":["4","5","6"]}', array('5')));
	pg_assert_same(0, pg_bulk_result_gone_count('{"ids":["4","5"]}', array(4, 5)));
	pg_assert_same(0, pg_bulk_result_gone_count('{"condition":{"search":"","params":{}},"except":[],"as_of":9}', array()), 'a whole list names no rows');
	pg_assert_same(0, pg_bulk_result_gone_count('', array()));
	pg_assert_same('', pg_bulk_result_gone_text('{"ids":["4"]}', array(4)));
	pg_assert_contains('3', pg_bulk_result_gone_text('{"ids":["4","5","6"]}', array()));

	foreach (array('delete_users.php', 'edit_contacts.php', 'edit_products.php', 'edit_pages.php', 'delete_submitted_forms.php', 'content_review_action.php') as $file) {
		pg_assert_contains("pg_bulk_result_gone_text(\$_POST['selection'] ?? ''", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
