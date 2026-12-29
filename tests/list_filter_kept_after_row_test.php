<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way back from a row to the filtered list it was opened from:
 * Pages, Incoming e-invoices and Subscriptions pass their view with the row
 * link, and the row's screen keeps it in its back arrow, breadcrumb, forms
 * and reloads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function list_filter_kept_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_list_filter_kept_subscription_send_to_query()
{
	$request = $_REQUEST;

	$_REQUEST = array('send_to' => '/pinegrap/view_subscriptions.php?status=active&driver=iyzico');
	pg_assert_same('&send_to=%2Fpinegrap%2Fview_subscriptions.php%3Fstatus%3Dactive%26driver%3Diyzico', pg_subscription_send_to_query(), 'the filtered list');

	$_REQUEST = array();
	pg_assert_same('', pg_subscription_send_to_query(), 'not opened from a list');

	$_REQUEST = array('send_to' => '//evil.example/');
	pg_assert_same('', pg_subscription_send_to_query(), 'another site');

	$_REQUEST = $request;
}

function test_list_filter_kept_subscriptions()
{
	$source = list_filter_kept_source('view_subscriptions.php');

	pg_assert_contains("h('view_subscriptions.php?id=' . \$id . '&send_to=' . urlencode(REQUEST_URL))", $source, 'the row link carries the filtered list');
	pg_assert_contains("\$cancel_url = pg_send_to_url('view_subscriptions.php');", $source, 'the back arrow');
	pg_assert_same(0, preg_match_all("/\\?id=' \\. \\\$subscription_id(?! \\. \\\$send_to_query)/", $source), 'no reload drops it');

	foreach (array('view_subscriptions.php', 'includes/fn/subscription_renewal_settle.php', 'includes/fn/subscription_address_shop.php') as $file) {
		$forms = preg_match_all('/<form action="view_subscriptions\.php[^"]*"[^>]* method="post"/', list_filter_kept_source($file));
		$keeping = preg_match_all('/<form action="view_subscriptions\.php[^"]*h\((?:\$send_to_query|pg_subscription_send_to_query\(\))\)/', list_filter_kept_source($file));

		pg_assert_true($forms > 0, $file . ': has a form');
		pg_assert_same($forms, $keeping, $file . ': every form keeps it');
	}
}

function test_list_filter_kept_inbox()
{
	pg_assert_contains("h('erp_inbox_document.php?id=' . \$id . '&send_to=' . urlencode(REQUEST_URL))", list_filter_kept_source('erp_inbox.php'), 'the row link carries the filtered list');

	$source = list_filter_kept_source('erp_inbox_document.php');

	pg_assert_contains("/erp_inbox_document.php?id=' . \$id . \$send_to_query", $source, 'reloads keep send_to');
	pg_assert_contains("<form action=\"' . \$self_action . '\" method=\"post\"", $source, 'the forms post it');
	pg_assert_contains("'url' => pg_send_to_url('erp_inbox.php')", $source, 'the back arrow');
	pg_assert_contains("'url' => pg_send_to_list_url(\$list_url)", $source, 'the breadcrumb');
}

function test_list_filter_kept_pages()
{
	$list = list_filter_kept_source('includes/fn/page_list.php');

	pg_assert_contains("'&filter=' . \$view_filter", $list, 'the page screen gets the view');
	pg_assert_contains("'&send_to=' . urlencode(PATH . SOFTWARE_DIRECTORY . '/view_pages.php?filter=' . \$view_filter)", $list, 'the visual editor gets the list');

	$source = list_filter_kept_source('edit_page.php');

	pg_assert_same(2, substr_count($source, 'pg_send_to_url($pages_url)'), 'the back arrow and the breadcrumb');
	pg_assert_same(2, substr_count($source, 'HOSTNAME . $pages_url)'), 'a deletion');
	pg_assert_contains("name=\"filter\" value=\"' . h(\$pages_filter) . '\"", $source, 'the form posts it');
	pg_assert_same(0, preg_match_all("/\\/edit_page\\.php\\?id=' \\. (?:\\(int\\) )?\\\$[^ ]+ \\. (?!\\\$pages_filter_query)/", $source), 'no reload drops it');
}
