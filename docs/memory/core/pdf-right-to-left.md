---
name: pdf-right-to-left
description: Arabic, Persian, Urdu, Kurdish, Pashto and Hebrew in PDFs drawn by dompdf - letters joined, lines in reading order, figures that keep theirs, what the font lacks, which papers take it, copied text
module: pdf_rtl
---

## How are right-to-left letters drawn in a PDF?
- dompdf draws characters in the order they are stored and joins none: an Arabic name came out unjoined and backwards (#19848).
- `pg_pdf_rtl_prepare($dompdf, $html)` before `loadHtml()` steps in between dompdf's line breaking and its drawing, through its public `setFontMetrics()` and `setCallbacks()`; the embedded library is not changed. An update of dompdf that stops calling either fails `tests/pdf_rtl_test.php`.
- dompdf breaks the lines itself, `pg_pdf_rtl_metrics` measuring joined letters in the font and size used. So a column of unknown width needs no guess, and a word longer than its cell breaks by `overflow-wrap` as any other.
- On `begin_page_render` `pg_pdf_rtl_page()` gives each line its joined forms, then its seen order (UAX #9 with isolates and bracket pairs). A frame seen in two places is cut in two.
- A paper without such a letter is not touched: one test of the HTML (0.04 ms for 200 lines), the same bytes but for creation time and file id.

## Which papers take it?
- Every `new \Dompdf\Dompdf`; `tests/pdf_rtl_test.php` fails for a new one without it.
- `erp_invoice_pdf()`: invoice, sales quote, purchase order, delivery note, reconciliation letter, the customer's copies, mail attachments, API, template preview.
- `pg_privacy_export_pdf()`: personal data export, Privacy centre, accessibility report, note page of a label print. `ws_talk_document_pdf()`: a talk's document.
- A shipping label drawn as SVG: `pg_pdf_rtl_svg()`, each text one line.
- Not drawn by dompdf, so not touched: order summary, printed order, signature receipt, certificates, legal documents (browser print or HTML), and labels a carrier sends as PDF.
- A PDF kept at issue is not made again.

## Which direction does a line have?
- By its own first letter, else the document's `lang`/`dir`. The cell keeps its alignment: an Arabic name on an English invoice stays in its column.
- Parts set apart by a hard space beside a space or a middle dot (as the templates do) keep their own direction and follow each other in the document's (`pg_pdf_rtl_parts()`). `<bdi>` and an inline `dir` are kept apart too.
- A telephone number, a date with the year first, an amount with its sign and "3B" keep their order (`pg_pdf_rtl_figures()`), where a browser without direction marks turns them round.
- The paper's own layout (columns, alignment, borders, logo, page number) is mirrored: `pdf-right-to-left-layout.md`.

## What does the font lack?
- DejaVu Sans has no ہ ے ۔ ۀ (Urdu), not even plain: the nearest is drawn (ہ as ه, ے as ی, ۔ as a full stop; `pg_pdf_rtl_nearest()`), before it was a box. A font that holds them would end it; none is added (#19922).
- Joined forms of ټ ځ څ ډ ړ ږ ښ ګ ڼ (Pashto) and ڕ ڵ ێ (Sorani) have no code point, so dompdf cannot reach them: the letter stays plain and its neighbours do not reach out to it.
- The slanted faces hold no Arabic: the upright one is taken.
- Marks are moved over narrow and tall letters by a rule of width (`pg_pdf_rtl_mark_shift()`), not by the font's own tables: near a browser's, not equal.

## What is the known price?
- Text copied out of such a PDF, or searched in it, is in the seen order and in joined forms.

Related: docs/memory/core/pdf-right-to-left-layout.md, docs/memory/core/dompdf-embedding.md, docs/memory/erp/erp-invoice-document-pdf.md
