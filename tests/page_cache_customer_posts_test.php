<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer's POST does to the pages the page cache keeps:
 * the list of every script a customer or a guest can post to, with what each
 * changes on a public page and what marks it, and the marks of a sale
 * (includes/fn/page_cache_sale.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');

/**
 * The scripts of the web root a person without work in the panel can post
 * to, by what a signed-in customer's POST does:
 *
 *   leaves  the pages stay; what is said marks itself where it is written
 *   nobody  the pages stay whoever posts
 *   empties as before: every page is made old
 *   other   no signed-in customer's write: a payment service, a machine, the
 *           page itself, or api.php, which decides an action at a time
 *   staff   refuses a person without the panel's rights by a check of its own
 */
function page_cache_customer_posts_test_list()
{
	return array(
		'leaves' => array(
			'catalog_detail.php'            => 'a line of the own cart',
			'order_form.php'                => 'lines of the own cart',
			'shopping_cart.php'             => 'the own cart; stock held for it shows on no page',
			'cart_action.php'               => 'the own cart, from its widget',
			'cart_quote.php'                => 'the own cart, from a quote',
			'reorder.php'                   => 'the own cart, from a reminder',
			'reserve_calendar_event.php'    => 'a line of the own cart, or a waiting list no page shows; the places are taken by the order',
			'remove_item_from_cart.php'     => 'the own cart',
			'remove_gift_card_from_order.php' => 'the own cart',
			'order_history_reorder.php'     => 'the own cart',
			'order_history_retrieve_order.php' => 'the own cart',
			'order_history_delete_order.php' => 'an order never placed',
			'express_order.php'             => 'the order: pg_order_complete_lines() and what it calls',
			'order_preview.php'             => 'the order: pg_order_complete_lines() and what it calls',
			'shipping_address_and_arrival.php' => 'the own order\'s address',
			'shipping_method.php'           => 'the own order\'s shipping',
			'billing_information.php'       => 'the own order\'s billing details',
			'cancel_order.php'              => 'stock, places, reviews: process_order_cancellation_locked()',
			'update_address_book.php'       => 'the own addresses',
			'remove_recipient.php'          => 'the own addresses',
			'update_currency.php'           => 'the currency of the own visit',
			'update_market.php'             => 'the country of the own visit',
		),
		'nobody' => array(
			'address_suggest.php'   => 'reads',
			'chat.php'              => 'a talk; it polls',
			'comment_like.php'      => 'the count of likes, after the lifetime',
			'consent_answer.php'    => 'a consent',
			'course_action.php'     => 'the own progress',
			'form_values.php'       => 'reads: the own token',
			'page_view.php'         => 'counts a visit',
			'privacy_request.php'   => 'a request',
			'proof.php'             => 'the own order\'s proof',
			'record_like.php'       => 'the count of likes, after the lifetime',
			'sms_code.php'          => 'a code',
			'stock_notify.php'      => 'a request no page shows',
			'track_shipment.php'    => 'reads',
			'wishlist.php'          => 'hearts, which a script fills in',
			'withdraw.php'          => 'a statement',
			'workspace_approval.php' => 'an answer in the Workspace',
			'workspace_guest.php'   => 'a room of the Workspace',
		),
		'empties' => array(
			'account_security.php'          => 'the own sign-in',
			'add_comment.php'               => 'a comment, a review, a rating; a guest\'s marks itself once published',
			'add_or_remove_watcher.php'     => 'a watcher',
			'affiliate_sign_up_form.php'    => 'an affiliate',
			'application_fix.php'           => 'a form record',
			'application_juror.php'         => 'a score',
			'article_suggest.php'           => 'reads',
			'book_with.php'                 => 'a booking',
			'booking_manage.php'            => 'a booking',
			'booking_slots.php'             => 'a booking',
			'change_password.php'           => 'the own password',
			'comment_own.php'               => 'the own comment, for signed-in people alone',
			'confirm_account_address.php'   => 'the own address',
			'confirm_email_address.php'     => 'the own address',
			'confirm_membership.php'        => 'the own membership',
			'confirm_sign_up.php'           => 'the own account',
			'confirm_subscription.php'      => 'the own subscription',
			'connected_apps.php'            => 'the own connections',
			'convert_reward_points.php'     => 'the own points',
			'custom_form.php'               => 'a form record, which a list may show',
			'data_rows.php'                 => 'reads',
			'device_limit.php'              => 'the own sign-in',
			'device_pairing.php'            => 'the own device',
			'edit_submitted_form.php'       => 'the own form record, which a list may show',
			'email_a_friend.php'            => 'a mail',
			'email_preferences.php'         => 'the own choices',
			'erp_quote.php'                 => 'the answer to a quote',
			'feedback.php'                  => 'an answer',
			'forgot_password.php'           => 'a mail',
			'get_page.php'                  => 'a page posted to itself',
			'index.php'                     => 'the sign-in',
			'js_error_report.php'           => 'a report',
			'kb_vote.php'                   => 'a vote',
			'kiosk.php'                     => 'the own visit',
			'launch_summary.php'            => 'an approval',
			'legal_document.php'            => 'reads',
			'logout.php'                    => 'the own sign-in',
			'membership_entrance.php'       => 'the sign-in',
			'mfa.php'                       => 'the own sign-in',
			'my_account_profile.php'        => 'the own name, which a page may show',
			'my_reviews.php'                => 'a score',
			'open_paid_form.php'            => 'what a paid form gives',
			'order_return.php'              => 'a return; its refund is staff\'s',
			'passkey.php'                   => 'the own sign-in',
			'places.php'                    => 'reads',
			'prototype_comment.php'         => 'a comment on a prototype',
			'queue.php'                     => 'a number',
			'queue_kiosk.php'               => 'a number',
			'registration_entrance.php'     => 'an account',
			'set_password.php'              => 'the own password',
			'signin.php'                    => 'the own sign-in',
			'site_push.php'                 => 'a subscription',
			'subscription_action.php'       => 'the own subscription',
			'subscription_card.php'         => 'the own card',
			'support_request.php'           => 'an answer',
			'update_device_type.php'        => 'the own visit',
			'volunteer.php'                 => 'a shift',
			'volunteer_check_in.php'        => 'a shift',
		),
		'other' => array(
			'activitypub.php'       => 'another server; its comments and likes mark themselves',
			'api.php'               => 'pg_page_cache_panel_dirties()',
			'design_preview.php'    => 'reads',
			'oauth.php'             => 'no page',
			'page_as_visitor.php'   => 'reads',
			'payment_callback.php'  => 'the order, as at the checkout: no session, so only the marks',
			'router.php'            => 'hands on to get_page.php',
			'shipworks.php'         => 'the shop\'s own shipping station',
			'storefront_payment_return.php' => 'the order, as at the checkout: no session, so only the marks',
			'update_search_index.php' => 'the search index',
		),
		'staff' => array(
			'add_ad.php', 'audit_run.php', 'backups.php', 'edit_ad.php', 'edit_booking.php', 'edit_calendar_event_location.php', 'edit_volunteer_programme.php',
			'editor_add_file.php', 'erp_account_quick.php', 'erp_taxpayer_lookup.php', 'google_taxonomy_action.php', 'image_editor_api.php', 'move_event_ticket.php', 'pack.php',
			'pick_wave.php', 'picker.php', 'place_coordinates.php', 'product_attribute_action.php', 'queue_desk.php', 'save_region_content.php',
			'search_audits_run.php', 'view_ads.php', 'view_pick_waves.php', 'view_volunteer_programmes.php', 'workspace_board_import.php',
			'workspace_calendar_feed.php', 'workspace_file_save.php', 'workspace_mcp.php', 'workspace_meeting_link.php', 'workspace_my_calendar.php',
			'workspace_notes_import.php', 'workspace_settings.php', 'workspace_template.php', 'workspace_wtables.php',
		),
	);
}

/**
 * The scripts of the web root that read a posted request and refuse nobody by
 * a panel right: init.php, a sign of a POST, and no validate_…_access().
 * validate_user() alone asks for a sign-in, which a customer has.
 */
function page_cache_customer_posts_test_found()
{
	$found = array();

	foreach ((array) glob(PG_FUNCTIONS_DIR . '/*.php') as $file) {
		$raw = (string) file_get_contents($file);

		// Most files are out by their plain text; the rest is read without
		// its comments.
		if (strpos($raw, 'init.php') === false) {
			continue;
		}

		$code = php_strip_whitespace($file);

		if (preg_match('/\b(include|require)(_once)?\b[^;]*init\.php/', $code)
			&& preg_match('/\$_POST|\$_REQUEST|REQUEST_METHOD|php:\/\/input|validate_token_field|new liveform/', $code)
			&& !preg_match('/\bvalidate_\w*access\w*\s*\(/', $code)) {
			$found[] = basename($file);
		}
	}

	return $found;
}

function test_page_cache_customer_posts_every_script_is_on_the_list()
{
	$list = page_cache_customer_posts_test_list();
	$known = $list['staff'];

	foreach (array('leaves', 'nobody', 'empties', 'other') as $group) {
		$known = array_merge($known, array_keys($list[$group]));
	}

	pg_assert_same(array(), array_values(array_diff_assoc($known, array_unique($known))), 'each once');
	pg_assert_same(array(), array_values(array_diff(page_cache_customer_posts_test_found(), $known)),
		'a script a customer can post to: say in page_cache_customer_posts_test_list() what it changes on a public page and what marks it');

	foreach ($known as $script) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $script), $script . ' is there');
	}
}

