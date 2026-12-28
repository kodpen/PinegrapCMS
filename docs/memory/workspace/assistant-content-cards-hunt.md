---
name: assistant-content-cards-hunt
description: Bug hunt of the content changes an assistant proposes on a card (pages, menus, short links, folders, groups, glossary, campaigns): fixed, read clean, left
---

## What was fixed?
- A card printed a bare number for the page, menu, parent item, folder and short link destination. It names them now, the old one too, to a reader who may open them (`ws_change_points_to()`, `ws_change_point_show()`; `workspace-change-names.md`). Zero reads "None".
- A page drawn as a tag hid the page it replaces: the entry's `was` tells `workspace.js` to print it.
- A menu item given an address loses its page, and the other way round. The card did not say so and Undo did not give it back: `ws_ai_content_menu_link_fill()` adds the other field, and the address as it is stored.
- A page closed to search engines leaves the site map, one opened again follows its links: `ws_page_reach_search_fill()` adds the switch to the card, so Undo returns it.
- An address, name, term or campaign subject too long for its column was cut in silence; the field's `'whole'` option refuses it.
- The card of a deleted menu item names the items under it, ten at most and the number of the rest (`ws_ai_menu_use_under_said()`).
- A short link typed as an address shows the name it opens under, and takes the lengths of the short links screen (`pg_short_link_name_max()`, `pg_short_link_url_max()`).
- A campaign without a start time read 1000-01-01 on the card; it reads "(empty)".

## What was read and found clean?
- A record changed, binned or deleted between the proposal and Apply; Apply pressed twice; a folder with contents; a short link in the Recycle Bin; a group's members (one shared writer with the screen, opt-out kept).
- The writers of pages and folders against their screens: log, search keywords, score, redirect of an old address, event.
- A failed query: `db()` ends the request, so a writer that does not read its answer cannot say done (`includes/fn/core.php`, `pg_db_run()`).

## What was left?
- A short link given another kind of destination empties the old one's columns; its card says the kind changes, not the old destination.
- Undo exists only for a change an agent or an assistant's job applied at once, never for one a person applied.

## Where is it tested?
- `tests/workspace_ai_content_cards_test.php`.

Related: pinegrap-ai-content-writes.md, pinegrap-ai-translation-writes.md, pinegrap-ai-campaign-writes.md, workspace-change-names.md
