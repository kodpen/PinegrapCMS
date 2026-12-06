---
name: workspace-rounder-overview
description: The Workspace's rounder look (owner 2026-12-04, RL1-RL13, done): pill buttons, round icon buttons, corner tokens, 375 px phone rows; which file holds each screen
---

## What is it?
- Owner (2026-12-04): the Workspace's parts go rounder and phone-first: pill buttons, tabs and search, round icon buttons, softer cards, no row of controls cut or crowded at 375 px (`workflow/decisions-made-workspace-54.md`). The Data screen, notes and tables joined it before the launch (`workflow/decisions-made-workspace-56.md`).
- Only the look and the layout of rows changed: no feature, label, schema or API; nothing a part did was taken away.
- Built in version 2026.11.0 by steps RL1 to RL13; the plan is done and deleted.

## Where are the measures?
- Every value, the `.pg-round` scope and the Design examples part "Rounder parts (Workspace)": `ui/look-rounder-tokens.md`, the one owner of the numbers. A rule never writes a corner as a number.
- A phone row of controls holds only what fits at 375 px; the rest goes to a "⋯" menu or a second line, never cut, never scrolled sideways (board R0 line 7). A bar also keeps `ui/phone-bars-one-row.md`; the back arrow a view draws (`viewBack()`) is #13284's.
- A list screen's bar under 576 px is board L1: the round filled "new", the search pill, the view select, "⋯". One "new" on a screen at a time; no button floats over a Workspace page.

## How does a new Workspace part take the look?
- A new part is drawn in this look (`workflow/decisions-made-workspace-54.md`): `.pg-round` on its container, the corner tokens, RL8's bar parts (`ws_bar_new_html()`, `ws_more_menu_html()`, `.ws-bar-list`) reused unchanged. Its drawing is made of the look's own parts (`workflow/drawing-is-real.md`).
- Opened on a sandbox wide and at 375 px, dark and light, before it is ready (`workflow/screen-step-opens-screen.md`).

## Which file holds which screen?
- The drawings in words, kept as the reference of the built screens: `workspace-rounder-look-drawing.md` (R0 shared parts, R1 phone conversation), `-drawing-2.md` (R2 wide, R3 timeline, R4 Board), `-lists-drawing.md` (L1 to L4), `-rest-drawing.md` (T1 to T3), `-rest-drawing-2.md` (T4 to T7).
- RL1 #13256 tokens and the Design examples part, RL8 #13320 the shared bar parts: `ui/look-rounder-tokens.md`.
- RL2 #13329 the channel's head, tabs and side list: drawn since #13399 by `workspace-channel-drawing.md`.
- RL3 #13319 messages and the e-mail card: `workspace-rounder-messages.md`. RL4 #13800 the writing box: `workspace-channel-composer.md`. RL5 #13357 the upright timeline: `workspace-channel-timeline-rail.md`. RL6 #13736 the Board tab: `workspace-board-rounder-look.md`.
- RL8 the Data list: `workflow-tables-data-list-phone.md`. RL9 #13362 a Data table: `workflow-tables-table-phone.md`. RL10 #13365 My notes: `workspace-notes-list-layout.md`, `ui/workspace-screen-bar-notes-data.md`.
- RL11 #13830 Files, Summary, Decisions, Today: `workspace-rounder-files-summary-today.md`. RL12 #13832 My tasks, flows list, Decision Timeline: `workspace-rounder-look-lists-rest.md`. RL13 #13831 the calendars: `workspace-calendars-rounder-look.md`.

## What is not in the look?
- The Messages area's mail screen and the Workspace's settings screens: not Workspace views, they follow the panel's look.
- `--pg-radius-bubble` stays a token of the Design examples screen: a channel's message has no bubble since #13399 (`workflow/decisions-made-workspace-57.md`).

Related: docs/memory/ui/look-rounder-tokens.md, docs/memory/workflow/decisions-made-workspace-54.md, docs/memory/workspace/workspace-channel-drawing.md
