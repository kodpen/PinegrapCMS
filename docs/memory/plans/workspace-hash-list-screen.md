---
name: workspace-hash-list-screen
description: How the new # list of Workspace writing boxes is put together (plan workspace-hash-list): Recent, the kinds as cells, grouped results, the row and its end, the key line; the find and replace bar
---

## Where is it drawn?
- `workspace/workspace-hash-list-drawing/hash-list.html`, boards 1 to 8, on the real screen; board 8 is the table of every part with its class, fill and size. Where these words and the drawing differ, the drawing wins; `hash.css` there holds its rules.

## What stays, and what goes?
- Stays: where the list opens (`pickerPlace()`, `fitPicker()`), the kind words typed after `#`, what each reader may see.
- Goes: the row of kind chips with its sideways scroll, the lone line "Type to search every kind of record, or pick one.", the old frame.

## What does it show before anything is typed? (board 2)
- "Recent": up to three records the person tagged last, as rows, the kind's name first in the detail. Left out while there is none.
- "Kinds": every kind the reader may tag as a cell, the look's tile over the name, in a grid of eight columns; Message first, then the order of board 8; each tile in its area's tone. No scroll at 22 kinds.
- A phone (board 5): the kinds are one strip that slides sideways, its end fading out.

## How is a kind picked? (board 3)
- A click, Enter or Tab on its cell, or its word and a space typed. The head then holds the kind as a quiet button with ×, and the list that kind's latest records, eight at most.
- × or Backspace in an empty query goes back to the kinds.

## What do typed words show? (board 3)
- With no kind picked: every record kind's matches under its label (name and count), three rows each; "Show all" at the label's end narrows to that kind. Messages are searched only inside the Message kind.
- No match: "Nothing matches “…”." and, inside a kind, a quiet button "Search every kind".
- While the answer is awaited the rows before it stay, dimmed; "Searching…" only on the first search.

## How is a row drawn? (boards 2 to 4)
- 2.75rem high: the kind's tile, or the face of a person or a message's sender; the label over the detail, each one line; the matched part marked.
- The end, at the right: a total or a time and, where the record has one, its status as a pill in its tone. On a phone the total stands over the pill.
- A Message row: the first words, a file's name, or "Poll: " and its question on the poll's tile; detail "#120 · sender", the number bold; the time at the end; "Go to the message" as an icon button on the current row, on every row on a phone, where the time joins the detail.

## What is at the foot?
- One line of keys, not on a phone: "↑ ↓ move", "Enter choose", "Tab narrow to the kind", "Esc close" at the end. "Tab" is left out once a kind is picked; a Message row adds "Shift Enter go to the message".
- The `@`, `:`, `;` and `/` lists take the frame, the row and a key line of their own.

## How is find and replace drawn? (board 6)
- No tip floating over the messages: a bar that is the writing box's first row, out to the box's edges, a hairline under it. In a note and the expanded box it lies along the top of the text and stays in view while the text scrolls.
- One row, made of the tip's own fields and buttons: the Find field with a search icon and the count inside it, previous, next, Match case as an icon toggle (`aria-pressed`), a quiet button "Replace" (`aria-expanded`), Close.
- "Replace" unfolds a second row: "Replace with", Replace, Replace all.
- No match in a message box adds a quiet button "Search in #channel" before "Replace".
- A phone: the bar is a card over the field's row; a row wraps, the field on a line of its own, "Replace" as its icon.
- Keys, the painted matches, undo and where the focus goes on Escape: as today.

## What does a screen reader get?
- The list keeps the roles it has; a group label names its group (`role="group"`, `aria-labelledby`); the picked kind's button is named "Remove the kind: <name>"; the count of matches is said in a live line.
