---
name: image-server-pair-kerning
description: How the server reads a font's pair kerning (GPOS pair adjustments, else the kern table) for the words it draws on a canvas: what is read, which letter moves, the measured fit, the bounds on a broken font file
module: image_font_pairs
---

## Where does the server get a pair's kerning?
- `pg_image_font_pair($path, $left, $right)` in `includes/fn/image_font_pairs.php` answers it as a share of the font size, 0 for a pair without one. Loaded where used, not by `functions.php`; it takes the file's bytes from `pg_image_draw_font_read()`, so a font is read from the disk once.
- Read are the pair adjustments (PairPos formats 1 and 2, also behind extension lookups) of the `kern` feature in the GPOS table; the old `kern` table only when the font has no such feature.
- By the browser's rules: the feature's lookups for the letters' script (Latin, Greek, Cyrillic, else the font's default); in a lookup the first subtable that holds the pair, the lookups added up; nothing between two scripts or beside a space, even when the font has such a pair.
- Only the first glyph's advance is read, as the editor's outline reader does (`fontKerning()` in `pg_image_editor_model.js`), not a glyph's placement.

## Which letter does a pair move?
- The second one: `pg_image_draw_text_layout()` puts a letter at the width up to and with it less its own, plus the spacing before it, as `textLetterX()` in the editor's model does. A line's width, so its centred or right-aligned place and a background's box, has the kerning too.
- An animation's tiles are laid out by the same function, a typed text included.

## How close is it? (PR #18902)
- The 14 words of the canvas-drawing-quality plan's `scene-plain.svg` in Inter, server against the editor in Chromium, between the middles of the ink: all within 0.55 px. Before, 12 were within a pixel, "Tarih yeni," at 52 px was 3.6 off and "Yedek parça" at 23 px 2.3.
- Turkish letters on two lines at 52 px, centred, right-aligned and with letter spacing: within 0.1 px, before up to 4.8.
- Every pair of 115 letters, digits and signs in ten Google faces (Inter, Roboto, Lato, Montserrat, Playfair Display, Lobster and others) agrees with Chromium once the fonts' glyph swaps are taken out; what those change stays different (`image-server-draw-fidelity.md`).
- Cost: 0.02 ms to open a face, about 0.01 ms for a pair not asked before; a pair is kept for the request.

## What if the font file is broken?
- Every offset and count is checked against the table's length, searches halve their range, and `pg_image_font_pair_limits()` bounds the table's bytes, its lookups and subtables and the subtables asked in all for a face.
- What cannot be read counts as no kerning: the text is drawn with single letters' widths, without an error or a note.

Related: docs/memory/platform/image-server-draw-fidelity.md, docs/memory/ui/image-editor-text-kerning-weights.md
