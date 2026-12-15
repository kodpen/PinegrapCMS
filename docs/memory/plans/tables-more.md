---
name: tables-more
description: Plan (owner 2026-12-15): Data tables take what was left for later: cell pickers, CSV and filtered downloads, an API export, saved views, calendar and gallery views, the Sales pipeline
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2447): "tespit edilenler girsin", on the list of `workspace/workflow-tables-later.md`.
- Left out here: table versions, and a bell line that names the shared table (it needs a column on `ws_inbox`).

## What stays?
- The screen is server-drawn (`workspace/workflow-tables-screen.md`): a change is a posted form handled by a `ws_wtable_*` store function with its rights, limits and `changed_meanwhile`. A view only changes what is read and how it is shown.
- The 5,000-row limit, 100 rows a page, the query bar's filter and sort (`workflow-tables-query.md`).

## How are the screens put together?
- Pickers: a record link cell and its field in the row drawer open the look's search dropdown: the kind as a segmented control when the column takes several, a search box, results as rows (name, kind tag, id), chosen links as chips with a remove button. A person cell opens the Workspace's people picker with one choice. Typing `kind:id` keeps working.
- Download: the toolbar's "Download as Excel" becomes a "Download" dropdown: Excel, CSV, and for each "Only what the filter shows" while a filter is on.
- Views: a row of tabs above the grid, the saved views by name, then "+". A view keeps the kind (Table, Board, Calendar, Gallery), the filter, the sort, the hidden columns and, by kind, its date, status or picture column. "Save view" appears beside the query bar when what is shown differs from the open view; the tab's menu has Rename, Duplicate, "Only for me" / "For everybody who reaches the table", Delete.
- Calendar: the month grid of the Work Calendar screen, a row as a chip on the day of the chosen date column; a click opens the row drawer; an empty day's "+" opens a new row with that date; rows without a date are counted in a quiet line under the grid.
- Gallery: the Board's cards in a wrapping grid, the cover from the first file of the chosen column, the first three shown columns as value rows.
- My Day: a "My tables" strip of the tables the person opened last (six at most), as the strip's other tiles.
- Sales pipeline: a starter in the Data list's "New table" choices: a status column of stages, a contact link, value, owner, next step date, opening on the Board view; the contact's card lists the rows that link the contact (`workflow/decisions-made-product-11.md`).

## Steps (claim as `[plan:tables-more] TBM<n> — <topic>`)
Each changes the table's screen, so they go one after another; TBM2's route and TBM7 may run beside them.

- TBM1 (M) Pickers in the grid and the row drawer.

- TBM2 (M) after TBM1: the Download dropdown, CSV, "Only what the filter shows"; `GET /workspace/tables/{id}/export` (`format`, the query bar's filter and sort; view right; declared for OpenAPI).

- TBM3 (M, schema) after TBM2: saved views: the store, the tabs, "Save view", the tab's menu. Waits for the owner's answer on the table.

- TBM4 (M) after TBM3: the Calendar view.

- TBM5 (M) after TBM4: the Gallery view.

- TBM6 (S) after TBM5: the "My tables" strip on My Day.

- TBM7 (M) The Sales pipeline starter and the contact card's section.

- TBM8 (S) after all: Close-out, by the architect: `workflow-tables-later.md` corrected, this plan deleted.

## Open questions (asked when the step is claimed)
- TBM3: a table for saved views, asked of the owner on 2026-12-15.
