---
name: support-requests-hunt
description: Bug hunt of a customer's own support requests (2026-12-19): a blank Unicode answer, a double click sending twice, plain boxes crowding My Account fixed; what read clean and what was left
module: support_requests
---

## Which files were read?
- `support_request.php`, `includes/fn/support_requests.php`, `includes/fn/widgets_support_requests.php`, the `requests` part of `_pg_my_account_extras()` in `includes/fn/widgets_account.php`; callers in `includes/workspace/mail.php` (`ws_mail_ingest()`, `ws_mail_find_conversation()`). Tests: `tests/support_requests_hunt_test.php`.

## What was fixed?
- An answer of only no-break, ideographic or zero-width spaces passed the Reply box's check and reached the team as a blank mail: `pg_support_request_reply_check()` cuts Unicode spaces as `trim()` cuts ASCII ones.
- A double click on Send took the answer in twice (a random Message-ID each post): the Message-ID is now a hash of the request, the words and the ten-minute window, and the intake's `duplicate` counts as sent, so the second post lands on "Your answer was sent." too.
- My Account read the member's 100 newest e-mail conversations and dropped plain-box ones in PHP: a member with many mails to a plain box (sales, billing) lost their requests from the list. Plain boxes are now left out in SQL with `ws_mail_plain_box_ids()`.

## What read clean?
- Signed link: HMAC of id and creation time under `ENCRYPTION_KEY`, `hash_equals()`, a missing key refuses, a token that is not 64 lowercase hex, an array or a truncated one is refused before the read without a warning; a deleted conversation (rows are deleted, there is no merge or bin) or box, a WhatsApp/SMS or plain box, an invalid customer address: the same 404 card.
- What shows: drafts, `later`, `failed`, mails of others and answers only to others stay hidden in SQL and in `pg_support_request_item_visible()`; attachments and channel notes are never drawn.
- Reply box: the session form token (`initialize_token()` gives a guest one), the throttle (per IP, firewall counters), the length check, invalid UTF-8 (scrubbed by `pg_mail_parse()`), From and subject headers stripped of line breaks, a closed or waiting request opened again by the intake.
- Workspace off: the page and the Reply box keep working, as incoming mail does (`workflow/decisions-made-workspace-22.md`).
- Escaping of subject, names, body, links and badges in the page and the list; `no-store`, `noindex`, `no-referrer`, `DENY` framing on every answer of the page.

## What does the customer read while an answer waits for its time?
- "Open", and the last answer they can see: `pg_support_request_told()` (pure) counts only the mails the page shows, never `last_out_at` or `waiting` alone, on the page and in My Account (#22971). Before, a "Send later" answer, or a mail to a colleague only, read "Waiting for your answer" to a customer who had got nothing.

## What was left?
- The visible-mail SQL lowers the address in PHP (`mb_strtolower()`, `İ` → `i̇`) and in MySQL (`LOWER()`); for a non-ASCII address the two may differ. Not proven without a database.
- The first read by `user_id` has no index (known, `support-request-page.md`).
