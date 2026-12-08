---
name: workspace-hash-list-drawing
description: Drawing of the # list of Workspace writing boxes and of find and replace as a bar of the box, on the real screen (2026-12-09, 1440 and 390 px): Recent, the kinds as cells, the Message kind
---

## Where is it, and how was it made?
- `workspace/workspace-hash-list-drawing/`: `hash-list.html` (on `ui/look-sheet/sheet.css` and `boards.css`), `hash-list-dark.jpg`, `hash-list-light.jpg`; a picture of each state in both themes; the rules `hash.css`; `hash.js`, which builds the list in the page's own `.ws-picker` from the look's parts; `find.js`, which moves the open find tip's own fields and buttons into the box.
- Each picture is `workspace.php?channel=1` on a sandbox of `development`, 1440 px and 390 px at twice the density, `#` or a sentence typed into the channel's message box. Every rule of `hash.css` reads a token of the look. The records are samples.
- 1440 px, not 1920: the list is 34rem at the box's left and the bar takes the box's width, whatever that is.
- Class names starting `ws-hash-` and `ws-find-` are the drawing's and the step's; the rest are the product's.
- Chosen by the owner on 2026-12-09 (`workflow/decisions-made-workspace-66.md`). A first sheet, a made-up channel in an empty frame, he turned down.

## Which boards?
- 1 Today, for the difference. 2 `#` typed: Recent and every kind. 3 A kind picked, and words typed with no kind. 4 The Message kind. 5 On a phone. 6 Find and replace as a bar. 7 Ctrl+F in a message box: today's palette narrowed to the channel. 8 Each part and its rule: the table a step builds from.

## What changes in the list (boards 2 to 5)?
- The frame takes the rounder look: `--pg-surface-float` with a blur, `--pg-shadow-float`, `--pg-radius-menu`, no border; `min(34rem, 100% - 2rem)` wide.
- Before a word: "Recent", the last three records the person tagged, then "Kinds": every kind as a cell (the look's tile over the name) in a grid of eight, in the area's tone. No chip row, no lone sentence.
- A row: the tile or the face, the label over the detail, and an end: a total, a time, a status as `pg-pill`.
- A picked kind is a quiet button with × in the head; Backspace in an empty query takes it off.
- Words with no kind: results under each kind's label with its count, "Show all" at the label's end.
- Message rows: the sender's face, the first words, the number bold; "Go to the message" as an icon button.
- A key line at the foot, not on a phone.
- A phone: the kinds are one strip sliding sideways; a row's total stands over its pill.

## What changes in find and replace (board 6)?
- No floating tip: a bar that is the box's first row, out to its edges, a hairline under it.
- One row: the Find field with a search icon and the count inside it, previous, next, Match case as an icon toggle (`bi-alphabet-uppercase`; "Aa" is the big box's button), "Replace", Close.
- "Replace" unfolds a second row: "Replace with", Replace, Replace all.
- Nothing matches, in a message box: "Search in #channel" before "Replace".
- A phone: the bar is a card over the field's row; its rows wrap.

## What is not drawn?
- The `@`, `:`, `;` and `/` lists: they take the frame, the row and a key line of their own.
- A caret list in a note or a drawer: the same frame at the caret.
- The bar in a note and the expanded box: along the top of the text.
- The palette of board 7 is today's; only the key that opens it changes.

## What does the list need that the product lacks?
- `ws_ref_search()` answers an end text and a status with its tone for the kinds that have them; the tone classes and the pill are the look's.

Related: docs/memory/plans/workspace-hash-list.md, docs/memory/plans/workspace-hash-list-screen.md, docs/memory/workflow/decisions-made-workspace-66.md, docs/memory/workflow/drawing-is-real.md, docs/memory/workspace/workspace-mention-picker.md
