---
name: bug-hunt-areas-store-credit-mails
description: The bug hunt of store credit mails and expiry (2026-12-06): no expiring notice for a card its Expiration Date stopped, the expiry note's date; what was read clean, what was left
module: store_credit_mails
---

## Which area was hunted?
- `includes/fn/store_credit_mails.php`: the campaign profile actions `credit_issued` and `credit_expiring`, their mail-merge fields, the notice pass (14 days before `expires_at`, last pass time in `config_text` `credit_mails_at`), the pass closing ended cards. Behaviour: `commerce/store-credit-mails.md`. Earlier hunts: `bug-hunt-areas-gift-cards-store-credit.md`, `bug-hunt-areas-store-credit-staff.md`.

## What did the hunt fix?
- A card whose Expiration Date staff had moved earlier on Edit Gift Card (the checkout already refuses it) still got the "credit expiring" mail 14 days before `expires_at`, telling the customer about credit they could not spend. `pg_credit_expiring_due()` now asks `pg_credit_card_open()`, and the notice pass reads `expiration_date`.
- The expiry pass wrote "Store credit expired on <date>" with the pass's own day: after a stopped job or a batch over 200 cards the note dated the expiry days late. It now names the day `expires_at` fell on (`pg_credit_expired_on()`).

## What was read clean?
- Fields: amounts are minor units over 100 in the base currency symbol, decoded to text; Last day is the earlier of the two ends; the account link is absolute; HTML profiles escape the values in `replace_variables()`.
- The window: claimed before sending against the value read, first pass 15 min back, at most two days back; a card written and ending inside one pass gets no notice (written after its moment) and is closed by the same run.
- Expiry: compare-and-set on the balance read, audit `revoke` with `void_reason` `expired`, `credit.expired` announced, only `user_id` > 0.
- A customer with no `user_email` gets no mail and the pass goes on.

## What was left, and why?
- The Source field (`pg_credit_kinds()`) of a `credit_issued` mail sent from a staff request is in the staff member's panel language, not the site's; the project has no "send in the site language" helper to reach for, so it would need a decision across all mails.
- A card with only a staff-set Expiration Date (`expires_at` 0) gets no notice and is not closed by the pass: as `commerce/store-credit-mails.md` describes.
