---
name: pdf-template-fonts
description: A document template's own font (@font-face) in a PDF: pg_pdf_options() makes dompdf's options for every PDF, fonts are kept under data/cache/dompdf, never in includes/; what may be emptied
module: pdf_options
---

## How does a new PDF get its options?
- `new \Dompdf\Dompdf(pg_pdf_options($html, $hold))` after `require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php')`. Keep `$hold` until `output()` has returned.
- `tests/pdf_options_test.php` fails when another file of Pinegrap's own makes a `Dompdf\Options`, or a `Dompdf` without this function.

## Where does dompdf keep the font a template brings?
- In `data/cache/dompdf/`, beside its measures and temporary files. A template brings a font with `@font-face`: a `data:` address or a font file inside the software folder, TrueType only.
- Until 2026.11.0 only `fontCache` and `tempDir` were set, so dompdf copied the font and wrote `installed-fonts.json` into its own `lib/fonts/` (#20338, #20339). Where `includes/` is not writable such a template gave no PDF at all (a fatal `fwrite()` error in php-font-lib).
- The bundled DejaVu fonts are read from `lib/fonts/`, never copied; only their measures (`DejaVuSans.ufm.json`) are kept, once.

## Which folder may be emptied?
- The whole of `data/cache/dompdf/`, at any time. The next PDF makes it again.
- dompdf takes a font its list names for present even when the file is gone. `pg_pdf_fonts_check()` takes such a font off the list before each PDF, so the next template that brings it adds it again. Half a list is written anew.
- A font file replaced under the same path keeps its old letters: dompdf names its copy by the address. Empty the folder.

## What of the files an older version left in includes/?
- They do no harm and are not deleted: the integrity check stays quiet, and a font listed there is still found by its name.

## What if the folder cannot be written?
- The PDF is made with DejaVu Sans: `pg_pdf_options()` refuses the template's fonts through dompdf's protocol rules. Asked with `pg_dir_writable()`, never `is_writable()` (platform/windows-folder-is-writable.md).

## What when two PDFs are made at once?
- Those whose HTML holds `@font-face` take turns with a lock on `fonts.lock` (at most 15 seconds, then without): dompdf writes the font files in place. The others wait for nobody.

## May a template use the name of a bundled font?
- Its own PDF is drawn with it, but the name is not kept on the list: every other document of the site would be drawn with that font too.
- dompdf remembers a name's file for as long as PHP runs (`FontMetrics::getFont()`): a test that draws twice uses a new family name each time.

Related: docs/memory/core/dompdf-embedding.md, docs/memory/core/pdf-right-to-left.md
