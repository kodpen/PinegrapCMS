---
name: support-request-page
description: A customer's own support requests (HC4): My Account section requests, support_request.php by a signed link in the automatic answer, the mails shown, the Reply box
module: support_requests, widgets_support_requests
---

## Where does a customer see their requests?
- My Account: section `requests` and flag `has_requests` in `_pg_my_account_extras()` (signed in, any site).
- Rows: conversations with `user_id` = the member, of a support box answered by e-mail (`pg_support_request_box_shown()`: not WhatsApp or SMS, `support` not false; a switched-off box keeps showing them), last written first, 50 at most; those boxes and plain ones are left out in SQL (`pg_support_request_account_where()`, `support-requests-hunt.md`).
- Each row: subject, number `#T<id>`, "Last answer <date>" from `last_out_at` or "Not answered yet", a badge of the state. Site output in `includes/fn/widgets_support_requests.php` (Bootstrap 5.3.8); designer twin `_sdAccountRequestsHtml()` with two sample rows, section option "My requests". Opened: [[account-tickets-requests-open-blocks]].
- `user_id` is set only when the intake vouched for the sender and the account's address is proven, or a form or chat tied it (`support-form-request.md`); moves with its record (`core/record-leaves-its-account-whole.md`); an account not proven: `core/account-speaks-for-proven-address.md`.

## What is the signed link?
- `support_request.php?c=<conversation id>&t=<token>`: HMAC-SHA256 of `support-request:<id>:<created_at>` under `ENCRYPTION_KEY` (`pg_support_request_token()`), nothing stored, never expires. The creation time keeps it off a later row with that id.
- The automatic answer of a support box (`ws_mail_auto_reply()`) ends with "You can follow your request and answer it here:" and the link (`pg_support_request_auto_reply_text()`); the box's text is cut so the link always fits.
- Architect (2026-12-25, PR #20429): the link opens that one conversation for whoever holds it, signed in as anybody or not at all, whether or not the account it is tied to has a proven address. The page names no account and links to no other request; its answer is the customer's, never the signed-in visitor's.
- Wrong token, unknown id, a plain box or a WhatsApp/SMS box: the same 404 card. In `waf_credential_params()`, `waf_sensitive_scripts()`. `no-store`, `noindex`, `no-referrer`, `DENY` framing.
- Limits per address (firewall counters): 120 opens in 5 minutes, 20 answers an hour (`pg_support_request_throttled()`).

## Which mails does the page show?
- `pg_support_request_item_visible()` (pure): a mail in whose From is the customer's address; a mail out whose To or Cc holds that address and whose `send_state` is '', `queued`, `sent` or `external`. Drafts, `later` (Send later and Undo send), `failed`, mails of other people and answers only to others stay with the team; channel notes are never read. Newest 200 of those (`pg_support_request_items_where()` in SQL), drawn oldest first.
- The team's answers keep their links and lines (`pg_support_request_text_html()`, from `body_html`); a customer's mail has no link: its sender can be forged.
- State words: Open (teal), "Waiting for your answer" (amber, status `waiting`), Closed (gray).

## What does the Reply box do?
- POST with the form token, at most 10,000 characters; Unicode spaces alone are an empty answer.
- `pg_support_request_reply()` builds a plain-text mail (From the customer, To the box, `ws_mail_reply_subject()` with `[#T<id>]`, other tags cut) and hands it to `ws_mail_ingest()`: it threads back by the tag, opens a waiting or closed request again, and notices and rules follow. Then a 303 back with "Your answer was sent.".
- Message-ID: a hash of request, words and ten-minute window (`pg_support_request_reply_message_id()`): a double click is a `duplicate`, counted as sent.
- An intake's refusal is logged; the page says so.

## Tests?
- `tests/support_requests_test.php` and `support_requests_hunt_test.php`.

Related: docs/memory/workspace/support-form-request.md, docs/memory/workspace/mail-status.md, docs/memory/workspace/mail-support-box.md