function test_page_cache_customer_posts_what_each_does()
{
	$list = page_cache_customer_posts_test_list();
	$leaves = array_keys($list['leaves']);
	$product = pg_page_cache_customer_scripts();
	sort($leaves);
	sort($product);
	pg_assert_same($leaves, $product, 'the scripts that leave the pages alone');

	foreach ($leaves as $script) {
		pg_assert_false(pg_page_cache_request_dirties('POST', '/pinegrap/' . $script, true, false, '', false, false), 'a customer: ' . $script);
		pg_assert_true(pg_page_cache_request_dirties('POST', '/pinegrap/' . $script, true, false, '', false, true), 'staff: ' . $script);
	}

	foreach (array_keys($list['nobody']) as $script) {
		pg_assert_false(pg_page_cache_request_dirties('POST', $script, true, false, '', false, false), 'a customer: ' . $script);
		pg_assert_false(pg_page_cache_request_dirties('POST', $script, true, false, '', false, true), 'staff: ' . $script);
	}

	foreach (array_keys($list['empties']) as $script) {
		pg_assert_true(pg_page_cache_request_dirties('POST', $script, true, false, '', false, false), 'a customer: ' . $script);
	}

	// A script nobody named, and one of the panel.
	pg_assert_true(pg_page_cache_request_dirties('POST', 'a_new_script.php', true, false, '', false, false), 'in doubt the pages are made old');
	pg_assert_true(pg_page_cache_request_dirties('POST', 'edit_product.php', true, false, '', false, false));
}

