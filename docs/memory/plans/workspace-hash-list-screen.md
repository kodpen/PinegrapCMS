---
name: workspace-hash-list-screen
description: How the new # list of Workspace writing boxes is put together (plan workspace-hash-list): kinds as rows, Recent, grouped results, the row, the key line; the find and replace bar
---

## What stays, and what goes?
- Stays: the frame (`.ws-picker`), where it opens and how wide it is, the tinted fill of the current row, the kind words typed after `#`.
- Goes: the row of kind chips with its sideways scroll and scrollbar, and the lone line "Type to search every kind of record, or pick one.".
- Every part is taken from the Design examples screen (`design_examples.php`): the group label, the round tile, the chip with ×.

## What does it show before anything is typed?
- A group "Recent": up to five records the person picked last, drawn as result rows. Left out while there is none.
- Then the kinds as rows, Message first, the rest in the order of `ws_ref_types()` under group labels by area (Sales, Catalogue, Content, Accounting, Workspace). A kind row: its icon in a round tile, its name, and at the right its typing word in small muted text (`order`).
- The list scrolls down only; nothing scrolls sideways.

## How is a kind picked?
- A click, Enter or Tab on its row, or its word and a space typed. The head then shows the kind as one chip with ×, and the list that kind's latest records.
- × or Backspace in an empty query goes back to the kinds.

## What do typed words show?
- With no kind picked: the matches of every kind under one group label per kind (icon, name, count at the right), three rows each; "Show all" at a group's end narrows to that kind.
- Inside a kind: its matches, eight as today.
- No match: "Nothing matches “…”." and, inside a kind, a button "Search every kind".
- While the answer is awaited the rows before it stay, dimmed; "Searching…" only on the first search.

## How is a row drawn?
- 40 px high, 44 px on a touch screen: the kind's icon in a round tile, or the avatar where the row is a person or a message; the label on one line with the matched part semibold; under it the meta of `ws_ref_search()` (status · date · total) in small muted text, cut with an ellipsis, the whole text as its title.
- A Message row: the sender's avatar; the first words, or the file's kind or "Poll" where it has none; meta "#1208 · #channel · time". At its right edge a quiet round button with an arrow, "Go to the message", shown on the current row and always on a touch screen.

## What is at the foot?
- One line of keys in small muted text, not on a touch screen: "↑↓ to move · Enter to pick · Tab to narrow · Esc to close"; on a Message row "Shift+Enter to go to the message" is added.
- The `@`, `:`, `;` and `/` lists get the same row height and their own key line.

## How is find and replace drawn?
- No tip floating over the messages: a bar inside the writing box, along its top edge and as wide as the box, a hairline under it. In a note and the expanded box it lies along the top of the text and stays in view while the text scrolls.
- One row: the Find field with the count inside its right end ("3 of 12", "No matches"), previous, next, a toggle "Aa" for Match case (`aria-pressed`), a chevron that unfolds Replace, Close. Quiet icon buttons with tooltips, 32 px high, 40 px on a touch screen.
- The Replace row stays folded until the chevron or Ctrl+H opens it: the field "Replace with", Replace, Replace all.
- A phone: the same bar, full width above the box's tools.
- Keys, the painted matches, undo and where the focus goes on Escape: as today.

## What does a screen reader get?
- The list keeps the roles it has; a group label names its group (`role="group"`, `aria-labelledby`); the picked kind's chip is a button "Remove the kind <name>"; the count of matches is said in a live line.
