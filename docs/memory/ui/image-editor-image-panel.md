---
name: image-editor-image-panel
description: The Artifact Canvas's Image panel is the picture pick of a frame and a start box, opened wherever the editor has a side panel and never a rail item; why no screen reached it
module: image_editor
---

## What is the Image panel for?
- Architect (2026-12-18, agent channel message 3598): it is the panel "Choose a picture" opens for a frame (`framePick()`, `pg_image_editor_frames.js`) and for a "Your picture" box of a start (`slotPick()`, `pg_image_editor_starts.js`), with its note saying what the next picture fills. It is not dead code and it does not return to the rail.
- The rail has no Image item: the owner took it off on 2026-11-04 and Import in the top bar adds a picture (`workflow/decisions-made-product-27.md`, `image-editor-import.md`).
- It opens wherever the editor draws a side panel, whatever the call's tool list holds. On the mini bar, which has no panel, a pick stays as it is.

## How does a pick reach it?
- `framePick()` and `slotPick()` set the tool to `M.pictureTool(this.tools)`: `image` unless the call draws the mini bar without naming it (then `sticker`). They open the phone's sheet and close the layers list, so a double press on a frame shows the panel too (#16383).
- The rail draws no item pressed while it is open; any tool but Image and Sticker ends the pick.

## Why did no screen reach it before #16383?
- The pick set `image` only when the call's list named it; no profile lists it since the item left the rail, and a caller's own list draws the mini bar. So it fell to the Sticker panel: the picture filled the frame, but the note ("Pick a picture to fill the frame.", `frameFor`) and "Choose an image from this computer" were never drawn. Found by #16335, which looked at the panel by setting the tool from the console.

Related: docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-starts.md, docs/memory/ui/image-editor-import.md, docs/memory/ui/image-editor-artboard.md, docs/memory/ui/image-editor-rail.md
