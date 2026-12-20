---
name: back-in-stock-hunt
description: Bug hunt of back-in-stock notices (PR #17065, includes/fn/stock_notify.php, stock_notify.php): what was fixed, what read clean, what was left
module: stock_notify
---

## What did the hunt fix?
- A row claimed and then broken off by a thrown failure (mail queue, text queue, device message) stayed claimed and was never sent; now `pg_stock_notify_guarded()` puts it back, and the job's pass catches ([[back-in-stock-send-retry-shared-dates]]).
- "Stop waiting" after an `already` that came from the mobile number left the number's row, and the text still went; the withdraw now takes the number's rows ([[back-in-stock-withdraw]]). A device asking beside such a request now waits for the number's row.

## What read clean?
- The request's order of checks and its answers (`pg_stock_notify_request_status()`), the endpoint's checks (size, method, token, id, rate), product out/back rules, the address and number rules.
- Variants: each is its own product row, so a request and its notice follow the variant's id; the variant script moves the form's `product_id`.
- The claim (`UPDATE … AND (sent_at = 0)`, one affected row) and the per-pass dedupe by address and number; the send plan, the leftover pass and its budget; a failed mail waiting again.
- Withdraw: one answer with or without a row; only waiting rows go. Escaping of the name in mail, subject, push and SMS fields.
- Delete hooks: `pg_pb_delete_product()` (every product delete goes through it), `pg_user_delete()`; the import's delete is of accounts that never signed in. Trim batches; device waits are tidied after 180 days by site_push.
- Personal data export and erasure by account and address.

- #17069 (same PR): the notices were written in the language of the request that brought the stock back; now always the source language ([[back-in-stock-mail-language]]).

## What was left?
- Nothing open. A language per request (`stock_notify.language`) waits for the owner (poll 328).