function test_page_cache_customer_posts_init_asks_for_staff()
{
	$init = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/init.php');
	$call = substr($init, (int) strpos($init, 'if (function_exists(\'pg_page_cache_request_dirties\')'), 900);

	pg_assert_contains('pg_user_has_panel_access())) {', $call);
}

// What each of these changes on a public page marks the cache where it is
// written, whoever asked: a customer, a guest, a job, a payment service.
function test_page_cache_customer_posts_marks_stand_where_the_change_is()
{
	foreach (array(
		'pg_order_complete_line_stock'        => 'pg_page_cache_mark_dirty();',
		'pg_stock_put_back_units'             => 'pg_page_cache_mark_dirty();',
		'pg_product_stock_changed'            => 'pg_page_cache_mark_dirty();',
		'pg_bundle_refresh'                   => 'pg_page_cache_mark_dirty();',
		'pg_reservation_spots_write'          => 'pg_page_cache_places_written($event_id, $date, $had);',
		'pg_event_tickets_return_places'      => 'pg_page_cache_mark_dirty();',
		'pg_order_complete_lines'             => 'pg_page_cache_order_sold($order_id, $lines);',
		'pg_order_complete_line_comments'     => 'pg_page_cache_mark_dirty();',
		'pg_form_payment_mark_paid'           => 'pg_page_cache_mark_dirty();',
		'process_order_cancellation_locked'   => 'pg_page_cache_mark_dirty();',
		'pg_review_order_refunded'            => 'pg_page_cache_mark_dirty();',
	) as $function => $mark) {
		pg_assert_contains($mark, pg_test_function_source($function), $function);
	}

	// A form record an order updates or makes.
	pg_assert_same(2, substr_count(pg_test_function_source('pg_order_complete_lines'), 'pg_page_cache_mark_dirty();'));

	// The site's own code around an order may change anything.
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_same(2, substr_count($submit, "pg_page_cache_mark_dirty();\n        eval(prepare_for_eval("));

	// The mark of a cancellation stands after the write only one request wins.
	$cancel = pg_test_function_source('process_order_cancellation_locked');
	pg_assert_true(strpos($cancel, 'pg_page_cache_mark_dirty();') > strpos($cancel, 'mysqli_affected_rows(db::$con) < 1'), 'a refused cancellation marks nothing');

	$comment = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
	pg_assert_contains("if (\$published == '1') {\n    pg_page_cache_mark_dirty();", $comment, 'a guest\'s published comment');
}

