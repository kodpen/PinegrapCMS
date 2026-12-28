---
name: image-editor-panel-use
description: Building an Artifact Canvas panel of the parts: which part a control becomes, iconTile/wordRow/slide, the wrapping slider label, the button reset trap, who still uses .pgie-seg
module: image_editor
---

## Which part does a control become?
- Options that are shapes or pictures (kinds, line ends, frames): tiles. Icons and on-off buttons: an icon row.
- Two to four short words (Thin, Medium, Thick): an icon row of words; five or more: the editor's select (`wordRow()`, `choice()`).
- A `.pgie-words` row (`wordRow()`, a path's points): equal cells while the words fit; a longer word takes room from the others, then the row takes a second line, so no word is cut (#17536).
- Every range input: a slider row; every number input: a number field with its letter and unit; a tool's own tabs: the tab line with `.pgie-subtabs`; a heading: a part head, the chosen value on its right where one fits.
- Apply and Cancel of a tool: the foot bar. An action that cannot be undone: one row button with its warning as its `<small>` (Outline's Convert). A section that opens on demand (Picture from Files, Icons, Emoji): a row button with `aria-expanded` and the chevron.
- A list (layers, scenes, tracks) keeps its rows; only the controls inside a row change. The phone's sheet keeps its place and height; a tile row may scroll sideways.
- A part the kit lacks is asked of the architect, not drawn by the panel.

## What did the Image panel become?
- One row button (`Editor.panels.image`, `_artboard.js`): "Choose an image from this computer" its `<b>`, the drop-or-paste note its `<small>`, the image icon at its end; Picture from Files a row button under it. The frame's and the start slot's "for" notes (`_frames.js`, `_starts.js`) are parts of their own above it (#16335).
- No profile lists `image`; "Choose a picture" of a frame or a start box opens it (`image-editor-image-panel.md`).

## Why did the row buttons have no ground?
- `.pgie .pgie-fold, .pgie .pgie-rowbtn` (0,2,0) set `background: none` over the single-class `.pgie-rowbtn` rule; Text's "Choose from Google Fonts" and the openers drew bare. Now `none` is the fold's alone and the row button's ground and hover stand under `.pgie .pgie-rowbtn` (#16335).

## What helpers does the core give a panel?
- On `Editor.prototype` in `pg_image_editor.js` (from Draw's file in CP6, #16291): `iconTile(icon, label, on, onClick)` a tile drawing an icon, its name the tooltip; `wordRow(label, choices, value, pick)` as above (`.pgie-words`); `slide(label, min, max, value, set, o)` a slider row whose `set(v, true)` runs while it moves, one undo step a drag, letting go redraws.
- `X.iconTile()` of the motion part is another tile: icon over its name (motion kinds, scene changes).

## How does a long slider name fit?
- It wraps onto a second line in the 78 px column, so the tracks of a panel stay in line ("Köşe yuvarlaklığı"); a third line ends in an ellipsis; the name is the tooltip.
- Under 600 px (the sheet) it is 116 px: 78 px split single German words ("Ebenendeckk/raft", up to 103 px). Beside the stage they split still.
- Architect (2026-12-18): wrap in the column, not an ellipsis nor a line above the track.

## Why does a size on a button rule not take?
- `.pgie button:where(…)` resets `font` (specificity 0,1,1), which beats a single class: a button's font-size goes under `.pgie .x`. The rail's labels drew at 14 px that way and filled their 64 px buttons ("Fotoğraf", "Animasyon" touching the edges, #16231) until CP6 moved 10.5 px to `.pgie .pgie-tool`.

## What still uses the old row and chips?
- `.pgie-seg`: the chart's panel (`drawSegment()`, `drawSlider()` in `_draw.js`, `_data.js`), the font sheet's and the New image dialog's categories (`.pgie-gf-cats`), the Assistant's scope. `.pgie-chips`: Present's stay and Save animation's choices. Not part of the redraw; CP6 removed only rules nothing used.

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-panel-tools.md, docs/memory/ui/image-editor-panel-turned.md, docs/memory/ui/image-editor-rail.md
