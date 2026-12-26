---
name: dompdf-embedding
description: How dompdf and its chain are embedded in includes/dompdf/: versions, custom autoloader, runtime write location, HTML/charset handling for PDFs.
---

## What is embedded and in what versions?
- `includes/dompdf/`: dompdf 3.1.6 and its chain: php-font-lib 1.0.2, php-svg-lib 1.0.2, html5-php 2.10.1 (pinned, see PHP base rule), PHP-CSS-Parser 8.9.0.
- Layout follows dompdf's release archive, under `vendor/`. The loader is Pinegrap-written `includes/dompdf/autoload.inc.php` (PSR-4 map, `PG_API_ENTRY` gate, no Composer).
- `tools/lint.php` skips the folder. Size ~11 MB, of which 7.6 MB is DejaVu fonts.

## Is it clean on PHP 8.5?
- Yes, unpatched (checked 2026-11-14, #9470). 3.1.6 is the newest release; every `imagedestroy()`, `xml_parser_free()` and `curl_close()` in dompdf, php-svg-lib and Cpdf sits behind `PHP_MAJOR_VERSION < 8`.
- `$http_response_header` is written before it is read in each method (`Helpers::getFileContent()` sets it to `null` first; the callers take it from that method's return), which PHP 8.5 accepts.
- `tests/bundled_library_php85_test.php` checks the guards, canonical casts and that write-first order; an update that breaks one fails it.

## Where may it write at runtime?
- Everything it writes (`fontDir`, `fontCache`, `tempDir`) goes under `data/cache/dompdf/`, never into `includes/`. `pg_pdf_options()` sets all three and is the only place that makes a `Dompdf\Options`: `pdf-template-fonts.md`.
- Why: `includes/` may be closed to PHP, and an update replaces it. The hourly integrity check does not report such a file: it compares only the files its reference names, and an extra file is not one of them (tried 2026-12-25).

## Why does erp_invoice_pdf() strip comments and put a meta first?
- dompdf re-parses HTML with libxml and reads any text before the charset meta as Latin-1.
- So `erp_invoice_pdf()` strips HTML comments and puts `<meta charset="utf-8">` at the very start.

## What happens to an emoji in a PDF?
- dompdf's writer draws no character above U+FFFF: one emoji came out as two empty boxes. `pg_pdf_drawable_text()` (`includes/fn/pdf_merge.php`) leaves it out before `loadHtml()`. A new `new \Dompdf\Dompdf` passes its HTML through it too.
- It is in every accounting PDF (`erp_invoice_pdf_prepare_html()`) and a talk's document (#17932), and in what `pg_privacy_export_pdf()` draws: the personal data export (#17978), the Privacy centre's PDF, the accessibility report, the note page of a label print.
- A shipping label drawn as SVG goes in as base64, which the HTML pass cannot see: `pg_shipment_label_svg_pdf()` cleans the SVG itself.
- A document kept at issue is not made again: it keeps its boxes.

## What happens to a currency sign the font lacks?
- DejaVu Sans has no Saudi riyal sign (U+20C1), manat, lari or som: each amount of an invoice began with an empty box. `pg_pdf_currency_signs()` (`includes/fn/pdf_merge.php`) writes the currency's code there (`SAR 129.00`), in every ERP paper (#20072). A paper issued before keeps its stored copy.

## What about Arabic and Hebrew letters?
- A new `new \Dompdf\Dompdf` calls `pg_pdf_rtl_prepare($dompdf, $html)` before `loadHtml()`: `pdf-right-to-left.md`.

## What about a long table?
- `pg_pdf_long_table_prepare($dompdf)` keeps dompdf from measuring all its rows again at each page: `pdf-long-table-speed.md`.

Related: docs/memory/core/pdf-right-to-left.md, docs/memory/core/file-header-and-embedded-libraries.md
