---
name: workspace-menu-tools
description: The tools dock of the Workspace list (#3817, #6281, dock #11101): places (My Tasks first), short names, tones, a cell's count, More as a card, the tour opening hidden places
---

## Which places are cells, which wait behind More?
- `ws_nav_groups()`: `tools` = My Tasks, My Notes, Data (Tables), Flows, Work Calendar, My calendar, Planning Board, Decision Timeline, each under its gate, in that order (no E-mails cell: Communication › Incoming e-mail has its own count).
- `more` = Scheduled actions or messages, My MCP connections, Calendar subscription, My meeting link, Memory (`memory-screen.md`), Archived channels, Private channels (staff). `ws_nav_group_titles()` names Tools and More (`tests/workspace_nav_tools_test.php`).
- A cell shows `short` (Tasks, Notes, Flows, Calendar, Board, Decisions; the first two since #11101) or else the label; the full label is its title and `data-pg-menu-label`.

## How is the dock drawn? (#11101, boards L1, L2 of `workspace-interface-drawing/list.html`)
- `.ws-side-dock` after the list in `workspace_side.js`, `position: sticky; bottom: 0` in the menu body (the one scroller, as the head sticks to its top); `#menu .menu-body` drops its 100 px bottom padding while the list is open, so the dock reaches the edge.
- A head line "Tools" with "⋯" (`.ws-side-dock-more`, `aria-expanded`, `aria-controls`); under it `.ws-side-cells`, four across: `navCell()` draws a 26 px `.pg-icon-tile` in the place's tone (the `.ws-side-cell[data-ws-nav]` rules: tasks teal, notes and data amber, flows and decisions blue, calendar rose, board violet, my calendar grey) over the short name at the count size. The open screen's cell has the quiet fill.
- Owner (2026-11-22): one state, never folded, never icons without names. The `tools` key of `ws-side-closed` is no longer read or written.

## What does More do?
- A card (`.ws-side-more-card`, `#ws-side-more`) over the list above the dock, listing `more` as rows. `data-pg-menu-hold` keeps the widened rail open. It follows "⋯", so Tab goes into it; opening by "⋯" focuses its first row. Its ground is the solid `--pg-navbar-bg` (the glass one let the rows show through).
- Esc (taken in the capture phase before the menu's own, only while the focus is in the list or nowhere) closes it and gives the focus back to "⋯"; a click outside it closes it; choosing a row closes it.
- Its state lives on the page only (`state.moreOpen`): it opens by itself on one of its screens at the first draw, never from localStorage.

## What is the count on a cell?
- One badge at the tile's corner, "99+" above 99, none at zero. With unread notifications (`notices` of its `nav.tools` entry) it is the accent `.ws-side-cell-count.ws-side-cell-notice`; with none, its own count in the quiet `.ws-side-cell-count`. Accent in the list means a notification. The name says both: "My Tasks, 2 notification(s), 3 due today or before".
- What a cell counts and what reads it: `workspace-notice-places.md`.
- My Tasks' own count: the reader's open tasks due today or before, `ws_tasks_due_counts()` (`tasks.php`), shared with `ws_home()`'s "Today and overdue"; `ws_side_payload()['tasks_due']`.
- On the channel screen `ws_sync` answers `tasks_due` (asked with `due`: after anything done there, every 30 s) and `tool_notices`; `sideHooks().data` hands both on.

## How does the tour reach a place the list hides?
- `PGWsSide.has(key)` says the list holds a place, drawn or behind More; `PGWsSide.openFor(key)` opens More's card for one of its places, then draws again. `workspace_tour.js` counts such a place as present and calls `openFor()` before ringing it.

## Why?
- Owner (2026-10-30, `workflow/decisions-made-workspace-5.md`): a working day's screens at a glance, the rest one click away. Owner (2026-11-22, `workflow/decisions-made-workspace-48.md`): the dock at the list's foot, as drawn, never folded; the count on My Tasks. It replaced the tiles two across.

Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/workspace-menu-rows.md
