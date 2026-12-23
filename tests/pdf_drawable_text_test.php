<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of pg_pdf_drawable_text() (includes/fn/pdf_merge.php): an emoji in a
 * name leaves no empty boxes in a PDF, every letter around it stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

function test_pdf_drawable_text_drops_only_what_the_font_lacks()
{
	pg_assert_same('Ali&#039;s &quot;Çay &amp; Kahve&quot; Şişli 100% \\ ', pg_pdf_drawable_text('Ali&#039;s &quot;Çay &amp; Kahve&quot; Şişli 100% \\ 🎁'), 'an emoji goes, the name stays');
	pg_assert_same('a  b', pg_pdf_drawable_text("a \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} b"), 'a joined emoji goes whole');
	pg_assert_same('ab', pg_pdf_drawable_text("a\u{1F3F7}\u{FE0F}b"), 'its style sign goes with it');
	pg_assert_same("☕ ✓ € ₺ ğüşıöç Жук Ελλ", pg_pdf_drawable_text("☕ ✓ € ₺ ğüşıöç Жук Ελλ"), 'signs the font has stay');
	pg_assert_same("a\u{200D}b", pg_pdf_drawable_text("a\u{200D}b"), 'a joiner between letters stays');
	pg_assert_same("\xF0bad", pg_pdf_drawable_text("\xF0bad"), 'text that is not UTF-8 is left alone');
}

function test_pdf_drawable_text_on_the_documents()
{
	pg_assert_contains('<td>Şişli </td>', erp_invoice_pdf_prepare_html('<html><head></head><body><td>Şişli 🎁</td></body></html>'), 'accounting documents');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_design.php');

	pg_assert_contains('$dompdf->loadHtml(pg_pdf_drawable_text(ws_talk_document_pdf_html(', $source, 'a document written in a talk');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

	pg_assert_contains('$dompdf->loadHtml(pg_pdf_drawable_text($html), ', $source, 'the personal data export and the documents drawn through its writer');
}

function test_pdf_drawable_text_in_the_personal_data_pdf()
{
	// An emoji that reaches the writer changes the page's text; left out, the
	// file is as long as the one of the name without it.
	$page = '<html><head><meta charset="utf-8"></head><body><p>Ali%s</p></body></html>';
	$plain = pg_privacy_export_pdf(sprintf($page, ''));
	$emoji = pg_privacy_export_pdf(sprintf($page, "\u{1F381}"));

	pg_assert_same('%PDF-', substr((string) $emoji, 0, 5), 'a PDF is made');
	pg_assert_same(strlen((string) $plain), strlen((string) $emoji), 'the emoji draws nothing');
}

function test_pdf_drawable_text_in_a_drawn_shipping_label()
{
	// The label's picture is base64 in the page, so the writer's own pass
	// does not see its text.
	$label = '<svg width="100mm" height="50mm" viewBox="0 0 400 200"><text x="10" y="40">Ali%s</text></svg>';
	$plain = pg_shipment_label_svg_pdf(sprintf($label, ''));

	pg_assert_same('%PDF-', substr($plain, 0, 5), 'a PDF is made');
	pg_assert_same(strlen($plain), strlen(pg_shipment_label_svg_pdf(sprintf($label, "\u{1F381}"))), 'the emoji draws nothing');
}
