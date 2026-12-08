---
name: bug-hunt-areas-board-share-link
description: Bug hunt of the read-only share link of a channel's board (BD12, 2026-12-08): one look fault fixed on the shared page, what was read clean, the screens opened on a sandbox
---

## Which area was hunted?
- The read-only share link of a channel's board (plan workspace-board-depth step BD12, #14052): `includes/workspace/share_links_board.php`, the board parts of `share_links.php` and `api_share_links.php`, `workspace_share.php`, `assets/css/workspace_guest.css`, the share functions of `workspace_board_channel.js`, the action `ws_share_link_board_make` in `actions.php`, the step 11.0.318 (read only).
- The behaviour is the owner's (`decisions-made-workspace-62.md`): no fault was looked for in what it settles.

## What did the hunt fix?
- On a desktop browser the shared board page had a grey band about 15 px wide down its right edge. Bootstrap keeps `scrollbar-gutter: stable` on html, and the gutter painted the guest body's grey (`--pg-bg-1`) beside the white page (`.pg-sb`). Now `body.pg-guest:has(> .pg-sb)` takes the page's colour. A phone's overlay scrollbar never showed it.

## What was read clean?
- Who makes one: `ws_share_link_board_can_share()` refuses a direct message and a mailbox's room (nobody manages them), a guest room and a discussion (no board); an application key in an agent channel needs its allowed agent row. The panel action, the API and its dry run run the same check.
- The page: `ws_share_link_board_card()` keeps only its whitelist; the board read for it carries covers, fields and links, none of which reach the HTML. No face, name or `title` with the switch off. Labels carry no personal ones (a label is the team's or the channel's).
- `show_people` over the API: the router turns "false", "0" and "off" into false before `!empty()`.
- The state: revoked, expired, closed for an archived or gone channel or one without a board; a closed link writes no line when taken back; a board's line goes to the channel itself (message_id 0). Channel info's Sharing rows are read, not pressed, so message 0 is never opened.
- The migration step keeps every enum value and the default (SHOW COLUMNS gives it unquoted).

## What was opened on a sandbox?
- `workspace.php?channel=1&view=board`, light and dark, 1,440 and 390 px: the "⋯" menu (Task fields, "Share the board…"; with a link open its two lines and Stop sharing; the phone's sheet), the "Share the board" window, the address window with Copy.
- `workspace_share.php?t=…`, the same four: four columns, an empty one, a done card, a late and a soon chip, steps, four labels ("+1"), two faces; switch off with no faces; an 80-character channel name (cut with an ellipsis on the phone); the phone's column pill and its list. No PHP notice, no console error, no sideways scroll.

## What was not run?
- Two quick presses of Create could pass the one-open-link check together (check then insert); the window closes on the first press, so it was not chased.
