---
name: personal-data-export-support-requests
description: The personal data export's conversations of every mailbox (support requests, e-mail, SMS, WhatsApp): whose they are, a row, and a mailbox the maker cannot open
module: privacy_export_mail, privacy_export
---

## Which sections are there?
- `support_requests`, "Support requests": the conversations of support boxes (`ws_mail_box_is_support()`). `conversations`, "E-mail, SMS and WhatsApp conversations", right after it: those of every other mailbox the Workspace reads. Both keys are the file's format, pinned by `tests/privacy_export_test.php`.
- Read by `pg_privacy_export_conversations()` in `includes/fn/privacy_export_mail.php`, loaded only while a pack is built.
- A request is a conversation of a support box, not a record of its own (`workspace/support-requests.md`). On an erasure every conversation stays (`workflow/decisions-made-workspace-28.md`).

## Which conversations are the person's?
- Those whose `customer_email` is one of the person's addresses, whose `customer_phone` is one of their own numbers (`personal-data-export-messages.md`), or whose `user_id` or `contact_id` is one of theirs. A shared address or number goes by who is ticked.

## What if the person who makes the export cannot open the mailbox?
- Architect (2026-12-26): the conversation is listed with its dates, the mailbox and the person's address, without subject and text, and the file says so in one sentence. It holds for support boxes too.
- "Can open" is `ws_can_read_channel()` on the conversation's channel, for the account that makes the export (or sends the person's download link). No such account, no Workspace or no channel: closed.
- Such a row comes from `pg_privacy_export_closed_row()`: number, box, address, number, times and `without_text: true`; a new column is left out until it is named there. Its mails and files are not read at all.
- The sentence is `closed_conversations` in the JSON, a line in the PDF summary and on the screen (`pg_privacy_export_conversations_line()`).
- `whatsapp_received`, the answers in `sms` (`kind` reply) and the Workspace's mails in `mail` (`mail_type` workspace) repeat a mailbox's messages and follow the same rule (`pg_privacy_export_mailbox_sections()`): closed, a row keeps its id, number or address, times and `without_text`. The channel is the conversation's; for a message no conversation holds, every mailbox of its kind has to be open; with no such mailbox (WhatsApp without a Channel) the row is given.
- One function answers for all: `pg_privacy_export_open_channels()`.

## What does a row carry?
- `pg_privacy_export_request_row()` (pure): `number` as the customer sees it in a subject (`#T<id>`), `box` (the box's name), then id, box_id, subject, status, customer_email, customer_name, contact_id, user_id and the times `first_in_at`, `first_reply_at`, `last_in_at`, `last_out_at`, `closed_at`, then `mails`.
- `mails`: the conversation's `ws_mail_items` in and out (an automatic answer included), drafts (`send_state` draft) left out: id, direction, from, to, cc, subject, `body_text`, sent_at, created_at. Not read: the kept HTML, raw file, headers, `auth`.
- A mail with files has `files`: name, description and size of each (`pg_privacy_export_mail_files()`). The other sections give a row's `file_id` or `attachment_file_id` a `file` with the same three (`pg_privacy_export_name_files()`).
- The team's notes under a request are channel messages, never mails, and are never read. Each section is cut at the row limit like the others; mails at 20 times it.
- Tests: `tests/privacy_export_mail_test.php` (open, closed and mixed mailboxes).
