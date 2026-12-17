---
name: mail-imap-hunt
description: Bug hunt of how a Workspace mailbox is read over IMAP (imap_client.php, mail_fetch.php, mail_sent_folder.php): the faults fixed, what read clean, what was left
module: imap_client
---

## What was read?
- `includes/fn/imap_client.php` whole; `includes/workspace/mail_fetch.php` whole; `mail_sent_folder.php` whole; `ws_mail_box_login()`, the box check and the box save in `mail_settings.php`; the ingest in `mail.php` only at the hand-over (`ws_mail_hash()`, its duplicate answer).
- Tests run: `imap_client_test.php`, `workspace_mail_fetch_test.php`, `workspace_mail_imap_hunt_test.php`, `workspace_mail_sent_folder_test.php`. No IMAP server was reached (no port 993 in the cloud).

## Which faults were fixed?
- A fresh position (first read, or UIDVALIDITY changed) whose date search found nothing, on a server that sent no UIDNEXT, stored `last_uid` 0: the next runs read the whole folder from its first mail. Now nothing is stored and the next run searches by date again, as the Sent folder already did (`ws_mail_fetch_position_known()`).
- Mail taken in a run whose session then broke (a timeout on a later download) was passed by the position but never marked `\Seen` or moved: it stayed unread, or in the folder of a box that moves read mail, for good. Now it counts as not reached (`ws_mail_fetch_unmarked()`) and the next run takes it by its Message-ID without a download and marks or moves it.
- A download started with seconds of the 15 s budget left ran into the deadline, so the run failed on `timeout` instead of finishing. Now no download starts with less than `WS_MAIL_FETCH_KEEP` (3) s left; the rest waits for the next run.
- One command's whole response was not limited, only each literal: an answer could fill PHP's memory. Now `PG_IMAP_MAX_RESPONSE` caps it (`mail-imap-client.md`).

## What read clean?
- Lines split across reads and a CRLF at a buffer edge (`fgets` until the line feed), literals read by byte count, a literal over the limit refused before it is read, `{N}` with a huge number.
- A tagged NO or BAD is never success; an untagged BYE then a closed stream is `closed` with the BYE's words; an unknown tag or an unasked `+` breaks the session.
- Sign-in: AUTHENTICATE PLAIN in base64, LOGIN with quoted or literal astrings, LOGINDISABLED, XOAUTH2's error challenge; the password or token never reaches `error` / `detail` (only the server's status words, cut to 200 bytes).
- Folder names: modified UTF-7 with `&-`, quotes and backslashes escaped, a LIST name used as the server spells it.
- TLS: implicit TLS only, certificate and name checked, no plaintext fallback, the address checked once and pinned.
- `\Seen` is set only after the ingest took the mail (`BODY.PEEK` everywhere); held mail stays untouched; the Sent folder is opened with EXAMINE and keeps its position on failure.

## What was left, and why?
- A box whose host, user or folder is changed keeps `uidvalidity` and `last_uid` (only the Sent position resets on save). When the new folder's UIDVALIDITY happens to match, mail under the old `last_uid` is never read. Resetting it makes the next read search from the box's `created_at`, so where a changed box starts reading is a product question: left for a decision.
