---
name: pdf-right-to-left
description: Arabic, Persian, Urdu, Kurdish, Pashto and Hebrew in PDFs drawn by dompdf: letters joined, lines in reading order after dompdf broke them, what the font lacks, which papers take it
---

## How are right-to-left letters drawn in a PDF?
- dompdf draws the characters in the order they are stored and joins no letters. `includes/fn/pdf_rtl.php` gives each line its joined forms and its seen order between dompdf's line breaking and its drawing; the embedded library is not changed.

Related: docs/memory/core/dompdf-embedding.md, docs/memory/erp/erp-invoice-document-pdf.md
