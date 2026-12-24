---
name: pdf-letters-not-drawn
description: Chinese, Japanese, Korean and Thai letters are empty boxes in an ERP PDF: the shop is told before it sends or downloads one, by part, with the browser's Print beside it; no font is shipped
---

## Why are Chinese, Japanese, Korean and Thai letters empty boxes in a PDF?
- The PDF is drawn by dompdf with DejaVu Sans, which does not hold them (#19243). Greek, Cyrillic, Polish, Vietnamese, Arabic and Hebrew letters are drawn.
- Architect (2026-12-24): no font is shipped, as it would add megabytes to every installation. The shop is told before the PDF is sent or downloaded, and is pointed to the browser's own print, which uses the computer's fonts.

Related: docs/memory/core/pdf-right-to-left.md, docs/memory/core/dompdf-embedding.md, docs/memory/erp/erp-invoice-document-pdf.md
