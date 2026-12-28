---
name: turning-object
description: The "Turning object" palette component (TH12): one picture with all views of a thing, turned by mouse, finger or keys; its file name rule, markup, script, picker kind, odd cases
module: turning_object
---

## What is it?
- Page Design Studio, Components tab › Content, after Video: one picture that holds a thing drawn from all sides (`lamp-turn36.webp`: 36 square views, six a row), one view shown at a time, turned by a drag or the arrow keys.
- Its Options section "Turning object": "Picture" with Select, "Alternative text", the switch "Turn once when it comes into view" (off).

## What does the file's name say?
- It ends in `-turn` and the number of views, 8 to 72, then `.webp`, `.png`, `.jpg` or `.jpeg`; Files' `[1]` before the type is allowed. Columns are the square root of the views rounded up, filled row by row (12: 4 × 3, 24: 5 × 5, 30: 6 × 5).
- The rule stands once, in `includes/fn/turning_object.php`: `pg_turning_object_file_name($stem, $views, $extension)` names a file (the drawing's switch calls it), `pg_turning_object_set($name)` reads one, `pg_turning_object_where()` is its files query. Twin in the editor: `_sdTurnSet()`.
- The module is not in the list of `functions.php`: its callers `require_once` it.

## What is written?
- `<div class="pg-turn mx-auto" data-pg-turn="36">` with one `<img loading="lazy" style="width: 600%; height: 600%">`: the first view stands without a script. `data-pg-turn-once` is the switch.
- The rule `pg-turn` joins User Styles on drop: square, at most 32rem wide (a view is at most 512 px), `left` and not `start`, so a right-to-left page shows the first view too.
- `_sdTurnWrite(box, src)` is the only writer: box, columns and rows follow the name together. Whatever swaps a picture in the editor goes through it (`_sdNodeImage()`, `_sdAiPicturePut()`).
- A content role is not offered the picture: the save keeps the stored box, whose columns belong to the old file.

## What does the script do?
- `assets/js/pg_turning_object.js`, added by `pg_turning_object_inject()` in `get_page_content.php` to a page with the marker, by its row of `_SD_PAGE_SCRIPTS` to the Preview, never to the canvas or an e-mail. Cost (measured 1 time, 2026-12-25, 24 on a page): one query however many, 200 bytes of HTML each, a script of 1.6 KB gzipped.
- It gives the box `role="slider"`, a tab stop, the picture's alt as its name, minimum, maximum, value and the angle ("70°") as its text. The role is not in the markup: without the script nothing could be moved.
- One box width is one turn. `touch-action: pan-y pinch-zoom` leaves a vertical swipe and two fingers to the page. Arrows go one view, Home and End to the ends; with Alt, Ctrl or Cmd the key stays the browser's.
- Drags and keys do not reach a carousel around the box. A box added later (a pop-up's content) is bound by a `MutationObserver`.
- "Turn once" runs 3 seconds, from the moment a third of the box is in view and the picture has arrived; never under reduced motion, never after the visitor turned it.

## What happens in the odd cases?
- A name that is no set: the picture is shown whole and does not turn; the panel says why.
- No picture: the page draws nothing (`:empty`), the canvas a dashed square with a hint.
- A deleted file: its alternative text, no slider, also when it failed before the deferred script ran (`img.complete` with no `naturalWidth`); a picture that arrives after all is a slider again.
- No `srcset` (`pg_img_responsive()` returns null for a set): a copy as wide as the box would hold every view in a sixth of it.
- Nothing can be dropped into the box (`canDrop()` Rule 8): a slider's children are not read.

## Which files does the picker show?
- Kind `turning_object` (`pg_picker_kinds()`, `pgEditorPicker.turning()`): sets only. An upload under another name is refused with the name it needs.

## How is it tried without a drawing?
- `php tests/fixtures/turning_object/draw.php <folder> [views] [side] [webp|png]` draws a box with numbered views.

Related: docs/memory/designer/page-scroll-components.md, docs/memory/designer/responsive-images.md, docs/memory/ui/picker-registry.md
