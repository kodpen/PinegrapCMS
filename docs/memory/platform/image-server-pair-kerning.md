---
name: image-server-pair-kerning
description: How the server reads a font's pair kerning (GPOS pair adjustments, else the kern table) for the words it draws on a canvas: what is read, which letter moves, the bounds on a broken font file
module: image_draw
---

## Where does the server get a pair's kerning?
- `pg_image_font_pair($path, $left, $right)` in `includes/fn/image_font_pairs.php` answers it in font units per em, 0 for a pair without one. Loaded where used, not by `functions.php`.
- Read are the pair adjustments (PairPos formats 1 and 2, also behind extension lookups) of the `kern` feature in the font's GPOS table; the old `kern` table only when the font has no such feature.
- Only a pair's advance is read, as the editor's outline reader does (`fontKerning()` in `pg_image_editor_model.js`), not a glyph's placement.

## Which letter does a pair move?
- The second one: `pg_image_draw_text_layout()` puts a letter at the width up to and with it less its own, plus the spacing before it, as `textLetterX()` in the editor's model does. A line's width, so its centred or right-aligned place, has the kerning too.

## What if the font file is broken?
- Every offset and count is checked against the table's length, and the work of a face is limited. What cannot be read counts as no kerning: the text is drawn with single letters' widths, without an error or a note.

Related: docs/memory/platform/image-server-draw-fidelity.md, docs/memory/ui/image-editor-text-kerning-weights.md
