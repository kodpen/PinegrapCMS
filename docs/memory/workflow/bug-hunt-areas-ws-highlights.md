---
name: bug-hunt-areas-ws-highlights
description: Bug hunt of Workspace message highlights, 2026-12-05, #13581: five faults fixed (scope change, card note, My highlights counts and chips, selection bar), what read clean, what was left
---

## What was the area?
- Given by a coordinator on 2026-12-05 (instead of the 404 log, hunted that day by #13553): `includes/workspace/highlights.php`, `api_highlights.php`, the `ws_highlight*` actions in `actions.php`, `assets/js/workspace_highlights.js`. Start file `workspace/workspace-message-highlights.md`.

## What did it fix? (#13581, tests/workspace_highlights_hunt_test.php)
- In an archived channel (or an earlier version of a conversation) its maker could press "Highlight for me" on his own "For everyone" highlight and so take it away from everyone, though Remove is refused there. `ws_highlight_make_check()` now refuses that change ("You cannot remove this highlight.").
- The card offered Add note / Edit note on every highlight of his, also where the server refuses the note (his "For everyone" one where he may not react), so the save ended in an error. The panel rows carry `can_note`, as the API's already did, and the card reads it.
- My highlights' chip counts, and Select all's "Remove (n)", counted his highlights on channels he no longer reads (his "For everyone" ones stay there), which the list never shows. `ws_highlights_mine_counts()` counts only readable channels.
- A selection dragged past the last word of an edited message ends in the "(edited)" mark and got no toolbar. `selected()` reads such an end as the text's end (`spanOf()`).
- My highlights' chips All, Everyone, Only me stood beside an empty segmented frame instead of inside it.

## What read clean?
- Plain text and occurrence twins (server and browser), the limits, the same place twice, removal rights and the API's own-session gate, `me` rows never reaching another reader or an application key, cleanup on delete, edit, purge, reach lost and a removed person.
- A past message: the payload's `can_react` already excludes it, so the bar offers only "for me" there.

## What was left?
- My highlights reads at most five pages of rows on unreadable channels for one page; past 250 such rows in a row the list ends without "Show more". Rare under the 2,000 limit.
- A mail message: the card's kind word ("E-mail") is in the server's plain text but moved out of the body on screen, so the API's `highlight_text` differs from the screen for mail.
- An edit compares the editor's rendering, so a quote across a mention chip another reader sees under a different name can be dropped.
