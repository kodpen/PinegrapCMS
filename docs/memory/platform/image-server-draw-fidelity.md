---
name: image-server-draw-fidelity
description: How the server's canvas drawing matches the editor's Chromium renderer: ImageMagick rounding and antialiasing traps, text placed letter by letter, the measured difference per document kind
module: image_draw
---

## How was it compared?
- Each document kind was drawn by the editor's painter in Chromium and by `pg_image_draw_document()`, and compared per pixel (mean difference on 0 to 255, premultiplied by opacity). ImageMagick 6.9.12 Q16; svg layers through `rsvg-convert` 2.58 standing in for librsvg, as this host's ImageMagick has no RSVG (CV6).
- Shapes 0.74, text 2.26 (letters within half a pixel), icons 0.28, pictures 0.25, a chart as one svg layer 0.17, the chart taken apart 0.26; the probe's own fixtures 0.06 to 2.6.
- Not compared: svg layers through Imagick's own RSVG reader (no such build here).

## Which ImageMagick traps does it work around?
- Text: ImageMagick rounds advances and glyph origins to whole pixels. The renderer reads the font's own tables (`pg_image_draw_font_read()`: hhea or OS/2 typo metrics, cmap format 4, hmtx), lays the text out as `M.textLayout()` does and annotates letter by letter on a tile drawn 2 to 4 times larger, then scales it down.
- The character map (format 4) is read by the OpenType rules: a glyph taken from the glyph array gets its segment's delta too, a 0 there is no glyph (PR #12518; before it a font built that way got wrong widths).
- A text's weight must be a number from 100 to 900, else the text waits for a browser: the editor's font string reads "700" as bold, the server drew it at 400 (PR #12518).
- A blank text (spaces, empty lines) with a background is drawn as its box, as the editor draws it; without a background it is left out (PR #12518).
- Chromium's line box uses the font's ascent and descent rounded to whole pixels; widths are the sum of the letters' advances and of their pairs' kerning (`image-server-pair-kerning.md`).
- A text whose stored width is not the font's own (an agent's estimate, half its size a letter) keeps its aligned side: `pg_image_draw_plan()` moves the box as `M.textFit()` does, and an animation's tile follows it (PR #18798; before it a centred or right-aligned word stood up to 8 px off).
- Outlines: ImageMagick places polygons by pixel middles. Half a pixel is taken off, fills are inset a quarter pixel and a stroke is drawn `max(s - 0.5, 0.75 s)` wide, which matches the canvas's coverage.
- Dashes follow the editor's own path order (`pg_image_draw_shape_points()`: a rectangle from its top edge clockwise, an ellipse from its left end down); a dotted line is drawn as circles, as near-zero dashes lose their caps on curves.
- Pictures: an upright picture (a multiple of 90 degrees) gets hard edges, as Chromium does not smooth the edges of an axis-aligned image; a turned one is smoothed.
- `type:hinting` has no effect; annotate text is literal (no `%` or `@file` escapes).

## What may still differ?
- A font in `data/fonts` that is not the face Google serves today (the bundled Roboto may be an older cut).
- Ligatures and glyphs a font swaps by their neighbours: the server draws each letter's own glyph. In Inter a colon, hyphen or bracket beside a capital has a raised form in the browser, in Roboto and Lato "fl" is one glyph, Lobster joins its letters so (`image-server-pair-kerning.md`).
- The letters of a chart or table layer: they are placed by their own widths alone (`pg_image_draw_data_item()`).
- A turned text half way through "type": the server turns it around the letters typed so far. "Yedek parça" at 23 px, 3 degrees, stood 2.3 px off; at rest it is right.
- The half-pixel placement of very small text.
- An svg layer that `use`s another layer's element is not drawn by either renderer.
