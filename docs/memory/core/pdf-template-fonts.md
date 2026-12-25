---
name: pdf-template-fonts
description: A document template's own font (@font-face) in a PDF: pg_pdf_options() makes dompdf's options for every PDF, fonts are kept under data/cache/dompdf, never in includes/; what may be emptied
---

## Where does dompdf keep the font a template brings?
- Beside its other caches in `data/cache/dompdf/`, never in `includes/dompdf/`. A template brings a font with `@font-face`: a `data:` address or a font file inside the software folder, TrueType only.
- Until 2026.11.0 only `fontCache` and `tempDir` were set, so dompdf copied the font and wrote `installed-fonts.json` into its own `lib/fonts/`. Where `includes/` is not writable such a template gave no PDF at all (a fatal `fwrite()` error in php-font-lib).

Related: docs/memory/core/dompdf-embedding.md, docs/memory/core/pdf-right-to-left.md
