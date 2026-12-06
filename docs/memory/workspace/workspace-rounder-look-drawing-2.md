---
name: workspace-rounder-look-drawing-2
description: Drawing in words of the Workspace's rounder look, part 2: board R2 the channel conversation on a wide screen, R3 the upright conversation timeline with its card, R4 the Board tab
---

## What is it?
- The drawings the owner chose (2026-12-04: canvas in agent channel message 277 for the wide screen, 282 and the poll answer in message 283 for the timeline; `workflow/decisions-made-workspace-54.md`), line by line. Built by RL2 to RL6 (`workspace-rounder-overview.md`). Part 1: `workspace-rounder-look-drawing.md`.

## Board R2: the channel conversation from 576 px
Head and tabs (step RL2):
1. The head is one line: the channel's tile, its name with the muted line under it; at the end the members' avatars as a stack with "+9" for the rest, then the head's buttons as pills ("Task") and round icon buttons of 30 px.
2. The tabs track of R0 stands at the head's start, as wide as its tabs, never the full width.

Messages (step RL3):
3. Lines 3 to 7 of R1 as they are; a message's box is `workspace-message-box-width.md`'s.
4. An e-mail card's foot is one line: the two pill selects at its start, "Open", "Reply" and "Forward" as pills at its end.

The side list (step RL2):
5. A row of the side list (a channel, a person, "Today", "My tasks") has 12 px corners; the chosen one takes the raised fill; an unread count is a round badge at the row's end; an agent carries the small chip "agent" after its name.
6. "New channel" at the list's foot is a pill button across the list's width.

The writing box (step RL4):
7. The field on top with 16 px corners, its hint "Write to #General"; under it one row of round icon buttons of 30 px (mention, command, format and the rest in today's order), Send as the round filled button at the row's end.

## Board R3: the upright timeline (step RL5)
1. From 992 px the timeline is one rail, 28 px wide, at the conversation's right edge in the scrollbar's place; the conversation's own scrollbar is not drawn. Under 992 px a thin rail stands there too since #13399 (`workspace-channel-timeline-rail.md`).
2. The rail reads from top to bottom, oldest first: a day's name ("Yesterday", "Today") at the day's start, each writer's messages as bars in the writer's colour.
3. The part of the conversation on screen is a rounded window on the rail; dragging it moves the conversation, a click on the rail jumps there.
4. A count on the rail marks where unread messages and open replies stand.
5. The zoom buttons are two round icon buttons at the rail's foot.
6. Resting on a bar or reaching it by keyboard opens its card to the rail's left, 16 px corners: the writer's avatar and name, the day and time, two lines of the text, chips for what the message carries ("Discussion", "3 replies"), a muted line for its wait ("waited 6 min"), and the link "Open the message".
7. The zoom steps, the wheel, the keys and what the card says are the rules of `workspace/workspace-channel-timeline.md`; only the place and the direction change.
8. The discussion pane, when open, stands to the right of the rail.

## Board R4: the Board tab (step RL6)
1. The toolbar's controls are pills and round icon buttons by R0; the view switch is the Segmented control.
2. A column has 20 px corners, its head inside it; a card 16 px; a label chip 14 px; the "add a card" line a quiet pill across the column.
3. Everything else on the Board is drawn by `workspace/workspace-board-depth-drawing.md`.

Related: docs/memory/workspace/workspace-rounder-overview.md, docs/memory/workspace/workspace-rounder-look-drawing.md, docs/memory/workspace/workspace-channel-timeline.md
