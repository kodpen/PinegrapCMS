---
name: pdf-letters-not-drawn
description: Chinese, Japanese, Korean and Thai letters are empty boxes in an ERP PDF: the shop is told before it sends or downloads one, by part, with the browser's Print beside it; no font is shipped
module: pdf_letters
---

## Why are Chinese, Japanese, Korean and Thai letters empty boxes in a PDF?
- The PDF is drawn by dompdf with DejaVu Sans, which does not hold them (#19243). Greek, Cyrillic, Polish, Vietnamese, Arabic and Hebrew letters are drawn.
- Architect (2026-12-24): no font is shipped, as it would add megabytes to every installation. The shop is told before the PDF is sent or downloaded, and is pointed to the browser's own print, which uses the computer's fonts.

## Which function says what a PDF cannot draw?
- `pg_pdf_missing_letters($text)` (`includes/fn/pdf_letters.php`, PR #20290) asks the font's own list, never a list of languages. A text inside `pg_pdf_letters_common()`'s ranges never opens that list: under 1 ms for a document of 1,000 lines.
- Not reported: emoji (`pg_pdf_drawable_text()` takes them out), marks, joiners, right-to-left letters drawn by their nearest, currency signs written as their code. A letter above U+FFFF (rare Han) is reported: the PDF writer drops it whatever the font.
- `erp_pdf_letters($html, $data)` names the parts of a rendered document; `erp_pdf_letters_of($type, $id)` does it for a stored one. A template's own `@font-face` (a file inside the software directory or a `data:` address) counts as a font.

## Where is it said?
- Before: the screens of the invoice, quote, purchase order, delivery note and reconciliation letter and the two drawers (`erp_pdf_letters_notice()`), and under the attachment in their send forms (`erp_pdf_letters_send_note()`; not where the provider's official PDF is attached). The Print button opens `get_erp_*_pdf.php?…&html=1&print=1`.
- By itself: one Site Log line when the copy is kept at issue (`erp_pdf_letters_log()`), which an automatic e-mail carries too; the API's `/document` and `/email` calls say it in `warnings`. The log line leaves the letters out.
- A new screen, route or job that hands out an ERP PDF calls the same helper.

## Why does a document not warn about the company's own name?
- Nobody can act on it there and it would stand on every document. It is said once, in ERP Settings (Document Templates) and in the Accounting settings (`erp_pdf_letters_settings_notice()`): the company's details, the captions in the site's language, a template's words. A document names the company's details only beside another part.

## What does the customer see in My Account?
- The PDF as it is, with no words meant for the shop. A signed-in customer's own order prints from the browser on `order_invoice_print.php`.

Related: docs/memory/core/pdf-right-to-left.md, docs/memory/core/dompdf-embedding.md, docs/memory/erp/erp-invoice-document-pdf.md