function test_page_cache_customer_posts_a_count_turns()
{
	pg_assert_true(pg_page_cache_count_turns(1, 0), 'the last one');
	pg_assert_true(pg_page_cache_count_turns(0, 2), 'back again');
	pg_assert_false(pg_page_cache_count_turns(9, 8), 'one of many');
	pg_assert_false(pg_page_cache_count_turns(0, 0), 'still none');
	pg_assert_true(pg_page_cache_count_turns(5, 3, array(1, 4)), 'a table of four does not fit any more');
	pg_assert_true(pg_page_cache_count_turns(3, 4, array(4)), 'and fits again');
	pg_assert_false(pg_page_cache_count_turns(3, 2, array(4, 0)), 'it did not before; a kind without a place asks nothing');
}

/**
 * Runs the sale's module over an SQLite database in a process of its own.
 */
function page_cache_customer_posts_test_run()
{
	static $result = null;

	if ($result === null) {
		$output = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_cache_sale_run.php') . ' 2>&1', $output);
		$text = implode("\n", $output);
		$mark = strpos($text, '@@RESULT@@');
		$result = ($mark === false) ? null : json_decode(substr($text, $mark + 10), true);

		if (!is_array($result)) {
			$result = null;
			throw new RuntimeException('page_cache_sale_run.php: ' . substr($text, 0, 1500));
		}
	}

	return $result;
}

function test_page_cache_customer_posts_the_last_piece_and_a_refund()
{
	$run = page_cache_customer_posts_test_run();

	pg_assert_same(false, $run['stock']['one of three'], 'a sale that leaves some');
	pg_assert_same(true, $run['stock']['the last piece'], 'sold out');
	pg_assert_same(true, $run['stock']['put back'], 'a cancelled or refunded order brings it back');
	pg_assert_same(false, $run['stock']['one more put back'], 'it was on sale already');
	pg_assert_same(false, $run['stock']['not tracked'], 'no stock to run out of');
}

function test_page_cache_customer_posts_the_last_place()
{
	$run = page_cache_customer_posts_test_run();

	pg_assert_same(false, $run['places']['two of ten']);
	pg_assert_same(true, $run['places']['a table of four no longer fits'], '8 to 3');
	pg_assert_same(true, $run['places']['the last ones']);
	pg_assert_same(true, $run['places']['given back']);
	pg_assert_same(false, $run['kind']['one of two']);
	pg_assert_same(true, $run['kind']['the second of two']);
}

function test_page_cache_customer_posts_the_last_use_and_the_last_preorder()
{
	$run = page_cache_customer_posts_test_run();

	pg_assert_same(false, $run['offer']['first of two uses']);
	pg_assert_same(true, $run['offer']['second of two uses']);
	pg_assert_same(false, $run['offer']['a limit for each customer alone'], 'the public price stays');
	pg_assert_same(false, $run['preorder']['some left']);
	pg_assert_same(true, $run['preorder']['none left']);
	pg_assert_same(true, $run['preorder']['fewer than its set takes']);
}
