<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The question before a cancellation closes with a button that is not read
 * as its yes: the wording pgConfirm() uses for it, and every button of the
 * panel and dialog of the Workspace whose act is a cancellation.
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
require_once(__DIR__ . '/helpers/language_map.php');

function _cancel_question_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The key pgConfirm() closes a cancellation's question with.
function _cancel_question_key()
{
	$found = preg_match("/opts\.cancels === true \? lang\('([^']+)'\)/", _cancel_question_source('assets/js/backend.src.js'), $match);
	pg_assert_same(1, $found, 'pgConfirm() has a wording for a cancellation');

	return $found ? $match[1] : 'Cancel';
}

// Turkish "İptal", "iptal", "İPTAL" at the start of a word.
function _cancel_question_reads_as_cancel($text)
{
	return preg_match('/(^|\s)(İ|i|I|ı)ptal/iu', $text) === 1;
}

function test_cancel_question_closing_word_is_not_the_yes()
{
	$key = _cancel_question_key();
	$turkish = pg_test_language_map('tr');

	pg_assert_true(_cancel_question_reads_as_cancel($turkish['Cancel']), 'the reader knows the word it looks for');
	pg_assert_true(isset($turkish[$key]), $key . ' has Turkish');
	pg_assert_false(_cancel_question_reads_as_cancel($turkish[$key]), $turkish[$key]);
	pg_assert_false(_cancel_question_reads_as_cancel($turkish['Keep running']), 'a flow run');

	foreach (array('de', 'es', 'fr') as $code) {
		$map = pg_test_language_map($code);
		pg_assert_true(isset($map[$key]) && ($map[$key] !== $map['Cancel']), $code . ' says it apart from Cancel');
	}

	// The panel's scripts read only the keys the header hands them.
	pg_assert_contains("'" . $key . "' => lang('" . $key . "')", _cancel_question_source('includes/fn/output.php'));
}

// Both ways a control's question is asked hand the mark on.
function test_cancel_question_mark_reaches_the_dialog()
{
	$js = _cancel_question_source('assets/js/backend.src.js');

	pg_assert_contains("cancels: el.hasAttribute('data-confirm-cancels')", $js, 'pgConfirmClick()');
	pg_assert_contains("cancels: el.is('[data-confirm-cancels]')", $js, 'a bulk action');
}

function test_cancel_question_buttons_carry_the_mark()
{
	foreach (array(
		'edit_erp_invoice.php'   => 'name="submit_cancel"',
		'edit_erp_waybill.php'   => 'name="erp_action" value="cancel" class',
		'edit_erp_expense.php'   => 'h($cancel_confirm)',
		'edit_sms_campaign.php'  => 'name="submit_cancel"',
		'view_cart_quotes.php'   => 'name="cancel"',
		'view_order.php'         => 'value="cancel-',
		'view_orders.php'        => 'value="Cancel Selected"',
	) as $file => $button) {
		$found = preg_match('/<button(?:(?!<button|<\/button>).)*' . preg_quote($button, '/') . '(?:(?!<\/button>).)*/s', _cancel_question_source($file), $match);
		pg_assert_same(1, $found, $file . ' has the button');
		pg_assert_contains('data-confirm-cancels', $found ? $match[0] : '', $file);
	}

	// Buttons drawn by one helper for several acts: the cancelling one alone.
	foreach (array(
		'edit_erp_quote.php'          => "(\$action === 'cancelled') ? ' data-confirm-cancels'",
		'edit_erp_purchase_order.php' => "(\$action === 'cancelled') ? ' data-confirm-cancels'",
		'erp_stock_count.php'         => "(\$action === 'cancel') ? ' data-confirm-cancels'",
		'view_subscriptions.php'      => "(\$action === 'cancel') ? ' data-confirm-cancels'",
		'includes/erp/order_flow.php' => "(strtok(\$action, ':') === 'invoice_cancel') ? ' data-confirm-cancels'",
	) as $file => $mark) {
		pg_assert_contains($mark, _cancel_question_source($file), $file);
	}
}

// A control whose own Turkish words say "iptal" and that asks first is
// marked, so a new screen's button is found here.
function test_cancel_question_no_button_is_left_unmarked()
{
	$turkish = pg_test_language_map('tr');
	$left = array();
	$seen = 0;

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{templates,panel,erp}/*.php', GLOB_BRACE)) as $path) {
		$source = (string) pg_test_read_source($path);

		if (strpos($source, 'data-confirm-content') === false) {
			continue;
		}

		preg_match_all('/<(button|a)\b(?:(?!<\/?(?:button|a)\b).)*data-confirm-content(?:(?!<\/?(?:button|a)\b).)*/s', $source, $controls);

		foreach ($controls[0] as $control) {
			// The question itself may speak of a cancellation; the label counts,
			// which is short and stands after the icon. A plain Cancel is a
			// screen's way out that asks about its unsaved changes.
			$label = (string) substr($control, (int) strrpos($control, '</i>'));
			preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*)'\)/", $label, $keys);

			foreach ($keys[1] as $key) {
				$key = stripslashes($key);

				if (($key !== 'Cancel') && (strlen($key) < 60) && _cancel_question_reads_as_cancel($turkish[$key] ?? $key)) {
					$seen++;

					if (strpos($control, 'data-confirm-cancels') === false) {
						$left[] = basename($path) . ': ' . $key;
					}
				}
			}
		}
	}

	pg_assert_true($seen >= 5, 'the sweep reads the buttons: ' . $seen);
	pg_assert_same(array(), array_values(array_unique($left)));
}

// The Workspace's own question, ask(), takes its closing words as an option.
function test_cancel_question_in_the_workspace()
{
	$js = _cancel_question_source('assets/js/workspace.js');

	pg_assert_contains("ask(t('fl_run_cancel_ask'), t('fl_run_cancel'), true, null, { cancel: t('fl_run_keep') })", $js);
	pg_assert_contains("ask(t('sa_cancel_confirm'), t('sa_cancel'), true, null, { cancel: t('sa_cancel_no') })", $js);
	pg_assert_contains("lang('" . _cancel_question_key() . "')", _cancel_question_source('includes/workspace/scheduled.php'));
	pg_assert_contains("cancel.textContent = (options && options.cancel) || t('cancel');", $js);
}
