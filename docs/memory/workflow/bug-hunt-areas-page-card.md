---
name: bug-hunt-areas-page-card
description: Bug hunt of the card of a live page in the conversation (page_card.php, workspace_page_card.js), 2026-12-08: five faults of the card's script fixed, what read clean, what was left and why
---

## What was the area?
- Given by a coordinator on 2026-12-08: what the browser needs to draw a live page's card (name, maker, "Edited by", Undo, the frame's address and sandbox), a version's source for View source, Undo of an agent's edit, the card's script and the frame it opens. Start files `workspace/agent-page-card.md`, `workspace/agent-page.md`.
- Read: `includes/workspace/page_card.php`, `assets/js/workspace_page_card.js`, `tests/workspace_agent_page_card_test.php`; `page.php`, `live_page.php`, `ws_page_source` and `ws_page_undo` in `actions.php`, the canvas route's Undo in `api_canvases.php`, `ws_canvas_part_message()`.

## What did it fix? (tests/workspace_agent_page_card_test.php)
- A second drawing of the same message took the running page away: the channel's Files list draws its messages again, and `card()` started the page in the new copy whenever one was open, so opening Files left the conversation's card empty with its button reading "Close". The card now opens the page again only once the old card has left the document (an edit or Undo redrew it); a copy beside it leaves the page where it runs.
- A card whose page was closed from another drawing (its Open pressed there, or the shell's stop) kept reading "Close": `close()` now calls the opening card's `onClose`, which sets its button back to "Open page".
- View source's Copy did nothing on a site without HTTPS (no `navigator.clipboard` outside a secure context) and gave no word. `copySource()` copies through a field inside the drawer there or when the browser refuses, and selects the source to copy by hand when even that fails (the same way as `copyText()` in `workspace.js`, which `featureHelpers()` does not hand the card).
- After the first Open, the Open/Close button's icon carried `me-1` beside the look button's own gap, so its icon stood further from its word than any other button's.
- View source: picking another version before the first answer came could leave the older answer drawn under the newer picker; an answer to an older request is now dropped.

## What read clean?
- `ws_page_card_state()`: the maker from the first version, "Edited by" only for an agent's version after the first, ended by a restore (Undo and the joined card's Put back both write `restore`); `can_undo` follows `$can_post`, which is already false for a message in an earlier version of the conversation.
- `ws_page_undo()`: 403 without the right to write, 409 unless the newest is still the edit the card showed; the version before is always the one before (the first and the newest 19 are kept); the restore keeps the maker and the libraries.
- `ws_page_source()`: version 0 is the newest, an unknown or pruned version answers "That version could not be read."; any reader of the channel, deleted messages refused.
- The frame: `live_page.php` beside the panel, sandbox `allow-scripts` from the server; the full-screen layer stays above the document when the root goes full screen (checked in Chromium).

## What was left, and why?
- A redraw of an open card (a reaction, an edit) still loads the page again and loses what was typed in it: an iframe moved or rebuilt always reloads, and `agent-page-card.md` names this as the card's way.
