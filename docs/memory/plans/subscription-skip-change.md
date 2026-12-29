---
name: subscription-skip-change
description: Plan (owner 2026-12-28, polls 614 and 616, #20546): a subscriber skips the next delivery and changes product, quantity and form answers from the next charge on; steps SS1-SS7
---

## What is it for?
- A customer with a box every two weeks can pause, resume and cancel, but cannot leave one delivery out or take another coffee or two bags (#20546). Staff have no way either.
- Owner (2026-12-28): `workflow/decisions-made-product-415.md`; schema `decisions-made-schema-136.md`.

## What holds for every step?
- Subscriptions the shop renews alone, through `pg_subscription_store_move()` under the renewal's lock: one function behind My Account, the Subscriptions screen and the API.
- Skip: `next_charge_at` moves by one period of its series (`pg_subscription_price_series_after()`), an event `skipped`, no order for the period. No column, no mail.
- Skip is refused for a line that delivers nothing, in a trial before the first charge, on a `past_due` or held row, while a charge note is open, and on the day of the charge. The form sends the date it showed, so a double press skips once.
- One skip at a time. "Take back" while the day left out is ahead and nothing was charged since. A set number of payments stays and the end moves; a told price change stays told.
- Change: the row gets its own line. `subscriptions.quantity` and `subscriptions.line_answers` are NULL until a change, and NULL reads the first order's line as today. The own line's quantity wins in every reader.
- A change counts from the next charge: the customer's own price then, tax at that day's rate, no offers; older price notices are void. Refused on a `past_due` or held row. One mail tells the customer (`subscription_updated`).
- Offered: products on sale in the same product group with the same period and number of payments, deliverable to the address; none whose form needs a file. In another currency than the store's: quantity only.
- Staff never type a price and never change the period. A change by staff that costs more follows `commerce/subscriptions-price-notice.md`: told 14 days ahead, the new goods at once.

## Which steps? (claim as `[plan:subscription-skip-change] SS1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- SS1 (M) `free` Skip and take back in My Account and on the Subscriptions screen: new `includes/fn/subscription_skip.php`; tests for a month's end, a trial, a held row, a double press, the take back. Screen check.
- SS2 (M) after SS1: skip in the API with `dry_run`, the event `subscription.skipped` for webhooks and flows, the assistant's change kind for a subscription (skip, pause, resume, cancel), asked every time. Its rows go beside the holders as registry rows.
- SS3 (M) after SS2: the two columns and one reader of a subscription's line, no screen. Every reader of the first order's line asks it, and the export and erasure of a person's data. Over 1,000 lines: two PRs, the columns with the first. Test: NULL rows give today's results.
- SS4 (M) after SS3: "Change" in My Account with the quote; the quote equals the charge. New `includes/fn/subscription_change.php`.
- SS5a (S) after SS4: the mail `subscription_updated` after the customer's own change. No migration step: the action columns are plain text.
- SS5b (M) after SS5a: the change for staff, the API and the assistant. Ready by 30 December 12:00Z, else the next version.
- SS6 (M) after SS5b, next version: skip one delivery, or change the product, for all subscriptions of a product: run in pieces, each under its own lock, a refused one named with its reason and stopping no other, a list at the end. Screen check.
- SS7 (S) after all, by the architect: the lasting lines to `commerce/`, this file deleted.

## What is left out?
- A typed price, a change of period, a skip of more than one delivery, a product whose form needs a file.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-operator-screen.md
