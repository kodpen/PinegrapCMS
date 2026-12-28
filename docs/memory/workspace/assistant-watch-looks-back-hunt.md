---
name: assistant-watch-looks-back-hunt
description: Bug hunt (2026-12-28, #22541) of "Watch my screen", a page read as a visitor and an assistant's look at what it made: mended, read clean, left
module: assistant_panel
---

## What was mended?
- The words of a direct message are kept back in the bell and the search window as in the conversation (`assistant-screen-workspace.md`).
- Totals, empty states, field errors and a dialog's question were not told: `assistant-screen-plain-text.md`.
- A list's tick (Enabled, Taxable) read as an empty cell: its label is told (`assistant-screen-folded.md`).
- The server cut each line at 400 characters, so a long message and a wide row lost their end: 1,200 now.
- Two equal rows or messages in a row were told as one.
- A page read as a visitor dropped the search and page number of its address and gave the whole first page as the answer (`assistant-reads-page-address.md`).
- With one talk open in two tabs the one behind could answer a look with its own screen (`assistant-screen-look.md`).
- The Studio's outline reached the assistant flat, without what stands in what (`assistant-screen-studio.md`).

## What read clean?
- Tried in a browser with a stand-in for the model: the switch, the pill, a question with the screen's text, a look, Stop in one tab reaching the other, a reload; at 1440 and 390 px. The Studio's switch and pill.
- The reader on lists of 300 rows (50 told, the rest counted), Create Product, the dashboard, a dialog over a drawer, in light and dark, Turkish and German.
- In code: the switch per session, the gates of the text and the look, the picture's covers and its checks, a hidden Studio tab; a page as a visitor that is a draft, private, in the Recycle Bin, moved, slow, missing, very long or of another site; the rounds of looking and mending end (`WS_LOOK_ROUNDS`, `WS_LOOK_TURNS`) for a canvas, a page and the browser.

## What was left?
- A dialog opened over a drawer is told in the page's order, not which is on top.
- After a sign-out without Stop the last look's file stays in `data/temp` until the next look; nobody but the server reads it.
- Not tried: a question sent in the Studio (it needs a saved page and an application with page rights), the shared picture, a canvas a person draws on meanwhile.

Tests: `tests/assistant_screen_reader_test.php`, `tests/assistant_screen_direct_marks_test.php`, `tests/assistant_screen_view_test.php`, `tests/assistant_screen_look_test.php`, `tests/page_as_visitor_test.php`.

Related: docs/memory/workspace/assistant-screen-watch-hunt.md, docs/memory/workspace/assistant-screen-view.md, docs/memory/workspace/assistant-reads-drawn-page.md
