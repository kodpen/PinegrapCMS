<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_mail_decode_merge_fields() (includes/fn/mail.php): a
 * mail-merge field the editor stored percent-encoded inside a tag is read
 * back before a page's body has its addresses made whole, in every mail that
 * fills fields in a page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_campaign.php');

function test_mail_encoded_fields_are_read_back()
{
	$cases = array(
		'<a href="%5E%5Ereview_url%5E%5E">R</a>'                => '<a href="^^review_url^^">R</a>',
		'<a href="%5e%5Ereview_url%5E%5e">R</a>'                => '<a href="^^review_url^^">R</a>',
		'<a href="http://%5E%5Ereview_url%5E%5E">R</a>'         => '<a href="http://^^review_url^^">R</a>',
		'<a href="https://x.test/?r=%5E%5Eorder_reference_code%5E%5E&amp;q=50%25">R</a>' => '<a href="https://x.test/?r=^^order_reference_code^^&amp;q=50%25">R</a>',
		'<a href="%5E%5Ea_url%5E%5E">A</a><img src="%5E%5Eb_url%5E%5E">' => '<a href="^^a_url^^">A</a><img src="^^b_url^^">',
	);

	foreach ($cases as $stored => $read) {
		pg_assert_same($read, pg_mail_decode_merge_fields($stored), $stored);
	}
}

function test_mail_encoded_fields_leave_the_rest_of_an_address()
{
	$kept = array(
		'<a href="/x%5Ey">x</a>'                          => 'a lone sign',
		'<a href="/x%5E%5Ey">x</a>'                       => 'no closing pair',
		'<a href="/a%20b%2Fc?d=%C3%A7">x</a>'             => 'other encoded letters',
		'<a href="/%5E%5Etwo%20words%5E%5E">x</a>'        => 'no field name',
		'<a href="/%5E%5E%5E%5E">x</a>'                   => 'an empty name',
		'<p>Type %5E%5Ereview_url%5E%5E here</p>'         => 'text between tags',
		''                                                => 'an empty body',
	);

	foreach ($kept as $body => $label) {
		pg_assert_same($body, pg_mail_decode_merge_fields($body), $label);
	}

	// A caller whose body holds submitted values names its fields.
	$body = '<a href="%5E%5Ekey_code%5E%5E">k</a><a href="%5E%5Ereview_url%5E%5E">r</a>';
	pg_assert_same('<a href="^^key_code^^">k</a><a href="%5E%5Ereview_url%5E%5E">r</a>', pg_mail_decode_merge_fields($body, array('key_code')));
	pg_assert_same($body, pg_mail_decode_merge_fields($body, array()), 'no field named');
}

// The steps of an automatic campaign: the address the field holds is the
// link's whole address, with no site in front of it.
function test_mail_encoded_fields_filled_like_plain_ones()
{
	$fields = array(array('name' => 'review_url', 'data' => 'https://shop.test/product?a=1&b=2', 'type' => ''));

	foreach (array('%5E%5Ereview_url%5E%5E', 'http://%5E%5Ereview_url%5E%5E', '^^review_url^^') as $stored) {
		$body = pg_mail_merge_address_hrefs(pg_mail_decode_merge_fields('<a href="' . $stored . '">Review</a>'));
		$body = pg_mail_page_absolute_links($body, 'https://shop.test', '/');

		pg_assert_same('<a href="https://shop.test/product?a=1&amp;b=2">Review</a>', replace_variables(array('content' => $body, 'fields' => $fields, 'format' => 'html')), $stored);
	}
}

function test_mail_encoded_fields_in_a_flow_and_a_hand_made_campaign()
{
	$flow = ws_flow_mail_page_html('<a href="%5E%5Ereview_url%5E%5E">R</a>', false, 'https://shop.test', 'c', 'shop.test', array(), '');
	pg_assert_same('<a href="^^review_url^^">R</a>', $flow, 'a flow\'s page');

	$source = pg_test_function_source('pg_email_campaign_prepare_html_body');
	$decode = strpos($source, 'pg_mail_decode_merge_fields($body)');
	pg_assert_true(($decode !== false) && ($decode < strpos($source, 'pg_mail_page_absolute_links($body,')), 'a hand-made campaign, before its addresses are made whole');
}

// Each mail that fills fields in a page's body reads the encoded ones back
// before the addresses are made whole and before any value goes in.
function test_mail_encoded_fields_read_before_values_go_in()
{
	$campaigns = array('mail.php' => "\$body = pg_mail_decode_merge_fields(get_page_content(\$email_campaign_profile['page_id']", 'campaign_present_text.php' => "\$body = pg_mail_decode_merge_fields(get_page_content(\$row['profile_page_id']");

	foreach ($campaigns as $file => $drawn) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		$decode = strpos($source, $drawn);
		pg_assert_true(($decode !== false) && (strpos($source, 'pg_mail_merge_address_hrefs($body)', $decode) !== false), $file);
	}

	$orders = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_same(1, preg_match('/pg_mail_decode_merge_fields\(get_page_content\(\$line\[\'gift_card_email_page_id\'\]/', $orders), 'the gift card mail');
	pg_assert_same(1, preg_match('/pg_mail_decode_merge_fields\(get_page_content\(\$page_id, /', $orders), 'the ordered product\'s mail');

	$forms = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php');
	pg_assert_same(2, substr_count($forms, "'content' => pg_mail_decode_merge_fields(\$body, array('key_code'))"), 'a form\'s key code, sender and administrator');
}
