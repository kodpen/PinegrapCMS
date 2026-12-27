<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Assistant column while a modal window is open
 * (assets/js/pg_assistant_panel.js place(), pg_assistant_watch.js and
 * assets/css/backend.src.css, #17366): the column moves into the top open
 * dialog so it stays above the backdrop and reachable, comes back as the
 * window starts closing, leaves Escape to the window, gives the focus back
 * inside it; the reader reads the window it lives in; docked, the window
 * keeps to the screen left of the column.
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

function assistant_panel_window_test_js($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

function test_assistant_panel_window_hosts_the_column()
{
	$js = assistant_panel_window_test_js('pg_assistant_panel.js');

	pg_assert_contains('document.querySelectorAll("dialog.dialog[open]")', $js, 'dialogs only: a drawer lies over the column\'s own edge');
	pg_assert_contains('!open[i].classList.contains("hiding") && !column.contains(open[i]) && modal(open[i])', $js, 'the top open modal one, not one opened from the column');
	pg_assert_contains('wanted.appendChild(column);', $js, 'the column moves into the window');
	pg_assert_contains('modal(open[i]) && !covered(open[i])) {', $js, 'not into a window its own card opened, where it is not docked and would cover it');
	pg_assert_contains('event.target.toggleAttribute("data-pg-assistant-own", pressedHere);', $js, 'known by where the press that opened it was');
	pg_assert_contains('home.insertBefore(column, ', $js, 'and back to its place');
	pg_assert_contains('document.addEventListener("shown.bs.dialog", place);', $js, 'placed once a window is shown');
	pg_assert_contains('document.addEventListener("hide.bs.dialog", function () {' . "\n" . '            window.setTimeout(place, 0);', $js, 'out as it starts closing');
	pg_assert_contains('document.addEventListener("close", function (event) {', $js, 'a window closed without Bootstrap');
}

function test_assistant_panel_window_keys_and_focus()
{
	$js = assistant_panel_window_test_js('pg_assistant_panel.js');

	pg_assert_contains('!isOpen() || (host() && (host().tagName === "DIALOG")) || !over()', $js, 'Escape inside a window closes the window, not the column');
	pg_assert_contains('back = (lastOutside && host().contains(lastOutside)) ? lastOutside : host();', $js, 'shutting the column gives the focus back inside the window');
	pg_assert_contains('if (!host() && isOpen() && phone && phone.matches && talk && !column.contains(document.activeElement)) {', $js, 'a phone column takes the focus its window\'s inert opener could not');
}

function test_assistant_panel_window_is_read()
{
	$js = assistant_panel_window_test_js('pg_assistant_watch.js');

	pg_assert_contains('return !column.contains(node) && shown(node);', $js, 'the window the column lives in is read');
	pg_assert_false(strpos($js, '!node.contains(column)') !== false, 'not left out for holding the column');
	pg_assert_contains('(node === column)', $js, 'the column itself is never read');
}

function test_assistant_panel_window_docked_css()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/@media \(min-width: 1200px\) \{\s*\.dialog\.pg-assistant-host:has\(> \.pg-assistant:not\(\[hidden\]\)\):not\(\.dialog-fullscreen\) \{\s*right: clamp\(18rem, 24vw, 22\.5rem\);/', $css), 'docked, the window keeps to the left of the open column');
}

/**
 * Every window that asks a question carries data-pg-question, the sign the
 * column's script reads (tests/assistant_column_place_test.php runs it).
 */
function test_assistant_panel_window_questions_carry_the_sign()
{
	$panel = assistant_panel_window_test_js('pg_assistant_panel.js');
	pg_assert_contains('node.hasAttribute("data-pg-question")', $panel, 'the column\'s script reads the sign');

	foreach (array('backend.src.js' => 'modalEl', 'workspace.js' => 'dialog', 'pg_ckeditor_picker.js' => 'parts.root') as $file => $node) {
		pg_assert_contains($node . ".setAttribute('data-pg-question', '')", assistant_panel_window_test_js($file), $file . ' marks its question');
	}

	$windows = array(
		'add_order.php' => array('pg_sale_clear'),
		'erp_receipt.php' => array('deposit_back_modal', 'cancel_receipt_modal'),
		'includes/api/app_mail_send_view.php' => array('api_mail_send_dialog'),
		'includes/fn/maintenance_scan_fix.php' => array('pg_mscan_confirm'),
		'includes/fn/order_payments_bulk.php' => array('order_payments_dialog'),
		'includes/fn/order_refund_processed.php' => array('order-refund-modal'),
		'includes/fn/order_send_again.php' => array('order-send-again-modal'),
		'includes/fn/page_bundles.php' => array('page_bundle_publish_dialog', 'page_bundle_take_back_dialog'),
		'includes/fn/payment_provider.php' => array('payment-refund-modal'),
		'includes/fn/subscription_renewal_settle.php' => array('settle_paid_dialog'),
		'includes/workspace/wtable_choices.php' => array('ws_wt_choices'),
		'translations.php' => array('pg_tr_clear_modal', 'pg_tr_review_all_modal', 'pg_tr_accept_modal', 'pg_tr_again_modal', 'pg_tr_clear_picked_modal'),
		'view_content_review.php' => array('\' . $id . \''),
		'view_folders.php' => array('folder_delete_modal', 'file_close_modal', 'file_rename_modal'),
		'view_order.php' => array('payment-refund-modal', 'order-cancel-modal'),
		'workspace_wtables.php' => array('ws_wt_bulk_delete')
	);

	foreach ($windows as $file => $ids) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($ids as $id) {
			pg_assert_same(1, preg_match('/<dialog [^>\n]*id="' . preg_quote($id, '/') . '"[^>\n]* data-pg-question/', $source), $file . ': ' . $id . ' asks a question');
		}
	}
}
