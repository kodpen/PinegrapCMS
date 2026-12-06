---
name: workspace-screen-bar-notes-data
description: The one-line bar and empty screen of My Notes (startNotes(), its phone row of RL10, "⋯" with the order, Pin, Import, Export all) and Data (ws_wtable_list_bar(), ws_empty_screen_html())
---

## What does My Notes' bar hold?
- `startNotes()` in `assets/js/workspace.js`, the rule of `workspace-screen-bar.md`: New note (filled); My highlights and Lock (`PGWsNoteLock.button()`, ghost, via `PGWsKit.lookButton`); the grow slot; the search (`barSearch()`); "⋯" (`pg-icon-button`).
- "⋯" holds Sort by (Last changed, Name, Created; `workspace-notes-list-layout.md`), then Pin to the menu or Unpin from the menu (once `ws_notes` says `menu.ready`), Import (`CFG.notes_import`), Export all (`CFG.urls.notes_export`). It is always shown, since the order is in it. The pin's call, toast and menu row are as before.
- Under 576 px (RL10, board L1 of the rounder look): the frame is `.pg-round` and the bar `.ws-bar-list`, one row of the round filled New note (`.pg-icon-button-fill.ws-bar-new`, named in `title` and `aria-label`), the search taking the free width ("Search") and "⋯". My highlights and Lock are `d-none sm:d-inline-flex` and stand first in "⋯" with their icons and words; Lock's item clicks the hidden Lock, whose menu then opens under "⋯" (`node.wsAnchor` in `workspace_note_lock.js`).
- With no note at all (`showList()`), `barNone()` hides both New note buttons (`hidden`, which outweighs the display utilities): the empty card's New note, a filled pill (`emptyScreen()`'s `fill`), is the one "new". The first note brings them back.
- Under 576 px an open note (or My highlights, the lock's pane) takes the screen: `#ws-root.ws-nb-open > .ws-bar-frame` is not drawn, the note's head (Back, title, state, "⋯") is the top line; the bar stays over the empty card (`.ws-bar-none`).

## How is My Notes' empty screen drawn?
- In the list's pane, once: with no note, `emptyScreen()` in a `pg-card` (amber `bi-journal-text`, "No notes yet", the sentence `notes_intro`, New note). The Mine and Shared with me sections stay under it, so New group stays reachable.
- A search that finds no note: `barEmptyFound()` with "No note matches." and Clear, which empties the search and loads again.

## What does Data's bar hold?
- `ws_wtable_list_bar()` in `includes/workspace/wtable_list.php`, printed by the server in a `.ws-bar-frame.pg-round`, no longer `#button_bar` (its id rules wrap the line and outweigh `.ws-bar`): New table (filled), Import from file (quiet), both from 576 px.
- Under 576 px (RL8, board L1, `.ws-bar-list`): the round filled New table (`ws_bar_new_html()`), the search taking the free width, the views' select (as wide as the chosen view) and "⋯" (`ws_more_menu_html()`) with Import from file and Deleted tables. No button floats over the page (`.ws-wt-fab` went, #13222); an empty list's bar has no New table.
- Then the scopes with their counts as `pg-seg` links plus a `select[data-ws-bar-go]` the stylesheet shows when narrow (a script in `workspace_wtables.php` goes to the chosen address); the grow slot; the list's search (`data-pg-list-search`); Deleted tables as `pg-icon-button`, its count in its name.
- In the deleted view no scope is pressed (each leads back to its list), the select names Deleted tables and the icon button is pressed, leading back to the tables.
- No table yet: `ws_empty_screen_html()` (`includes/workspace/screen.php`, the PHP twin of `emptyScreen()`), amber `bi-table`, New table as its filled pill, the one "new" on the screen (RL8). A search finding nothing stays the list driver's own line.

## What was kept?
- Every address (`?scope=`, `?view=deleted`), the list's sort and saved choices, every button and menu item; only their places changed (#11214).

## What pins it?
- `tests/workspace_wtable_list_test.php` (`test_ws_wtable_list_bar`), `tests/workspace_canvas_phone_test.php`, `tests/workspace_note_list_test.php` (`test_workspace_notes_bar_rounder_look`).
