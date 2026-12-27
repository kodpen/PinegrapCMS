---
name: prototype-picture-key
description: The key of a Prototype view page picture (_sdProtoPicInput(), _sdProtoPicLook()): the page's markup and its look, so a palette, look, font or stylesheet change draws it again
module: designer
---

## When is a kept page picture drawn again?
- When what it was drawn from changed: the page's markup, its widget request, light/dark, the theme file's address, and the name `_sdProtoPicLook()` gives the look the page wears.
- That name is a short hash (`PGProtoHotspots.picHash()`) of the worn look, the look's and palette's stylesheets (`_sdThemeHeadHtml()`), the Google fonts and the stylesheet rows the page loads. Scripts are not in it: a picture runs none.
- The rows are parsed and hashed once for all pages that load the same ones, and again only when the look, the palette, the rows' field or the fonts' field changed (`_sdProto.pics.look`).
- Before #22052 the key held none of these: after another palette, look or stylesheet 0 of 20 pictures were drawn again until the Studio was loaded again (issue #22055).

## Whose stylesheet rows does a picture load?
- Its own page's: `_sdPreviewDocHtml()` takes the page as its fourth argument. Before, every picture loaded the rows of the page on the canvas, so a row limited to one page was missing on that page's picture, or was on every picture while that page was on the canvas (read in the code). A shared part's picture takes the page it is edited on.
- So a change in a row limited to one page draws that page's picture alone, and opening another page on the canvas draws none.

## What did it cost?
- 20 pages, sandbox, headless, 8 openings each with nothing changed, old / new: all pictures loaded in 569-663 / 572-669 ms; with a stylesheet of 230 KB in the design 778-920 / 734-876 ms. One palette change draws 20 of 20 (2026-12-27).

## Do the pictures follow a change made while the view is open?
- Yes: a palette, a look, "Undo" in the Theme drawer or light/dark draws the pictures of the open view again, once after the last of several quick changes; the old picture stays until the new one has loaded.

Related: docs/memory/designer/prototype-page-picture.md, docs/memory/designer/designer-preview-theme-file.md
