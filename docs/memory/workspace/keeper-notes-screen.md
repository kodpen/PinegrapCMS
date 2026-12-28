---
name: keeper-notes-screen
description: "Notebook" on the Site keeper's screen (site_keeper_notes.php): a fold a page with its size, its lines and what each is, a paused kind of change, removed lines, how one card is drawn anew
---

## What does it show?
- A fold a page of `ws_keeper_notebook()`, the common one first, with how full it is; the newest line first. Under a line: its kind, matter, record (kind and number, no title), day, and "Written after reading words from outside your team" where the line has that mark.
- The lines are the assistant's words: always `h()`, never rendered as Markdown or a link.
- A page with a kind of change that people undid in two runs says that it is paused, and that deleting one of the lessons lets it go on (`ws_keeper_paused_of()`).
- "Removed lines": why each went (`ws_keeper_notes_why()`; a new reason of the upkeep needs its words there, a test asks), "Put this line back", "Delete".

## What do the buttons do?
- Panel actions `ws_site_keeper_note_delete` and `ws_site_keeper_note_back` with the line's number in `key`. "Delete" asks first, as it is for good.
- They answer `part`, `html` and `said`: the script draws that card alone anew, keeps its folds open by their ids and puts the focus on its heading. A person who clears ten lines opens the page once. The next card with small acts takes the same way (`data-ws-keeper-part`).

Tests: `tests/site_keeper_notes_test.php`.

Related: docs/memory/workspace/site-keeper-notebook.md, docs/memory/workspace/site-keeper-upkeep.md, docs/memory/workspace/keeper-running-screen.md
