---
name: automation-flows-empty-list
description: Automation flows list with no flow, or a search that finds none: the look's empty screen in place of the table, no head row, Quick setup only in the bar (#12611)
---

## What does Automation flows show with no flow yet?
- `drawFlowsNone()` in `assets/js/workspace_flow.js`: the search, the chips and the table (its head row too) are hidden; one `pg-card` holds `K.emptyScreen()` (violet `bi-diagram-3`, "No flows yet", one sentence, New flow as the quiet button), as My Notes does (`workspace-screen-bar-notes-data.md`).
- Who only runs flows gets the run sentence and no button. "Quick setup" stays only in the bar beside New flow (`quickButton(BAR_QUIET)`); before #12611 it was drawn a second time under a plain line, over an empty table head.

## And when a search or a chip finds nothing?
- The table is hidden and `K.barEmptyFound()` says "Nothing found" with "No flow matches." and Clear, which empties the search and the chip and gives the search the focus.

## Where do the parts come from?
- `emptyScreen` and `barEmptyFound` of `workspace.js`, handed to the flow canvas through `window.PGWsKit` (#12611). New flow's click is `newFlow()`, shared by the bar and the empty screen.

## What pins it?
- `tests/workspace_flows_canvas_test.php` (`list_chips_count_and_filter`), `tests/workspace_flow_quick_js_test.php` (`ways_in`: one Quick setup), the "with no flow yet" scenario of `tests/js/flows_canvas_scenarios.js`.
