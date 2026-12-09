---
name: workspace-message-highlights-guest
description: Readers' highlights made "For everyone" on the Workspace guest page (#14665): which rows, one read, placed in the guest's text, drawn read only
---

## Which highlights does a guest see?
- The "For everyone" (`all`) rows of the messages the guest page lists, read in one query for the page (`ws_highlights_everyone_rows()` in `includes/workspace/highlights.php`, called by `ws_guest_messages()`); never a "For me" row.
- `ws_highlights_guest_list()` (pure, `tests/workspace_guest_highlights_test.php`) keeps those whose quote is found at its occurrence in the text the guest page draws, so words drawn only for the team (a mention the guest page resolves otherwise) never reach the guest. It sends no rights and no user id.

## How are they drawn?
- By the panel's own drawing, `drawReadOnly()` in `assets/js/workspace_highlights.js`, which `workspace_guest.min.js` now carries before `workspace_guest.js`: the same `<mark class="ws-hl">` in the maker's colour (`data-ws-tone` from the maker's tone), the maker's name and the note as the mark's title.
- Read only: no bar on a selection, no card, no Remove, no note form, no keyboard stop. Styles in `assets/css/workspace_guest.css` (`.pg-guest-body .ws-hl`).

## When does a change show?
- On the guest page's next poll: making or removing an `all` highlight stamps the message (`ws_message_touch()`), which changes the guest page's signature and redraws the messages.

## Why was this fixed?
- Bug #14665: a member's "Highlight for everyone" was seen by members but not by a guest reading the same room through its share link; the guest page drew only the writer's own `==x==` highlight.

Related: docs/memory/workspace/workspace-message-highlights.md, docs/memory/workspace/guest-page-content.md
