---
name: decisions-made-schema-113
description: Decisions made, schema part 113 (2026-12-25, owner polls 499, 501, 508, 510, 511): a support index, the table order_refund_attempts, two timed entry columns, identity columns compare exactly
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-112.md`.

## Does the support requests table get an index on its source? (owner, 2026-12-25, agent channel poll 499, message 7803)
- Before: "Answered" of a submitted form is read from its support request too (#20319) and the column that ties them had no index: with 100,000 rows each, the Submitted Forms list went from 1 ms to 113-179 ms.
- Owner: "Evet, ölçümle eklensin". The index (`source_id`, `source`) on `ws_mail_conversations`, one step; the PR measures both servers and the step is not added if the list stays over 20 ms.

## Is a refund recorded before the payment service is asked? (owner, 2026-12-25, poll 501, message 7822)
- Before: a row was written only after the service answered, so a crash in between or an unclear answer could send one refund twice.
- Owner: "Evet, iade girişimleri tablosu". `order_refunds` is not touched. The rules: `decisions-made-product-356.md`.
- The table `order_refund_attempts`: `id`; `order_id`, `return_id`, `order_refund_id`, `user_id`, `checked_user_id`, `created_at`, `settled_at` (INT UNSIGNED NOT NULL DEFAULT 0); `amount` INT NOT NULL DEFAULT 0 (minor units); `payment_service` VARCHAR(40), `status` VARCHAR(20) DEFAULT 'asked', `reference` VARCHAR(190), `message` VARCHAR(255), `source` VARCHAR(20) (NOT NULL DEFAULT ''); `attempt_key` CHAR(40) ascii_bin, unique; a key on (`order_id`, `status`).

## Which two columns ride on the timed entry step? (owner, 2026-12-25, poll 508, message 7940)
- Asked with four choices: both, either one, none. Owner: "Evet, ikisi de".
- `calendar_events.reservations_close_minutes` INT UNSIGNED NOT NULL DEFAULT 0: how long before a date's start its sale closes; 0 sells until the end, as before.
- `calendar_event_products.max_per_date` INT UNSIGNED NOT NULL DEFAULT 0: the most pieces of a kind on one date; 0 is no limit.

## May a column that names somebody exactly turn to an exact collation on the architect's word? (owner, 2026-12-25, polls 510 and 511, messages 7967 and 7985)
- Before: each such column was a question of its own (poll 505). Poll 510 asked for e-mail addresses and domains, 511 for every identity. Owner: "Evet, kural olsun", then "Evet, kimlik tutan her sütun".
- Decided: a column holding a value that names one person, account or record exactly (an e-mail address, a domain, a web address, a federation actor's address, an external id, a code) and compared by the table's own collation turns to `utf8mb4_bin` on the architect's word. No row changes; each column is written here. Names, titles and search stay outside.

## Which columns has the architect named under that rule? (architect, 2026-12-25)
- Yes: `ws_mail_blocks.value` (with the step of poll 505, #20466); `ap_blocks.value`, `ap_followers.actor_id`, `ap_reactions.actor_id`, `ap_outbox.inbox` (a step of their own; an actor's host is stored in lower case).
- No: `mail_outbox.recipient`. Its one comparison is tied to `resend_ref`, and a rebuild of the largest mail table buys nothing.

## Which older addresses does the delivered stamp's data step fill? (architect, 2026-12-25, #20470)
- Only an address whose parcels have all arrived, with nothing left to send and no gap of more than 60 days between them; the others stay 0 and read as before. This corrects `decisions-made-schema-112.md`: filling every address with a delivered parcel would end a half delivered order's return period early and reopen an old sale after a repair.
