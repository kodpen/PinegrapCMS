---
name: workspace-rounder-look
description: Plan (owner 2026-12-04): the Workspace goes rounder and phone-first: pill buttons and tabs, round icon buttons, the phone writing box, the upright timeline, every list screen; steps RL1-RL13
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
- In words, every line numbered: `workspace/workspace-rounder-look-drawing.md` (R0 shared parts, R1 phone), `-drawing-2.md` (R2 wide, R3 timeline, R4 Board), `-lists-drawing.md` (L1 to L4), `-rest-drawing.md` (T1 to T3), `-rest-drawing-2.md` (T4 to T7). A step builds its boards' lines, all of them.
- Not built from the channel's canvases (messages 274, 277, 282): `workflow/drawing-is-real.md`; the channel screen (head, tabs, messages, the catch-up line, the rail): `workspace/workspace-channel-drawing.md`, built by issue #13399.

## Which steps are there?
- Done: RL1 #13256, RL2 #13329, RL3 #13319, RL5 #13357, RL6 #13736, RL8 #13320, RL9 #13362, RL10 #13365
- RL4 (M, `free`) The writing box: R1 lines 10-12, R2 line 7.
- RL11 (M, `free`) The channel's Files, Summary and Decisions tabs and Today: boards T1 to T3.
- RL12 (M, `free`) My tasks, the flows list and the Decision Timeline: boards T4 and T5.
- RL13 (M, `free`) The Planning Board, the Work Calendar and My calendar: boards T6 and T7.
- RL7 (S) Close-out, the last step: the measures into `ui/` and `workspace/`, this file deleted.

## Who builds it, in which order?
- This plan's holder, the architect, marks lines `free`; RL7 is marked when the others have landed.
- RL4 changes `workspace/workspace-channel-composer.md` when it lands.
- RL11, RL12 and RL13 stand alone and run side by side: the channel's panes and Today (`workspace.js`, held by function: `workflow/held-file-bundled-sources.md`), the three list screens, the three calendar screens. Each reuses RL8's bar parts (`ui/look-rounder-tokens.md`) and changes none of them.
- A step keeps `ui/phone-bars-one-row.md`. The back arrow a view draws (`viewBack()`) is #13284's: no step here moves it.
- Each step opens its screens on a sandbox, wide and at 375 px, dark and light, and fills the PR's "Screen check".

## When is it built?
- Now, in the open version, before the launch (owner, 2026-12-04, agent channel message 365).
