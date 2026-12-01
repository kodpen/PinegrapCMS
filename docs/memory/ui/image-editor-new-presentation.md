---
name: image-editor-new-presentation
description: The "Presentation (16:9)" size and the "New presentation" doors (CP2): the open option presentation, the dialog's title, size and name, the strip open
module: image_editor
---

## Where are the doors?
- File Manager (`view_folders.php`): the New menu's "New presentation" right after "New image", and the right-click New submenu's after its New image. Shown, hidden and greyed as New image (`actions.image`); both call `createBlankImage(true)`.
- A channel's composer, Insert menu (`workspace.js`): "New presentation" right after "New canvas", offered where that is (`window.pgImageEditor`); it calls `newCanvas(true)`. A note's toolbar has no presentation door.
- Icon `bi-file-earmark-slides` on both, as New spreadsheet and New document have theirs. Labels: "New presentation" (Yeni sunum), "Untitled presentation" (Adsız sunum), "Presentation (16:9)" (Sunum (16:9)).

## What does a door open?
- The File Manager's door first asks the name in the New menu's name window (`askNewFileName('presentation', …)`, `explorer-new-file-name.md`), no second window: title "New Presentation", slides glyph, the field labelled "Presentation name" with ".png" beside it, opened on "Untitled presentation".
- Owner (2026-12-01): "the name is asked" covers every "New …" door of the File Manager, New presentation too; the typed name is the title, never a second field; decided in channel message 175.
- The typed name is the presentation's title (`pg_explorer_new_presentation_title()`): trimmed, a typed ".png" dropped; confirmed empty it stays "Untitled presentation"; Cancel makes nothing. A taken name is not refused: the canvas save derives the file name from the title and numbers it; only a blocked upload name is refused.
- Then the canvas its neighbour opens, with `blank` at 1920 x 1080 and one more open option, `presentation: true` (documented in `pg_image_editor.js`'s head), `fileName` and `save.name` the title. The channel asks no name and passes no `fileName`, so the editor names it "Untitled presentation".
- `M.blankStart(presentation, w, h)` (model, ARTBOARD section) says how a blank canvas starts: title key, name key, chosen preset, strip open. A presentation: "New presentation", "Untitled presentation", preset `presentation`, strip open; else "New image", "New image", the preset of the opened size, folded by the scene count.
- The New image dialog (`openNewImage()`) reads it for its title and chosen size; the head's name and the PNG download use `blankName()`; a save with no name sends "Untitled presentation".
- The scene strip starts unfolded over the kept fold (`sceneFoldOpen`, `image-editor-scene-strip.md`) until the person folds it in that editor.
- "Open a design file" from the dialog: the pages window starts with "As scenes of one canvas" ticked (`designChoose()`).
- "Start from a design" is not drawn: its designs are post, story and banner sizes.

## What does it never do?
- Write "presentation" into the saved file: it is a canvas like any other, and a canvas opened later from Files opens as one.
- The agents' size list (`ws_canvas_board_presets()`) has no `presentation`; agents name 1920 x 1080 by width and height or the guide's `slide`.

## Where is the size?
- `M.BOARD_PRESETS` starts with `['presentation', 1920, 1080]`, so it is first in the dialog, the Canvas tool's chips and "Resize to other sizes"; `RESIZE_MAX` is every preset and a custom one (7).

## Where is it tested?
- `tests/explorer_new_file_name_test.php`: the title, the window's presentation kind, no taken-name refusal.
- `tests/image_editor_presentation_doors_test.php`: `M.blankStart()`, the editor parts reading the option, both doors and their order, the labels. `tests/image_editor_artboard_test.php`: the preset list and `boardPreset(1920, 1080)`. `tests/image_editor_resize_test.php`: seven sizes.

Related: docs/memory/ui/explorer-new-file-name.md, docs/memory/plans/canvas-presentations-steps.md, docs/memory/ui/image-editor-artboard.md, docs/memory/ui/image-editor-scene-strip.md, docs/memory/ui/image-editor-design-chooser.md
