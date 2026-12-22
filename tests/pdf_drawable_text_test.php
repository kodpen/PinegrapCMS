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
}
