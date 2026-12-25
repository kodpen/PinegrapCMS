---
name: form-answer-both-places
description: A form that opened a support request: "Answered" follows the newest word of the submission and of the request, and a reply from the Reply card or the API is written into the request too
module: form_reply
---

## When is a submission with a support request "Answered"?
- The newest word of both places decides, in their order in time: a published comment or reply on the submission, a mail that came in to the request, an answer that left from it (architect, 2026-12-24, reading `workflow/decisions-made-product-303.md`). One expression, `pg_form_answered_sql()`: the pill, the "Not answered" toggle, the dashboard's Reply row and the API (#20319). Before it an answer given in the request left the submission "Not answered".
- The request's word is the conversation's `last_in_at` / `last_out_at` (`pg_form_request_word_sql()`): an automatic answer, a draft, an internal note, a cancelled or failed answer are in neither. An answer scheduled or queued has set `last_out_at` without leaving, so such a conversation is looked up among the mails that left. Of one second the answer wins.
- Without the Workspace's mail tables (`pg_form_requests_kept()`) the SQL is the comments' alone.

## How quick is it, and is there an index on `source_id`?
- Owner (2026-12-25): one index on `ws_mail_conversations` over `source_id` and `source` is added only if the Submitted Forms list then reads 100,000 submissions and requests in under 20 ms on MariaDB and MySQL.
- The requests are gathered once into a derived table; a subquery straight on `ws_mail_conversations.source_id` would read every conversation for each submission. The GROUP BY keeps the table from being merged: do not take it out.
- 100,000 submissions, each with a request (MariaDB 10.11 / MySQL 8.0): the "Not answered" count 0.4 to 0.7 s / 0.5 to 1.1 s, a page of the list 0.1 / 0.2 s (filtered 0.2 / 0.4 s), the dashboard's row 0.1 / 0.2 s; those three were about 1 ms before.

## What does a reply from the Reply card or the API do to the request?
- `pg_form_reply_request_write()`, after the mail and the comments row: an outgoing `ws_mail_items` row with who, when and the typed text, its line under the card, status "Waiting for the customer" (a closed request too), `last_out_at`, `first_reply_at` once: what `ws_mail_reply_send()` writes. No line under a deleted card or in a gone or archived channel; the row and the state are kept.
- The customer gets one e-mail, From the site's address. Reply-To is the request's mailbox and the subject ends with `[#T<id>]`, so the customer's answer comes into the request, by the threading headers or by the tag. Before, it went to the replying person's own mailbox and into neither place. A mailbox removed or switched off: Reply-To stays that person and there is no tag.

## How do the two holds tell the copies apart?
- The copy's Message-ID starts with `pg.f` (an answer from the request: `pg.c`). `pg_form_reply_request_answered_at()` leaves the copies out, so a person's own card reply does not hold their next one; a colleague's card reply is held by `reply_seen`, an answer from the request by `request_seen`. In the request a card reply holds a second person as any answer does (`ws_mail_reply_moved()`).

## What may each side see?
- The Reply card shows the request's number, state and last answer's time, never its texts; the link only to whoever may read its channel. The request shows the reply, as its readers already have the submission's answers.

Related: docs/memory/data/form-reply-helpers.md, docs/memory/ui/submitted-form-reply-card.md, docs/memory/workspace/support-form-request.md
