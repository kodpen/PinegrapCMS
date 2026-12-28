---
name: assistant-screen-plain-text
description: "Watch my screen" tells plain texts as "Text:" (totals, empty states, field errors, a dialog's question) and a chart as "Picture:"; what is not said twice and what goes first on a long screen
module: assistant_panel
---

## What is told as plain text?
- `Text: <words>` for every text no other line says, where it stands: a figure and its name, an empty list's words, a field's error, a legend, the question a dialog asks. `partLines()` and `ownText()` in `assets/js/pg_assistant_watch.js`.
- One line per part drawn as a block, with the inline parts and links in it; a link in it keeps its own `Link:` line. A link drawn as a button is no part of the text.
- `Picture: <label>` for a part with `role="img"` and an `aria-label`, a chart: nothing drawn inside it is told. A chart without a label is not told, so a new one carries its figures in the label.

## What is not said twice?
- What a button, link, heading, card header, notice, message, table, editor or folded title says already; a field's label; a `.form-text` a field names (it is `Help:`); an icon's name.
- A button or link drawn twice in a row for two widths is told once; two equal rows, messages or fields are two.

## What of private words?
- The rules of `assistant-screen-view.md` hold: a part marked `data-pg-secret` says nothing. As plain text is told now, a screen that draws a key, a token or a direct message's words anywhere marks that part.

## What goes on a long screen?
- `fitHelp()`: help lines first (told before, then from the top), then the longest texts, until the lines fit 12,000 characters. Fields, rows, buttons and links never go for a text.

## Which symptom did it fix?
- #22541: asked for the total on View Orders or an order report, the assistant said it saw none; an empty list, a field's error and a dialog's question were not told either.

## What does it cost?
- Measured on a sandbox (2026-12-28): the dashboard 5,346 characters, View Orders 950, Create Product 6,950, in 7 to 49 ms.

Tests: `tests/assistant_screen_reader_test.php`.

Related: docs/memory/workspace/assistant-screen-view.md, docs/memory/workspace/assistant-screen-folded.md, docs/memory/workspace/assistant-screen-watch-hunt.md
