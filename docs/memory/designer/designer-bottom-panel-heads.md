---
name: designer-bottom-panel-heads
description: Page Design Studio bottom panel: parts by its own width, widths and floors, heads with tabs and one chevron, the tools row, the size badge; the status bar, Help and Validate
---

## How are the parts laid out?
- By the panel's own width (`_sdBpForm()`, a ResizeObserver on `#sd-bottom-panel`), so a side column opened or folded changes it at once: three parts from 860 px (HTML, Attributes, the third part), two from 520 px (classes `sd-bp-n2`: HTML, and one part with the tabs "Styles", "Attributes", "Console"), one under it (`sd-bp-n1`: the tabs "HTML", "Attributes", "Styles", "Console"). Shut or docked the panel keeps three. Plan designer-bottom-panel, step BP1 (#13771); fixes #13607.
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

## What does the status bar show?
- 24 px: the selection's path; "Saved 19 hours ago by admin" (`lang('Saved {var:1} by {var:2}')` in `designer_screen.php`; after an AJAX save the date and the user with the same words); Help with its word (`#sd-status-shortcuts`, the first tour's last stop); Validate. While the canvas page has errors "2 errors" stands in red before Help (`designer-console-count.md`).
- Validate shows its result in its place: "Validate" until the first check has run, then "Valid", "1 problem" or "N problems" (`updateValidationChip(ran)`; `scheduleValidation()` passes `true`).
- The design Settings summary shows the saved line as it stands, no longer behind "Last saved:".

Related: docs/memory/designer/designer-right-column.md, docs/memory/designer/designer-frame-tidy-drawing.md
