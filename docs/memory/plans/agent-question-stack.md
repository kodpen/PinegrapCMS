---
name: agent-question-stack
description: Plan (owner 2026-12-24): a channel's top rows as one bar of tabs and chips, and the agent questions waiting for the reader as a stack of cards above the message box; steps CT1-CT2, AQS1-AQS4
priority: 8
---

## What is it for?
- Owner (2026-12-24): agent questions were lost in a busy channel, and the rows under a channel's head "yığma görünüyor hem ekranı daraltıyor". He took both drawings and asked for one plan, ahead of the others: "bunların önem sırası yüksek olsun". His words: `workflow/decisions-made-workspace-93.md` (the stack), `-94.md` (the bar).
- The bar: the share row, the catch-up line, the pinned line and the open items line become one row, tabs left and chips right, one panel behind the chips, news as a pill over the conversation. How: `plans/agent-question-stack-top-bar.md`, `-top-panel.md`.
- The stack: the agent questions that wait for a person stand as cards above the message box, four layers at most; an answer drops into the conversation as a line. How: `plans/agent-question-stack-screen.md`, `-phone.md`, `-pictures.md`.
- Drawings: `plans/agent-question-stack/channel-top.html` (the bar) and `drawing.html` (the stack).

## What holds for every step?
- `plans/agent-question-stack-rules.md`: what no step changes, the one rule that changes, the shared code, the bundled sources.

## Which steps? (claim as `[plan:agent-question-stack] CT1 — …`)
The plan's holder marks lines `free`; a line without the word waits. CT1 and AQS1 share no file and run side by side.

- CT1 (M) `free` The bar: tabs and chips in one row, the one panel (a popover from 768 px, a sheet under it), the four old rows and `placeCatchup()` gone. Pure parts tested first under node: which chips apply, their order, the phone's three. The "Channel bar" pattern joins the Design examples screen. Screen check: all four chips, one, none; light and dark; 1440, 800 and 390 px.
- CT2 (S) after CT1: the news pill over the conversation and its rules (`plans/agent-question-stack-top-panel.md`); the two catch-up tests rewritten red first. Screen check at 1440 and 390 px, keyboard up and down.
- AQS1 (M) `free` Server only: the answer's line (tests first: its words, "Other", several answers, written once), and the reader: the open agent questions of one channel and its discussions that wait for the viewer, oldest first, each with its poll as `ws_polls_map()` gives it, its message, its place and its asker; given with the channel and kept right by the looks that follow. Pure parts tested first: order, the cap, who is asked, a guest, a taken back and an answered one.
- AQS2 (M) after AQS1 and CT2: the stack on a wide screen: the layers, the open card, the pager, the answer and its line, the motion, the fold, the height rule, the keyboard, what a look brings; the "Waiting for you" chip without the stack's questions. The "Question stack" pattern joins the Design examples screen. Screen check: six, three, one and no question, light and dark, at 1440 and 800 px, and a pane 520 px high.
- AQS3 (S) after AQS2: the phone: the one line above the message box and the sheet from the bottom. Screen check at 390 px, keyboard up and down.
- AQS4 (S) after all, by the architect: the memory of the bar and of the stack written, the files the bar makes stale corrected (`plans/agent-question-stack-top-panel.md` lists them), the drawings and the plan's files deleted.

## What is left out?
- The audit or join bar, the guest bar and the era bar stay rows: each asks an act or names a mode.
- The discussion panel draws no stack of its own, and there is no stack across channels: Today's card lists every channel's questions.

Related: docs/memory/plans/agent-question-stack-rules.md, docs/memory/plans/agent-question-stack-top-bar.md, docs/memory/plans/agent-question-stack-screen.md, docs/memory/workspace/agent-questions.md
