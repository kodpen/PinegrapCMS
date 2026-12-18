---
name: canvas-drop-layers
description: Plan (owner 2026-12-18): the Artifact Canvas takes a dropped or pasted picture, video or sound as a layer anywhere in its window, a site item by its address within the person's rights; steps CD1-CD3
priority: 6
---

## What is it for?
- Owner (2026-12-18, agent channel message 3414): `workflow/decisions-made-panel-22.md`.
- What exists (`ui/image-editor-import.md`, `ui/image-editor-paste.md`): a file dropped on the stage and a pasted file go through `importFile()`. Tried on a test site that day: a picture file dropped on the stage became a layer.
- What is missing, tried or read in code:
  - nothing shows that the window takes a drop;
  - `bindDrop()` listens on the stage alone: a file dropped on the rail, the panel or the top bar is not taken, and on a screen with no page-wide guard (the Workspace) the browser opens it in place of the page;
  - an item that comes as an address (dragged from another Pinegrap tab without `Files`, or pasted) is dropped in silence;
  - a dropped picture lands in the middle, never where it was dropped.

## What holds for every step?
- One way in: a file still goes through `importFile()`, so its kinds, checks, uploads and refusals stay. No schema, no new kind of layer.
- Rights: the drop and the paste exist only where the person may change the canvas (open, not saving, no box open, not the Languages view). A site item is read by the server with the gates of Import's own lists; a video or a sound needs Files as today (`clipNeedsFiles`, `soundNeedsFiles`).
- The server never fetches an address a person hands it: another site's address is refused with its cure in words.
- The sign, the landing place and the notices: `plans/canvas-drop-layers-screens.md`. The sign's board follows with the side panel's drawing once the owner has chosen; where they differ the drawing wins.
- Pure rules in `pg_image_editor_model.js` with tests, red first. Texts through the editor's strings, Turkish by `tools/tr_add.php` in the screens file's words.
- A step opens the canvas on a sandbox from the File Manager and from a Workspace channel, both themes, and fills its "Screen check": a real file dragged from the desktop, two files at once, a refused type, a drop on the panel.
- The side panel's redraw (a plan to come) edits the same stylesheet, `pg_image_editor.src.css`: one step of the two plans at a time.

## The steps (claim as `[plan:canvas-drop-layers] CD1 — …`)
A `free` line that names a condition is given out once it holds.

- CD1 (M) `free`: the whole window takes a file. The listeners move from the stage to the editor's window; every file drag over it has its default prevented, with `dropEffect` `none` while the canvas cannot take it, so the browser never opens the file. The sign shows; a picture lands under the pointer; a photo frame under it is filled as today (`frameDropAt()`). Pure: `M.dropTakes(types)`, `M.dropPlace()`; tests `tests/image_editor_drop_test.php`. Memory: `ui/image-editor-drop.md`.
- CD2 (M) `free` after CD1: a site item by its address, dropped or pasted: `M.dropAddress()`, the action `site_file`, the layer by its kind, the callback save, the outside address. In words: the screens file's "How is an address taken?". Tests: the three types, same site against another, a path with a query, the action's refusals.
- CD3 (S) after CD2: close-out. `ui/image-editor-drop.md` complete, `image-editor-import.md` and `image-editor-paste.md` corrected (a clipboard holding only a same-site file's address is now taken), the Select tool's hint, this plan's two files deleted. No `[NEW]` line.

Related: docs/memory/plans/canvas-drop-layers-screens.md, docs/memory/workflow/decisions-made-panel-22.md, docs/memory/ui/image-editor-import.md, docs/memory/ui/image-editor-paste.md
