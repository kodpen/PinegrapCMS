---
name: touch-press-area
description: Small panel controls under a finger: 44 px of press area by an unseen layer (padding for the close cross), --pg-press where a neighbour is close, and which controls stay lower
---

## How does a small control get 44 px under a finger without moving its row?
- By an unseen layer of the control itself, a `::before` centred on it, 44 px high and no wider than it, in one block of `backend.src.css` under `@media (pointer: coarse)` (#20142). The drawn control, its row and every distance stay as they are, and a mouse sees no change.
- The list of controls stands in `:where()`, so a control its screen places itself (`position: absolute`) keeps its place. A new small control joins that list; one that already draws a `::before` cannot. The Workspace head's way back, people and the person's button of a direct message are in it; a box around such a control must not clip (`.ws-direct-heading`).

## What if another control stands closer than 44 px?
- Its place sets `--pg-press` to the height that is free (`.wsf-palette-rail` 36 px, `.pg-assistant-box-row` 40 px, `.ws-file-tile` 0), so no layer takes a tap from the neighbour.
- A row that scrolls (`.pg-toolbar-tools`, 40 px) sets it too: a higher layer would make the row scroll up and down.
- A row that clips (`.wsf-strip-row`) cuts the layer at its own height, so on touch it is stretched to the strip's.

## Why does the close cross (`.btn-close`) have padding instead of the layer?
- The cross is drawn with a CSS mask, and a masked element's layer outside the mask takes no tap. Its room is `padding-block` with an equal negative `margin-block`; the mask is laid out in the content box, so the cross stays where it is.

## Which controls stay under 44 px, needing a new layout?
- `.ws-channel-link` (30 px): the rows of the channel list stand against each other. The section headings between them (`.ws-side-toggle`, `.ws-side-section-a`) reach 36 px.
- `.pg-list-table-sort` reaches 41 px: the list's top edge cuts the layer. `.ws-file-tile-more` stays 28 px on a tile that is a button itself.
- `.pg-check` (24 px) and the text links of the dashboard's brief stand in lines of text.
