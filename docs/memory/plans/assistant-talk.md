---
name: assistant-talk
description: Plan (owner 2026-12-14): one private talk between a person and an assistant, shown by the panel's docked Assistant, the Studio tab, the Workspace and the dashboard card; steps AT1-AT13
priority: 6
---

## What is it for?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`, `-234.md`): a person has one talk with each assistant, private to them, and every place that has an assistant shows it. Today the drawer and the dashboard card talk in a channel others read; the Studio keeps a conversation for each page.
- This plan builds the talk and the places that show it. What the assistant can do in it (a job's leave, the Artifact Canvas, pictures, video, documents) is plan `assistant-capabilities`, started when AT7 has landed.
- Drawn first: `plans/assistant-talk-drawing.md` names the boards of every step. A step copies its boards; where words and a board differ, the step's file wins and the worker tells the architect.

## Where is each step written?
- `assistant-talk-rules.md`: what every step keeps. Read it first.
- `assistant-talk-store.md` (AT1), `assistant-talk-asking.md` (AT2), `assistant-talk-memory.md` (AT3), `assistant-talk-panel.md` and `assistant-talk-panel-states.md` (AT4a, AT4b), `assistant-talk-panel-context.md` (AT5), `assistant-talk-panel-cards.md` (AT6), `assistant-talk-studio.md` (AT7), `assistant-talk-workspace.md` (AT8), `assistant-talk-channel.md` (AT9), `assistant-talk-right.md` (AT10), `assistant-talk-use.md` (AT11), `assistant-talk-leftovers.md` (AT12, AT13).
- The plan's holder marks lines `free`; a line without the word waits. `free` after a step: start it once that step has landed. AT5 and AT6 share AT4a's files: the second to land merges; AT8 follows AT9 (one file) and needs AT4a.

## Steps (claim as `[plan:assistant-talk] AT<n> — <topic>`)
- AT1 (M) The talk's store: the schema step, a person's talk with an assistant found or made, who reads and writes it, every list that must leave it out. No screen.

- AT2 (M) Asking in the talk: a line asks its assistant with no name written, carries its place, and the answer comes back as a line of the talk; Pinegrap AI and Claude.

- AT3 (M) `free` What the assistant is told: the newest lines whole, older ones as a summary, the rest read on demand; Compress, the person's limit, New conversation as a mark.

- AT4a (M) `free` The panel's Assistant: a third column docked at the right of every panel screen, open from screen to screen; head, about line, talk, writing box, the empty talk, the phone.

- AT4b (S) `free` after AT4a: The panel's Assistant, the rest: the folded row, "+", the bell's line for an answer that comes while the column is shut.

- AT5 (M) `free` after AT4b, AT3: The panel's Context row, the ring's popover, the commands typed with `/`, New conversation.

- AT6 (M) `free` after AT4b: The panel's cards and picker: a proposal's card with Apply, Compare and Dismiss, link buttons in an answer, the assistant picker.

- AT7 (M) `free` after AT3: The Studio's Assistant tab shows the one talk: place lines, folded rows, one New conversation; the memory for each page goes.

- AT8 (M) `free` The Workspace: the group "Assistants" and the talk opened as a conversation.

- AT9 (M) `free` after AT3: A channel's first naming of an assistant: the card only the asker sees, the choice kept, Channel info's group, what a channel request is told.

- AT10 (M) `free` The right "May use assistants": the user screens, and what a person with it off meets in every place.

- AT11 (M) `free` after AT10: "Use by person" in Site Settings › Assistants and agents.

- AT12 (S) `free` after AT4a: The dashboard's Assistant card asks into the talk and opens the docked panel.

- AT13 (S) The drawer `#ask_assistant` and the channel talk's leftovers go; the memory files of plan `panel-ask-assistant` are rewritten for the docked panel; that plan's file is deleted.

## Open questions (asked when the step is claimed)
- None. Tables and columns: `workflow/decisions-made-schema-67.md`, `-72.md`; a further one is asked (Working mode 10).
