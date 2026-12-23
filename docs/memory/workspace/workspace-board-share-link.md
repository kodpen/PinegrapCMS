---
name: workspace-board-share-link
description: The read-only share link of a channel's board (BD12): the board row of ws_share_links, show_people, who makes one, the "⋯" menu, the page, its whitelist and its faults
---

## What is stored?
- A `ws_share_links` row of kind `board` (step 11.0.318, `upgrade_2026_11_0_ws_share_links_board()`): `channel_id` the channel, `message_id` 0, `item_id` the channel's id; `show_people` 1 when the dialog's "Show people's names" was on, 0 by default.
- Owner (2026-12-06): both parts approved with the step (`workflow/decisions-made-workspace-62.md`). The step reads the enum and keeps every value in it before adding `board`.
- Days, taking back, the count of opens, the 200 open links a channel and the conversation's line are the share links' own (`share-links.md`). One open link a board.

## Who makes one?
- In an agent channel who may post in it; in any other channel who manages it (`ws_share_link_board_may_share()`, pure). Never where `ws_channel_board_available()` is false: a guest room, a discussion, a direct message.
- An application key: in an agent channel it needs an allowed agent row; elsewhere the person it acts for must manage the channel.
- Panel action `ws_share_link_board_make` (channel_id, days, show_people); API `POST /workspace/channels/{id}/share-links` (`workspace.share_links.board`, dry run, `url` redacted on a retry). Both run `ws_share_link_board_make_check()`. Taking back is `ws_share_link_revoke` / `POST /workspace/share-links/{id}/revoke`, unchanged.

## Where is it on the screen?
- The Board tab's toolbar ends with a round "⋯" (`boardMenuButton()` in workspace_board_channel.js) after "New task", in the phone's head row too. Its rows come from `boardMenuRows()`: "Share the board…", or while a link is open a two-line entry "Shared by link until <date>" / "opened n times" and "Stop sharing" (rose, asked once). The button hides while the menu has no row.
- A second row (BD10b's "Task fields") is put in `boardMenuRows()` before the share rows; a leading hairline is dropped.
- The board's read (`ws_channel_board` action) carries `share` (`ws_share_link_board_menu()`): `open` (id, until, opened, show_people, can_revoke) or null, and `can_make`. Never the address.
- The dialog is the share links' own: the line of what it shows, "Ends after" 1, 7 (pressed), 30 days, the switch with "Off: cards show no faces and no names.", Create; then the address once with Copy and "Shown once. Anyone with this address can read this board until <date>.".

## What does the page show?
- `workspace_share.php` with the share links' headers: a slim head (the channel's name, "Read only", "Ends on <date>") and the columns "by status" in the board's order, each with its dot, name and count of every task; a part says "499 of 840 tasks". On a phone one column a time, picked by a pill (`<details>` of anchors, CSS `:target`), no script.
- A card: number, title, labels (three, then "+n"), due chip, steps bar. Faces only with `show_people`, as initials with the name in `title`, never the picture's address.
- Never: description, notes or their count, files or their count, cover, priority, a field's value, tagged records, a task's or person's id. `ws_share_link_board_card()` is a whitelist; tests lay the page's HTML against those words.
- The body takes the page's colour, or the gutter shows grey.
- The board is read with a channel member's eyes (`ws_share_link_board_reader()`, its owner first): a channel's tasks are seen by whoever reads the channel. No member reads it: the 404.

## What does a fault answer?
- The share links' one 404 line "This link is not valid." for a guessed token (a firewall offence), an ended link, one taken back, an archived or gone channel, a channel without a board (`ws_share_link_board_state()`, pure). A private channel's board is shared as any other: the token is the credential, and only who manages the channel makes one.

## Where else does it show?
- Channel info's Sharing of an agent channel lists an open board link as "the board of #name" with the kanban icon.
