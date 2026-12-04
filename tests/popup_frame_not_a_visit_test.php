<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page shown inside a pop-up (Auto Dialogs): frontend.src.js
 * frames a same-site address with pg_popup=1, and get_page.php neither opens
 * a visitor record nor counts a page view for the framed draw
 * (pg_request_is_popup_frame()). The query keeps the page cache, and so its
 * beacon, out of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_popup_frame_needs_the_marker_in_a_frame()
{
	pg_assert_true(pg_request_is_popup_frame(array('pg_popup' => '1'), array('HTTP_SEC_FETCH_DEST' => 'iframe')), 'marker + framed');
	pg_assert_true(pg_request_is_popup_frame(array('pg_popup' => '1'), array()), 'a browser without Sec-Fetch-Dest trusts the marker');
	pg_assert_true(pg_request_is_popup_frame(array('pg_popup' => '1'), array('HTTP_SEC_FETCH_DEST' => 'IFrame')), 'header case');
	pg_assert_false(pg_request_is_popup_frame(array('pg_popup' => '1'), array('HTTP_SEC_FETCH_DEST' => 'document')), 'a copied address opened in a tab is counted');
	pg_assert_false(pg_request_is_popup_frame(array(), array('HTTP_SEC_FETCH_DEST' => 'iframe')), 'any other frame (embed) is counted');
	pg_assert_false(pg_request_is_popup_frame(array('pg_popup' => '0'), array('HTTP_SEC_FETCH_DEST' => 'iframe')));
	pg_assert_false(pg_request_is_popup_frame(array('pg_popup' => array('1')), array('HTTP_SEC_FETCH_DEST' => 'iframe')), 'an array is not the marker');
	pg_assert_false(pg_request_is_popup_frame(array('pg_popup' => '1'), array('HTTP_SEC_FETCH_DEST' => array('iframe'))), 'an array is not a header');
}

function test_get_page_skips_tracking_for_a_popup_frame()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');

	pg_assert_contains("\$pg_popup_frame = pg_request_is_popup_frame(\$_GET, \$_SERVER);", $source);
	pg_assert_contains("if (defined('VISITOR_TRACKING') && VISITOR_TRACKING && !\$pg_panel_preview && !\$pg_popup_frame)", $source, 'no visitor record');
	pg_assert_contains("if ((VISITOR_TRACKING == true) && !\$pg_panel_preview && !\$pg_popup_frame)", $source, 'no page view');
}

function test_popup_frame_is_never_answered_from_the_page_cache()
{
	$decision = pg_page_cache_decide(array(
		'ttl' => 300,
		'method' => 'GET',
		'status' => 200,
		'query_string' => '?pg_popup=1',
		'get' => array('pg_popup' => '1'),
		'rendered_html_page' => true,
	));

	pg_assert_same('query', is_array($decision) ? ($decision['reason'] ?? null) : $decision, 'no stored copy, so no beacon');
}

function test_auto_dialog_frames_a_same_site_address_with_the_marker()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$start = strpos($source, 'show_auto_dialog: function(');
	$body = substr($source, $start, 1500);

	pg_assert_contains('software.popup_frame_url(auto_dialog.url)', $body);
	pg_assert_contains("url.searchParams.set('pg_popup', '1');", $source);
	pg_assert_contains('if (url.origin !== window.location.origin) {', $source, 'another site gets its address unchanged');
}
