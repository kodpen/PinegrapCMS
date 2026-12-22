---
name: image-editor-layouts
description: Artifact Canvas layout grids (ML13): the Layouts chip, the grids file, a laid group of photo frames, its layout field, Gap, Corners, Margin, Change layout, resize
module: image_editor
---

## What does a person see?
- Elements' last chip "Layouts" (after "Picture frames" and "Devices"): twelve tiles, three a row, each drawing its grid ("Bento grid n" six times, then "Collage n").
- A press lays a group of empty photo frames (`image-editor-frames.md`) over the canvas (`viewRect()`) inside a margin, the group picked; one undo step.
- A picked laid group's part "Layout" (Select's and the Sticker panel): Gap, Corners, Margin slider rows (one undo step a drag), a "Change layout" row button opening the tiles.
- A corner of the group's box lays the frames again in the new box, its proportions free, the gap and corners unscaled; other groups still scale (`image-editor-groups-look.md`).
- Ungroup leaves plain frames: their rounded shapes and pictures stay, the layout goes.

## Where are the grids kept?
- `assets/canvas/layouts.json`: `{ layouts: [{ id, kind, cells }] }`, `kind` bento or collage, `cells` 2 to 9 of `[x, y, w, h]` as fractions of a box. Read when the chip is first picked (config `layouts`, `pg_image_editor_layouts_url()`); "The layouts could not be loaded." when unreadable.
- `M.layoutGrids(data)` keeps a grid with an id `[a-z0-9-]` once, a known kind, every cell 0-1, at least 0.05 wide and high, inside the box; 24 at most. Every shipped grid tiles its box (tested).

## What does a laid frame keep?
- An ordinary frame layer in the group (`grp`), its shape `cell`, its path a rounded rectangle in its own box (`vw`, `vh` = `w`, `h`), plus `layout: { g, id, cell, gap, radius, margin }`: `g` its group, `id` the grid, `cell` its own fractions. Gap, radius (Corners) and margin are thousandths of the canvas's shorter side: 0-100, 0-200, 0-200; a new grid starts at 16, 24, 40.
- The cells live on the frames, so a saved canvas needs no grids file. No schema.
- `M.groupTidy()` drops `layout` once its group is gone; `M.groupCopy()` renames `g`, a frame copied out of it is plain.

## How is a group laid again?
- `M.layoutCells(box, layout)`: the margin off each side, the gap between neighbouring cells (none on the margin's edge), each `{ x, y, w, h, r }`, `r` held to half the cell's shorter side.
- `M.layoutInner()` finds the margin's inside from the frames' boxes and their cells, so a moved group, or one with a frame deleted, is laid where it is. `M.layoutLay(layers, gid, patch, side, inner)` lays each frame on its cell: a slider keeps the outer box (a margin grows inward), a resize passes the new inner box. Pictures keep `zoom`, `fx`, `fy` (`frameFit()` covers the new box).
- `M.layoutChange()` (Change layout): frames take the new cells in reading order, filled ones first; a missing cell gets an empty frame on top of the group, a frame past the new count leaves the group if it holds a picture, else goes. One undo step.
- Turned, small, locked: `image-editor-layouts-relaid.md`.

## How does it save?
- As frames (`image-editor-frames.md`); the server's draw leaves them and `layout` to a browser (tested).

## Where is the code?
- `assets/js/pg_image_editor_frames.js`, section "layout grids": `addLayout()`, `layoutSet()`, `layoutSwap()`, `layoutPanel()`, `layoutSide()`; it wraps the frame type's panel, the Sticker panel, `elementTiles`, `elementSets` and `groupHandleMove`. No part of its own (a script needs a `pg_image_editor_parts()` entry).
- Model: the layout section after `frameZoom()` (`layoutGrids`, `layoutValues`, `layoutCells`, `layoutPath`, `layoutFrames`, `layoutOf`, `layoutPicked`, `layoutInner`, `layoutLay`, `layoutChange`), exported with FRAMES. Labels: `pg_image_editor_strings_layouts()`, merged by the frames' function. Tiles: `.pgie-lays` under "Element sets".
- Tests: `tests/image_editor_layout_test.php`. Not under Node: the tiles' drawing, a real corner drag.

Related: docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-elements.md, docs/memory/ui/image-editor-groups.md
