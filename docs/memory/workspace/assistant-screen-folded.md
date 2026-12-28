---
name: assistant-screen-folded
description: "Watch my screen" names a folded section by its title and each card by its header; what the assistant is told to say of a setting that is not in the text (#22304)
module: assistant_panel
---

## How is a folded section told?
- `Folded section: <title>`, and nothing of what it holds: a shut `<details>` by its `<summary>`, a collapsed part by its button or link (`data-bs-toggle="collapse"` with `aria-expanded="false"`). `foldedTitle()` in `assets/js/pg_assistant_watch.js`.
- Once open, a `<summary>` is a `Heading:` and its fields follow. A section folded inside a shut one is not on the screen and not told.
- A menu's button (`data-bs-toggle="menu"`) stays a `Button:`.
- Inside a table's cell the title is part of the cell's words, unmarked.

## How is a card told?
- `Heading: <title>` of its `.card-header`, with the note drawn beside the title. The buttons, links, labels and fields in the header are left out of it: they have lines of their own (`titleOf()`). A heading inside the header is not told twice.
- A new card or fold needs nothing for this as long as it is drawn as `.card-header`, `<details>` or a Bootstrap collapse with `aria-expanded`.
- An icon drawn by its name (`material-icons`, `expand_more`) is not a word and is not read, unless it carries a label (`role="img"` with `aria-label`, a list's tick "Yes"): then the label is told.

## What is the assistant told to do with it?
- `ws_talk_screen_view_told()`: of something not in the text it says that it does not see it among the open parts and names the folded section it may be in, or asks to open the part; it never takes the nearest name for it and never says the screen has no such setting. `workspace.screen.get` tells outside assistants the same in short.

## Which symptom did it fix?
- Issue #22304 (PR #22317): asked what "Enable Product Form" is for on Create Product, with "Product Form" folded, the assistant explained "Enabled" or said there was no such setting. No folded section was in the text, and of the card titles only "Images".

## What does it cost?
- Create Product: 5,903 to 6,539 of the 12,000 characters, measured on a sandbox with the guided tour's dialog open.

Tests: `tests/assistant_screen_reader_test.php`, `tests/assistant_screen_view_test.php`.

Related: assistant-screen-view.md, assistant-screen-question.md
