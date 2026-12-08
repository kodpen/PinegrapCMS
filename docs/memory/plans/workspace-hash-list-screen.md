---
name: workspace-hash-list-screen
description: How the new # list of Workspace writing boxes is put together (plan workspace-hash-list): kinds as rows, Recent, grouped results, the row, the key line; the find and replace bar
---

## What stays, and what goes?
- Stays: the frame (`.ws-picker`), where it opens and how wide it is, the tinted fill of the current row, the kind words typed after `#`.
- Goes: the row of kind chips with its sideways scroll and scrollbar, and the lone line "Type to search every kind of record, or pick one.".
- Drawn in `workspace/workspace-hash-list-drawing/hash-list.html` (boards A to H); where these words and the drawing differ, the drawing wins. Parts from the Design examples screen: the group label, the tile, the chip with ×.

## What does it show before anything is typed?
- A group "Recent": up to three records the person picked last, as result rows, the kind first in the meta. Left out while there is none.
- Then the kinds, Message first and current, the rest in the order of `ws_ref_types()` under group labels by area, in two columns of 32 px rows (one column on a phone). A kind row: its icon in a 24 px tile in the area's tone, its name, at the right its shortest typing word, small and muted.
- The list scrolls down only, at most 392 px high: a 4 px bar and a fade at the foot.

## How is a kind picked?
- A click, Enter or Tab on its row, or its word and a space typed. The head then shows the kind as one chip with ×, and the list that kind's latest records.
- × or Backspace in an empty query goes back to the kinds.

## What do typed words show?
- With no kind picked: every record kind's matches under its group label (name and count), three rows each; "Show all" at the label's right narrows to that kind. Messages are searched only inside the Message kind.
- Inside a kind: its matches, eight as today.
- No match: "Nothing matches “…”." and, inside a kind, a button "Search every kind".
- While the answer is awaited the rows before it stay, dimmed; "Searching…" only on the first search.

## How is a row drawn?
- 40 px high, 44 px on a touch screen: the kind's icon in a 28 px tile, or the avatar of a person or a message; the label on one line, the matched part bold; under it the meta of `ws_ref_search()`, small and muted, cut with an ellipsis, whole in its title.
- A Message row: the sender's avatar; the first words, a file's name, or "Poll: " and its question on the poll tile; meta "#120 · #channel · time", the number bold, no place on a phone. At its right a 28 px quiet round button with an arrow, "Go to the message", on the current row and always on a touch screen.

## What is at the foot?
- One line of keys, small and muted, not on a touch screen: "↑↓ move · Enter pick · Tab narrow · Esc"; "Tab narrow" is left out once a kind is picked; on a Message row "Shift Enter go to the message" is added.
- The `@`, `:`, `;` and `/` lists get the same row height and their own key line.

## How is find and replace drawn?
- No tip floating over the messages: a bar inside the writing box, along its top edge and as wide as the box, a hairline under it. In a note and the expanded box it lies along the top of the text and stays in view while the text scrolls.
- One row: the Find field with the count inside its right end ("2 / 12", "No matches"), previous, next, a toggle "Aa" for Match case (`aria-pressed`), a button with two arrows that unfolds Replace, Close. Quiet icon buttons with tooltips, 32 px high, 40 px on a touch screen.
- The Replace row stays folded until that button opens it: the field "Replace with", Replace, Replace all. No match in a message box adds a small quiet button "Search in #channel".
- A phone: the same bar, full width above the box's tools.
- Keys, the painted matches, undo and where the focus goes on Escape: as today.

## What does a screen reader get?
- The list keeps the roles it has; a group label names its group (`role="group"`, `aria-labelledby`); the picked kind's chip is a button "Remove the kind <name>"; the count of matches is said in a live line.
