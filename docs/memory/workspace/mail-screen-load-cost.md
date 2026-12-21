---
name: mail-screen-load-cost
description: What messages_mail.php (Incoming e-mail) costs on load, measured on a sandbox: no wait for the mail server, 219 queries to 84, and the two queries that need an index
---

## Does opening the screen wait for the mail server?
- No. `messages_mail.php` opens no IMAP connection, with or without `?conversation=`: a box is read by the job and by the Check e-mail button (`ws_mail_check`, through `api.php`, which the performance monitor does not measure). So the whole time of a slow `messages_mail.php` hit in the Performance Log is the page's own: its queries, its PHP and any wait for the session lock.

## What did it cost, and what does it cost now?
- Sandbox (MariaDB 10.11 on the same machine, opcache on): 8 boxes with two routes each, 30 channels, 20,000 conversations, 80,000 mails, 50 rows drawn. Queries / time / CPU, from the Performance Log's own table:

| View | Before | After |
|---|---|---|
| Incoming | 219 / 405 ms / 22 ms | 84 / 389 ms / 20 ms |
| Incoming, a conversation open | 231 / 403 ms / 22 ms | 95 / 397 ms / 19 ms |
| Blocked e-mail | 220 / 1750 ms / 23 ms | 76 / 1729 ms / 18 ms |
| Drafts | 152 / 384 ms / 19 ms | 78 / 372 ms / 17 ms |

- The sandbox's time barely moves, since a small query costs 0.1 ms there. Where one takes 4 to 25 ms (`platform/database-answers-slowly.md`), the 135 queries saved are 0.5 to 3.4 s of every opening.

## What was cut?
- A query a channel: the tab's gate, the list, the toolbar's buttons and the menu's count each asked `ws_channel()` and `ws_channel_membership()` one channel at a time, and the list once more for every row. `ws_mail_list_hold_channels()` reads them at the start in four queries, and `ws_channels_hold()` (`access.php`) makes both functions answer from them.
- A query a holder: `ws_mail_list()` reads the page's holders with one `ws_people()`, its channels with one `ws_channels_by_ids()`; Load more and the dashboard's card gain this too.
- The Mailbox and Kind selects read the same boxes twice: now `ws_mail_list_box_rows()`, once.
- Blocked e-mail read a page of conversations it never drew.

## When may a screen call ws_channels_hold()?
- Only in a request that changes no channel: a held row is not read again. Elsewhere use `ws_channels_by_ids()`, which holds nothing. Memberships follow `ws_channel_membership_forget()` as before.

## What is left?
- The unread count of the menu (`ws_mail_unread_count()`, on every panel page of a mail reader): 320 ms of the 390, one query that reads every mail of the open conversations. Rewriting `MAX(id)` as `EXISTS` gained nothing; an index on `ws_mail_items (conversation_id, direction, id)` brought it to 32 ms.
- The Blocked view's own query: 1,319 ms, for want of an index on `ws_mail_items (box_id, blocked_at)`; with it 0.2 ms.
- Both are schema changes, asked of the architect in the PR; neither is there yet.
- Sent (about 360 ms) and a search (about 1.2 s, `LIKE` over the mails' text) read many mails by what they do.
- On other panel pages the menu's count still sends a query or two a channel (`ws_mail_list_channels()`, `ws_mail_list_visible()` in `frame.php`); `ws_channels_by_ids()` is there for them.

## What would a report have had to hold?
- The queries and CPU beside a slow screen's time: they would have told the queries from a wait without a sandbox.

Tests: `tests/workspace_mail_list_test.php` (held channels send no query, no row read alone).

Related: docs/memory/platform/database-answers-slowly.md, docs/memory/workspace/mail-list.md, docs/memory/workspace/workspace-screen-load-cost.md
