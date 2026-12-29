---
name: assistant-draw-picture-hunt
description: Bug hunt of the Studio Assistant's draw_picture (2026-12-19, #16937): blank pictures, the card's picture, a line's ends, an img's size; what read clean and was left
module: designer_ai_picture
---

## What was fixed?
- A document the canvas version refuses (a `data:…;base64,` address in a text) was saved as a blank pending PNG with no version: the browser never drew it and Place put a blank picture on the page. Now refused before saving; a pending picture whose version is not kept is deleted ("The picture could not be saved.").
- A place drawn twice in one request: the card showed the first picture while Apply placed the last (`pg_design_ai_picture_placed_srcs()`).
- The layer schema offered `shape: line` without `x1`, `y1`, `x2`, `y2`, which the layer writer needs: a model held to the schema could draw no line.
- An object sent for `node`, `file`, `background`, `alt` or `name` raised "Array to string conversion" (`pg_design_ai_picture_arg()`).
- An `<img width="800" height="400">` keeps its sizes in `_attrs`: the picture was drawn at 1200 × 600 (`pg_design_ai_picture_own()`).
- A call whose place an earlier call of the proposal removed drew and saved its PNG, then was refused: the file stayed unused. Now checked first (`pg_design_ai_picture_precheck()`, #16951).
- A proposal placing pictures in two places showed one card and a second pending picture was drawn by no browser. Now a card and a draw each (#16951).
- An outside address of the same name as a site's canvas file (`https://cdn…/hero.png`) got the picture card with Edit on the site's file (`pg_design_ai_picture_file_name()` reads this site's host only).
- A base file whose row stands in Files while its bytes are gone from the disk: `getimagesize('')` throws on PHP 8 and ended the request, or a whole assistant job. Now it is no picture (`pg_design_ai_picture_base()`), the tool refuses it in words and the job goes on.

## What read clean?
- Refusals: an unknown node, a non-picture node, a bound src, sides of 0, negative, over 4000, words or out-of-range floats, more than 12 layers, a background not #rrggbb, an unknown font, an empty or 2,000+ letter text. Right-to-left text and emoji are kept.
- The base file: the picker's own check (another person's or a private file is refused), an SVG or a non-picture (no `getimagesize()`).
- The file name: Turkish letters transliterated, other scripts become `file`, slashes `_`, an extension replaced by `.png`, 80 letters, a unique name for Draw again.
- Rights: the design's folder needs folder edit access; `ai_picture_take` asks edit access of the file's folder and claims the version by a conditional UPDATE.

## What was left?
- A text's `w` and `h` (in the schema) are ignored by the layer writer: a long text does not wrap at a width.
- A private Workspace file as the base keeps its gated address in the document of a picture in a public folder.
