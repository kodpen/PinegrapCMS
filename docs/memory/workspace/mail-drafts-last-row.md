---
name: mail-drafts-last-row
description: Incoming e-mail, Drafts view: what the list says once its last draft was deleted or sent, where the words come from, and how the screen's other lists become empty
---

## What does Drafts show when its last draft goes?
- "No draft.", or "Nothing matched your search. Try fewer or different words." while the address holds a search: the words `ws_mail_drafts_view_html()` draws over an empty view. Before, the rows' place stayed blank under the introduction until a reload.
- `gone()` in `draftAction()` (`assets/js/workspace_mail.js`) writes them for Delete and for a sent draft. The texts are `draft_none` and `search_none` of `ws_mail_screen_js_strings()` (`mail_pane.php`); change them together with the server's (`tests/workspace_mail_drafts_screen_test.php` compares the two).

## Why does the script write them, not the server?
- `ws_mail_rows` with `whole=1` answers no list for Blocked and Drafts (`ws_mail_rows_answer()`), so `refresh()` changes nothing there.

## How do the other lists become empty?
- Incoming, Sent, Not sent and All: a change in the pane calls `refresh()`, and Remind me later calls it when the last row left, so the server's "No e-mail conversation matches." is drawn.
- Blocked: "Move to the inbox" leaves the page for the conversation; no row is taken out in place.

## What is left?
- Undo of a sent draft (`mail-undo-send.md`) opens its form again, but its row comes back to Drafts only when the page is read again; until then the list may say "No draft.".
- The view lists 100 drafts at most: a person who deletes all 100 in one go sees the words until the next reading brings the rest.

Related: docs/memory/workspace/mail-drafts.md, docs/memory/workspace/mail-screen-pane.md
