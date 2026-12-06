---
name: bug-hunt-areas-mail-imap
description: Bug hunt of Workspace mail reading and answering (IMAP client, fetch, reply, settings), 2026-12-05, #13744: four faults fixed; what read clean, what was left
---

## What was the area?
- `includes/fn/imap_client.php`, `includes/workspace/mail_fetch.php`, `mail_reply.php` and `mail_settings.php`, with their tests. The client and `mail_settings.php` had hunts before (`bug-hunt-areas-incoming-mail-parse.md`, `bug-hunt-areas-workspace-mail-settings.md`), so the read went mostly to the fetch and the answer.

## What did it fix? (#13744, tests/workspace_mail_imap_hunt_test.php)
- A move to the read-mail folder the server refused (a folder not on it) passed silently: the mail stayed unread in the inbox, the box showed Reading. Now the run's `move_folder` error (`ws_mail_fetch_after()`).
- `\Deleted` mail not yet expunged was read: mail deleted in a mail program reached the channel, and a renumbered folder moved again the originals a COPY move left. Both searches ask for `UNDELETED`.
- A bounce report read again (behind a held mail, or by a renumbered folder's date search) was recorded again each minute; a soft one blocked the address. `ws_mail_fetch_bounce_known()`.
- A sender over the hourly limit had every mail downloaded and held each run, spending the 25 downloads; other mail waited hours. Its later mail in the run is held without a download (`ws_mail_fetch_step()`).

## What read clean?
- The client: the tokenizer, FETCH maps, SEARCH and SELECT parsing, the UID set, the sign-ins, MOVE and its fallback, APPEND, LIST and the sent folder pick, modified UTF-7.
- The fetch: the lock, the plan and cursor (held, cap, reset, gone UIDs), known Message-IDs, the stop on `no_channel` / `not_saved`, the position kept on a failed run.
- The answer: subject and tag, threading headers, quote, Reply to all's others, the route, the copy plan and the copy, the record and the card's touch.

## What was left?
- The main folder's position does not start again when the server, user or folder changes; a new folder with the same UIDVALIDITY would skip mail below the old position. Rare (UIDVALIDITY differs between folders on common servers); a reset would bring in mail since the box was added.
- References keeps the newest 20 IDs, not the root one (documented in `mail_reply.php`).
- More than 100 held mails in a row still keep newer mail out of the run's look until the hold ends.
- `ws_mail_box_check_line()` draws a too-large read as an error, but only on the old card branch of `ws_mail_settings_card()` (no form), which no caller reaches: dead code, not a fault, left to an audit.
- No IMAP server was reached (port 993 closed in the cloud session).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-fetch.md, docs/memory/workspace/mail-imap-client.md
