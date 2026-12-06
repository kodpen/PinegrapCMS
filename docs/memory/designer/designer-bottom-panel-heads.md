---
name: designer-bottom-panel-heads
description: Page Design Studio bottom panel: stays at the bottom (no side docking), parts by its own width, widths and floors, heads with tabs and one chevron, the tools row, the size badge
---

## Why does the panel stay at the bottom?
- Owner (2026-12-05): "Yana sabitleme olmasın": the panel keeps its place under the canvas and is drawn anew so no head runs out of it; it shows side by side the parts its own width holds, the rest are tabs, and it gets a Console tab with a line (`workflow/decisions-made-product-166.md`, drawing `designer-bottom-panel-drawing.md`). A panel docked at the left or right is not built.
- Nothing of it is stored on the server: no table, column or setting. A browser keeps the open tab (`pinegrap_designer_bp_tab`), the shut state and height (`designer-right-column.md`) and the Console's paste answer (`designer-console-line.md`).

## How are the parts laid out?
- By the panel's own width (`_sdBpForm()`, a ResizeObserver on `#sd-bottom-panel`), so a side column opened or folded changes it at once: three parts from 860 px (HTML, Attributes, the third part), two from 520 px (classes `sd-bp-n2`: HTML, and one part with the tabs "Styles", "Attributes", "Console"), one under it (`sd-bp-n1`: the tabs "HTML", "Attributes", "Styles", "Console"). Shut or docked the panel keeps three. Since #13771; fixes #13607.
- Three parts: `1fr 5px 240px 5px 1.25fr`, floors HTML 200, Attributes 200, the third part 300 px. The splitters write `--sd-bp-col-w-1` / `-2`; the first keeps the sum of HTML and Attributes, the second keeps HTML (`_sdBpDragCols()`). Widths that no longer fit are fitted and written back, HTML giving way first (`_sdBpFitCols()`). They are not stored across visits.
- A part that became a tab lies over the third part under its head (absolute in its grid area). The open tab is `data-bp-tab` on the panel, kept per browser in `pinegrap_designer_bp_tab` (`_sdBpTab()`): a tab that is a part of its own again gives "Styles". Selecting an element never changes it.
- Why: with both side columns open each third was 146 to 285 px and the Styles head, the chevron first, was cut (#13607).

## How are the heads drawn?
- 30 px, sentence case at 12.5 px. HTML carries its code view switch, "Edit" (in the one-part form it stands in the HTML tab's tools row); Attributes carries the bare tag (`h1`, "3 elements").
- The third part's head holds only its tabs (`#sd-bp-tabs`, a segmented control) and the chevron that shuts the panel (`#sd-bp-collapse`) at its right end, so it is whole at every width. With three parts the tabs are "Styles" and "Console" (`designer-console-list.md`); shut or docked the head shows its name, "Styles".
- Under it a 32 px tools row belongs to the open tab (`#sd-styles-tools`, the Console's `#sd-console-tools`). Styles: the bare tag, "Search rules..." taking the free width, "Create", "Export to a File" as its icon with the words in its tip. Attributes as a tab has none.
- The narrow Styles head (under 460 px, the search laid over the head) is gone with BP1.

## What do Attributes and Styles say with nothing selected?
- One line at the top of the part, "No element selected" (`_sdBpNoneHtml()`, class `sd-bp-none`); the large icons in the middle are gone. `renderStylesTabPane()` draws the same line since BP1.

## Where does the size badge stand?
- `_positionSizeBadge()` clamps its left to the canvas wrapper and its top above the bottom panel's top edge: an element running under the panel keeps its badge on the canvas (#13607).

## Where is the status bar?
- Under the panel, in its own file: `designer-status-bar.md`.

Related: docs/memory/designer/designer-right-column.md, docs/memory/designer/designer-frame-tidy-drawing.md
