---
name: mail-fetch-position
description: A Workspace mailbox's IMAP read position (uidvalidity, last_uid): where a read leaves it, when it is not stored, and which box saves drop it
---

## Where does the position stop?
- `ws_mail_fetch_cursor()`: `last_uid` moves over a row of finished UIDs only; a held or not reached mail keeps it before that mail. A fresh position starts before the first candidate, or at UIDNEXT − 1 when the date search found nothing.
- No UIDNEXT and nothing found: no position stored (`ws_mail_fetch_position_known()`).
- Written even when the run fails; taken mail not yet marked counts as not reached (`ws_mail_fetch_unmarked()`, `mail-imap-hunt.md`).

## Which mail does a read by date leave out?
- Old mail that was in the folder at its start (#19126). An account filled with copies of old mail often dates each copy on the day it was made, so the search by date finds years of it, and the UID reads after it went on through the rest.
- `ws_mail_fetch_import_of()` keeps `settings.import`: `until`, the highest UID there then, and `before`, `ok_at` (else `created_at`) less `WS_MAIL_FETCH_LATE` (7 days). A mail up to `until` whose own Date is before that is `imported`: passed over, not marked, not downloaded. One without a Date, or put into the folder later, is read.
- Test connection moves `ok_at` only for a box that has a position, so the read by date reaches back to the last real read.

## Which box saves drop the position?
- A save that changes the server (host, any case), the sign-in user, the connected account or the folder writes `uidvalidity` and `last_uid` back to 0 (`ws_mail_box_position_resets()` in `ws_mail_box_save_write()`, #16172): the next read searches by date as after a renumbering, also when the new folder has the old UIDVALIDITY. Mail already held is known by its Message-ID. Other saves keep the position.
- The Sent folder has its own position and rule (`ws_mail_sent_position_resets()`, `mail-sent-folder.md`).
