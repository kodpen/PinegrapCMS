<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * View Order's "Mark refund as processed" dialog
 * (pinegrap/includes/fn/order_refund_processed.php): what it says, which
 * button it has and whether it asks for a reference, for a refund made
 * another way and for store credit, and what the server does with a
 * reference that comes with store credit.
 *
 * Run: php tools/test.php order_refund_dialog
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');

// The dialog's HTML as a reader sees it: no hidden part, no script.
function order_refund_dialog_test_seen($html)
{
	$html = preg_replace('#<script>.*?</script>#s', '', $html);

	return preg_replace('#<(p|span|div) data-refund-as="[a-z]+" hidden>.*?</\1>#s', '', $html);
}

function test_order_refund_dialog_first_drawing_fits_the_choice()
{
	$records = h(lang('This only records that you processed the refund; it does not move any money.'));
	$gives = h(lang('The store credit is given now, and the customer can spend it at once. The customer is told by e-mail.'));
	$record_button = '>' . h(lang('Mark refund as processed')) . '</span>';
	$credit_button = '>' . h(lang('Refund as store credit')) . '</span>';

	$recorded = order_refund_dialog_test_seen(pg_order_refund_dialog_html('', '$20.00', '$22.42', true));
	$credit = order_refund_dialog_test_seen(pg_order_refund_dialog_html('', '$20.00', '$22.42', true, 'credit'));

	foreach (array($records, $record_button, 'name="refund_reference"', 'value="recorded" autocomplete="off" checked') as $part) {
		pg_assert_contains($part, $recorded, 'recorded');
		pg_assert_false(strpos($credit, $part) !== false, 'store credit');
	}

	foreach (array($gives, $credit_button, 'value="credit" autocomplete="off" checked') as $part) {
		pg_assert_contains($part, $credit, 'store credit');
		pg_assert_false(strpos($recorded, $part) !== false, 'recorded');
	}

	pg_assert_contains('$22.42', $recorded, 'the choice names what the account gets');
	pg_assert_contains('maxlength="255" disabled>', pg_order_refund_dialog_html('', '$20.00', '$22.42', true, 'credit'), 'a hidden reference is not sent');
}

function test_order_refund_dialog_names_the_mail_only_when_one_goes()
{
	$html = pg_order_refund_dialog_html('', '$20.00', '$22.42', false, 'credit');

	pg_assert_contains(h(lang('The store credit is given now, and the customer can spend it at once. No e-mail is sent to the customer.')), $html);
	pg_assert_false(strpos($html, h(lang('The store credit is given now, and the customer can spend it at once. The customer is told by e-mail.'))) !== false);
}

// A guest's order: the record alone, with nothing to switch.
function test_order_refund_dialog_without_store_credit()
{
	$html = pg_order_refund_dialog_html('', '$20.00', '', true, 'credit');

	foreach (array('refund_as', 'data-refund-as', '<script', ' hidden', ' disabled') as $part) {
		pg_assert_false(strpos($html, $part) !== false, $part);
	}

	pg_assert_contains(h(lang('This only records that you processed the refund; it does not move any money.')), $html);
	pg_assert_contains('name="refund_reference"', $html);
}

// The dialog's own script, on the parts the HTML holds.
function test_order_refund_dialog_follows_the_choice()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$html = pg_order_refund_dialog_html('', '$20.00', '$22.42', true);
	preg_match_all('#data-refund-as="([a-z]+)"( hidden)?>#', $html, $parts, PREG_SET_ORDER);
	pg_assert_same(5, count($parts), 'two sentences, two button texts and the reference');
	pg_assert_same(1, preg_match('#<script>(.*?)</script>#s', $html, $script));

	$file = tempnam(sys_get_temp_dir(), 'pgdlg');
	file_put_contents($file, 'var small = require(' . json_encode(__DIR__ . '/helpers/small_document.js') . ');
		var document = small.document, dialog = new small.El("dialog"), reference = new small.El("input");
		var parts = ' . json_encode(array_map(function ($part) { return array($part[1], !empty($part[2])); }, $parts)) . '.map(function (held) {
			var part = new small.El("p");
			part.setAttribute("data-refund-as", held[0]);
			part.hidden = held[1];
			return dialog.appendChild(part);
		});
		document.getElementById = function (id) { return {"order-refund-modal": dialog, "refund_reference": reference}[id]; };
		' . $script[1] . '
		function shown() { return parts.filter(function (part) { return !part.hidden; }).map(function (part) { return part.getAttribute("data-refund-as"); }).join() + "/" + reference.disabled; }
		var seen = [shown()];
		["credit", "recorded"].forEach(function (value) {
			dialog.dispatchEvent({type: "change", target: {name: "refund_as", value: value}});
			seen.push(shown());
		});
		dialog.dispatchEvent({type: "change", target: {name: "refund_reference", value: "EFT-1"}});
		seen.push(shown());
		console.log(JSON.stringify(seen));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$recorded = 'recorded,recorded,recorded/false';
	pg_assert_same(array($recorded, 'credit,credit/true', $recorded, $recorded), json_decode(implode("\n", $out), true), implode("\n", $out));
}

function test_order_refund_dialog_store_credit_refuses_a_reference()
{
	foreach (array('', '  ', null) as $none) {
		pg_assert_same('', pg_order_refund_credit_reference_refusal($none));
	}

	pg_assert_same(
		lang('A reference belongs to a refund made another way. Store credit has its card as the reference.'),
		pg_order_refund_credit_reference_refusal('EFT-1'));

	// Asked before anything is given.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$asked = strpos($source, "pg_order_refund_credit_reference_refusal(\$liveform->get_field_value('refund_reference'))");
	$given = strpos($source, 'pg_credit_refund_cancelled_order($order_id');

	pg_assert_true(($asked !== false) && ($given !== false) && ($asked < $given), 'before the card is written');
}
