---
name: pdf-merge
description: The PDF merger behind Print Labels (pg_pdf_merge): how it reads objects, object streams and the page tree, what it copies onto each page, what it leaves out
module: pdf_merge
---

## Why its own reader?
- dompdf cannot import PDFs and the free FPDI parser cannot read compressed xref streams, so `includes/fn/pdf_merge.php` reads just what a merge needs.

## How does it read a document?
- It scans objects ("N G obj … endobj", stream data skipped by "endstream"); a later copy of a number wins. A packed copy counts at its object stream's place in the file, so an update packed after a plain copy wins (#13398).
- It unpacks FlateDecode object streams (none with DecodeParms) and drops xref streams. Stream data is cut by a direct `/Length`, else by one end-of-line only: compressed bytes may end in CR or LF, and trimming them all lost such a label (#4610).
- It walks the page tree from the last `/Root`, each document's pages in its tree's order (#7745). A `/Kids` reference is followed to its array; a node without `/Type` is a tree node when it has `/Kids`, else a page. Encrypted or page-less documents are skipped and reported by position.

## What does it write?
- Each document renumbered after the previous one, every page with the new tree as parent and the inherited Resources, MediaBox, CropBox and Rotate copied on, then a classic xref table.
- `pg_pdf_value()` reads only the dictionary's own keys (not one nested in a value or a string, nor a name value such as `/Type /Pages`). A nested value is read to its own closing bracket, skipping literal and hex strings, and is spliced onto the page literally (no regex replacement pattern, #13398).
- Checked by `tests/pdf_merge_test.php` (hand-written files, object stream, nested tree, dompdf render) and by `pdfinfo` and strict pypdf.

Related: docs/memory/commerce/shipment-label-bulk.md
