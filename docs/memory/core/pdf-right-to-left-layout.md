---
name: pdf-right-to-left-layout
description: A PDF written in Arabic, Hebrew, Persian or Urdu is laid out from right to left - where it is mirrored, what is not turned round, which papers take it and which keep their places
module: pdf_rtl
---

## Where is a paper mirrored?
- In the drawing layer all papers share, never in a template: dompdf lays the page out from left to right as ever, and `pg_pdf_rtl_canvas` (`includes/pdf_rtl_canvas.php`, a subclass of dompdf's CPDF taken through its `pdfBackend` option) puts everything at the same distance from the other edge.
- So columns, alignment, borders, paddings, the logo's corner and the foot follow without a word in the template. A template writes `left` and `right` as for a left-to-right paper.
- A text and a picture are drawn as they are (QR code, bar code, logo, figure). `pg_pdf_rtl_line_turn()` turns a line's pieces round first, so the canvas shows them in reading order.
- `<pre>` and a block with `dir="ltr"` keep the left side. "1." of a list is drawn ".1", as a browser does.

## What asks for it?
- `pg_pdf_rtl_mirror_attr($language)` in the `<html>` tag: `data-pg-mirror="1"` for a right-to-left language, nothing for any other, so their HTML and PDF stay byte for byte the same (`tests/pdf_rtl_test.php`).
- The language is the paper's own (`lang(array('info' => ''))` where the paper is built: the order's or the account's), not the panel's or the site's.
- A paper without a single right-to-left letter is not touched, whatever its language.
- Before (until #20200) such a paper had joined letters in reading order, but its columns ran from left to right.

## Which papers are mirrored?
- ERP: invoice, return, proforma, sales quote, purchase order, delivery note, reconciliation letter (the account's statement), with their mail attachments, API and customer's copies: `erp_template_render()` marks a built-in template (`erp_template_is_built_in()`).
- Personal data summary, Privacy centre inventory, accessibility report, note page of a bulk label print.
- A talk's document: it names no language, so most of its letters decide (`pg_pdf_rtl_written()`).

## Which keep their places?
- An ERP template the shop saved itself, even one changed by a word: its author gave the places. `data-pg-mirror="1"` written in its `<html>` mirrors it.
- A carrier's shipping label (SVG drawn into a PDF, or the carrier's own PDF/ZPL).
- A PDF kept at issue is not made again.

## Which papers do not pass here?
- Browser prints. The customer's order summary, the volunteer certificate and the legal documents have `<html dir="rtl">` and are laid out by the browser. The signature receipt, the queue poster and the volunteer poster print `lang` without `dir`: from left to right. Event tickets are a page of the site; printed order, packing slip and pick list are panel pages.
- Cheques are records only: no cheque is printed.

## What is known to be left?
- A background picture that dompdf resizes itself, and an inline background over several pieces of mixed text, are not turned with the rest; no built-in paper has either.

Related: docs/memory/core/pdf-right-to-left.md, docs/memory/erp/erp-document-templates-settings.md, docs/memory/core/dompdf-embedding.md
