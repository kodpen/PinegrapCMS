<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the reconciliation letter prints and how the screen shows
 * it: the request to compare points at the balance printed above it, the
 * signature lines of the reply box are not restyled as fill-in blanks, and
 * the preview keeps the printed width on a phone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_reconciliation_intro_points_at_the_balance_above()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');

	// The letter and the covering e-mail both print the balance before this
	// sentence, so "the balance below" sent the reader to the movement list.
	pg_assert_true(strpos($source, 'the balance below') === false, 'no sentence asks to compare a balance "below"');
	pg_assert_same(1, substr_count($source, "lang('Please compare this balance with your own records and let us know whether you agree.')"), 'the letter asks to compare this balance');
	pg_assert_contains("h(\$data['label']['intro'])", $source, 'and the e-mail in the same words');
}

function test_erp_reconciliation_signature_lines_are_not_fill_in_blanks()
{
	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/reconciliation_default.html');

	// .sign sits inside .reply: a ".reply .line" rule gave both signature
	// lines a second border and cut them to 150px.
	pg_assert_true(strpos($template, '.reply .line') === false, 'no reply-box rule reaches the signature lines');
	pg_assert_contains('.reply .blank {', $template, 'the balance blank has its own class');
	pg_assert_contains('{{label.our_balance}}: <span class="blank">', $template, 'the balance blank uses it');
	pg_assert_contains('<td><div class="line">{{label.name_date}}</div></td>', $template, 'the signature lines keep their class');
}

function test_erp_reconciliation_preview_keeps_the_printed_width()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_reconciliation.php');

	// On a phone the letter squeezed into the card and cut off its Balance
	// column; the preview now scrolls sideways at the printed width.
	pg_assert_contains('<div class="card-body p-0 overflow-x-auto">', $source, 'the preview scrolls sideways in its card');
	pg_assert_contains('style="min-width: 182mm; min-height: 1100px;"', $source, 'the preview is at least as wide as the printed text');
}
