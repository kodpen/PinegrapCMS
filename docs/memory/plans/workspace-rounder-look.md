---
name: workspace-rounder-look
description: Plan (owner 2026-12-04): the Workspace's parts go rounder and phone-first: pill buttons and tabs, round icon buttons, the phone writing box, the upright timeline, the list screens; steps RL1-RL11
priority: 6
---

## What is asked?
- Owner (2026-12-04): "workspacede bileşenleri de modernleştirip mobil kalitesini artıralım daha az köşeli, oval tasarımları benimseyelim. Görseldeki gibi mobil sorunlu düğmelere yer vermeyelim." The decisions: `workflow/decisions-made-workspace-54.md`.
- He chose from three drawings in the agent channel: the channel conversation on a phone (canvas, message 274), on a wide screen (277), with the upright timeline (282).
- Owner (2026-12-04, messages 360 and 365, `workflow/decisions-made-workspace-56.md`): the Data screen, notes and tables join it; it is built now, before the launch.
- Only the look and the layout of rows change. No feature, no label, no schema, no API change; nothing a part does today is taken away.

## What are the measures?
- Buttons, the Segmented control, search fields and selects in a row: corner 999 px. Tabs: pills in one track, the chosen one a raised pill, no underline.
- Icon buttons: round, 30 px on a wide screen, 40 px on a phone; a pressed or open one takes the gray fill.
- Cards and columns: message bubble 16 px, chip 14 px, task card 16 px, board column 20 px, menu and popover 16 px, dialog 20 px, bottom sheet 26 px at its top.
- A phone row of controls never holds more than fits at 375 px: what is left goes to a "⋯" menu or a second line, never cut.
- The values become tokens of the look (`ui/`): a step never writes a corner as a number in a rule.

## Where is it drawn?
- In words, every line numbered: `workspace/workspace-rounder-look-drawing.md` (R0 shared parts, R1 phone), `-drawing-2.md` (R2 wide, R3 timeline, R4 Board), `workspace/workspace-rounder-look-lists-drawing.md` (L1 to L4). A step builds its boards' lines, all of them.
- Not built from the channel's canvases (messages 274, 277, 282): `workflow/drawing-is-real.md`; the channel screen (head, tabs, messages, the catch-up line, the rail): `workspace/workspace-channel-drawing.md`, built by issue #13399.

## Which steps are there?
- RL1 (M, `free`) Board R0: the tokens and the shared parts on the Design examples screen.

- RL2 (M, `free`) The channel's head, tabs and side list: R1 lines 1-2, R2 lines 1-2 and 5-6.

- RL3 (M, `free`) Messages and the e-mail card: R1 lines 3-9, R2 lines 3-4.

- RL4 (M) The writing box: R1 lines 10-12, R2 line 7.

- RL5 (L, `free` after RL3) The upright timeline: board R3.

- RL6 (M) The Board tab: board R4.

- RL8 (M, `free`) The Data list: boards L1 and L2.

- RL9 (M, `free` after RL8) A Data table's head, grid frame, "#" column and totals lines: board L3.

- RL10 (M, `free` after RL8) My notes: board L4, with L1's bar.

- RL11 (M) The channel's Files tab and the remaining Workspace screens; not given out before their boards stand.

- RL7 (S) Close-out, the last step: the measures into `ui/` and `workspace/`, this file deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`.
- RL1 lands before any other step. RL2 to RL6 and RL8 to RL11 stand alone after it; RL4 and RL5 change `workspace/workspace-channel-composer.md` and `-timeline.md` when they land.
- RL4 waits for OT4 of plan `workspace-one-table`, which changes the writing box's menus. The fixes RL8 and RL10 waited for (#13222, #13225) have landed.
- RL5 waits for RL3: the timeline draws the same messages. RL9 and RL10 wait for RL8: it builds the bar of L1 and the round icon button they take.
- A step keeps `ui/phone-bars-one-row.md`. The back arrow a view draws (`viewBack()`) is #13284's: no step here moves it.
- RL6 waits while a step of plan workspace-board-depth changes the same files.
- Each step opens its screen on a sandbox, wide and at 375 px, dark and light, and fills the PR's "Screen check".

## When is it built?
- Now, in the open version, before the launch (owner, 2026-12-04, agent channel message 365).
