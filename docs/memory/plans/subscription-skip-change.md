---
name: subscription-skip-change
description: Plan (owner 2026-12-28, poll 614, #20546): a subscriber skips the next delivery and changes product, quantity and form answers from the next charge on; steps SS1-SS7
---

## What is it for?
- A customer with a box every two weeks can pause, resume and cancel, but cannot leave one delivery out or take another coffee or two bags (#20546). Staff have no way either.
- Owner (2026-12-28, agent channel poll 614): "Önerdiğin gibi başlasın" (`workflow/decisions-made-product-415.md`).

## What holds for every step?
- Subscriptions the shop renews alone (`subscriptions`, `pg_subscription_renewals_run()`), through `pg_subscription_store_move()` under the renewal's lock: one function behind My Account, the Subscriptions screen and the API.
- Skip: `next_charge_at` moves by one period of its series (`pg_subscription_price_series_after()`), an event `skipped` is written, no order is made for the period. No column, no mail.
- Skip is refused for a line that delivers nothing (a membership, a folder), in a trial before the first charge, on a `past_due` or held row, while a charge note is open, and on the day of the charge. The form sends the date it showed, so a double press skips once.
- One skip at a time. "Take back" while the day left out is ahead and nothing was charged since. A set number of payments stays and the end moves; a told price change stays told.
- Change: the row gets its own line. `subscriptions.quantity` and `subscriptions.line_answers` are NULL until a change, and NULL reads the first order's line as today (`workflow/decisions-made-schema-136.md`). The own line's quantity wins in every reader.
- A change counts from the next charge: the customer's own price then, tax at that day's rate, no offers; older price notices are void. Refused on a `past_due` or held row.
- Offered: products on sale in the same product group with the same period and number of payments, deliverable to the address; none whose form needs a file. In another currency than the store's: quantity only.
- Staff never type a price and never change the period. A change by staff that costs more follows the notice rule (`commerce/subscriptions-price-notice.md`): told 14 days ahead, the new goods at once.

## Which steps? (claim as `[plan:subscription-skip-change] SS1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- SS1 (M) `free` Skip and take back in My Account and on the Subscriptions screen: new `includes/fn/subscription_skip.php`; tests for a month's end, a trial, a held row, a double press, the take back. Screen check.
- SS2 (M) after SS1: skip in the API with `dry_run`, the webhook and flow event `subscription.skipped`, the assistant's change kind for a subscription (skip, pause, resume, cancel), asked every time. Its rows go beside the holders of `changes.php`, `agent_tiers.php`, `flow_quick.php` and `api/schema.php` as registry rows.
- SS3 (M) after SS2: the two columns and one reader of a subscription's line, no screen. Every reader of the first order's line asks it (renewal, address, VAT, card saved, operator, account, API, order cancel), and the export and erasure of a person's data. Over 1,000 lines: two PRs, the columns with the first. Test: NULL rows give today's results.
- SS4 (M) after SS3: "Change" in My Account with the quote; the quote equals the charge. New `includes/fn/subscription_change.php`.
- SS5 (M) after SS4: the change for staff, the API and the assistant.
- SS6 (S) after all, by the architect: the lasting lines to `commerce/`, the line in `decisions-made-product-6.md` kept, this file deleted.

## What is left out?
- A typed price, a change of period, a skip of more than one delivery, a product whose form needs a file.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-operator-screen.md, docs/memory/commerce/subscriptions-price-notice.md
