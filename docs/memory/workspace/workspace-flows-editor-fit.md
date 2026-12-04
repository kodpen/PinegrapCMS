---
name: workspace-flows-editor-fit
description: Flows editor fit (FF2, PR #12911): untitled boxes in the List view, run card beside rows, badge's own line, bar's two rows (768-1199 px), Try's "Sends nothing", list gap
---

## How is an untitled box headed in the List view?
- As its canvas card: `headingOf()` (title, else "Untitled" for a task, task_open or unknown kind, else `metaOf()`), shared by `fillBox()` and `outlineTitle()`. Before, the List view showed the kind alone: two "Send an e-mail" boxes read the same.
- A run's entry then leaves out the short line under the badge when it is already the heading (`outlineRun()`).

## Where do the rows end while a card is open?
- From 768 px, `.wsf-app.wsf-outlined.wsf-side-open .wsf-outline` has `margin-right: 334px`: a run's or a trial's card (`.wsf-side`, absolute, 320 px) no longer lies over the rows.

## What when a state badge does not fit beside the kind?
- On a canvas card `.wsf-node-head` wraps (line-height 14 px, row gap 2 px): the badge takes its own line and the kind is never cut. `.wsf-node-text` is a wrapping column with `overflow: hidden`, so the short line under the title gives way (the card stays 72 px for the arrows); the tooltip keeps it. A badge wider than the card is clipped.

## How does the bar wrap?
- 768-1279 px: the Canvas / List switch shows its icons only (`.pg-seg-icons`, labels in `.pg-seg-label`, kept as tooltip and for screen readers).
- `barRows()` puts the view switch and every tool after it, up to the `.wsf-bar-break`, in `.wsf-bar-tools` (in a trial: up to the end). From 768 px it is `display: contents`: the bar lays its children out as before. Under 768 px: `workspace-flows-editor-phone-bar.md`.
- 768-1199 px: two rows on purpose. A `.wsf-bar-break` before Publish and `order` put the flow, its state, Publish and ⋯ (`.wsf-bar-end`) on the first row, the view switch and the tools on the second. Before, about 800 px wide Publish and ⋯ fell alone to a second row.

## What does the Try mark for a message with nobody to go to?
- `ws_flow_box_try()` sets `idle` true where an e-mail, SMS or WhatsApp box to the record's person finds nobody (or no consent): it leaves on done but sends nothing. `ws_flow_trial()` carries `idle` on a done step; the API's trial presenter does not show it.
- `trialMarks()` marks it `idle`: warning tone (`wsf-run-waiting`), "Sends nothing", its `said` as the card's short line and tooltip, and in the Try panel in `fg-warning`. Before, it read "Tried" in green beside a note saying nobody could be written to.

## And the flows list?
- `.wsf-flow-table` has `margin-top: 0` (the 3 rem of a page's `.table` left a 48 px band). On phones the start cell keeps its icon beside the sentence (`.wsf-flow-start-in` stays flex).

Related: docs/memory/workspace/workspace-flows-editor-phone-bar.md, docs/memory/workspace/workspace-flows-canvas.md, docs/memory/workspace/workspace-flows-list.md, docs/memory/workspace/workspace-flows-trial-canvas.md, docs/memory/workspace/workspace-flows-window-bar.md
